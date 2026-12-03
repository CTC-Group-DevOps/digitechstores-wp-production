<?php
?>
<form method="post" action="<?php echo esc_url( $form['action'] ); ?>">

	<?php if ( $form['translation_interface'] ) : ?>
		<div class="wcml-section">
			<div class="wcml-section-header">
				<h3>
					<?php echo esc_html( $form['translation_interface']['heading'] ); ?>
					<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $form['translation_interface']['tip'] ); ?>"></i>
				</h3>
			</div>
			<div class="wcml-section-content">

				<div id="wcml-translation-interface-dialog-confirm" title="<?php echo esc_attr( $form['translation_interface']['heading'] ); ?>" class="hidden">
					<p><?php echo esc_html( $form['translation_interface']['pb_warning'] ); ?></p>
					<input type="hidden" class="ok-button" value="<?php echo esc_attr( $form['translation_interface']['pb_warning_ok_button'] ); ?>" />
					<input type="hidden" class="cancel-button" value="<?php echo esc_attr( $form['translation_interface']['pb_warning_cancel_button'] ); ?>"/>
				</div>

				<ul>
					<li>
						<input type="radio" name="trnsl_interface" value="<?php echo esc_attr( $wpml_translation ); ?>"
								<?php  ?>
								<?php echo $form['translation_interface']['controls_value'] == $wpml_translation ? ' checked="checked"' : ''; ?> id="wcml_trsl_interface_wcml" />
						<label for="wcml_trsl_interface_wcml"><?php echo esc_html( $form['translation_interface']['wcml']['label'] ); ?></label>
					</li>
					<li>
						<input type="radio" name="trnsl_interface" value="<?php echo esc_attr( $native_translation ); ?>"
								<?php echo $form['translation_interface']['controls_value'] == $native_translation ? ' checked="checked"' : ''; ?> id="wcml_trsl_interface_native" />
						<label for="wcml_trsl_interface_native"><?php echo wp_kses_post( $form['translation_interface']['native']['label'] ); ?></label>
					</li>
				</ul>

			</div> <!-- .wcml-section-content -->

		</div> <!-- .wcml-section -->
	<?php endif; ?>

	<?php do_action( 'wcml_settings_before_synchronization' ); ?>

	<div class="wcml-section">

		<div class="wcml-section-header">
			<h3>
				<?php echo esc_html( $form['synchronization']['heading'] ); ?>
				<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $form['synchronization']['tip'] ); ?>"></i>
			</h3>
		</div>

		<div class="wcml-section-content">

			<ul>
				<li>
					<input type="checkbox" name="products_sync_date" value="1"
							<?php echo $form['synchronization']['sync_date']['value'] == 1 ? ' checked="checked"' : ''; ?> id="wcml_products_sync_date" />
					<label for="wcml_products_sync_date"><?php echo esc_html( $form['synchronization']['sync_date']['label'] ); ?></label>
				</li>
				<li>
					<input type="checkbox" name="products_sync_order" value="1"
							<?php echo $form['synchronization']['sync_order']['value'] == 1 ? ' checked="checked"' : ''; ?> id="wcml_products_sync_order" />
					<label for="wcml_products_sync_order"><?php echo esc_html( $form['synchronization']['sync_order']['label'] ); ?></label>
				</li>
			</ul>

		</div>

	</div>

	<div class="wcml-section">

		<div class="wcml-section-header">
			<h3>
				<?php echo esc_html( $form['media_synchronization']['heading'] ); ?>
				<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $form['media_synchronization']['tip'] ); ?>"></i>
			</h3>
		</div>

		<div class="wcml-section-content">

			<ul>
				<li>
					<input type="checkbox" name="sync_media" value="1"
							<?php echo $form['media_synchronization']['sync_media']['value'] == 1 ? ' checked="checked"' : ''; ?> id="wcml_sync_media" />
					<label for="wcml_sync_media"><?php echo esc_html( $form['media_synchronization']['sync_media']['label'] ); ?></label>
				</li>
			</ul>

		</div>

	</div>


	<div class="wcml-section">

		<div class="wcml-section-header">
			<h3>
				<?php echo esc_html( $form['file_sync']['heading'] ); ?>
				<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $form['file_sync']['tip'] ); ?>"></i>
			</h3>
		</div>

		<div class="wcml-section-content">

			<ul>
				<li>
					<input type="radio" name="wcml_file_path_sync" value="1"
							<?php echo $form['file_sync']['value'] == 1 ? ' checked="checked"' : ''; ?> id="wcml_file_path_sync_auto" />
					<label for="wcml_file_path_sync_auto"><?php echo esc_html( $form['file_sync']['label_same'] ); ?></label>
				</li>
				<li>
					<input type="radio" name="wcml_file_path_sync" value="0"
							<?php echo $form['file_sync']['value'] == 0 ? ' checked="checked"' : ''; ?> id="wcml_file_path_sync_self" />
					<label for="wcml_file_path_sync_self"><?php echo esc_html( $form['file_sync']['label_diff'] ); ?></label>
				</li>
			</ul>


		</div> <!-- .wcml-section-content -->

	</div> <!-- .wcml-section -->

	<div class="wcml-section">

		<div class="wcml-section-header">
			<h3>
				<?php echo esc_html( $form['product_reviews']['heading'] ); ?>
				<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $form['product_reviews']['tip'] ); ?>"></i>
			</h3>
		</div>

		<div class="wcml-section-content">

			<ul>
				<li>
					<input type="checkbox" name="reviews_in_all_languages" value="1"
							<?php echo $form['product_reviews']['reviews_in_all_languages']['value'] == 1 ? ' checked="checked"' : ''; ?> id="wcml_reviews_in_all_languages" />
					<label for="wcml_reviews_in_all_languages"><?php echo esc_html( $form['product_reviews']['reviews_in_all_languages']['label'] ); ?></label>
				</li>
			</ul>

		</div>

	</div>


	<div class="wcml-section cart-sync-section">
		<div class="wcml-section-header">
			<h3>
				<?php echo esc_html( $form['cart_sync']['heading'] ); ?>
				<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $form['cart_sync']['tip'] ); ?>"></i>
			</h3>
		</div>
		<div class="wcml-section-content">

			<?php if ( ! $form['cart_sync']['wpml_cookie_enabled'] ) : ?>
				<i class="otgs-ico-warning"></i>
				<strong><?php echo wp_kses_post( $form['cart_sync']['cookie_not_enabled_message'] ); ?></strong>
			<?php endif; ?>

			<div class="wcml-section-content-inner">
				<h4>
					<?php echo esc_html( $form['cart_sync']['lang_switch']['heading'] ); ?>
				</h4>
				<ul>
					<li>
						<input type="radio" name="cart_sync_lang" value="<?php echo esc_attr( $wcml_cart_sync ); ?>"
								<?php echo $form['cart_sync']['lang_switch']['value'] == $wcml_cart_sync ? ' checked="checked"' : ''; ?>
								<?php echo ! $form['cart_sync']['wpml_cookie_enabled'] ? ' disabled="disabled"' : ''; ?>
							   id="wcml_cart_sync_lang_sync" />
						<label for="wcml_cart_sync_lang_sync"><?php echo wp_kses_post( $form['cart_sync']['lang_switch']['sync_label'] ); ?></label>
					</li>
					<li>
						<input type="radio" name="cart_sync_lang" value="<?php echo esc_attr( $wcml_cart_clear ); ?>"
								<?php echo $form['cart_sync']['lang_switch']['value'] == $wcml_cart_clear ? ' checked="checked"' : ''; ?>
								<?php echo ! $form['cart_sync']['wpml_cookie_enabled'] ? ' disabled="disabled"' : ''; ?>
							   id="wcml_cart_sync_lang_clear" />
						<label for="wcml_cart_sync_lang_clear"><?php echo wp_kses_post( $form['cart_sync']['lang_switch']['clear_label'] ); ?></label>
					</li>
				</ul>
			</div>
			<div class="wcml-section-content-inner">
				<h4>
					<?php echo esc_html( $form['cart_sync']['currency_switch']['heading'] ); ?>
				</h4>
				<ul>
					<li>
						<input type="radio" name="cart_sync_currencies" value="<?php echo esc_attr( $wcml_cart_sync ); ?>"
								<?php echo $form['cart_sync']['currency_switch']['value'] == $wcml_cart_sync ? ' checked="checked"' : ''; ?>
								<?php echo ! $form['cart_sync']['wpml_cookie_enabled'] ? ' disabled="disabled"' : ''; ?>
							   id="wcml_cart_sync_curr_sync" />
						<label for="wcml_cart_sync_curr_sync"><?php echo wp_kses_post( $form['cart_sync']['currency_switch']['sync_label'] ); ?></label>
					</li>
					<li>
						<input type="radio" name="cart_sync_currencies" value="<?php echo esc_attr( $wcml_cart_clear ); ?>"
								<?php echo $form['cart_sync']['currency_switch']['value'] == $wcml_cart_clear ? ' checked="checked"' : ''; ?>
								<?php echo ! $form['cart_sync']['wpml_cookie_enabled'] ? ' disabled="disabled"' : ''; ?>
							   id="wcml_cart_sync_curr_clear" />
						<label for="wcml_cart_sync_curr_clear"><?php echo wp_kses_post( $form['cart_sync']['currency_switch']['clear_label'] ); ?></label>
					</li>
				</ul>
				<p>
					<?php echo wp_kses_post( $form['cart_sync']['doc_link'] ); ?>
				</p>
			</div>
		</div> <!-- .wcml-section-content -->

	</div> <!-- .wcml-section -->

	<?php do_action( 'wcml_settings_ui_after_default' ); ?>

	<?php wp_nonce_field( 'wcml_save_settings_nonce', 'wcml_nonce' ); ?>
	<input type="hidden" name="action" value="<?php echo esc_attr( $form['command_action'] ); ?>"/>
	<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $form['redirect_to'] ); ?>"/>
	<p class="wpml-margin-top-sm">
		<input type='submit' name="wcml_save_settings" value='<?php echo esc_attr( $form['save_label'] ); ?>' class='button-primary'/>
	</p>
</form>
<a class="alignright" href="<?php echo esc_url( $troubleshooting['url'] ); ?>"><?php echo esc_html( $troubleshooting['label'] ); ?></a>
