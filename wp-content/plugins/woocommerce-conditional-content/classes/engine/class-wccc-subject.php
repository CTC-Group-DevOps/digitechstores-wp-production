<?php
/**
 * What a rule is being asked about: the product in play, and whatever the
 * triggering hook passed. This is the impure input to fact collection; it
 * never reaches decide().
 */
final class WCCC_Subject {

	/**
	 * @var WC_Product|null
	 */
	public $product;

	/**
	 * The hook arguments exactly as received - null, an array, or an object.
	 * Kept raw because the woocommerce_conditional_content_is_match filter
	 * and third-party is_match() implementations receive this value.
	 *
	 * @var mixed
	 */
	public $arguments;

	/**
	 * @param mixed $product   The product in play; anything that is not a
	 *                         WC_Product is stored as null.
	 * @param mixed $arguments Hook arguments, kept exactly as received.
	 */
	public function __construct( $product = null, $arguments = null ) {
		$this->product   = $product instanceof WC_Product ? $product : null;
		$this->arguments = $arguments;
	}

	/**
	 * Build a subject the way every product rule used to resolve one.
	 *
	 * @param mixed $arguments Hook arguments.
	 * @return WCCC_Subject
	 */
	public static function from_globals( $arguments = null ): WCCC_Subject {
		return new self( self::resolve_product( $arguments ), $arguments );
	}

	/**
	 * Resolve the current product from arguments, global context, or the loop ID.
	 *
	 * Moved verbatim from WC_Conditional_Content_Product_Rule_Helper so that
	 * Stock and Sales rules, which used to read wc_get_product( get_the_ID() )
	 * alone, resolve the same way as the other product rules.
	 *
	 * @param mixed $arguments Hook arguments.
	 * @return WC_Product|null
	 */
	public static function resolve_product( $arguments ): ?WC_Product {
		if ( $arguments instanceof WC_Product ) {
			return $arguments;
		}

		if ( is_array( $arguments ) ) {
			if ( isset( $arguments['product'] ) && $arguments['product'] instanceof WC_Product ) {
				return $arguments['product'];
			}

			if ( isset( $arguments['product_id'] ) ) {
				$product = wc_get_product( $arguments['product_id'] );
				if ( $product instanceof WC_Product ) {
					return $product;
				}
			}
		}

		if ( isset( $GLOBALS['product'] ) && $GLOBALS['product'] instanceof WC_Product ) {
			return $GLOBALS['product'];
		}

		$product_id = get_the_ID();
		if ( $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product instanceof WC_Product ) {
				return $product;
			}
		}

		return null;
	}
}
