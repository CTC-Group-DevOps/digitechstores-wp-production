<?php

use PHPUnit\Framework\ExpectationFailedException;
use WCML\Email\LanguageResolver;
use WCML\TranslationGroup\Equivalence;
use WCML\TranslationGroup\MetaRead;
use WCML\TranslationGroup\ReadContext;
use WCML\User\Language;

class WCML_WC_Memberships implements \IWPML_Action {

	const SAVED_POST_PARENT = 'wcml_memberships_post_parent';
	const PLAN_POST_TYPE    = 'wc_membership_plan';
	const PLAN_PRODUCT_IDS  = '_product_ids';

	const USER_MEMBERSHIP_POST_TYPE = 'wc_user_membership';

	public function add_hooks() {
		add_filter( 'wcml_endpoint_keys_to_options', [ $this, 'endpoint_keys_to_options' ] );
		add_filter( 'wcml_register_endpoints_store_urls', [ $this, 'register_endpoints_store_urls' ] );
		add_filter( 'wcml_endpoints_translation_controls', [ $this, 'register_translation_controls' ] );
		add_filter( 'wpml_pre_parse_query', [ $this, 'save_post_parent' ] );
		add_filter( 'wpml_post_parse_query', [ $this, 'restore_post_parent' ] );
		add_filter( 'wc_memberships_rule_object_ids', [ $this, 'add_translated_object_ids' ], 10, 2 );
		add_filter( 'get_post_metadata', [ $this, 'expand_plan_product_ids' ], 10, 3 );
		add_filter( 'wc_memberships_products_that_grant_access', [ $this, 'products_in_current_language' ] );
		add_filter( LanguageResolver::FILTER_OBJECT_LANGUAGE, [ $this, 'user_membership_email_language' ], 10, 2 );
		add_filter( \WCML_Emails::FILTER_ACTION_LANGUAGES, [ $this, 'email_action_languages' ] );
		add_filter( 'wcml_email_text_domain', [ $this, 'email_text_domain' ], 10, 2 );
	}

	private function email_classes() {
		return [
			'WC_Memberships_User_Membership_Activated_Email',
			'WC_Memberships_User_Membership_Ending_Soon_Email',
			'WC_Memberships_User_Membership_Ended_Email',
			'WC_Memberships_User_Membership_Renewal_Reminder_Email',
			'WC_Memberships_User_Membership_Note_Email',
		];
	}

	public function email_action_languages( $actions ) {
		if ( ! is_array( $actions ) ) {
			return $actions;
		}

		$declarations = [
			'transition_post_status'                          => [ $this, 'activated_member_language' ],
			'wc_memberships_user_membership_expiry'           => [ $this, 'member_language' ],
			'wc_memberships_user_membership_expiring_soon'    => [ $this, 'member_language' ],
			'wc_memberships_user_membership_renewal_reminder' => [ $this, 'member_language' ],
			'wc_memberships_new_user_membership_note'         => [ $this, 'note_member_language' ],
		];

		foreach ( $declarations as $action => $resolve ) {
			$actions = \WCML_Emails::addActionLanguage( $actions, $action, $resolve );
		}

		return $actions;
	}

	public function activated_member_language( $newStatus, $oldStatus, $post ) {
		if ( ! is_object( $post ) || self::USER_MEMBERSHIP_POST_TYPE !== ( $post->post_type ?? null ) ) {
			return null;
		}

		$prefixed = (array) wc_memberships_get_user_membership_statuses( false, true );
		$short    = (array) wc_memberships_get_user_membership_statuses( false, false );
		if ( count( $prefixed ) !== count( $short ) ) {
			return null;
		}
		$shortStatuses = array_combine( $prefixed, $short );

		if ( 'active' !== ( $shortStatuses[ $newStatus ] ?? null ) || 'delayed' !== ( $shortStatuses[ $oldStatus ] ?? null ) ) {
			return null;
		}

		return Language::of( (int) $post->post_author );
	}

	public function note_member_language( $args ) {
		if ( ! is_array( $args ) || true !== ( $args['notify'] ?? false ) ) {
			return null;
		}

		return $this->member_language( $args );
	}

