<?php

namespace WCML\Reports\Language;

class Hooks implements \IWPML_Action {

	const REPORTS = [
		'products',
		'products_stats',
		'variations',
		'variations_stats',
		'categories',
	];

	const ID_ARGS = [
		'product_includes'   => 'product',
		'product_excludes'   => 'product',
		'variation_includes' => 'product_variation',
		'variation_excludes' => 'product_variation',
		'category_includes'  => 'product_cat',
		'category_excludes'  => 'product_cat',
	];

	const RESOLVED_COLUMNS = [
		'product_id'   => 'post_product',
		'variation_id' => 'post_product_variation',
	];

	const MAX_PUSHED_IDS = 5000;

	private $wpdb;

	private $lookupColumns;

	private $whereClauses = [];

	private $groupIds = [];

	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	public function add_hooks() {
		foreach ( self::REPORTS as $report ) {
			add_filter( "woocommerce_analytics_{$report}_query_args", [ $this, 'translateIdArgs' ] );
		}

		add_filter( 'woocommerce_analytics_clauses_where', [ $this, 'rememberWhere' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_analytics_clauses_from', [ $this, 'resolveLookupTable' ], 10, 2 );
	}

	public function translateIdArgs( $args ) {
		if ( ! is_array( $args ) ) {
			return $args;
		}

		$defaultLanguage = apply_filters( 'wpml_default_language', null );

		foreach ( self::ID_ARGS as $arg => $type ) {
			if ( empty( $args[ $arg ] ) || ! is_array( $args[ $arg ] ) ) {
				continue;
			}

			$ids = array_map(
				function( $id ) use ( $type, $defaultLanguage ) {
					return (int) apply_filters( 'wpml_object_id', (int) $id, $type, true, $defaultLanguage );
				},
				$args[ $arg ]
			);

			$args[ $arg ] = array_values( array_unique( $ids ) );
		}

		return $args;
	}

	public function rememberWhere( $clauses, $context = '' ) {
		if ( is_array( $clauses ) ) {
			$this->whereClauses[ (string) $context ] = implode( ' ', $clauses );
		}

		return $clauses;
	}

	public function resolveLookupTable( $clauses, $context = '' ) {
		if ( ! is_array( $clauses ) ) {
			return $clauses;
		}

		$lookupTable = $this->wpdb->prefix . 'wc_order_product_lookup';
		$context     = (string) $context;
		$where       = isset( $this->whereClauses[ $context ] ) ? $this->whereClauses[ $context ] : '';

		unset( $this->whereClauses[ $context ] );

		foreach ( $clauses as $index => $clause ) {
			if ( is_string( $clause ) && trim( $clause ) === $lookupTable ) {
				$clauses[ $index ] = $this->getResolvedLookupTable( $lookupTable, $where );
			}
		}

		return $clauses;
	}

	private function getResolvedLookupTable( $lookup_table, $where = '' ) {
		$columns = $this->getLookupColumns();

		if ( ! $columns ) {
			return $lookup_table;
		}

		$selects          = [];
		$joins            = '';
		$default_language = esc_sql( (string) apply_filters( 'wpml_default_language', null ) );

		foreach ( $columns as $column ) {
			$selects[] = isset( self::RESOLVED_COLUMNS[ $column ] )
				? "COALESCE( wcml_default_{$column}.element_id, wcml_original_{$column}.element_id, wcml_lookup.{$column} ) AS {$column}"
				: "wcml_lookup.{$column}";
		}

		foreach ( self::RESOLVED_COLUMNS as $column => $element_type ) {
			if ( in_array( $column, $columns, true ) ) {
				$joins .= $this->getTranslationJoins( $column, $element_type, $default_language );
			}
		}

		$conditions = $this->getPushedConditions( $lookup_table, $where );
		$filter     = $conditions ? ' WHERE ' . implode( ' AND ', $conditions ) : '';

		return '( SELECT ' . implode( ', ', $selects )
			. " FROM {$lookup_table} AS wcml_lookup{$joins}{$filter} ) AS {$lookup_table}";
	}

	private function getTranslationJoins( $column, $element_type, $default_language ) {
		$translations = $this->wpdb->prefix . 'icl_translations';
		$element_type = esc_sql( $element_type );

		return "
			LEFT JOIN {$translations} AS wcml_element_{$column}
				ON wcml_element_{$column}.element_id = wcml_lookup.{$column}
				AND wcml_element_{$column}.element_type = '{$element_type}'
			LEFT JOIN {$translations} AS wcml_default_{$column}
				ON wcml_default_{$column}.trid = wcml_element_{$column}.trid
				AND wcml_default_{$column}.element_type = '{$element_type}'
				AND wcml_default_{$column}.language_code = '{$default_language}'
			LEFT JOIN {$translations} AS wcml_original_{$column}
				ON wcml_original_{$column}.trid = wcml_element_{$column}.trid
				AND wcml_original_{$column}.element_type = '{$element_type}'
				AND NULLIF( wcml_original_{$column}.source_language_code, '' ) IS NULL";
	}

	private function getPushedConditions( $lookupTable, $where ) {
		$where = (string) $where;

		if ( '' === trim( $where ) ) {
			return [];
		}

		$masked = $this->maskLiterals( $where );

		if ( $this->hasTopLevelOr( $masked ) ) {
			return [];
		}

		$table      = preg_quote( $lookupTable, '/' );
		$conditions = $this->getPushedDateConditions( $table, $where, $masked );
		$products   = $this->getPushedIds( $table . '\.`?product_id`?', $where, $masked );

		foreach ( $this->getFilteredCategories( $where, $masked ) as $productId ) {
			$products[] = $productId;
		}

		$columns = [
			'product_id'   => $products,
			'variation_id' => $this->getPushedIds( $table . '\.`?variation_id`?', $where, $masked ),
		];

		foreach ( $columns as $column => $ids ) {
			$ids = $this->getTranslationGroupIds( $ids, self::RESOLVED_COLUMNS[ $column ] );

			if ( $ids && count( $ids ) <= self::MAX_PUSHED_IDS ) {
				$conditions[] = "wcml_lookup.{$column} IN ( " . implode( ', ', $ids ) . ' )';
			}
		}

		return $conditions;
	}

	private function getPushedDateConditions( $table, $where, $masked ) {
		$conditions = [];
		$pattern    = "/{$table}\.`?([a-z_]+)`?\s*(<=|>=|<|>|=)\s*'([^']*)'/i";

		foreach ( $this->matchTopLevel( $pattern, $where, $masked ) as $match ) {
			list( , $column, $operator, $value ) = $match;

			$isDate = 0 === strpos( $column, 'date' ) && in_array( $column, $this->getLookupColumns(), true );

			if ( $isDate && preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/', $value ) ) {
				$conditions[] = "wcml_lookup.`{$column}` {$operator} '{$value}'";
			}
		}

		return $conditions;
	}

	private function getPushedIds( $column, $where, $masked ) {
		$ids = [];

		foreach ( $this->matchTopLevel( "/{$column}\s+IN\s*\(([\d,\s-]+)\)/i", $where, $masked ) as $match ) {
			foreach ( explode( ',', $match[1] ) as $id ) {
				$ids[] = (int) trim( $id );
			}
		}

		return $ids;
	}

	private function getFilteredCategories( $where, $masked ) {
		$wpdb = $this->wpdb;

		if ( empty( $wpdb->term_taxonomy ) ) {
			return [];
		}

		$termIds = $this->getPushedIds( preg_quote( (string) $wpdb->term_taxonomy, '/' ) . '\.`?term_id`?', $where, $masked );
		$termIds = array_values( array_unique( $termIds ) );

		if ( ! $termIds || count( $termIds ) > self::MAX_PUSHED_IDS ) {
			return [];
		}

		return array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT wcml_relations.object_id
					FROM {$wpdb->term_relationships} AS wcml_relations
					JOIN {$wpdb->term_taxonomy} AS wcml_taxonomy
						ON wcml_taxonomy.term_taxonomy_id = wcml_relations.term_taxonomy_id
					WHERE wcml_taxonomy.taxonomy = 'product_cat'
						AND wcml_taxonomy.term_id IN ( " . implode( ', ', array_fill( 0, count( $termIds ), '%d' ) ) . ' )',
					$termIds
				)
			)
		);
	}

