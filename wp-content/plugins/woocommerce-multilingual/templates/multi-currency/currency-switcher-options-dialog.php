<?php
?>
<div class="wcml-dialog hidden" id="wcml_currency_switcher_options_<?php echo esc_attr( $args['currency_switcher'] ); ?>" title="<?php echo esc_attr( $args['title'] ); ?>">

	<div id="wcml_currency_switcher_options_form_<?php echo esc_attr( $args['currency_switcher'] ); ?>" class="wcml-currency-switcher-options-form">

		<div id="wcml_curr_sel_preview_wrap" class="wcml-currency-preview-wrapper wcml-currency-preview-diaglog">
			<strong class="wcml-currency-preview-label"><?php echo esc_html( $form['preview'] ); ?></strong>
			<input type="hidden" id="wcml_currencies_switcher_preview_nonce" value="<?php echo esc_attr( $form['preview_nonce'] ); ?>"/>
			<div id="wcml_curr_sel_preview" class="wcml-currency-preview <?php echo esc_attr( $args['currency_switcher'] ); ?>">
				<?php  ?>
			</div>
		</div>

		<div id="wcml_curr_options_wrap" class="wcml-currency-switcher-options">
			<?php if ( 'new_widget' === $args['currency_switcher'] ) : ?>

					<h4><?php echo esc_html( $form['widgets']['widget_area'] ); ?></h4>
					<select id="wcml-cs-widget">
						<option selected disabled><?php echo esc_html( $form['widgets']['choose_label'] ); ?></option>
						<?php foreach ( $form['widgets']['available_sidebars'] as $sidebar ) : ?>
							<option value="<?php echo esc_attr( $sidebar['id'] ); ?>"><?php echo esc_html( $sidebar['name'] ); ?></option>
						<?php endforeach; ?>
					</select>

			<?php endif; ?>

			<h4><?php echo esc_html( $form['switcher_style']['label'] ); ?></h4>
			<ul class="wcml_curr_style">
				<li>
					<label>
						<select id="currency_switcher_style">
							<optgroup label="<?php echo esc_attr( $form['switcher_style']['core'] ); ?>">
								<?php foreach ( $args['switcher_templates']['core'] ?? [] as $switcher_template_id => $switcher_template ) : ?>
									<option value="<?php echo esc_attr( $switcher_template_id ); ?>" <?php echo $args['switcher_style'] === (string) $switcher_template_id ? 'selected="selected"' : ''; ?>><?php echo esc_html( $switcher_template['name'] ); ?></option>
								<?php endforeach; ?>
							</optgroup>
							<optgroup label="<?php echo esc_attr( $form['switcher_style']['custom'] ); ?>">
								<?php foreach ( $args['switcher_templates']['custom'] ?? [] as $switcher_template_id => $switcher_template ) : ?>
									<option value="<?php echo esc_attr( $switcher_template_id ); ?>" <?php echo $args['switcher_style'] === (string) $switcher_template_id ? 'selected="selected"' : ''; ?>><?php echo esc_html( $switcher_template['name'] ); ?></option>
								<?php endforeach; ?>
							</optgroup>
						</select>
					</label>
				</li>
			</ul>

			<h4><?php echo esc_html( $form['template']['label'] ); ?></h4>
			<input type="text" name="wcml_curr_template" size="50" value="<?php echo esc_attr( $args['template'] ); ?>"/>
			<p class="explanation-text">
				<span class="display-block"><?php echo esc_html( $form['template']['template_tip'] ); ?></span>
				<span class="display-block"><?php echo esc_html( $form['template']['parameters'] ); ?>: <?php echo esc_html( $form['template']['parameters_list'] ); ?></span>
				<?php  ?>
				<span class="display-block js-toggle-cs-style" style="display: none;"><?php echo esc_html( $form['switcher_style']['allowed_tags'] ); ?></span>
				<a href="#" class="js-wcml-learn-more-button">
					<span class="js-wcml-learn-more-text"><?php echo esc_html( $form['template']['learn_more'] ); ?></span>
					<span class="js-wcml-hide-more-text" style="display:none;"><?php echo esc_html( $form['template']['hide_more'] ); ?></span>
					<span class="otgs-ico-caret-down js-arrow-toggle"></span>
				</a>
			</p>
			<input type="hidden" id="currency_switcher_default" value="<?php echo esc_attr( $args['template_default'] ); ?>"/>
			<div class="js-wcml-learn-more-content learn-more-content-wrap hidden">
				<p><?php echo esc_html( $form['template']['parameters_description'] ); ?></p>
				<ul>
					<li><?php echo wp_kses_post( $form['template']['parameter_name'] ); ?></li>
					<li><?php echo wp_kses_post( $form['template']['parameter_symbol'] ); ?></li>
					<li><?php echo wp_kses_post( $form['template']['parameter_code'] ); ?></li>
				</ul>
				<p><?php echo wp_kses_post( $form['template']['HTML_tags_available'] ); ?></p>
			</div>

			<?php if ( 'product' !== $args['currency_switcher'] ) : ?>
				<h4><?php echo esc_html( $form['widgets']['widget_title'] ); ?></h4>
				<input type="text" name="wcml_cs_widget_title" size="50" value="<?php echo esc_attr( $args['widget_title'] ); ?>"/>
			<?php endif; ?>

			<div class="js-wcml-cs-panel-colors wcml-cs-panel-colors">
				<h4><?php echo esc_html( $form['colors']['label'] ); ?></h4>

				<?php  ?>
				<label for="wcml-cs--colorpicker-preset"><?php echo esc_html( $form['colors']['theme'] ); ?></label>
				<select name="wcml-cs--colorpicker-preset" class="js-wcml-cs-colorpicker-preset">
					<option selected disabled>-- <?php echo esc_html( $form['colors']['select_option_choose'] ); ?> --</option>
					<?php foreach ( $color_schemes as $scheme_id => $scheme ) : ?>
						<option value="<?php echo esc_attr( $scheme_id ); ?>"><?php echo esc_html( $scheme['label'] ); ?></option>
					<?php endforeach; ?>
				</select>

				<div>
					<table>
						<tr>
							<td>
							</td>
							<th><?php echo esc_html( $form['colors']['normal'] ); ?></th>
							<th><?php echo esc_html( $form['colors']['hover'] ); ?></th>
						</tr>
						<?php foreach ( $options as $option_id => $option ) : ?>
							<tr>
								<td><?php echo esc_html( $option ); ?></td>
								<?php if ( isset( $args['options'][ $option_id . '_normal' ] ) ) : ?>
									<td class="js-wcml-cs-colorpicker-wrapper">
										<input class="js-wcml-cs-colorpicker js-wcml-cs-color-<?php echo esc_attr( $option_id ); ?>_normal" type="text" size="7"
											   id="wcml-cs-<?php echo esc_attr( $option_id ); ?>-normal" name="<?php echo esc_attr( $option_id ); ?>_normal"
											   value="<?php echo esc_attr( $args['options'][ $option_id . '_normal' ] ); ?>" style="">
									</td>
								<?php endif; ?>
								<?php if ( isset( $args['options'][ $option_id . '_hover' ] ) ) : ?>
									<td class="js-wcml-cs-colorpicker-wrapper">
										<input class="js-wcml-cs-colorpicker js-wcml-cs-color-<?php echo esc_attr( $option_id ); ?>_hover" type="text" size="7"
											   id="wcml-cs-<?php echo esc_attr( $option_id ); ?>-hover" name="<?php echo esc_attr( $option_id ); ?>_hover"
											   value="<?php echo esc_attr( $args['options'][ $option_id . '_hover' ] ); ?>" style="">
									</td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
					</table>

				</div>
			</div>
		</div>

	</div>
		<footer class="wpml-dialog-footer">
			<input type="button" class="cancel wcml-dialog-close-button wpml-dialog-close-button alignleft" value="<?php echo esc_attr( $form['cancel'] ); ?>"/>&nbsp;
			<?php  ?>
			<input type="submit" class="wcml-dialog-close-button wpml-dialog-close-button button-primary currency_switcher_save alignright"
				   value="<?php echo esc_attr( $form['save'] ); ?>" data-switcher="" data-stay="1" />
			<input type="hidden" id="wcml_currencies_switcher_save_settings_nonce" value="<?php echo esc_attr( $form['save_settings_nonce'] ); ?>"/>
			<input type="hidden" id="wcml_currencies_switcher_id" value="<?php echo esc_attr( $args['currency_switcher'] ); ?>"/>
		</footer>

	</div>
