<?php

$conf_warnings->show();

$store_pages->show();

if ( isset( $products ) ) {
	$products->show();
}

$taxonomies->show();

$multi_currency->show();

$plugins_status->show();

$media->show();
?>

<div class="wcml-link-troubleshooting">
	<a href="<?php echo esc_url( $troubl_url ); ?>">
		<?php echo esc_html( $strings['troubl'] ); ?>
	</a>
</div>