	private function getTranslationGroupIds( array $ids, $elementType ) {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );

		if ( ! $ids || count( $ids ) > self::MAX_PUSHED_IDS ) {
			return $ids;
		}

		$key = $elementType . ':' . implode( ',', $ids );

		if ( ! isset( $this->groupIds[ $key ] ) ) {
			$wpdb = $this->wpdb;

			$group = (array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT wcml_group.element_id
					FROM {$wpdb->prefix}icl_translations AS wcml_asked
					JOIN {$wpdb->prefix}icl_translations AS wcml_group
						ON wcml_group.trid = wcml_asked.trid
						AND wcml_group.element_type = wcml_asked.element_type
					WHERE wcml_asked.element_type = %s
						AND wcml_asked.element_id IN ( " . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )',
					array_merge( [ $elementType ], $ids )
				)
			);

			$this->groupIds[ $key ] = array_values( array_unique( array_merge( $ids, array_map( 'intval', $group ) ) ) );
		}

		return $this->groupIds[ $key ];
	}

	private function matchTopLevel( $pattern, $where, $masked ) {
		if ( ! preg_match_all( $pattern, $where, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return [];
		}

		$found = [];

		foreach ( $matches as $match ) {
			$start = $match[0][1];
			$head  = substr( $masked, 0, $start );

			if ( substr_count( $head, '(' ) !== substr_count( $head, ')' ) ) {
				continue;
			}

			$found[] = array_map(
				function( $capture ) {
					return $capture[0];
				},
				$match
			);
		}

		return $found;
	}

	private function hasTopLevelOr( $masked ) {
		return (bool) $this->matchTopLevel( '/\bOR\b/i', $masked, $masked );
	}

	private function maskLiterals( $where ) {
		return (string) preg_replace_callback(
			"/'(?:[^'\\\\]|\\\\.)*'/",
			function( $literal ) {
				return "'" . str_repeat( 'x', strlen( $literal[0] ) - 2 ) . "'";
			},
			$where
		);
	}

	private function getLookupColumns() {
		if ( null === $this->lookupColumns ) {
			$wpdb = $this->wpdb;

			$this->lookupColumns = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}wc_order_product_lookup" );
		}

		return $this->lookupColumns;
	}
}
