<?php

namespace WCML\MultiCurrency;

use WCML\Request\MainQuery;

class ClientCurrencyStore {

	const PRIORITY_BEFORE_WC_SESSION_SAVE = SessionChoiceGuard::PRIORITY_BEFORE_WC_SAVES_SESSION - 1;

	private $pendingValues = [];

	private $resolvedAt = 0.0;

	public function store( array $values ): void {
		if ( MainQuery::isBackgroundRequest() ) {
			return;
		}

		if ( MainQuery::isPending() ) {
			if ( ! $this->pendingValues ) {
				$this->resolvedAt = microtime( true );
				add_action( 'wp', [ $this, 'flush' ], MainQuery::PRIORITY_AS_SOON_AS_404_IS_KNOWN );
				add_action( 'shutdown', [ $this, 'flush' ], self::PRIORITY_BEFORE_WC_SESSION_SAVE );
			}
			$this->pendingValues = array_merge( $this->pendingValues, $values );

			return;
		}

		$this->write( $values, microtime( true ) );
	}

	public function flush(): void {
		$values              = $this->pendingValues;
		$this->pendingValues = [];

		$this->write( $values, $this->resolvedAt );
	}

	public function discardPending(): void {
		$this->pendingValues = [];
	}

	private function write( array $values, float $resolvedAt ): void {
		if ( MainQuery::isNotFound() ) {
			return;
		}

		$hasChanged = false;
		foreach ( $values as $key => $value ) {
			$hasChanged = $hasChanged || wcml_user_store_get( $key ) !== $value;
			wcml_user_store_set( $key, $value );
		}

		if ( $hasChanged ) {
			SessionChoiceGuard::markChanged( $resolvedAt );
		}
	}
}
