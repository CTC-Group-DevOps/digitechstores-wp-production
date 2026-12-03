<?php
/**
 * Fact collection - the impure half of rule evaluation, in one place.
 *
 * Every read of WordPress or WooCommerce that a rule needs is a registered
 * collector here, keyed by a dotted fact name and tagged with how volatile
 * the value is. Rules declare the names they need; collect() runs exactly
 * those collectors and hands back plain data. A rule's volatility is derived
 * from the facts it declares (spec §4.4), never declared separately.
 */
final class WCCC_Facts {

	const PAGE    = 'page';
	const VISITOR = 'visitor';
	const CART    = 'cart';

	/**
	 * @var array<string, array{volatility: string, collector: callable}>
	 */
	private static $collectors = array();

	/**
	 * @var bool Whether the plugin's own collectors have been registered.
	 */
	private static $booted = false;

	/**
	 * @var array<string, mixed> Values collectors keep for the rest of the request.
	 */
	private static $remembered = array();

	/**
	 * @param string   $name       Dotted fact name, e.g. 'product.category_ids'.
	 * @param string   $volatility One of PAGE, VISITOR, CART.
	 * @param callable $collector  function ( WCCC_Subject $subject, array $params ): mixed
	 */
	public static function register( string $name, string $volatility, callable $collector ): void {
		if ( ! in_array( $volatility, array( self::PAGE, self::VISITOR, self::CART ), true ) ) {
			throw new InvalidArgumentException( sprintf( 'Unknown fact volatility "%s" for %s.', esc_html( $volatility ), esc_html( $name ) ) );
		}

		self::$collectors[ $name ] = array(
			'volatility' => $volatility,
			'collector'  => $collector,
		);
	}

	/**
	 * Whether a collector has been registered under this fact name.
	 *
	 * @param string $name Dotted fact name.
	 * @return bool
	 */
	public static function is_registered( string $name ): bool {
		self::boot();

		return isset( self::$collectors[ $name ] );
	}

	/**
	 * Unknown names are treated as cart-volatile: a wrong "page" renders a
	 * stale verdict, a wrong "cart" only costs a round trip.
	 */
	public static function volatility_of( string $name ): string {
		self::boot();

		return self::$collectors[ $name ]['volatility'] ?? self::CART;
	}

	/**
	 * The most volatile of a list. Empty list is page-static.
	 *
	 * @param string[] $volatilities
	 */
	public static function highest( array $volatilities ): string {
		$rank    = array( self::PAGE => 0, self::VISITOR => 1, self::CART => 2 );
		$highest = self::PAGE;

		foreach ( $volatilities as $v ) {
			if ( ( $rank[ $v ] ?? 2 ) > $rank[ $highest ] ) {
				$highest = $v;
			}
		}

		return $highest;
	}

	/**
	 * Run the collectors for exactly the facts asked for.
	 *
	 * @param array<string, array> $required Fact name => params.
	 * @param WCCC_Subject         $subject
	 * @return array<string, mixed> Keyed by fact name; unregistered names are absent.
	 */
	public static function collect( array $required, WCCC_Subject $subject ): array {
		self::boot();

		$facts = array();

		foreach ( $required as $name => $params ) {
			if ( ! isset( self::$collectors[ $name ] ) ) {
				continue;
			}

			$facts[ $name ] = call_user_func( self::$collectors[ $name ]['collector'], $subject, is_array( $params ) ? $params : array() );
		}

		return $facts;
	}

	/**
	 * A value a collector computes once a request: the stored value for the
	 * key, computed and kept on first use. A null result is kept too.
	 *
	 * @param string   $key     What the value is, with everything it varies by.
	 * @param callable $compute function (): mixed
	 * @return mixed
	 */
	public static function remember( string $key, callable $compute ) {
		if ( ! array_key_exists( $key, self::$remembered ) ) {
			self::$remembered[ $key ] = $compute();
		}

		return self::$remembered[ $key ];
	}

	/**
	 * Forget every remembered value.
	 */
	public static function forget(): void {
		self::$remembered = array();
	}

	/**
	 * Forget every registration and remembered value, and re-run the
	 * plugin's own registrations. Tests only.
	 */
	public static function reset(): void {
		self::$collectors = array();
		self::$booted     = false;
		self::$remembered = array();
	}

	/**
	 * Register the plugin's collectors once, then let extensions add theirs.
	 */
	private static function boot(): void {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		/**
		 * Register fact collectors with WCCC_Facts::register().
		 *
		 * The plugin's own collectors hook this at priority 0 (see
		 * classes/engine/facts/). Add yours at any later priority.
		 *
		 * Collectors must be registered before the first evaluation: hook
		 * this at plugin load or on init. This action fires once, lazily, on
		 * the first collect() / volatility_of() / is_registered() call, so a
		 * listener added after that call is never invoked and its facts
		 * simply never collect.
		 */
		do_action( 'wccc_register_facts' );
	}
}
