<?php
?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" <?php language_attributes(); ?>>
<head>
	<meta name="viewport" content="width=device-width"/>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
	<title><?php echo esc_html( $title ); ?></title>
	<?php
	wp_print_scripts( 'wcml-setup' );
	do_action( 'admin_enqueue_scripts' );
	wp_print_scripts( 'wpml-posthog' );
	do_action( 'admin_print_styles' );
	do_action( 'admin_head' );
	?>
</head>
<body class="wcml-setup wp-core-ui">
<div class="wcml-setup__wrapper">
<h1 id="wcml-logo"><img
				src="<?php echo esc_url( $plugin_url . '/res/images/wcml-logo.svg' ); ?>"
				alt="WPML Multilingual & Multicurrency for WooCommerce"/></h1>

<?php if ( $has_handler ) : ?>
<form class="wcml-setup-form" method="post">
	<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>"/>
	<input type="hidden" name="handle_step" value="<?php echo esc_attr( $step ); ?>"/>
<?php endif; ?>
