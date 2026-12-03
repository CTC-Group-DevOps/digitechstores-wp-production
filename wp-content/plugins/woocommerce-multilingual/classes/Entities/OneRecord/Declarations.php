<?php

namespace WCML\Entities\OneRecord;

class Declarations {

	const MEMBERSHIP_PLAN     = 'wc-membership-plan';
	const MEMBERSHIP_MESSAGES = 'wc-memberships-messages';

	const STORAGE_POST_TYPE = 'post_type';
	const STORAGE_OPTION    = 'option';

	const STORAGE_RESERVED = [ 'custom_table' ];

	const SOURCE_POST_FIELD = 'post_field';
	const SOURCE_META_MAP   = 'meta_map';
	const SOURCE_OPTION_MAP = 'option_map';

	const DISPLAY_OBJECT_FILTER = 'object_filter';
	const DISPLAY_META_MAP      = 'meta_map';
	const DISPLAY_TEXT_FILTER   = 'text_filter';

	const REQUIRED_KEYS = [ 'id', 'label', 'storage', 'active', 'texts', 'display' ];

	const OPTION_PACKAGE_KEYS = [ 'title', 'edit_link' ];

	const OPTIONAL_KEYS = [ 'plural' ];

	const DOCUMENTATION_KEYS = [ 'relationships', 'amounts' ];

	const KINDS_BY_STORAGE = [
		self::STORAGE_POST_TYPE => [
			'source'  => [ self::SOURCE_POST_FIELD, self::SOURCE_META_MAP ],
			'display' => [ self::DISPLAY_OBJECT_FILTER, self::DISPLAY_META_MAP ],
		],
		self::STORAGE_OPTION    => [
			'source'  => [ self::SOURCE_OPTION_MAP ],
			'display' => [ self::DISPLAY_TEXT_FILTER ],
		],
	];

	public static function all(): array {
		$rows = [
			self::membershipPlan(),
			self::membershipMessages(),
		];

		foreach ( $rows as $row ) {
			self::validate( $row );
		}

		return $rows;
	}

	public static function isActive( array $row ): bool {
		return array_key_exists( $row['storage']['kind'], self::KINDS_BY_STORAGE ) && (bool) call_user_func( $row['active'] );
	}

	public static function validate( array $row ) {
		$isOption = isset( $row['storage']['kind'] ) && self::STORAGE_OPTION === $row['storage']['kind'];
		$required = $isOption ? array_merge( self::REQUIRED_KEYS, self::OPTION_PACKAGE_KEYS ) : self::REQUIRED_KEYS;

		self::requireKeys( $row, $required, array_merge( $required, self::OPTIONAL_KEYS, self::DOCUMENTATION_KEYS ), 'row' );

		if ( ! is_string( $row['id'] ) || ! preg_match( '/^[a-z0-9-]+$/', $row['id'] ) ) {
			self::reject( 'The row id must match [a-z0-9-]+.' );
		}

		$where = 'row ' . $row['id'];

		if ( ! is_string( $row['label'] ) || '' === $row['label'] ) {
			self::reject( 'The label of ' . $where . ' must be a non-empty string.' );
		}

		if ( array_key_exists( 'plural', $row ) ) {
			self::requireString( $row['plural'], 'plural', $where );
		}

		if ( ! is_callable( $row['active'] ) ) {
			self::reject( 'The active entry of ' . $where . ' must be callable.' );
		}

		self::validateStorage( $row['storage'], $where );

		if ( $isOption ) {
			foreach ( self::OPTION_PACKAGE_KEYS as $key ) {
				self::requireString( $row[ $key ], $key, $where );
			}
		}

		$textNames = self::validateTexts( $row['texts'], $where );

		self::validateDisplay( $row['display'], $textNames, $where );

		self::validateKindsForStorage( $row, $where );
	}

	private static function validateKindsForStorage( array $row, $where ) {
		if ( ! array_key_exists( $row['storage']['kind'], self::KINDS_BY_STORAGE ) ) {
			return;
		}

		$kinds = self::KINDS_BY_STORAGE[ $row['storage']['kind'] ];

		foreach ( $row['texts'] as $text ) {
			if ( ! in_array( $text['source']['kind'], $kinds['source'], true ) ) {
				self::reject( 'The text source kind ' . $text['source']['kind'] . ' does not apply to the ' . $row['storage']['kind'] . ' storage of ' . $where . '.' );
			}
		}

		foreach ( $row['display'] as $seam ) {
			if ( ! in_array( $seam['kind'], $kinds['display'], true ) ) {
				self::reject( 'The display kind ' . $seam['kind'] . ' does not apply to the ' . $row['storage']['kind'] . ' storage of ' . $where . '.' );
			}
		}
	}

