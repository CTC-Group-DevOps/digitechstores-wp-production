<?php
?>
<span id="<?php echo esc_attr( $strings['step_id'] ); ?>">
<h1><?php echo esc_html( $strings['heading'] ); ?></h1>

<p><?php echo esc_html( $strings['description'] ); ?></p>

<?php echo wp_kses( $store_pages, WCML_Setup_Store_Pages_UI::allowed_html() ); ?>

<p class="wcml-setup-actions step">
	<a href="<?php echo esc_url( $go_back_url ); ?>" class="go-back"><?php echo esc_html( $strings['go_back'] ); ?></a>
	<a href="<?php echo esc_url( $continue_url ); ?>" class="button button-primary button-large submit"><?php echo esc_html( $strings['continue'] ); ?></a>
</p>
</span>
