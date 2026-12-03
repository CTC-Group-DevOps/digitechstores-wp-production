<?php

namespace WCML\Entities\OneRecord\Migration;

use WCML\Entities\OneRecord\Declarations;
use WCML\Entities\OneRecord\Display;
use WCML\Entities\OneRecord\Registrar;
use WCML\TranslationGroup\Equivalence;

class TranslatedPlans implements \IWPML_Action {

	const OPTION = 'wcml_entities_translated_plans_merged';

	const RULES_OPTION = 'wc_memberships_rules';

	const USER_MEMBERSHIP_POST_TYPE = 'wc_user_membership';

	const PRODUCT_IDS_META = '_product_ids';

	const NOTICE_ID    = 'translated-plans-merged';
	const NOTICE_GROUP = 'wcml-entities';

	const STRING_TRANSLATION_COMPLETE = 10;

	private $row;

	private $registrar;

	private $wpdb;

	private $sitepress;

	private $notices;

	private $rulesStore;

	private $rulesWritten = [];

	public function __construct( array $rows, Registrar $registrar, $wpdb, $sitepress, $notices = null, $rulesStore = null ) {
		foreach ( $rows as $row ) {
			if ( Declarations::MEMBERSHIP_PLAN === $row['id'] ) {
				$this->row = $row;
			}
		}

		$this->registrar = $registrar;
		$this->wpdb      = $wpdb;
		$this->sitepress = $sitepress;
		$this->notices    = $notices;
		$this->rulesStore = $rulesStore;
	}

	public function add_hooks() {
		add_action( 'admin_init', [ $this, 'maybeRun' ], 20 );
	}

	public function maybeRun() {
		if ( wp_doing_ajax() || ! $this->row || ! Declarations::isActive( $this->row ) ) {
			return;
		}

		if ( false !== get_option( self::OPTION, false ) ) {
			return;
		}

		if ( ! add_option( self::OPTION, [], '', true ) ) {
			return;
		}

		$report = Display::suspend( [ $this, 'run' ] );

		update_option( self::OPTION, $report );

		if ( $report ) {
			$this->addNotice( $report );
		}
	}

	public function run() {
		$groups = $this->groups();
		if ( ! $groups ) {
			return [];
		}

		$rules              = get_option( self::RULES_OPTION, [] );
		$rules              = is_array( $rules ) ? $rules : [];
		$this->rulesWritten = $rules;
		$report             = [];

		foreach ( $groups as $trid => $members ) {
			$entry = $this->mergeGroup( (string) $trid, $members, $rules );
			if ( $entry ) {
				$report[] = $entry;
			}
		}

		if ( array_values( $rules ) !== array_values( $this->rulesWritten ) ) {
			update_option( self::RULES_OPTION, array_values( $rules ) );
		}

		return $report;
	}

