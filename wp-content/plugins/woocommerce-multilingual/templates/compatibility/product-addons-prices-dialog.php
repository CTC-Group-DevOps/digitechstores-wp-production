<?php
?>
<div class="wcml-option-prices js-wcml-option-prices <?php echo ! $custom_prices_on ? 'hidden' : ''; ?>">
	<button type="button" class="button-secondary js-wcml-dialog-trigger" data-dialog="<?php echo esc_attr( $dialog_id ); ?>" data-content="<?php echo esc_attr( $dialog_id ); ?>" data-width="350"  data-class="wcml-dialog-product-addons">
		<i class="otgs-ico-edit"></i>
	</button>

	<div class="wcml-dialog hidden" id="<?php echo esc_attr( $dialog_id ); ?>" title="<?php echo esc_attr( $strings['dialog_title'] ); ?>">

		<p><?php echo wp_kses_post( $strings['description'] ); ?></p>

		<div class="wpml-form-row default-price">
			<label><?php echo esc_html( $default_currency ); ?></label>
			<span><strong><?php echo esc_html( (string) $option_details['price'] ); ?></strong></span>
		</div>

		<?php foreach ( array_keys( $active_currencies ) as $code ) : ?>
			<?php $price_key = 'price_' . strtoupper( $code ); ?>
			<div class="wpml-form-row">
				<label><?php echo esc_html( $code ); ?></label>
				<input type="text" name="_product_addon_prices[<?php echo esc_attr( (string) $addon_id ); ?>][<?php echo esc_attr( $price_key ); ?>][<?php echo esc_attr( (string) $option_id ); ?>]" value="<?php echo esc_attr( (string) $option_details[ $price_key ] ); ?>" placeholder="0" class="wc_input_price" />
			</div>
		<?php endforeach; ?>

		<footer class="wpml-dialog-footer">
			<input type="button" class="cancel wcml-dialog-close-button wpml-dialog-close-button alignleft" value="<?php echo esc_attr( $strings['cancel'] ); ?>" />&nbsp;
			<input type="button" class="button-primary wcml_product_addons_apply_prices alignright" data-dialog="<?php echo esc_attr( $dialog_id ); ?>" value="<?php echo esc_attr( $strings['apply'] ); ?>"/>
		</footer>

	</div>
</div>
