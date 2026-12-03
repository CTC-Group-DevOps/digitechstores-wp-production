<?php
/**
 * Facts about the request itself: the site clock, locale, geolocation, and
 * which page or archive is being viewed. Product, customer and cart facts
 * live in their own files.
 */
add_action( 'wccc_register_facts', 'wccc_register_request_facts', 0 );

/**
 * Register the request-scoped collectors.
 *
 * Runs on wccc_register_facts, which WCCC_Facts fires once, lazily.
 */
function wccc_register_request_facts() {
	// current_time() rather than date(): the store's timezone, not the server's.
	WCCC_Facts::register( 'now.site_date', WCCC_Facts::PAGE, function () {
		return current_time( 'Y-m-d' );
	} );

	WCCC_Facts::register( 'now.site_day', WCCC_Facts::PAGE, function () {
		return (int) current_time( 'w' );
	} );

	WCCC_Facts::register( 'now.site_time', WCCC_Facts::PAGE, function () {
		return current_time( 'H:i:s' );
	} );

	WCCC_Facts::register( 'locale.language', WCCC_Facts::PAGE, function () {
		return defined( 'ICL_LANGUAGE_CODE' ) ? ICL_LANGUAGE_CODE : null;
	} );

	// IP geolocation with the store default as fallback - the request's
	// country, not the session address, which is why this is visitor-volatile
	// and not cart (spec §4.4). Changing the source is a product decision
	// deferred to Stage 5.
	WCCC_Facts::register( 'geo.country', WCCC_Facts::VISITOR, function () {
		$location = WC_Geolocation::geolocate_ip();

		if ( empty( $location['country'] ) ) {
			$location = wc_format_country_state_string( apply_filters( 'woocommerce_customer_default_location', get_option( 'woocommerce_default_country' ) ) );
		}

		return empty( $location['country'] ) ? null : $location['country'];
	} );

	// Which of the requested terms is the archive being rendered. In an AJAX
	// or REST request: none when wccc_owning_page() names a page, the terms
	// whose archive sent the request, and otherwise false, the unknown that
	// matches under no operator.
	WCCC_Facts::register( 'archive.product_category_ids', WCCC_Facts::PAGE, function ( WCCC_Subject $s, array $params ) {
		$owner = wccc_owning_page();
		if ( null !== $owner ) {
			if ( $owner ) {
				return array();
			}

			$out = wp_is_rest_endpoint() ? array() : wccc_referring_product_categories( (array) ( $params['term_ids'] ?? array() ) );

			return $out ? $out : false;
		}

		$out = array();
		foreach ( (array) ( $params['term_ids'] ?? array() ) as $term ) {
			if ( is_product_category( $term ) ) {
				$out[] = $term;
			}
		}

		return $out;
	} );

	// The three page facts describe the main queried object, never the post a
	// loop is on: a block in a product tile or a template part asks about the
	// page it is shown on. In an AJAX or REST request they describe the page
	// wccc_owning_page() names, and are false when it names none: a Page rule
	// then matches under no operator.

	// The page being viewed. is_page() is false on the shop archive and on the
	// blog index, so each answers with the page assigned to it.
	WCCC_Facts::register( 'page.id', WCCC_Facts::PAGE, function () {
		$owner = wccc_owning_page();
		if ( null !== $owner ) {
			return $owner ? $owner['id'] : false;
		}

		if ( is_page() ) {
			$id = (int) get_queried_object_id();
		} elseif ( is_home() ) {
			$id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
		} elseif ( is_shop() ) {
			$id = (int) wc_get_page_id( 'shop' );
		} else {
			$id = 0;
		}

		return $id > 0 ? $id : null;
	} );

	// The post type being viewed: a singular view's type, a post type
	// archive's type, and 'post' on the blog index. The archive's type is
	// read from the query: on the shop archive WooCommerce makes the Shop
	// page the queried object.
	WCCC_Facts::register( 'page.post_type', WCCC_Facts::PAGE, function () {
		$owner = wccc_owning_page();
		if ( null !== $owner ) {
			return $owner ? $owner['post_type'] : false;
		}

		if ( is_singular() ) {
			$type = get_post_type( get_queried_object_id() );

			return $type ? $type : null;
		}

		if ( is_post_type_archive() ) {
			$type = get_query_var( 'post_type' );
			$type = is_array( $type ) ? reset( $type ) : $type;

			return is_string( $type ) && post_type_exists( $type ) ? $type : null;
		}

		return is_home() ? 'post' : null;
	} );

	WCCC_Facts::register( 'page.view', WCCC_Facts::PAGE, function () {
		$owner = wccc_owning_page();
		if ( null !== $owner ) {
			return $owner ? $owner['view'] : false;
		}

		if ( is_singular() ) {
			return 'singular';
		}

		return is_archive() ? 'archive' : null;
	} );
}

