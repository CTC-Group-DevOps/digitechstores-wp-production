<?php

class WCML_Endpoints {

	private $woocommerce_wpml;
	private $sitepress;
	private $wpdb;

	private $originalEndpoints = [];
	private $translatedEndpoints = [];
	private $endpointsToTranslations = [];
	private $translatedEndpointsInDatabase = [];
	private $editAddressSlugs = [];
	private $rewriteRulesMemo;

	private $endpointKeysToOptions = [
		'order-pay'                  => 'woocommerce_checkout_pay_endpoint',
		'order-received'             => 'woocommerce_checkout_order_received_endpoint',
		'orders'                     => 'woocommerce_myaccount_orders_endpoint',
		'view-order'                 => 'woocommerce_myaccount_view_order_endpoint',
		'downloads'                  => 'woocommerce_myaccount_downloads_endpoint',
		'edit-account'               => 'woocommerce_myaccount_edit_account_endpoint',
		'edit-address'               => 'woocommerce_myaccount_edit_address_endpoint',
		'payment-methods'            => 'woocommerce_myaccount_payment_methods_endpoint',
		'lost-password'              => 'woocommerce_myaccount_lost_password_endpoint',
		'customer-logout'            => 'woocommerce_logout_endpoint',
		'add-payment-method'         => 'woocommerce_myaccount_add_payment_method_endpoint',
		'delete-payment-method'      => 'woocommerce_myaccount_delete_payment_method_endpoint',
		'set-default-payment-method' => 'woocommerce_myaccount_set_default_payment_method_endpoint',
	];

	const STRING_CONTEXT = 'WP Endpoints';

	const CACHE_GROUP_RESERVED_REQUESTS = 'wpml-endpoints';

	const OPTION_STRINGS_REPAIRED = 'wcml_endpoints_strings_repaired';

	const OPTION_FAILED_MIGRATIONS = 'wcml_endpoints_failed_migrations';

	private $failedMigrations;

	public function __construct( woocommerce_wpml $woocommerce_wpml, SitePress $sitepress, wpdb $wpdb ) {
		$this->woocommerce_wpml = $woocommerce_wpml;
		$this->sitepress        = $sitepress;
		$this->wpdb             = $wpdb;
	}

	public function add_hooks() {
		wp_cache_add_non_persistent_groups( [ self::CACHE_GROUP_RESERVED_REQUESTS, __CLASS__ ] );

		add_action( 'init', [ $this, 'migrate_ones_string_translations' ], 8 );
		add_action( 'init', [ $this, 'repairEndpointStrings' ], 8 );

		add_filter( 'wpml_registered_endpoints', [ $this, 'unregisterWcEndpointsFromWpml' ] );

		if ( ! is_admin() ) {
			add_action( 'init', [ $this, 'initQueryVars' ], 9 );
			add_action( 'init', [ $this, 'translateOptions' ] );
			add_filter( 'woocommerce_get_query_vars', [ $this, 'registerAndTranslate' ], 99 );
			add_filter( 'option_rewrite_rules', [ $this, 'adjustRewriteRules' ], 0 );
		}

		add_filter( 'wpml_endpoint_url_value', [ $this, 'filter_endpoint_url_value' ], 10, 2 );
		add_filter( 'wpml_current_ls_language_url_endpoint', [ $this, 'add_endpoint_to_current_ls_language_url' ], 10, 4 );

		add_filter( 'wpml_sl_blacklist_requests', [ $this, 'reserved_requests' ] );
		add_filter( 'woocommerce_get_endpoint_url', [ $this, 'filter_get_endpoint_url' ], 10, 4 );
	}

