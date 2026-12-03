<?php
/**
 * The template for displaying [vc_row] shortcode output of 'Row' element.
 *
 * This template can be overridden by copying it to yourtheme/vc_templates/vc_row.php.
 *
 * @see https://kb.wpbakery.com/docs/developers-how-tos/change-shortcodes-html-output
 *
 * @version 9.1
 *
 * @var WPBakeryShortCode_Vc_Row $this
 * @var array $atts
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( '-1' );
}

$el_class = $full_height = $min_height = $parallax_speed_bg = $parallax_speed_video = $full_width = $equal_height = $flex_row = $columns_placement = $content_placement = $parallax = $parallax_image = $css = $el_id = $video_bg = $video_bg_url = $video_bg_parallax = $css_animation = '';
$disable_element = '';
$output = $after_output = '';
$atts = vc_map_get_attributes( $this->getShortcode(), $atts );
extract( $atts );
/**
 * Shortcode attributes.
 *
 * @var string $disable_element
 * @var string $el_class
 * @var string $full_width
 * @var string $min_height
 * @var string $full_height
 * @var string $equal_height
 * @var string $columns_placement
 * @var string $content_placement
 * @var string $parallax
 * @var string $parallax_image
 * @var string $css
 * @var string $el_id
 * @var string $video_bg
 * @var string $video_bg_url
 * @var string $video_bg_parallax
 * @var string $parallax_speed_bg
 * @var string $parallax_speed_video
 * @var string $content - shortcode content
 * @var string $css_animation
 */

wp_enqueue_script( 'wpb_composer_front_js' );

$el_class = $this->getExtraClass( $el_class ) . $this->getCSSAnimation( $css_animation );

$css_classes = [
	'vc_row',
	'wpb_row',
	// deprecated.
	'vc_row-fluid',
	$el_class,
	vc_shortcode_custom_css_class( $css ),
];

if ( 'yes' === $disable_element ) {
	if ( vc_is_page_editable() ) {
		$css_classes[] = 'vc_hidden-xl vc_hidden-lg vc_hidden-xs vc_hidden-sm vc_hidden-md';
	} else {
		return '';
	}
}

if ( vc_shortcode_custom_css_has_property( $css, [
	'border',
	'background',
] ) || $video_bg || $parallax
) {
	$css_classes[] = 'vc_row-has-fill';
}

$gap = ! empty( $atts['gap'] ) ? (float) $atts['gap'] : 0;
$css_classes = $this->get_column_gap_css_classes( $gap, $css_classes );

if ( ! empty( $atts['rtl_reverse'] ) ) {
	$css_classes[] = 'vc_rtl-columns-reverse';
}

$wrapper_attributes = [];
$inline_styles = [];
// build attributes for wrapper.
if ( ! empty( $el_id ) ) {
	$wrapper_attributes[] = 'id="' . esc_attr( $el_id ) . '"';
}

if ( $min_height ) {
	$min_height = wpb_format_with_css_unit( $min_height );

	if ( strlen( $min_height ) > 0 ) {
		$inline_styles[] = 'min-height: ' . $min_height;
	}
}

if ( ! empty( $full_width ) ) {
	if ( Wpb_Assets_Optimization_Manager::should_load_optimized( 'js' ) ) {
		wp_enqueue_script( 'wpb_full_width_container' );
	}
	$wrapper_attributes[] = 'data-vc-full-width="true"';
	$wrapper_attributes[] = 'data-vc-full-width-temp="true"';
	$wrapper_attributes[] = 'data-vc-full-width-init="false"';
	if ( 'stretch_row_content' === $full_width ) {
		$wrapper_attributes[] = 'data-vc-stretch-content="true"';
	} elseif ( 'stretch_row_content_no_spaces' === $full_width ) {
		$wrapper_attributes[] = 'data-vc-stretch-content="true"';
		$css_classes[] = 'vc_row-no-padding';
	}
	$after_output .= '<div class="vc_row-full-width vc_clearfix"></div>';
}

