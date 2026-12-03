<?php
?>
<?php if ( $is_variation ) : ?>
	<tr><td>
<?php endif; ?>

<div class="wcml_custom_prices_block">
	<?php if ( empty( $currencies ) ) : ?>
		<div class="wcml_custom_prices_options_block">
			<label><?php echo wp_kses_post( $strings['not_set'] ); ?></label>
		</div>
	<?php else : ?>
		<div class="wcml_custom_prices_options_block">

			<label for="wcml_custom_prices_auto[<?php echo esc_attr( (string) $product_id ); ?>]">
				<input type="radio" name="_wcml_custom_prices[<?php echo esc_attr( (string) $product_id ); ?>]" id="wcml_custom_prices_auto[<?php echo esc_attr( (string) $product_id ); ?>]" value="0" class="wcml_custom_prices_input" <?php echo $checked_calc_auto ? 'checked="checked"' : ''; ?> />
				<?php echo esc_html( $strings['calc_auto'] ); ?>&nbsp;
				<span class="block_actions" <?php echo $checked_calc_auto ? 'style="display: inline;"' : ''; ?>>(
					<a href="" class="wcml_custom_prices_auto_block_show" title="<?php echo esc_attr( $strings['see_prices'] ); ?>"><?php echo esc_html( $strings['show'] ); ?></a>
					<a href="" class="wcml_custom_prices_auto_block_hide"><?php echo esc_html( $strings['hide'] ); ?></a>
				)</span>
			</label>


			<label for="wcml_custom_prices_manually[<?php echo esc_attr( (string) $product_id ); ?>]">
				<input type="radio" name="_wcml_custom_prices[<?php echo esc_attr( (string) $product_id ); ?>]" value="1" id="wcml_custom_prices_manually[<?php echo esc_attr( (string) $product_id ); ?>]" class="wcml_custom_prices_input" <?php echo $checked_calc_manually ? 'checked="checked"' : ''; ?> />
				<?php echo esc_html( $strings['set_manually'] ); ?>
			</label>
			<div class="wcml_custom_prices_manually_block_control">
				<a <?php echo $checked_calc_manually ? 'style="display:none"' : ''; ?> href="" class="wcml_custom_prices_manually_block_show">&raquo; <?php echo esc_html( $strings['enter_prices'] ); ?></a>
				<a style="display:none" href="" class="wcml_custom_prices_manually_block_hide">- <?php echo esc_html( $strings['hide_prices'] ); ?></a>
			</div>
		</div>

		<div class="wcml_custom_prices_manually_block" <?php echo $checked_calc_manually ? 'style="display: block;"' : ''; ?>>
			<?php foreach ( $currencies as $currency ) : ?>
				<div class="currency_blck">
					<label>
						<?php echo esc_html( $currency['currency_format'] ); ?>
					</label>

					<?php if ( '' === (string) ( $currency['custom_price']['_regular_price'] ?? '' ) ) : ?>
						<span class="wcml_no_price_message"><?php echo esc_html( $strings['det_auto'] ); ?></span>
					<?php endif; ?>

					<?php if ( $is_variation ) : ?>
						<?php foreach ( $currency['custom_price'] as $price_field => $custom_price ) : ?>
							<p>
								<label><?php echo esc_html( $strings[ $price_field ] ); ?> ( <?php echo esc_html( $currency['currency_symbol'] ); ?> )</label>
								<input type="text"
									   name="_custom_variation<?php echo esc_attr( $price_field ); ?><?php echo esc_attr( $currency['custom_id'] ); ?>"
									   class="wc_input_price wcml_input_price short wcml<?php echo esc_attr( $price_field ); ?>"
									   value="<?php echo esc_attr( (string) $custom_price ); ?>" step="any" min="0" />
							</p>
						<?php endforeach; ?>
					<?php else : ?>
						<?php foreach ( array_keys( $currency['custom_price'] ) as $price_field ) : ?>
							<?php $print_price_input( $currency, $price_field, false ); ?>
						<?php endforeach; ?>
					<?php endif; ?>

					<div class="wcml_schedule">
						<label><?php echo esc_html( $strings['schedule'] ); ?></label>
						<div class="wcml_schedule_options">


							<label for="wcml_schedule_auto[<?php echo esc_attr( $currency['currency_code'] ); ?>]<?php echo esc_attr( $html_id ); ?>">
								<input type="radio" name="_wcml_schedule[<?php echo esc_attr( $currency['currency_code'] ); ?>]<?php echo esc_attr( $html_id ); ?>"
									   id="wcml_schedule_auto[<?php echo esc_attr( $currency['currency_code'] ); ?>]<?php echo esc_attr( $html_id ); ?>"
									   value="0"
									   class="wcml_schedule_input" <?php echo $currency['schedule_auto_checked'] ? 'checked="checked"' : ''; ?> />
								<?php echo esc_html( $strings['same_as_def'] ); ?>
							</label>


							<label for="wcml_schedule_manually[<?php echo esc_attr( $currency['currency_code'] ); ?>]<?php echo esc_attr( $html_id ); ?>">
								<input type="radio" name="_wcml_schedule[<?php echo esc_attr( $currency['currency_code'] ); ?>]<?php echo esc_attr( $html_id ); ?>"
									   value="1"
									   id="wcml_schedule_manually[<?php echo esc_attr( $currency['currency_code'] ); ?>]<?php echo esc_attr( $html_id ); ?>"
									   class="wcml_schedule_input" <?php echo $currency['schedule_man_checked'] ? 'checked="checked"' : ''; ?> />
								<?php echo esc_html( $strings['set_dates'] ); ?>
								<span class="block_actions">(
									<a href="" class="wcml_schedule_manually_block_show"><?php echo esc_html( $strings['schedule'] ); ?></a>
									<a href="" class="wcml_schedule_manually_block_hide"><?php echo esc_html( $strings['collapse'] ); ?></a>
								)</span>
							</label>

							<div class="wcml_schedule_dates">
								<input type="text" class="short custom_sale_price_dates_from"
									   name="_custom<?php echo $is_variation ? '_variation' : ''; ?>_sale_price_dates_from<?php echo esc_attr( $currency['custom_id'] ); ?>"
									   id="_custom_sale_price_dates_from<?php echo esc_attr( $currency['custom_id'] ); ?>"
									   value="<?php echo esc_attr( $currency['sale_price_dates_from'] ); ?>"
									   placeholder="<?php echo esc_attr( $strings['from'] ); ?> YYYY-MM-DD"
									   maxlength="10" pattern="[0-9]{4}-(0[1-9]|1[012])-(0[1-9]|1[0-9]|2[0-9]|3[01])" />

								<input type="text" class="short custom_sale_price_dates_to"
									   name="_custom<?php echo $is_variation ? '_variation' : ''; ?>_sale_price_dates_to<?php echo esc_attr( $currency['custom_id'] ); ?>"
									   id="_custom_sale_price_dates_to<?php echo esc_attr( $currency['custom_id'] ); ?>"
									   value="<?php echo esc_attr( $currency['sale_price_dates_to'] ); ?>"
									   placeholder="<?php echo esc_attr( $strings['to'] ); ?>  YYYY-MM-DD"
									   maxlength="10" pattern="[0-9]{4}-(0[1-9]|1[012])-(0[1-9]|1[0-9]|2[0-9]|3[01])" />

							</div>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="wcml_automaticaly_prices_block">

			<?php foreach ( $currencies as $currency ) : ?>
				<label><?php echo esc_html( $currency['currency_format'] ); ?></label>

				<?php if ( $is_variation ) : ?>
					<?php foreach ( $currency['readonly_price'] as $price_field => $readonly_price ) : ?>
						<p>
							<label><?php echo esc_html( $strings[ $price_field ] ); ?> ( <?php echo esc_html( $currency['currency_symbol'] ); ?> )</label>
							<input type="text"
								   name="_readonly<?php echo esc_attr( $price_field ); ?>"
								   class="wc_input_price short"
								   value="<?php echo esc_attr( (string) $readonly_price ); ?>"
								   step="any" min="0" readonly = "readonly"
								   rel="<?php echo esc_attr( (string) $currency['rate'] ); ?>" />
						</p>
					<?php endforeach; ?>
				<?php else : ?>
					<?php foreach ( array_keys( $currency['readonly_price'] ) as $price_field ) : ?>
						<?php $print_price_input( $currency, $price_field, true ); ?>
					<?php endforeach; ?>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! $is_variation ) : ?>
		<div class="wcml_price_error"><?php echo esc_html( $strings['enter_price'] ); ?></div>
	<?php endif; ?>
</div>

<?php if ( $is_variation ) : ?>
	</td></tr>
<?php endif; ?>
