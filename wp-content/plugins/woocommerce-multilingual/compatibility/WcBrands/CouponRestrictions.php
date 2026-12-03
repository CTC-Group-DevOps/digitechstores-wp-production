<?php

namespace WCML\Compatibility\WcBrands;

use WCML\TranslationGroup\Equivalence;
use WCML\TranslationGroup\MetaRead;

class CouponRestrictions implements \IWPML_Action {

	const META_KEYS = [ 'product_brands', 'exclude_product_brands' ];

	public function add_hooks() {
		add_filter( 'get_post_metadata', [ $this, 'expand_brand_ids' ], 10, 3 );
	}

	public function expand_brand_ids( $check, $objectId, $metaKey ) {
		if ( ! in_array( $metaKey, self::META_KEYS, true ) ) {
			return $check;
		}

		return MetaRead::expand(
			$check,
			(int) $objectId,
			$metaKey,
			'shop_coupon',
			function ( array $brandIds ) {
				return Equivalence::expandTerms( $brandIds, 'product_brand' );
			}
		);
	}
}
