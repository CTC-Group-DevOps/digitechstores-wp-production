<?php
?>
<?php if ( $products ) : ?>
	<h2 class="widget-title"><?php echo esc_html( $title ); ?></h2>
	<ul class="wcml_removed_cart_items">
		<?php foreach ( $products as $product ) : ?>
			<li rel="<?php echo esc_attr( (string) $product['id'] ); ?>" >
				<a href="<?php echo esc_url( $product['url'] ); ?>">
					<?php echo esc_html( $product['title'] ); ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
	<a href="" class="wcml_removed_cart_items_clear"><?php echo esc_html( $clear ); ?></a>
	<input type="hidden" id="wcml_clear_removed_items_nonce" value="<?php echo esc_attr( $nonce ); ?>" />
<?php endif; ?>