	public function migrate_ones_string_translations() {
		if ( ! get_option( 'wcml_endpoints_context_updated' ) ) {

			$endpoint_keys = [
				'order-pay',
				'order-received',
				'view-order',
				'edit-account',
				'edit-address',
				'lost-password',
				'customer-logout',
				'add-payment-method',
				'set-default-payment-method',
				'delete-payment-method',
				'payment-methods',
				'downloads',
				'orders',
			];

			foreach ( $endpoint_keys as $endpoint_key ) {

				$existing_string_id = $this->wpdb->get_var(
					$this->wpdb->prepare( "SELECT id FROM {$this->wpdb->prefix}icl_strings
											WHERE context = %s AND name = %s",
					WPML_Endpoints_Support::STRING_CONTEXT, $endpoint_key )
				);

				if ( $existing_string_id ) {

					$existing_wcml_string_id = $this->wpdb->get_var(
						$this->wpdb->prepare(
							"SELECT id FROM {$this->wpdb->prefix}icl_strings WHERE context = %s AND name = %s",
							WCML_Url_Translation::WC_STRING_CONTEXT,
							$endpoint_key
						)
					);

					if ( $existing_wcml_string_id ) {
						$wcml_string_translations = icl_get_string_translations_by_id( $existing_wcml_string_id );

						foreach ( $wcml_string_translations as $language_code => $translation_data ) {
							icl_add_string_translation( $existing_string_id, $language_code, $translation_data['value'], ICL_STRING_TRANSLATION_COMPLETE );
						}

						wpml_unregister_string_multi( [ $existing_wcml_string_id ] );
					}
				} else {

					$this->wpdb->query(
						$this->wpdb->prepare(
							"UPDATE {$this->wpdb->prefix}icl_strings
                                  SET context = %s
                                  WHERE context = %s AND name = %s",
							WPML_Endpoints_Support::STRING_CONTEXT,
							WCML_Url_Translation::WC_STRING_CONTEXT,
							$endpoint_key
						)
					);

					$string = $this->wpdb->get_row( $this->wpdb->prepare( "SELECT id, gettext_context FROM {$this->wpdb->prefix}icl_strings WHERE context = %s AND name = %s", WPML_Endpoints_Support::STRING_CONTEXT, $endpoint_key ) );

					if ( $string ) {
						$this->wpdb->query(
							$this->wpdb->prepare( "UPDATE {$this->wpdb->prefix}icl_strings
                              SET domain_name_context_md5 = %s
                              WHERE id = %d",
							self::stringIdentity( $endpoint_key, (string) $string->gettext_context ), $string->id )
						);
					}
				}
			}
			update_option( 'wcml_endpoints_context_updated', true );
		}
	}