	public function member_language( $args ) {
		$userMembershipId = is_array( $args ) ? (int) ( $args['user_membership_id'] ?? 0 ) : (int) $args;
		$membership       = $userMembershipId ? wc_memberships_get_user_membership( $userMembershipId ) : null;

		return $membership ? Language::of( (int) $membership->get_user_id() ) : null;
	}

	public function email_text_domain( $domain, $email ) {
		return in_array( $email->id, $this->email_classes(), true ) ? 'woocommerce-memberships' : $domain;
	}

	public function user_membership_email_language( $language, $emailObject ) {
		return $emailObject instanceof \WC_Memberships_User_Membership ? Language::of( (int) $emailObject->get_user_id() ) : $language;
	}

	public function products_in_current_language( $products ) {
		if ( ! is_array( $products ) ) {
			return $products;
		}

		$language = (string) apply_filters( 'wpml_current_language', null );
		if ( '' === $language ) {
			return $products;
		}

		$inLanguage = [];
		foreach ( $products as $productId ) {
			$inLanguage[] = Equivalence::postInLanguage( (int) $productId, $language );
		}

		return array_values( array_unique( $inLanguage ) );
	}

	public function save_post_parent( $q ) {
		if ( isset( $q->query_vars['post_type'] )
			&& in_array( 'wc_user_membership', (array) $q->query_vars['post_type'], true )
			&& ! empty( $q->query_vars['post_parent'] ) ) {
			$q->query_vars[ self::SAVED_POST_PARENT ] = $q->query_vars['post_parent'];
		}

		return $q;
	}

	public function restore_post_parent( $q ) {
		if ( isset( $q->query_vars[ self::SAVED_POST_PARENT ] ) ) {
			$q->query_vars['post_parent'] = $q->query_vars[ self::SAVED_POST_PARENT ];
			unset( $q->query_vars[ self::SAVED_POST_PARENT ] );
		}

		return $q;
	}

	public function add_translated_object_ids( $object_ids, $rule = null ) {
		if (
			! is_array( $object_ids )
			|| ! is_object( $rule )
			|| ! method_exists( $rule, 'get_content_type' )
			|| ! method_exists( $rule, 'get_content_type_name' )
			|| ReadContext::isEditingScreenFor( self::PLAN_POST_TYPE )
		) {
			return $object_ids;
		}

		$contentType     = $rule->get_content_type();
		$contentTypeName = (string) $rule->get_content_type_name();

		if ( 'post_type' === $contentType ) {
			return Equivalence::expandPosts( $object_ids );
		}

		if ( 'taxonomy' === $contentType && '' !== $contentTypeName ) {
			return Equivalence::expandTerms( $object_ids, $contentTypeName );
		}

		return $object_ids;
	}

	public function expand_plan_product_ids( $check, $objectId, $metaKey ) {
		if ( self::PLAN_PRODUCT_IDS !== $metaKey ) {
			return $check;
		}

		return MetaRead::expand(
			$check,
			(int) $objectId,
			$metaKey,
			self::PLAN_POST_TYPE,
			[ Equivalence::class, 'expandPosts' ]
		);
	}

	public function endpoint_keys_to_options( $endpoint_keys_to_options ) {
		$endpoint_keys_to_options['members_area']        = 'woocommerce_myaccount_members_area_endpoint';
		$endpoint_keys_to_options['profile_fields_area'] = 'woocommerce_myaccount_profile_fields_area_endpoint';
		return $endpoint_keys_to_options;
	}

	public function register_endpoints_store_urls( $store_urls ) {
		$store_urls['members_area']        = get_option( 'woocommerce_myaccount_members_area_endpoint', 'members-area' );
		$store_urls['profile_fields_area'] = get_option( 'woocommerce_myaccount_profile_fields_area_endpoint', 'my-profile' );
		return $store_urls;
	}

	public function register_translation_controls( $translation_controls ) {
		$translation_controls['members_area']        = 'woocommerce_myaccount_members_area_endpoint';
		$translation_controls['profile_fields_area'] = 'woocommerce_myaccount_profile_fields_area_endpoint';
		return $translation_controls;
	}

}
