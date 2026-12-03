<?php

namespace WCML\MultiCurrency;

use WC_Session_Handler;
use WCML\Request\MainQuery;
use WCML\User\Store\Store;
use WCML_Multi_Currency;

class SessionChoiceGuard {

	const CHANGED_AT_KEY = 'client_currency_changed_at';

	const PRIORITY_WC_SAVES_SESSION = 20;

	const PRIORITY_BEFORE_WC_SAVES_SESSION = self::PRIORITY_WC_SAVES_SESSION - 1;

	const WC_SESSION_CACHE_GROUP = 'wc_session_id';

	const CHOICE_KEYS = [
		WCML_Multi_Currency::CURRENCY_STORAGE_KEY,
		WCML_Multi_Currency::CURRENCY_LANGUAGE_STORAGE_KEY,
		WCML_Multi_Currency::CURRENCY_SWITCHED_STORAGE_KEY,
		self::CHANGED_AT_KEY,
	];

	public function add_hooks(): void {
		add_action( 'shutdown', [ $this, 'keepNewerChoice' ], self::PRIORITY_BEFORE_WC_SAVES_SESSION );
	}

	public static function markChanged( ?float $at = null ): void {
		wcml_user_store_set( self::CHANGED_AT_KEY, sprintf( '%.6F', $at ?? microtime( true ) ) );
	}

	public function keepNewerChoice(): void {
		if ( MainQuery::isActionSchedulerRunner() ) {
			return;
		}

		$session = WC()->session;

		if ( ! $session instanceof WC_Session_Handler || ! self::willSave( $session ) ) {
			return;
		}

		$stored   = self::readStored( $session );
		$storedAt = (float) maybe_unserialize( $stored[ self::sessionKey( self::CHANGED_AT_KEY ) ] ?? 0 );
		$ownAt    = (float) $session->get( self::sessionKey( self::CHANGED_AT_KEY ), 0 );

		if ( $storedAt <= $ownAt ) {
			return;
		}

		foreach ( self::CHOICE_KEYS as $key ) {
			$key = self::sessionKey( $key );
			$session->set( $key, isset( $stored[ $key ] ) ? maybe_unserialize( $stored[ $key ] ) : null );
		}
	}

	private static function willSave( WC_Session_Handler $session ): bool {
		if ( ! $session->has_session() ) {
			return false;
		}

		return (bool) ( function () {
			return property_exists( $this, '_dirty' ) && $this->_dirty;
		} )->call( $session );
	}

	private static function readStored( WC_Session_Handler $session ): array {
		$customerId = (string) $session->get_customer_id();

		if ( ! $customerId ) {
			return [];
		}

		wp_cache_delete( \WC_Cache_Helper::get_cache_prefix( self::WC_SESSION_CACHE_GROUP ) . $customerId, self::WC_SESSION_CACHE_GROUP );

		$stored = $session->get_session( $customerId, [] );

		return is_array( $stored ) ? $stored : [];
	}

	private static function sessionKey( string $key ): string {
		return Store::KEY_PREFIX . $key;
	}
}
