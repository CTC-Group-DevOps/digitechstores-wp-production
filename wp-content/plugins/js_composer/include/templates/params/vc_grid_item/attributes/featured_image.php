<?php
/**
 * Featured image shortcode grid builder template.
 *
 * @var string $data
 * @var WPBakeryShortCode_Vc_Gitem_Image $img_class
 * @var WP_Post $post
 * @var string $style
 * @var string $custom_border_color
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( '-1' );
}

VcShortcodeAutoloader::getInstance()->includeClass( 'WPBakeryShortCode_Vc_Gitem_Image' );

$atts = [];
parse_str( $data, $atts );
$el_class = $image = $img_size = $img_link = $img_link_target = $img_link_large = $title = $alignment = $css_animation = $css = '';
$image_string = '';
$img_class = new WPBakeryShortCode_Vc_Gitem_Image( [ 'base' => 'vc_gitem_image' ] );
$atts = vc_map_get_attributes( $img_class->getShortcode(), $atts );

extract( $atts );

/**
 * Shortcode attributes
 *
 * @var string $el_class
 * @var string $image
 * @var string $img_size
 * @var string $img_link
 * @var string $img_link_target
 * @var string $img_link_large
 * @var string $title
 * @var string $alignment
 * @var string $css_animation
 * @var string $css
 */

$style = ( '' !== $style ) ? $style : '';
$border_inline_style = '';
if ( '' !== $custom_border_color ) {
	$border_inline_style = vc_get_css_color( 'border-color', $custom_border_color ) . vc_get_css_color( 'background-color', $custom_border_color );
}

$img_id = has_post_thumbnail( $post->ID ) ? get_post_thumbnail_id( $post->ID ) : $post->ID;
$img = wpb_getImageBySize( [
	'attach_id' => $img_id,
	'thumb_size' => $img_size,
	'class' => 'vc_single_image-img',
] );
$img = apply_filters( 'vc_gitem_attribute_featured_image_img', $img );
if ( null === $img || false === $img ) {
	return '';
}
$el_class = $img_class->getExtraClass( $el_class );
$style = preg_replace( '/_circle_2$/', '_circle', $style );
$wrapper_class = 'vc_single_image-wrapper ' . $style;
$wrapper_style_attr = '' !== $border_inline_style ? ' style="' . esc_attr( $border_inline_style ) . '"' : '';
$title = '' !== $title ? $title : get_the_title( $img_id );
$link = Vc_Grid_Item::create_link_real( $atts, $post, $wrapper_class, $title );

$image_string = ! empty( $link ) ? '<' . $link . $wrapper_style_attr . '>' . $img['thumbnail'] . '</a>' : '<div class="' . $wrapper_class . '"' . $wrapper_style_attr . '>' . $img['thumbnail'] . '</div>';
$css_class = apply_filters( VC_SHORTCODE_CUSTOM_CSS_FILTER_TAG, 'wpb_single_image wpb_content_element' . $el_class . vc_shortcode_custom_css_class( $css, ' ' ), $img_class->settings( 'base' ), $atts );
$css_class .= $img_class->getCSSAnimation( $css_animation );

$css_class .= ' vc_align_' . $alignment;

$output = '
	<div class="' . esc_attr( $css_class ) . '">
		<figure class="wpb_wrapper vc_figure">
			' . $image_string . '
		</figure>
	</div>
';

return $output;