	private function groups() {
		$wpdb        = $this->wpdb;
		$elementType = $this->elementType();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT trid, element_id, language_code, source_language_code
				FROM {$wpdb->prefix}icl_translations
				WHERE element_type = %s AND element_id IS NOT NULL
				ORDER BY trid, translation_id",
				$elementType
			)
		);

		$groups = [];
		foreach ( (array) $rows as $row ) {
			$groups[ (string) $row->trid ][] = $row;
		}

		return array_filter(
			$groups,
			function ( $members ) {
				return count( $members ) > 1;
			}
		);
	}

	private function mergeGroup( $trid, array $members, array &$rules ) {
		$original     = null;
		$translations = [];
		foreach ( $members as $member ) {
			if ( null === $original && empty( $member->source_language_code ) ) {
				$original = $member;
			} else {
				$translations[] = $member;
			}
		}

		if ( ! $original ) {
			return null;
		}

		$originalId   = (int) $original->element_id;
		$originalPost = get_post( $originalId );
		if ( ! $this->isPlan( $originalPost ) ) {
			return null;
		}

		$this->registrar->registerPostId( $originalId );
		$package          = Registrar::package( $originalPost, $this->row );
		$originalStrings  = Registrar::strings( $originalPost, $this->row );
		$originalTriggers = $this->triggerGroups( $originalId );

		$entry = [
			'original'     => [
				'id'    => $originalId,
				'title' => $originalPost->post_title,
			],
			'translations' => [],
		];

		foreach ( $translations as $member ) {
			$translationId   = (int) $member->element_id;
			$translationPost = get_post( $translationId );
			if ( ! $this->isPlan( $translationPost ) ) {
				continue;
			}

			$language = (string) $member->language_code;

			$this->setStringTranslations( $package, $originalStrings, Registrar::strings( $translationPost, $this->row ), $language );
			$offerDiffers                = $this->triggerGroups( $translationId ) !== $originalTriggers;
			$memberships                 = $this->moveMemberships( $translationId, $originalId );
			list( $repointed, $dropped ) = $this->moveRules( $rules, $translationId, $originalId );

			$this->writeRules( $rules, $repointed, $dropped );

			$this->sitepress->delete_element_translation( $trid, $this->elementType(), $language );
			wp_delete_post( $translationId, true );

			$entry['translations'][] = [
				'id'              => $translationId,
				'title'           => $translationPost->post_title,
				'language'        => $language,
				'memberships'     => $memberships,
				'rules_repointed' => count( $repointed ),
				'rules_dropped'   => count( $dropped ),
				'offer_differs'   => $offerDiffers,
			];
		}

		return $entry['translations'] ? $entry : null;
	}

	private function setStringTranslations( array $package, array $originalStrings, array $translationStrings, $language ) {
		foreach ( $translationStrings as $name => $string ) {
			if ( ! isset( $originalStrings[ $name ] ) ) {
				continue;
			}

			$stringId = (int) apply_filters( 'wpml_string_id_from_package', 0, $package, $name, $originalStrings[ $name ]['value'] );
			if ( $stringId < 1 ) {
				continue;
			}

			do_action( 'wpml_add_string_translation', $stringId, $language, $string['value'], self::STRING_TRANSLATION_COMPLETE );
		}
	}

	private function moveMemberships( $fromPlanId, $toPlanId ) {
		$wpdb     = $this->wpdb;
		$postType = self::USER_MEMBERSHIP_POST_TYPE;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d",
				$postType,
				$fromPlanId
			)
		);

		$ids = array_map( 'intval', (array) $ids );
		foreach ( $ids as $id ) {
			wp_update_post(
				[
					'ID'          => $id,
					'post_parent' => $toPlanId,
				]
			);
		}

		return count( $ids );
	}

	private function moveRules( array &$rules, $fromPlanId, $toPlanId ) {
		$originalRules = [];
		foreach ( $rules as $rule ) {
			if ( is_array( $rule ) && isset( $rule['membership_plan_id'] ) && (int) $rule['membership_plan_id'] === $toPlanId ) {
				$originalRules[] = self::ruleSignature( $rule );
			}
		}

		$repointed = [];
		$dropped   = [];
		foreach ( $rules as $index => $rule ) {
			if ( ! is_array( $rule ) || ! isset( $rule['membership_plan_id'] ) || (int) $rule['membership_plan_id'] !== $fromPlanId ) {
				continue;
			}

			$signature = self::ruleSignature( $rule );
			if ( in_array( $signature, $originalRules, true ) ) {
				unset( $rules[ $index ] );
				$dropped[] = $rule;
			} else {
				$rules[ $index ]['membership_plan_id'] = $toPlanId;
				$originalRules[]                       = $signature;
				$repointed[]                           = $rules[ $index ];
			}
		}

		return [ $repointed, $dropped ];
	}

	private function writeRules( array $rules, array $repointed, array $dropped ) {
		if ( ! $repointed && ! $dropped ) {
			return;
		}

		$rules = array_values( $rules );
		update_option( self::RULES_OPTION, $rules );
		$this->rulesWritten = $rules;

		$store = $this->rulesStore ? call_user_func( $this->rulesStore ) : null;
		if ( ! is_object( $store ) || ! method_exists( $store, 'update_rules' ) || ! method_exists( $store, 'delete_rules' ) ) {
			return;
		}

		if ( $repointed ) {
			$store->update_rules( $repointed );
		}

		$droppedIds = array_values( array_filter( array_column( $dropped, 'id' ) ) );
		if ( $droppedIds ) {
			$store->delete_rules( $droppedIds );
		}
	}

	private function triggerGroups( $planId ) {
		$ids = get_post_meta( $planId, self::PRODUCT_IDS_META, true );
		$ids = Equivalence::expandPosts( is_array( $ids ) ? $ids : [] );
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );

		return $ids;
	}

	private static function ruleSignature( array $rule ) {
		$objectIds = isset( $rule['object_ids'] ) ? array_map( 'intval', (array) $rule['object_ids'] ) : [];
		sort( $objectIds );

		return implode(
			'|',
			[
				isset( $rule['rule_type'] ) ? (string) $rule['rule_type'] : '',
				isset( $rule['content_type'] ) ? (string) $rule['content_type'] : '',
				isset( $rule['content_type_name'] ) ? (string) $rule['content_type_name'] : '',
				implode( ',', $objectIds ),
			]
		);
	}

	private function addNotice( array $report ) {
		if ( ! $this->notices ) {
			return;
		}

		$count = 0;
		$items = '';
		foreach ( $report as $entry ) {
			foreach ( $entry['translations'] as $translation ) {
				++$count;
				$items .= '<li>' . $this->describe( $entry['original'], $translation ) . '</li>';
			}
		}

		$summary = sprintf(
			/* translators: %d is the number of membership plan translations that were merged. */
			_n(
				'WPML merged %d translated membership plan into its original; the translation is now a String Package translation.',
				'WPML merged %d translated membership plans into their originals; the translations are now String Package translations.',
				$count,
				'woocommerce-multilingual'
			),
			$count
		);

		$notice = $this->notices->get_new_notice( self::NOTICE_ID, esc_html( $summary ) . '<ul>' . $items . '</ul>', self::NOTICE_GROUP );
		$notice->set_css_class_types( 'info' );
		$notice->set_dismissible( true );
		$notice->set_collapsable( true );
		$notice->set_collapsed_text( esc_html( $summary ) );
		$notice->set_restrict_to_screen_ids( [ 'edit-wc_membership_plan', 'woocommerce_page_wpml-wcml' ] );
		$this->notices->add_notice( $notice, true );
	}

	private function describe( array $original, array $translation ) {
		$text = sprintf(
			/* translators: 1: translated plan name, 2: its language code, 3: its post id, 4: original plan name, 5: its post id, 6: number of memberships moved, 7: number of rules moved, 8: number of rules dropped. */
			__( '"%1$s" (%2$s, #%3$d) merged into "%4$s" (#%5$d): memberships moved: %6$d, rules moved: %7$d, rules dropped as duplicates: %8$d.', 'woocommerce-multilingual' ),
			$translation['title'],
			$translation['language'],
			$translation['id'],
			$original['title'],
			$original['id'],
			$translation['memberships'],
			$translation['rules_repointed'],
			$translation['rules_dropped']
		);

		if ( $translation['offer_differs'] ) {
			$text .= ' ' . __( "Its trigger products differ from the original's: check that it was the same offer.", 'woocommerce-multilingual' );
		}

		return esc_html( $text );
	}

	private function isPlan( $post ) {
		return is_object( $post ) && isset( $post->post_type ) && $this->row['storage']['name'] === $post->post_type;
	}

	private function elementType() {
		return 'post_' . $this->row['storage']['name'];
	}
}
