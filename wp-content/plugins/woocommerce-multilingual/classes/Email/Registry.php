<?php

namespace WCML\Email;

use WC_Email;

class Registry {

	public const TEXT_DOMAIN = 'woocommerce';

	private const CORE_EMAILS = [
		\WC_Email_New_Order::class,
		\WC_Email_Cancelled_Order::class,
		\WC_Email_Failed_Order::class,
		\WC_Email_Customer_Failed_Order::class,
		\WC_Email_Customer_On_Hold_Order::class,
		\WC_Email_Customer_Processing_Order::class,
		\WC_Email_Customer_Completed_Order::class,
		\WC_Email_Customer_Refunded_Order::class,
		\WC_Email_Customer_Invoice::class,
		\WC_Email_Customer_Note::class,
		\WC_Email_Customer_Reset_Password::class,
		\WC_Email_Customer_New_Account::class,
	];

	private $isWooCommerceEmail = [];

	public static function add( array $emails, array $classes, string $textDomain ): array {
		return array_merge( $emails, array_fill_keys( $classes, $textDomain ) );
	}

	public function getTextDomains(): array {
		return (array) apply_filters( 'wcml_emails_to_translate', array_fill_keys( self::CORE_EMAILS, self::TEXT_DOMAIN ) );
	}

	public function has( WC_Email $email ): bool {
		return null !== $this->getRegisteredClass( $email ) || $this->isWooCommerceEmail( $email );
	}

	public function getTextDomain( WC_Email $email ): ?string {
		$class = $this->getRegisteredClass( $email );
		if ( $class ) {
			return $this->getTextDomains()[ $class ];
		}

		return $this->isWooCommerceEmail( $email ) ? self::TEXT_DOMAIN : null;
	}

	private function isWooCommerceEmail( WC_Email $email ): bool {
		$class = get_class( $email );
		if ( ! isset( $this->isWooCommerceEmail[ $class ] ) ) {
			$file   = ( new \ReflectionClass( $email ) )->getFileName();
			$wcPath = rtrim( self::normalizePath( WC()->plugin_path() ), '/' ) . '/';

			$this->isWooCommerceEmail[ $class ] = $file && 0 === strpos( self::normalizePath( $file ), $wcPath );
		}

		return $this->isWooCommerceEmail[ $class ];
	}

	private function getRegisteredClass( WC_Email $email ): ?string {
		$textDomains = $this->getTextDomains();
		$class       = get_class( $email );

		if ( array_key_exists( $class, $textDomains ) ) {
			return $class;
		}

		foreach ( array_keys( $textDomains ) as $registeredClass ) {
			if ( $email instanceof $registeredClass ) {
				return $registeredClass;
			}
		}

		return null;
	}

	private static function normalizePath( string $path ): string {
		return str_replace( '\\', '/', realpath( $path ) ?: $path );
	}

	public function getEmailBySettingsSection( string $section ): ?WC_Email {
		foreach ( WC()->mailer()->get_emails() as $key => $email ) {
			if ( strtolower( $key ) === $section ) {
				return $this->has( $email ) ? $email : null;
			}
		}

		return null;
	}

	public static function getTextKeys( WC_Email $email ): array {
		static $textKeys = [];

		$class = get_class( $email );
		if ( ! isset( $textKeys[ $class ] ) ) {
			$textKeys[ $class ] = array_values(
				array_filter(
					array_keys( $email->get_form_fields() ),
					fn( $key ) => 'additional_content' === $key || preg_match( '/^(subject|heading)(_|$)/', $key )
				)
			);
		}

		return $textKeys[ $class ];
	}
}