/**
 * The page a request with no page of its own belongs to.
 *
 * The main query of an AJAX request is not the page the shopper is on: a
 * WooCommerce AJAX request is addressed to the home URL. The fragment it
 * renders belongs to the checkout page (WooCommerce defines
 * WOOCOMMERCE_CHECKOUT), the cart page (WOOCOMMERCE_CART), or the page that
 * sent the request (the mini cart). A REST request has no page.
 *
 * @return array|false|null Null on a page view: read the main query. An
 *                          array of id, post_type and view, valued as the
 *                          page facts are, for the owning page. False when
 *                          the page is unknown.
 */
function wccc_owning_page() {
	if ( wp_is_rest_endpoint() ) {
		return false;
	}

	if ( ! wp_doing_ajax() ) {
		return null;
	}

	foreach ( array( 'WOOCOMMERCE_CHECKOUT' => 'checkout', 'WOOCOMMERCE_CART' => 'cart' ) as $constant => $page ) {
		if ( Automattic\Jetpack\Constants::is_true( $constant ) ) {
			$owner = wccc_page_facts_for_post( (int) wc_get_page_id( $page ) );

			if ( $owner ) {
				return $owner;
			}
		}
	}

	$referer = wp_get_referer();

	return $referer ? wccc_page_facts_for_url( $referer ) : false;
}

/**
 * The page facts of a published post's own address.
 *
 * @param int $post_id Post ID.
 * @return array|false id, post_type and view; false when the post cannot be viewed.
 */
function wccc_page_facts_for_post( int $post_id ) {
	$post = $post_id > 0 ? get_post( $post_id ) : null;

	if ( ! $post || ! is_post_publicly_viewable( $post ) ) {
		return false;
	}

	// The posts page shows the blog index.
	if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === $post->ID ) {
		return array(
			'id'        => $post->ID,
			'post_type' => 'post',
			'view'      => null,
		);
	}

	// The Shop page shows the product archive.
	if ( (int) wc_get_page_id( 'shop' ) === $post->ID ) {
		return array(
			'id'        => $post->ID,
			'post_type' => 'product',
			'view'      => 'archive',
		);
	}

	return array(
		'id'        => 'page' === $post->post_type ? $post->ID : null,
		'post_type' => $post->post_type,
		'view'      => 'singular',
	);
}

/**
 * The page facts of a same-site address: the home page, a singular view,
 * the shop archive or the blog index. Every other address is unknown.
 *
 * @param string $url The address.
 * @return array|false id, post_type and view; false when unknown.
 */
function wccc_page_facts_for_url( string $url ) {
	$path = untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );

	wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	$query_vars = array_intersect( array_keys( $query ), $GLOBALS['wp']->public_query_vars );

	if ( untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) === $path ) {
		if ( ! $query_vars ) {
			if ( 'page' === get_option( 'show_on_front' ) ) {
				return wccc_page_facts_for_post( (int) get_option( 'page_on_front' ) );
			}

			return array(
				'id'        => null,
				'post_type' => 'post',
				'view'      => null,
			);
		}

		// A query on the home address is the view it asks for; only a post ID names a page.
		if ( array_diff( $query_vars, array( 'p', 'page_id' ) ) ) {
			return false;
		}
	}

	$post_id = url_to_postid( $url );

	if ( $post_id ) {
		return wccc_page_facts_for_post( $post_id );
	}

	// url_to_postid() resolves singular views only. The shop archive and the
	// blog index are at the address of the page assigned to them.
	$archive_pages = array( (int) wc_get_page_id( 'shop' ) );

	if ( 'page' === get_option( 'show_on_front' ) ) {
		$archive_pages[] = (int) get_option( 'page_for_posts' );
	}

	foreach ( $archive_pages as $page_id ) {
		$page_path = $page_id > 0 ? untrailingslashit( (string) wp_parse_url( (string) get_permalink( $page_id ), PHP_URL_PATH ) ) : '';

		if ( '' !== $page_path && 1 === preg_match( '#^' . preg_quote( $page_path, '#' ) . '(/page/\d+)?$#', $path ) ) {
			return wccc_page_facts_for_post( $page_id );
		}
	}

	return false;
}

/**
 * Which of these product categories has its archive at the referring
 * address. A category whose link is a query on the home address has no
 * address to compare.
 *
 * @param array $term_ids Term IDs.
 * @return array The matching term IDs, as given.
 */
function wccc_referring_product_categories( array $term_ids ): array {
	$referer = wp_get_referer();

	if ( ! $referer ) {
		return array();
	}

	$path = untrailingslashit( (string) wp_parse_url( $referer, PHP_URL_PATH ) );
	$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	$out  = array();

	foreach ( $term_ids as $term ) {
		$link = is_numeric( $term ) ? get_term_link( (int) $term, 'product_cat' ) : null;
		$link = is_string( $link ) ? untrailingslashit( (string) wp_parse_url( $link, PHP_URL_PATH ) ) : $home;

		if ( $link !== $home && 1 === preg_match( '#^' . preg_quote( $link, '#' ) . '(/page/\d+)?$#', $path ) ) {
			$out[] = $term;
		}
	}

	return $out;
}
