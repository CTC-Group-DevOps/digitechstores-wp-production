<?php
?>

<?php
do_action( 'wcml_before_multi_currency_ui' );
?>


<form method="post" action="<?php echo esc_url( $form['action'] ); ?>" id="wcml_mc_options">
	<?php wp_nonce_field( 'wcml_mc_options', 'wcml_nonce' ); ?>
	<?php  ?>
	<input type="hidden" id="wcml_save_currency_nonce" value=""/>
	<input type="hidden" id="del_currency_nonce" value="" />
	<input type="hidden" id="currencies_list_nonce" value="" />
	<input type="hidden" name="action" value="save-mc-options" />

	<div class="wcml-section ">
		<div class="wcml-section-header">
			<h3><?php echo esc_html( $strings['headers']['enable_disable'] ); ?></h3>
		</div>
		<div class="wcml-section-content wcml-section-content-wide">
			<p>
				<?php  ?>
				<input type="checkbox" name="multi_currency" id="multi_currency_independent" value="<?php echo esc_attr( $form['multi_currency_option'] ); ?>"
					<?php echo $multi_currency_on ? 'checked="checked"' : ''; ?>  />
				<label for="multi_currency_independent">
					<?php echo esc_html( $form['label_mco'] ); ?>
					&nbsp;
					<a href="<?php echo esc_url( $form['label_mco_learn_url'] ); ?>" class="wpml-external-link" target="_blank"><?php echo esc_html( $form['label_mco_learn_txt'] ); ?></a>
				</label>
			</p>

			<?php if ( empty( $wc_currency ) ) : ?>
			<p>
				<i class="icon-warning-sign"></i>
				<?php echo wp_kses_post( $wc_currency_empty_warn ); ?>
			</p>
			<?php endif; ?>

		</div>
	</div>

	<?php if ( $wc_currency ) : ?>
	<div class="wcml-section" id="multi-currency-per-language-details" <?php echo (int) $wcml_settings['enable_multi_currency'] !== (int) $form['multi_currency_option'] ? 'style="display:none"' : ''; ?>>

		<div class="wcml-section-header">
			<h3><?php echo esc_html( $strings['headers']['currencies'] ); ?></h3>
		</div>

		<div id="wcml-multicurrency-options" class="js-wcml-react-ui wcml-section-content wcml-section-content-wide"></div>

		<div id="display_custom_prices_select" class="wcml-custom-prices"<?php echo ! $multi_currency_on ? ' style="display: none;"' : ''; ?>>
			<h4 class="wcml-mc-subheading"><?php echo esc_html( $form['custom_prices_select']['heading'] ); ?></h4>
			<p>
				<input type="checkbox" name="display_custom_prices" id="display_custom_prices"
				   value="1"<?php echo $form['custom_prices_select']['checked'] ? ' checked="checked"' : ''; ?>>
				<label for="display_custom_prices"><?php echo wp_kses_post( $form['custom_prices_select']['label'] ); ?></label>
				<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $form['custom_prices_select']['tip'] ); ?>"></i>
			</p>
		</div>

	</div>

	<?php $exchange_rates->show(); ?>

	<?php do_action( 'wcml_before_currency_switcher_options' ); ?>

	<?php include __DIR__ . '/currency-switcher-options.php'; ?>

	<input type="hidden" id="wcml_warn_message" value="<?php echo esc_attr( $form['navigate_warn'] ); ?>" />
	<input type="hidden" id="wcml_warn_disable_language_massage" value="<?php echo esc_attr( $form['cur_lang_warn'] ); ?>" />

	<p class="wpml-margin-top-sm">
		<input id="wcml_mc_options_submit" type='submit' value='<?php echo esc_attr( $form['submit'] ); ?>' class='button-primary'/>
	</p>

	<?php endif; ?>

</form>