	public function repairEndpointStrings() {
		if ( get_option( self::OPTION_STRINGS_REPAIRED ) || ! $this->canMergeStrings() ) {
			return;
		}

		$wpdb = $this->wpdb;
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, name, value, gettext_context, domain_name_context_md5 FROM {$wpdb->prefix}icl_strings WHERE context = %s ORDER BY id",
				self::STRING_CONTEXT
			)
		);

		$groups = [];
		foreach ( $rows as $row ) {
			$name              = preg_match( '/^(.+)-bak-\d+$/', $row->name, $matches ) ? $matches[1] : $row->name;
			$groups[ $name ][] = $row;
		}

		$written = false;
		foreach ( $groups as $name => $group ) {
			$name    = (string) $name;
			$keyRows = array_values(
				array_filter(
					$group,
					function ( $row ) use ( $name ) {
						return $row->name === $name;
					}
				)
			);

			$translations = count( $group ) > 1 ? $this->readTranslations( array_column( $group, 'id' ) ) : [];
			$keep   = $this->chooseKeptRow( $keyRows ?: $group, $name, $translations );
			$others = $this->withoutRow( $group, $keep );

			if ( $others ) {
				$this->mergeStringsInto( $keep, $others, $translations, $name );
				$written = true;
			}

			if ( ! $this->hasIdentity( $keep, $name ) ) {
				$this->renameString( $keep, $name );
				$written = true;
			}
		}

		update_option( self::OPTION_STRINGS_REPAIRED, true );

		if ( $written ) {
			do_action( 'wpml_st_string_updated' );
		}
		wp_cache_delete( self::STRING_CONTEXT, __CLASS__ );
	}

	public function initQueryVars() {
		WC()->query->get_query_vars();
	}

	public function registerAndTranslate( $queryVars ) {
		if ( empty( $this->originalEndpoints ) ) {
			$this->originalEndpoints = $queryVars;
		}

		$currentLanguage   = $this->sitepress->get_current_language();
		$pendingQueryVars  = [];
		$originalQueryVars = $queryVars;

		$translated = $this->getTranslatedEndpoints( $currentLanguage );
		$byEndpoint = $this->getEndpointsToTranslations( $currentLanguage );

		foreach ( $queryVars as $key => $endpoint ) {
			if ( in_array( $endpoint, $translated, true ) ) {
				continue;
			}
			if ( array_key_exists( $endpoint, $byEndpoint ) ) {
				$queryVars[ $key ] = $byEndpoint[ $endpoint ];
				continue;
			}
			$isAlias = $key !== $endpoint && ( $originalQueryVars[ $endpoint ] ?? null ) === $endpoint;
			if ( $key !== $endpoint && ! $isAlias && $this->isRegisteredEndpointString( $endpoint, $endpoint ) ) {
				$this->migrateEndpointStringName( $key, $endpoint );
			} elseif ( ! $this->isRegisteredEndpointString( $key, $endpoint ) ) {
				$this->registerEndpointString( $key, $endpoint );
			}
			$pendingQueryVars[ $key ] = $endpoint;
		}

		foreach ( $pendingQueryVars as $key => $endpoint ) {
			$queryVars[ $key ] = $this->translateEndpoint( $key, $endpoint, $currentLanguage );

			$this->translatedEndpoints[ $currentLanguage ][ $key ]          = $queryVars[ $key ];
			$this->endpointsToTranslations[ $currentLanguage ][ $endpoint ] = $queryVars[ $key ];
		}

		if ( $pendingQueryVars && $this->rewriteRulesMemo ) {
			$this->rewriteRulesMemo->forget();
		}

		$additionalQueryVars = apply_filters( 'wcml_register_endpoints_query_vars', $queryVars, $originalQueryVars, $this );

		return array_merge( $queryVars, $additionalQueryVars );
	}

	private function getTranslatedEndpoints( $language = null ) {
		if ( ! $language ) {
			$language = $this->sitepress->get_current_language();
		}

		return $this->translatedEndpoints[ $language ] ?? [];
	}

	private function getEndpointsToTranslations( $language = null ) {
		if ( ! $language ) {
			$language = $this->sitepress->get_current_language();
		}

		return $this->endpointsToTranslations[ $language ] ?? [];
	}

	private function getTranslatedEndpointsInEveryLanguage() {
		return array_merge( [], ...array_values( $this->translatedEndpoints ) );
	}

	public function get_endpoint_translation( $key, $endpointOrLanguage = null, $language = null ) {
		$endpoint = $key;

		$activeLanguages = array_keys( $this->sitepress->get_active_languages() );

		if ( in_array( $endpointOrLanguage, $activeLanguages, true ) ) {
			$language = $endpointOrLanguage;
		} elseif ( $endpointOrLanguage ) {
			$endpoint = $endpointOrLanguage;
		}

		return $this->translateEndpoint( $key, $endpoint, $language );
	}

	public function unregisterWcEndpointsFromWpml( $endpoints ) {
		foreach ( $this->originalEndpoints as $key => $value ) {
			unset( $endpoints[ $key ] );
			unset( $endpoints[ $value ] );
		}
		foreach ( $this->getTranslatedEndpointsInEveryLanguage() as $key => $value ) {
			unset( $endpoints[ $value ] );
		}
		return $endpoints;
	}

	private function isRegisteredEndpointString( $key, $endpoint ) {
		$endpoints = wp_cache_get( self::STRING_CONTEXT, __CLASS__ );

		if ( false === $endpoints ) {
			$endpointsByname = $this->wpdb->get_results(
				$this->wpdb->prepare(
					"
					SELECT name, value FROM {$this->wpdb->prefix}icl_strings WHERE context = %s
					",
					self::STRING_CONTEXT
				)
			);

			$endpoints = wp_list_pluck( $endpointsByname, 'value', 'name' );

			wp_cache_set( self::STRING_CONTEXT, $endpoints, __CLASS__ );
		}

		return array_key_exists( $key, $endpoints ) && $endpoints[ $key ] === $endpoint;
	}

	private function migrateEndpointStringName( $key, $endpoint ) {
		$failedMigrations = $this->getFailedMigrations();
		if ( isset( $failedMigrations[ $key ] ) && $failedMigrations[ $key ] === $endpoint ) {
			return;
		}

		$wpdb = $this->wpdb;
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, name, value, gettext_context, domain_name_context_md5 FROM {$wpdb->prefix}icl_strings
				WHERE context = %s AND ( name = %s OR ( name = %s AND value = %s ) ) ORDER BY id",
				self::STRING_CONTEXT,
				$key,
				$endpoint,
				$endpoint
			)
		);

		$keyRows      = [];
		$endpointRows = [];
		foreach ( $rows as $row ) {
			if ( $row->name === $key ) {
				$keyRows[] = $row;
			} elseif ( $row->value === $endpoint ) {
				$endpointRows[] = $row;
			}
		}

		if ( ! $endpointRows ) {
			wp_cache_delete( self::STRING_CONTEXT, __CLASS__ );
			return;
		}

		$succeeded = true;
		$written   = false;
		if ( ! $this->canMergeStrings() ) {
			$succeeded = false;
		} elseif ( $keyRows ) {
			$translations = $this->readTranslations( array_column( $rows, 'id' ) );
			$keep         = $this->chooseKeptRow( $keyRows, $key, $translations );
			$written      = true;
			$succeeded    = $this->mergeStringsInto( $keep, $this->withoutRow( $rows, $keep ), $translations, $key )
				&& ( $this->hasIdentity( $keep, $key ) || $this->renameString( $keep, $key ) );

			if ( $succeeded && $keep->value !== $endpoint ) {
				do_action( 'wpml_register_single_string', self::STRING_CONTEXT, $key, $endpoint );
			}
		} else {
			$keep      = array_shift( $endpointRows );
			$succeeded = $this->renameString( $keep, $key );
			$written   = $succeeded;

			if ( $succeeded && $endpointRows ) {
				$succeeded = $this->mergeStringsInto( $keep, $endpointRows, $this->readTranslations( array_column( $rows, 'id' ) ), $key );
			}
		}

		if ( ! $succeeded ) {
			$this->recordFailedMigration( $key, $endpoint );
		}

		if ( $written ) {
			do_action( 'wpml_st_string_updated' );
		}
		wp_cache_delete( self::STRING_CONTEXT, __CLASS__ );
	}

	private static function stringIdentity( $name, $gettextContext = '' ) {
		return md5( self::STRING_CONTEXT . $name . $gettextContext );
	}

	private function hasIdentity( $row, $name ) {
		return $row->name === $name
			&& $row->domain_name_context_md5 === self::stringIdentity( $name, (string) $row->gettext_context );
	}

	private function renameString( $row, $name ) {
		$wpdb   = $this->wpdb;
		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}icl_strings SET name = %s, domain_name_context_md5 = %s WHERE id = %d",
				$name,
				self::stringIdentity( $name, (string) $row->gettext_context ),
				$row->id
			)
		);

		return false !== $result;
	}

	private function chooseKeptRow( array $rows, $name, array $translations ) {
		$keep = $rows[0];
		foreach ( $rows as $row ) {
			if ( $row->domain_name_context_md5 === self::stringIdentity( $name, (string) $row->gettext_context ) ) {
				return $row;
			}
			if ( count( $translations[ (int) $row->id ] ?? [] ) > count( $translations[ (int) $keep->id ] ?? [] ) ) {
				$keep = $row;
			}
		}

		return $keep;
	}

	private function withoutRow( array $rows, $row ) {
		return array_values(
			array_filter(
				$rows,
				function ( $other ) use ( $row ) {
					return (int) $other->id !== (int) $row->id;
				}
			)
		);
	}

	private function mergeStringsInto( $keep, array $others, array $translations, $name ) {
		if ( ! $others ) {
			return true;
		}

		usort(
			$others,
			function ( $a, $b ) use ( $name ) {
				return [ $b->name === $name, (int) $b->id ] <=> [ $a->name === $name, (int) $a->id ];
			}
		);

		$languages = $translations[ (int) $keep->id ] ?? [];
		foreach ( $others as $other ) {
			foreach ( $translations[ (int) $other->id ] ?? [] as $language => $translation ) {
				if ( isset( $languages[ $language ] ) ) {
					continue;
				}
				if ( ! icl_add_string_translation( (int) $keep->id, $language, $translation->value, (int) $translation->status ) ) {
					return false;
				}
				$languages[ $language ] = $translation;
			}
		}

		wpml_unregister_string_multi( array_map( 'intval', array_column( $others, 'id' ) ) );

		return true;
	}

	private function readTranslations( array $stringIds ) {
		$stringIds = array_values( array_filter( array_map( 'intval', $stringIds ) ) );
		if ( ! $stringIds ) {
			return [];
		}

		$wpdb = $this->wpdb;
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT string_id, language, value, status FROM {$wpdb->prefix}icl_string_translations WHERE string_id IN ("
				. implode( ',', array_fill( 0, count( $stringIds ), '%d' ) ) . ')',
				$stringIds
			)
		);

		$translations = [];
		foreach ( $rows as $row ) {
			if ( null !== $row->value && '' !== $row->value ) {
				$translations[ (int) $row->string_id ][ $row->language ] = $row;
			}
		}

		return $translations;
	}

	private function canMergeStrings() {
		return function_exists( 'icl_add_string_translation' ) && function_exists( 'wpml_unregister_string_multi' );
	}

	private function getFailedMigrations() {
		if ( null === $this->failedMigrations ) {
			$failedMigrations       = get_option( self::OPTION_FAILED_MIGRATIONS, [] );
			$this->failedMigrations = is_array( $failedMigrations ) ? $failedMigrations : [];
		}

		return $this->failedMigrations;
	}

	private function recordFailedMigration( $key, $endpoint ) {
		$failedMigrations         = $this->getFailedMigrations();
		$failedMigrations[ $key ] = $endpoint;
		$this->failedMigrations   = $failedMigrations;

		update_option( self::OPTION_FAILED_MIGRATIONS, $failedMigrations, false );
	}

	private function registerEndpointString( $key, $endpoint ) {
		do_action( 'wpml_register_single_string', self::STRING_CONTEXT, $key, $endpoint );
		wp_cache_delete( self::STRING_CONTEXT, __CLASS__ );
	}

	public function adjustRewriteRules( $rewriteRules ) {
		if ( empty( $rewriteRules ) ) {
			return $rewriteRules;
		}

		if ( null === $this->rewriteRulesMemo && class_exists( '\WPML\Utilities\RequestMemo' ) ) {
			$this->rewriteRulesMemo = \WPML\Utilities\RequestMemo::forRewriteRules( [ 'registered_post_type', 'registered_taxonomy' ] );
		}

		if ( $this->rewriteRulesMemo ) {
			return $this->rewriteRulesMemo->rewriteRules(
				$rewriteRules,
				function ( $rewriteRules ) {
					return $this->buildAdjustedRewriteRules( $rewriteRules );
				},
				'',
				true
			);
		}

		return $this->buildAdjustedRewriteRules( $rewriteRules );
	}

	private function buildAdjustedRewriteRules( $rewriteRules ) {
		foreach ( $this->getEndpointsToTranslations() as $endpoint => $endpointTranslation ) {
			if ( $endpoint === $endpointTranslation ) {
				continue;
			}

			$adjustedRewriteRules = [];
			foreach ( $rewriteRules as $k => $v ) {
				if ( array_key_exists( $k, $adjustedRewriteRules ) ) {
					continue;
				}
				$adjustedRewriteRules[ $k ] = $v;

				$newKey = false;
				if ( 0 === strpos( $k, $endpoint . '(/(.*))?/?$' ) ) {
					$newKey = str_replace(
						$endpoint . '(/(.*))?/?$',
						$endpointTranslation . '(/(.*))?/?$',
						$k
					);
				} elseif ( false !== strpos( $k, '/' . $endpoint . '(/(.*))?/?$' ) ) {
					$newKey = str_replace(
						'/' . $endpoint . '(/(.*))?/?$',
						'/' . $endpointTranslation . '(/(.*))?/?$',
						$k
					);
				}

				if ( ! $newKey ) {
					continue;
				}

				preg_match(
					'/&' . $endpoint . '=\$matches\[(\d+)\]/',
					$v,
					$matches
				);
				$matchesValue = isset( $matches[1] ) ? '$matches[' . $matches[1] . ']' : '';
				$newValue     = str_replace(
					'&' . $endpoint . '=' . $matchesValue,
					'&' . $endpointTranslation . '=' . $matchesValue . '&' . $endpoint . '=' . $matchesValue,
					$v
				);

				$adjustedRewriteRules[ $newKey ] = $newValue;
			}
			$rewriteRules = $adjustedRewriteRules;
		}

		return $rewriteRules;
	}

	public function translateOptions() {
		$keysToOptions = apply_filters(
			'wcml_endpoint_keys_to_options',
			$this->endpointKeysToOptions
		);

		foreach ( $keysToOptions as $key => $option ) {
			add_filter(
				'option_' . $option,
				function( $originalEndpoint ) use ( $key ) {
					$translatedEndpoints = $this->getTranslatedEndpoints();

					if ( array_key_exists( $key, $translatedEndpoints ) ) {
						return $translatedEndpoints[ $key ];
					}
					return $originalEndpoint;
				},
				99
			);
		}
	}

	public function translateEndpoint( $key, $endpoint, $language = null, $encode = true ) {
		if ( null === $language ) {
			$language = $this->sitepress->get_current_language();
		}
		$translatedEndpointsInDatabase = $this->getTranslatedEndpointsInDatabase( $language );
		$endpointTranslation           = $translatedEndpointsInDatabase[ $key ] ?? $endpoint;

		if ( ! empty( $endpointTranslation ) ) {
			return $encode
				? implode( '/', array_map( 'rawurlencode', explode( '/', $endpointTranslation ) ) )
				: $endpointTranslation;
		} else {
			return $endpoint;
		}
	}

	private function getTranslatedEndpointsInDatabase( $language, $refreshCache = false ) {
		if ( ! $refreshCache && array_key_exists( $language, $this->translatedEndpointsInDatabase ) ) {
			return $this->translatedEndpointsInDatabase[ $language ];
		}

		$translatedEndpointsInDatabase = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"
				SELECT s.name as name, st.value as value
				FROM {$this->wpdb->prefix}icl_strings s
				JOIN {$this->wpdb->prefix}icl_string_translations st
				WHERE s.context = %s
				AND s.id = st.string_id
				AND st.language = %s
				",
				self::STRING_CONTEXT,
				$language
			)
		);

		$this->translatedEndpointsInDatabase[ $language ] = wp_list_pluck( $translatedEndpointsInDatabase, 'value', 'name' );

		return $this->translatedEndpointsInDatabase[ $language ];
	}

	public function reserved_requests( $requests ) {
		$cache_key = 'reserved_requests';

		$found             = null;
		$reserved_requests = wp_cache_get( $cache_key, self::CACHE_GROUP_RESERVED_REQUESTS, false, $found );

		if ( ! $found || ! $reserved_requests ) {
			$reserved_requests = $this->build_reserved_requests();

			wp_cache_set( $cache_key, $reserved_requests, self::CACHE_GROUP_RESERVED_REQUESTS );
		}

		if ( $reserved_requests ) {
			$requests = array_unique( array_merge( $requests, $reserved_requests ) );
		}

		return $requests;
	}

	private function build_reserved_requests() {
		$reserved_requests = [];

		$languages_codes               = array_keys( $this->sitepress->get_active_languages() );
		$my_account_page_id            = (int) wc_get_page_id( 'myaccount' );
		$is_page_display_as_translated = $this->sitepress->is_display_as_translated_post_type( 'page' );

		if ( $my_account_page_id > 0 ) {
			$query_vars = $is_page_display_as_translated ? [] : $this->get_untranslated_query_vars();

			foreach ( $languages_codes as $language_code ) {
				$page_id      = (int) apply_filters( 'wpml_object_id', $my_account_page_id, 'page', true, $language_code );
				$account_base = $page_id > 0 ? get_page_uri( $page_id ) : '';

				if ( $account_base ) {
					$reserved_requests[] = $account_base;
					$reserved_requests[] = '/^' . str_replace( '/', '\/', $account_base ) . '/';

					foreach ( $query_vars as $key => $endpoint ) {
						$reserved_requests[] = $account_base . '/' . $this->translateEndpoint( $key, $endpoint, $language_code );
					}
				}
			}
		}

		$pay_endpoint      = $this->originalEndpoints['order-pay'] ?? get_option( 'woocommerce_checkout_pay_endpoint', 'order-pay' );
		$pay_endpoint_regs = [ '/' . $pay_endpoint . '/' ];
		foreach ( $languages_codes as $language_code ) {
			$pay_endpoint_regs[] = '/' . $this->translateEndpoint( 'order-pay', $pay_endpoint, $language_code ) . '/';
		}

		return array_merge( $reserved_requests, array_values( array_unique( $pay_endpoint_regs ) ) );
	}

	private function get_untranslated_query_vars() {
		if ( $this->originalEndpoints ) {
			return $this->originalEndpoints;
		}

		$query_vars = WC()->query->get_query_vars();

		return $this->originalEndpoints ?: $query_vars;
	}

	private function get_translated_edit_address_slug( $slug, $language = false ) {
		if ( $language && isset( $this->editAddressSlugs[ $language ][ $slug ] ) ) {
			return $this->editAddressSlugs[ $language ][ $slug ];
		}

		$strings          = $this->woocommerce_wpml->strings;
		$strings_language = $strings->get_string_language( $slug, 'woocommerce', 'edit-address-slug: ' . $slug );
		if ( $strings_language === $language ) {
			return $slug;
		}

		$translated_slug = apply_filters( 'wpml_translate_single_string', $slug, 'woocommerce', 'edit-address-slug: ' . $slug, $language );
		if ( $translated_slug === $slug ) {
			if ( $language ) {
				$translated_slug = $strings->get_translation_from_woocommerce_mo_file( $strings->get_msgid_for_mo( $slug, 'edit-address-slug' ), $language );
			} else {
				$translated_slug = _x( $slug, 'edit-address-slug', 'woocommerce' );
			}
		}

		if ( $language ) {
			$this->editAddressSlugs[ $language ][ $slug ] = $translated_slug;
		}

		return $translated_slug;
	}

	public function filter_get_endpoint_url( $url, $endpoint, $value, $permalink ) {
		remove_filter( 'woocommerce_get_endpoint_url', [ $this, 'filter_get_endpoint_url' ], 10 );

		$key = array_search( $endpoint, $this->getTranslatedEndpoints(), true );
		if ( false === $key ) {
			$key = array_search( $endpoint, $this->get_untranslated_query_vars(), true );
		}

		if ( false !== $key ) {
			$currentLanguage     = $this->sitepress->get_current_language();
			$translated_endpoint = $this->translateEndpoint( $key, $endpoint, $currentLanguage );
			$url                 = wc_get_endpoint_url( $translated_endpoint, $value, $this->sitepress->convert_url( $permalink ) );
		}

		add_filter( 'woocommerce_get_endpoint_url', [ $this, 'filter_get_endpoint_url' ], 10, 4 );
		return $url;
	}

	public function filter_endpoint_url_value( $value, $page_lang ) {
		if ( $page_lang ) {
			$edit_address_shipping = $this->get_translated_edit_address_slug( 'shipping', $page_lang );
			$edit_address_billing  = $this->get_translated_edit_address_slug( 'billing', $page_lang );

			if ( $edit_address_shipping == urldecode( $value ) ) {
				$value = $this->get_translated_edit_address_slug( 'shipping', $this->sitepress->get_current_language() );
			} elseif ( $edit_address_billing == urldecode( $value ) ) {
				$value = $this->get_translated_edit_address_slug( 'billing', $this->sitepress->get_current_language() );
			}
		}

		return $value;
	}

	private function adjustCurrentLsEndpointValue( $value, $switcherLanguage, $postLanguage ) {
		if ( $postLanguage ) {
			$edit_address_shipping = sanitize_title( $this->get_translated_edit_address_slug( 'shipping', $postLanguage ) );
			$edit_address_billing  = sanitize_title( $this->get_translated_edit_address_slug( 'billing', $postLanguage ) );

			if ( urldecode( $value ) === $edit_address_shipping ) {
				$value = sanitize_title( $this->get_translated_edit_address_slug( 'shipping', $switcherLanguage ) );
			} elseif ( urldecode( $value ) === $edit_address_billing ) {
				$value = sanitize_title( $this->get_translated_edit_address_slug( 'billing', $switcherLanguage ) );
			}
		}

		return $value;
	}

	public function add_endpoint_to_current_ls_language_url( $url, $postLanguage, $data, $current_endpoint ) {
		$current_endpoint = $this->getCurrentLsEndpoint( $data['code'], $postLanguage );

		if ( $current_endpoint ) {
			$url = apply_filters( 'wpml_get_endpoint_url', $current_endpoint['endpoint'], $current_endpoint['value'], $url );
		}

		return esc_url_raw( $url );
	}

	private function getCurrentLsEndpoint( $switcherLanguage, $postLanguage ) {
		global $wp;

		$current_endpoint = [];

		foreach ( $this->getTranslatedEndpoints() as $key => $endpointTranslation ) {
			if (
				isset( $wp->query_vars[ $endpointTranslation ] )
				&& array_key_exists( $key, $this->originalEndpoints )
			) {
				$current_endpoint['key']      = $key;
				$current_endpoint['endpoint'] = $this->translateEndpoint( $key, $this->originalEndpoints[ $key ], $switcherLanguage, false );
				$current_endpoint['value']    = $this->adjustCurrentLsEndpointValue( $wp->query_vars[ $endpointTranslation ], $switcherLanguage, $postLanguage );
				break;
			}
		}

		if ( $current_endpoint ) {
			return $current_endpoint;
		}

		foreach ( $this->originalEndpoints as $key => $endpoint ) {
			if ( isset( $wp->query_vars[ $endpoint ] ) ) {
				$current_endpoint['key']      = $key;
				$current_endpoint['endpoint'] = $this->translateEndpoint( $key, $endpoint, $switcherLanguage, false );
				$current_endpoint['value']    = $this->adjustCurrentLsEndpointValue( $wp->query_vars[ $endpoint ], $switcherLanguage, $postLanguage );
				break;
			}
		}

		return $current_endpoint;
	}

}