if ( ! empty( $full_height ) ) {
	if ( Wpb_Assets_Optimization_Manager::should_load_optimized( 'js' ) ) {
		wp_enqueue_script( 'wpb_full_height_container' );
	}
	$css_classes[] = 'vc_row-o-full-height';
	if ( ! empty( $columns_placement ) ) {
		$flex_row = true;
		$css_classes[] = 'vc_row-o-columns-' . $columns_placement;
		if ( 'stretch' === $columns_placement ) {
			$css_classes[] = 'vc_row-o-equal-height';
		}
	}
}

if ( ! empty( $equal_height ) ) {
	$flex_row = true;
	$css_classes[] = 'vc_row-o-equal-height';
}

if ( ! empty( $content_placement ) ) {
	$flex_row = true;
	$css_classes[] = 'vc_row-o-content-' . $content_placement;
}

if ( ! empty( $flex_row ) ) {
	$css_classes[] = 'vc_row-flex';
}

$has_video_bg = ( ! empty( $video_bg ) && ! empty( $video_bg_url ) && vc_extract_youtube_id( $video_bg_url ) );

$parallax_speed = $parallax_speed_bg;
if ( $has_video_bg ) {
	$parallax = $video_bg_parallax;
	$parallax_speed = $parallax_speed_video;
	$parallax_image = $video_bg_url;
	$css_classes[] = 'vc_video-bg-container';
	wp_enqueue_script( 'vc_youtube_iframe_api_js' );
}

if ( ! empty( $parallax ) ) {
	wp_enqueue_script( 'vc_jquery_skrollr_js' );
	if ( Wpb_Assets_Optimization_Manager::should_load_optimized( 'js' ) ) {
		wp_enqueue_script( 'wpb_parallax_container' );
	}
	$wrapper_attributes[] = 'data-vc-parallax="' . esc_attr( $parallax_speed ) . '"'; // parallax speed.
	$css_classes[] = 'vc_general vc_parallax vc_parallax-' . $parallax;
	if ( false !== strpos( $parallax, 'fade' ) ) {
		$css_classes[] = 'js-vc_parallax-o-fade';
		$wrapper_attributes[] = 'data-vc-parallax-o-fade="on"';
	} elseif ( false !== strpos( $parallax, 'fixed' ) ) {
		$css_classes[] = 'js-vc_parallax-o-fixed';
	}
}

if ( ! empty( $parallax_image ) ) {
	if ( $has_video_bg ) {
		$parallax_image_src = $parallax_image;
	} else {
		$parallax_image_id = (int) preg_replace( '/[^\d]/', '', $parallax_image );
		$parallax_image_src = wp_get_attachment_image_src( $parallax_image_id, 'full' );
		if ( ! empty( $parallax_image_src[0] ) ) {
			$parallax_image_src = $parallax_image_src[0];
		}
	}
	$wrapper_attributes[] = 'data-vc-parallax-image="' . esc_attr( $parallax_image_src ) . '"';
}
if ( ! $parallax && $has_video_bg ) {
	if ( Wpb_Assets_Optimization_Manager::should_load_optimized( 'js' ) ) {
		wp_enqueue_script( 'wpb_video_bg_container' );
	}
	$wrapper_attributes[] = 'data-vc-video-bg="' . esc_attr( $video_bg_url ) . '"';
}
$inline_styles = $this->get_column_gap_inline_styles( $gap, $atts['gap'] ?? '', $inline_styles );
$style_wrapper_attribute = $this->get_inline_style_wrapper_attributes( $inline_styles );
if ( '' !== $style_wrapper_attribute ) {
	$wrapper_attributes[] = $style_wrapper_attribute;
}
$css_class = preg_replace( '/\s+/', ' ', apply_filters( VC_SHORTCODE_CUSTOM_CSS_FILTER_TAG, implode( ' ', array_filter( array_unique( $css_classes ) ) ), $this->getSettings()['base'], $atts ) );
$wrapper_attributes[] = 'class="' . esc_attr( trim( $css_class ) ) . '"';

$output .= '<div ' . implode( ' ', $wrapper_attributes ) . '>';
$output .= wpb_js_remove_wpautop( $content );
$output .= '</div>';
$output .= $after_output;

echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
