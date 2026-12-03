<?php
global $post;

$settings = get_post_meta($post->ID, '_wccc_settings', true);
if (!$settings) {
	$settings = WCCC_Content_Block::new_block_settings();
}

$locations = apply_filters('wc_conditional_content_get_locations', array());

if (!isset($settings['accepted_args'])) {
    $settings['accepted_args'] = 1;
}

$wccc_style = WCCC_Content_Style::sanitize(
	$settings['style'] ?? '',
	$settings['tone'] ?? '',
	$settings['color'] ?? ''
);

?>

<?php if ( 'auto-draft' !== $post->post_status ) : ?>
	<label for="wccc_shortcode"><?php esc_html_e( 'Shortcode', 'wc_conditional_content' ); ?></label><br />
	<textarea id="wccc_shortcode" class="widefat" rows="2" readonly onfocus="this.select();"><?php echo esc_textarea( WCCC_Content_Block::shortcode_for( $post->ID ) ); ?></textarea>
<?php endif; ?>

<h4><?php esc_html_e('Show Content', 'wc_conditional_content'); ?></h4>

<label for="wccc_settings_location"><?php esc_html_e('Location:', 'wc_conditional_content'); ?></label><br />
<select name="wccc_settings_location" id="wccc_settings_location">

	<?php foreach ($locations as $location => $data) : ?>
		<optgroup label="<?php echo esc_attr($data['title']); ?>">
			<?php foreach ($data['hooks'] as $hook_id => $hook) : ?>
				<option <?php selected($location . ':' . $hook_id, $settings['location'] . ':' . $settings['hook']) ?> value="<?php echo esc_attr($location . ':' . $hook_id); ?>"><?php echo esc_html($hook['title']); ?></option>
			<?php endforeach; ?>
		</optgroup>
	<?php endforeach; ?>

	<optgroup label="<?php esc_attr_e('Block editor', 'wc_conditional_content'); ?>">
		<option <?php selected('manual:manual', $settings['location'] . ':' . $settings['hook']); ?> value="manual:manual"><?php esc_html_e('Manual placement only', 'wc_conditional_content'); ?></option>
	</optgroup>

	<optgroup label="<?php esc_attr_e('Custom', 'wc_conditional_content'); ?>">
		<option <?php selected('custom', $settings['hook']); ?> value="custom:custom"><?php esc_html_e('Custom Action', 'wc_conditional_content'); ?></option>
	</optgroup>
</select>


<p class="description"><?php esc_html_e('Choose where you would like this content to be displayed.', 'wc_conditional_content'); ?></p>




<div class="wccc-settings-custom">

    <label for="wccc_settings_location_custom_hook"><?php esc_html_e( 'Action Hook Name', 'wc_conditional_content' ); ?></label>
    <input type="text" class="widefat" id="wccc_settings_location_custom_hook" name="wccc_settings_location_custom_hook" value="<?php echo esc_attr( $settings['hook'] == 'custom' ? $settings['custom_hook'] : '' ); ?>" />

    <label for="wccc_settings_location_custom_priority"><?php esc_html_e( 'Priority', 'wc_conditional_content' ); ?></label>
    <input type="text" id="wccc_settings_location_custom_priority" name="wccc_settings_location_custom_priority" value="<?php echo esc_attr( $settings['hook'] == 'custom' ? $settings['custom_priority'] : '' ); ?>" />
    <p class="description">
        <?php
        //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        printf(
        /* translators: %s: documentation URL */
                wp_kses_post( __( 'Enter the name and priority of an action where this content should be output. See the <a href="%s">woocommerce hooks and filter reference</a> for a full list of all template actions and filters.', 'wc_conditional_content' ) ),
                esc_url( 'https://woocommerce.com/document/introduction-to-hooks-actions-and-filters/' )
        );
        ?>
    </p>

    <label for="wccc_settings_location_custom_accepted_args"><?php esc_html_e( 'Accepted Function Args', 'wc_conditional_content' ); ?></label>
    <input type="number" id="wccc_settings_location_custom_accepted_args" name="wccc_settings_location_custom_accepted_args" value="<?php echo esc_attr( $settings['hook'] == 'custom' && isset( $settings['custom_accepted_args'] ) ? absint( $settings['custom_accepted_args'] ) : 0 ); ?>" />
    <p class="description"><?php esc_html_e( 'Optional. The number of arguments the function accepts. Default 0.', 'wc_conditional_content' ); ?></p>
</div>

<h4><?php esc_html_e( 'Appearance', 'wc_conditional_content' ); ?></h4>

<div class="wccc-settings-style">
	<p>
	<label for="wccc_settings_style"><?php esc_html_e( 'Style', 'wc_conditional_content' ); ?></label><br />
	<select name="wccc_settings_style" id="wccc_settings_style" class="widefat">
		<option <?php selected( '', $wccc_style['style'] ); ?> value=""><?php esc_html_e( 'None', 'wc_conditional_content' ); ?></option>
		<option <?php selected( 'notice', $wccc_style['style'] ); ?> value="notice"><?php esc_html_e( 'Notice', 'wc_conditional_content' ); ?></option>
		<option <?php selected( 'outline', $wccc_style['style'] ); ?> value="outline"><?php esc_html_e( 'Outline', 'wc_conditional_content' ); ?></option>
		<option <?php selected( 'callout', $wccc_style['style'] ); ?> value="callout"><?php esc_html_e( 'Callout', 'wc_conditional_content' ); ?></option>
		<option <?php selected( 'banner', $wccc_style['style'] ); ?> value="banner"><?php esc_html_e( 'Banner', 'wc_conditional_content' ); ?></option>
	</select>

	</p>

	<p>
	<label for="wccc_settings_tone"><?php esc_html_e( 'Tone', 'wc_conditional_content' ); ?></label><br />
	<select name="wccc_settings_tone" id="wccc_settings_tone" class="widefat">
		<option <?php selected( '', $wccc_style['tone'] ); ?> value=""><?php esc_html_e( 'Neutral', 'wc_conditional_content' ); ?></option>
		<option <?php selected( 'info', $wccc_style['tone'] ); ?> value="info"><?php esc_html_e( 'Info', 'wc_conditional_content' ); ?></option>
		<option <?php selected( 'success', $wccc_style['tone'] ); ?> value="success"><?php esc_html_e( 'Success', 'wc_conditional_content' ); ?></option>
		<option <?php selected( 'warning', $wccc_style['tone'] ); ?> value="warning"><?php esc_html_e( 'Warning', 'wc_conditional_content' ); ?></option>
		<option <?php selected( 'custom', $wccc_style['tone'] ); ?> value="custom"><?php esc_html_e( 'Custom', 'wc_conditional_content' ); ?></option>
	</select>

	</p>

	<p class="wccc-settings-color">
		<label for="wccc_settings_color"><?php esc_html_e( 'Color', 'wc_conditional_content' ); ?></label><br />
		<input type="text" id="wccc_settings_color" name="wccc_settings_color" value="<?php echo esc_attr( $wccc_style['color'] ); ?>" data-default-color="#2563eb" />
	</p>

	<div id="wccc-style-preview" class="wccc-content-block">
		<p><?php esc_html_e( 'Sample message', 'wc_conditional_content' ); ?></p>
	</div>
</div>
