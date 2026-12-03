<?php
/**
 * JS loading field template.
 *
 * @var string $current_value Current JS loading value.
 * @var string $field_prefix  Field name prefix.
 *
 * @package WPBakeryPageBuilder
 * @since 9.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( '-1' );
}

$field_name = $field_prefix . 'js_loading';
$hybrid_description = vc_get_template( 'editors/partials/param-info.tpl.php', [
	'description' => esc_html__( 'Apply optimized JS loading to new pages and posts only', 'js_composer' ),
] );
?>
<div class="wpb_radio-container wpb_radio-container-vertical wpb-js-loading-options">
	<?php
	WPB_Form_Field_Radio::render( [
		'id'          => $field_prefix . 'js_loading_hybrid',
		'name'        => $field_name,
		'value'       => 'hybrid',
		'label'       => esc_html__( 'Hybrid JS', 'js_composer' ),
		'checked'     => 'hybrid' === $current_value,
		'description' => $hybrid_description,
	] );
	WPB_Form_Field_Radio::render( [
		'id'      => $field_prefix . 'js_loading_optimized',
		'name'    => $field_name,
		'value'   => 'optimized',
		'label'   => esc_html__( 'Optimized JS', 'js_composer' ),
		'checked' => 'optimized' === $current_value,
	] );
	WPB_Form_Field_Radio::render( [
		'id'      => $field_prefix . 'js_loading_legacy',
		'name'    => $field_name,
		'value'   => 'legacy',
		'label'   => esc_html__( 'Legacy JS', 'js_composer' ),
		'checked' => 'legacy' === $current_value,
	] );
	?>
</div>