	private static function validateStorage( $storage, $where ) {
		self::requireKeys( $storage, [ 'kind' ], [ 'kind', 'name' ], $where . ' storage' );

		if ( in_array( $storage['kind'], self::STORAGE_RESERVED, true ) ) {
			self::requireKeys( $storage, [ 'kind' ], [ 'kind' ], $where . ' storage ' . $storage['kind'] );

			return;
		}

		if ( ! array_key_exists( $storage['kind'], self::KINDS_BY_STORAGE ) ) {
			self::reject( 'Unknown storage kind ' . self::name( $storage['kind'] ) . ' in ' . $where . '.' );
		}

		self::requireKeys( $storage, [ 'kind', 'name' ], [ 'kind', 'name' ], $where . ' storage' );
		self::requireString( $storage['name'], 'name', $where . ' storage' );
	}

	private static function validateTexts( $texts, $where ) {
		if ( ! is_array( $texts ) ) {
			self::reject( 'The texts of ' . $where . ' must be a list.' );
		}

		$names = [];
		foreach ( $texts as $text ) {
			$keys = [ 'name', 'source', 'title', 'type' ];
			self::requireKeys( $text, $keys, $keys, $where . ' text' );
			foreach ( [ 'name', 'title', 'type' ] as $key ) {
				self::requireString( $text[ $key ], $key, $where . ' text' );
			}

			$source = $text['source'];
			self::requireKeys( $source, [ 'kind' ], [ 'kind', 'field', 'key' ], $where . ' text ' . $text['name'] . ' source' );

			if ( self::SOURCE_POST_FIELD === $source['kind'] ) {
				self::requireKeys( $source, [ 'kind', 'field' ], [ 'kind', 'field' ], $where . ' text ' . $text['name'] . ' source' );
				self::requireString( $source['field'], 'field', $where . ' text ' . $text['name'] . ' source' );
			} elseif ( self::SOURCE_META_MAP === $source['kind'] ) {
				self::requireKeys( $source, [ 'kind', 'key' ], [ 'kind', 'key' ], $where . ' text ' . $text['name'] . ' source' );
				self::requireString( $source['key'], 'key', $where . ' text ' . $text['name'] . ' source' );
			} elseif ( self::SOURCE_OPTION_MAP === $source['kind'] ) {
				self::requireKeys( $source, [ 'kind' ], [ 'kind' ], $where . ' text ' . $text['name'] . ' source' );
			} else {
				self::reject( 'Unknown text source kind ' . self::name( $source['kind'] ) . ' in ' . $where . '.' );
			}

			$names[] = $text['name'];
		}

		return $names;
	}

	private static function validateDisplay( $display, array $textNames, $where ) {
		if ( ! is_array( $display ) ) {
			self::reject( 'The display of ' . $where . ' must be a list.' );
		}

		foreach ( $display as $seam ) {
			self::requireKeys( $seam, [ 'kind', 'text' ], [ 'kind', 'text', 'hook', 'property', 'args', 'key', 'key_arg' ], $where . ' display seam' );

			if ( self::DISPLAY_OBJECT_FILTER === $seam['kind'] ) {
				$keys = [ 'kind', 'hook', 'property', 'text' ];
				self::requireKeys( $seam, $keys, array_merge( $keys, [ 'args' ] ), $where . ' display seam' );
				self::requireString( $seam['hook'], 'hook', $where . ' display seam' );
				self::requireString( $seam['property'], 'property', $where . ' display seam' );
				if ( isset( $seam['args'] ) && ( ! is_int( $seam['args'] ) || $seam['args'] < 1 ) ) {
					self::reject( 'The args of a display seam in ' . $where . ' must be an integer of 1 or more.' );
				}
			} elseif ( self::DISPLAY_META_MAP === $seam['kind'] ) {
				$keys = [ 'kind', 'key', 'text' ];
				self::requireKeys( $seam, $keys, $keys, $where . ' display seam' );
				self::requireString( $seam['key'], 'key', $where . ' display seam' );
			} elseif ( self::DISPLAY_TEXT_FILTER === $seam['kind'] ) {
				$keys = [ 'kind', 'hook', 'key_arg', 'text' ];
				self::requireKeys( $seam, $keys, $keys, $where . ' display seam' );
				self::requireString( $seam['hook'], 'hook', $where . ' display seam' );
				if ( ! is_int( $seam['key_arg'] ) || $seam['key_arg'] < 1 ) {
					self::reject( 'The key_arg of a display seam in ' . $where . ' must be an integer of 1 or more.' );
				}
			} else {
				self::reject( 'Unknown display kind ' . self::name( $seam['kind'] ) . ' in ' . $where . '.' );
			}

			if ( ! in_array( $seam['text'], $textNames, true ) ) {
				self::reject( 'The display seam text ' . self::name( $seam['text'] ) . ' in ' . $where . ' is not a declared text.' );
			}
		}
	}

