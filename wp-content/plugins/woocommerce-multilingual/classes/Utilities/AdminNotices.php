<?php

namespace WCML\Utilities;

use WPML\Notices\NoticeStorePurge;
use WPML\WP\OptionManager;
use WPML_Notices;

class AdminNotices {

	const NOTICES_OPTION = WPML_Notices::NOTICES_OPTION_KEY;

	public static function get() {
		return function_exists( 'wcml_wpml_get_admin_notices' )
			? wcml_wpml_get_admin_notices()
			: wpml_get_admin_notices();
	}

	public static function removeStored( array $entries ) {
		global $wpdb;

		$notices = self::get();
		foreach ( $entries as list( $group, $id ) ) {
			$notices->remove_notice( $group, $id );
		}

		if ( class_exists( NoticeStorePurge::class ) ) {
			NoticeStorePurge::removeEntries( $wpdb, new OptionManager(), $entries );

			return;
		}

		$stored = get_option( self::NOTICES_OPTION );
		if ( ! is_array( $stored ) ) {
			return;
		}

		$changed = false;
		foreach ( $entries as list( $group, $id ) ) {
			if ( isset( $stored[ $group ] ) && is_array( $stored[ $group ] ) && array_key_exists( $id, $stored[ $group ] ) ) {
				unset( $stored[ $group ][ $id ] );
				if ( ! $stored[ $group ] ) {
					unset( $stored[ $group ] );
				}
				$changed = true;
			}
		}

		if ( $changed ) {
			update_option( self::NOTICES_OPTION, $stored, false );
		}
	}
}