	private static function requireKeys( $entry, array $required, array $allowed, $where ) {
		if ( ! is_array( $entry ) ) {
			self::reject( 'The ' . $where . ' must be an array.' );
		}

		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $entry ) ) {
				self::reject( 'Missing key ' . $key . ' in ' . $where . '.' );
			}
		}

		foreach ( array_keys( $entry ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				self::reject( 'Unknown key ' . self::name( $key ) . ' in ' . $where . '.' );
			}
		}
	}

	private static function requireString( $value, $key, $where ) {
		if ( ! is_string( $value ) || '' === $value ) {
			self::reject( 'The ' . $key . ' of ' . $where . ' must be a non-empty string.' );
		}
	}

	private static function reject( $message ) {
		throw new \InvalidArgumentException( esc_html( $message ) );
	}

	private static function name( $value ) {
		return is_scalar( $value ) ? (string) $value : gettype( $value );
	}

	private static function membershipPlan() {
		return [
			'id'            => self::MEMBERSHIP_PLAN,
			'label'         => 'Membership Plan',
			'plural'        => 'Membership Plans',
			'storage'       => [
				'kind' => self::STORAGE_POST_TYPE,
				'name' => 'wc_membership_plan',
			],
			'active'        => function () {
				return class_exists( 'WC_Memberships' );
			},
			'texts'         => [
				[
					'name'   => 'post_title',
					'source' => [
						'kind'  => self::SOURCE_POST_FIELD,
						'field' => 'post_title',
					],
					'title'  => 'Plan name',
					'type'   => 'LINE',
				],
				[
					'name'   => 'email_content',
					'source' => [
						'kind' => self::SOURCE_META_MAP,
						'key'  => '_email_content',
					],
					'title'  => 'Email content: %s',
					'type'   => 'AREA',
				],
			],
			'display'       => [
				[
					'kind'     => self::DISPLAY_OBJECT_FILTER,
					'hook'     => 'wc_memberships_membership_plan',
					'property' => 'name',
					'text'     => 'post_title',
					'args'     => 3,
				],
				[
					'kind' => self::DISPLAY_META_MAP,
					'key'  => '_email_content',
					'text' => 'email_content',
				],
			],
			'relationships' => 'D-W11 seams in compatibility/WcMemberships (rule ids, _product_ids)',
			'amounts'       => 'D-W02 seam (member discount), not built yet',
		];
	}

	private static function membershipMessages() {
		return [
			'id'        => self::MEMBERSHIP_MESSAGES,
			'label'     => 'Membership Messages',
			'plural'    => 'Membership Messages',
			'storage'   => [
				'kind' => self::STORAGE_OPTION,
				'name' => 'wc_memberships_messages',
			],
			'active'    => static function () {
				return class_exists( 'WC_Memberships_User_Messages' );
			},
			'texts'     => [
				[
					'name'   => 'message',
					'source' => [ 'kind' => self::SOURCE_OPTION_MAP ],
					'title'  => 'Message: %s',
					'type'   => 'AREA',
				],
			],
			'display'   => [
				[
					'kind'    => self::DISPLAY_TEXT_FILTER,
					'hook'    => 'wc_memberships_restricted_message',
					'key_arg' => 2,
					'text'    => 'message',
				],
			],
			'title'     => 'Membership messages',
			'edit_link' => 'admin.php?page=wc-settings&tab=memberships&section=messages',
		];
	}
}
