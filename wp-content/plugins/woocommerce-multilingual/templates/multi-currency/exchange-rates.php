<?php
?>
<div class="wcml-section" id="online-exchange-rates" <?php echo ! $multi_currency_on ? 'style="display:none"' : ''; ?>>

	<div class="wcml-section-header">
		<h3><?php echo esc_html( $strings['header'] ); ?></h3>
	</div>

	<div class="wcml-section-content" id="online-exchange-rates-no-currencies" <?php echo $secondary_currencies ? ' style="display:none"' : ''; ?>>
		<p><i><?php echo esc_html( $strings['no_currencies'] ); ?></i></p>
	</div>
	<div class="wcml-section-content" <?php echo empty( $secondary_currencies ) ? ' style="display:none"' : ''; ?>>
		<p>
			<input type="checkbox" id="exchange-rates-automatic" name="exchange-rates-automatic" value="1"
				   <?php echo 1 === (int) $settings['automatic'] ? 'checked="checked"' : ''; ?> />
			<label for="exchange-rates-automatic"><?php echo esc_html( $strings['enable_automatic'] ); ?></label>
		</p>

		<div id="exchange-rates-online-wrap"
			 class="exchange-rates-online-wrap"<?php echo 0 === (int) $settings['automatic'] ? ' style="display: none;"' : ''; ?> >

		<div class="wcml-section-content-inner">
			<p id="update-rates-time"><?php echo wp_kses_post( $strings['updated_time'] ); ?></p>

			<p>
				<input type="button" id="update-rates-manually" class="button-secondary"
					   value="<?php echo esc_attr( $strings['update'] ); ?>"
					   <?php echo ! $has_actionable_service ? 'disabled="disabled"' : ''; ?>
				/>
				<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $strings['update_tip'] ); ?>"
				   <?php echo $has_actionable_service ? 'style="display: none"' : ''; ?>
				></i>
				<span id="update-rates-spinner" class="spinner" style="float:none;"></span>
				<input type="hidden" id="update-exchange-rates-nonce" value="<?php echo esc_attr( $strings['nonce'] ); ?>"/>
			</p>

			<p class="notice inline notice-success" id="exchange-rates-success"
			   style="<?php echo ! $exchange_rates_manually_updated ? 'display:none' : ''; ?>"><?php echo esc_html( $strings['updated_success'] ); ?></p>
			<p class="notice inline notice-error" id="exchange-rates-error" style="display:none"></p>
		</div>

		<div class="wcml-section-content-inner">
			<h4><?php echo esc_html( $strings['services_label'] ); ?></h4>
			<ul class="exchange-rates-sources">

				<?php foreach ( $services as $service_id => $service ) : ?>
					<li>
						<input type="radio" id="service-<?php echo esc_attr( $service_id ); ?>" name="exchange-rates-service" value="<?php echo esc_attr( $service_id ); ?>"
							   <?php echo $settings['service'] === $service_id ? 'checked="checked"' : ''; ?> />
						<label for="service-<?php echo esc_attr( $service_id ); ?>">
							<?php echo esc_html( $service['name'] ); ?>
						</label>
						<a href="<?php echo esc_url( $service['url'] ); ?>" title="<?php echo esc_attr( $strings['visit_website'] ); ?>" class="exchange-rate-service-website no-ico" target="_blank">
							<span class="dashicons dashicons-external"></span>
						</a>
						<div class="service-details-wrap" <?php echo $settings['service'] !== $service_id ? ' style="display: none;"' : ''; ?> >

							<?php if ( $service['requires_key'] ) : ?>
								<?php echo esc_html( $strings['key_required'] ); ?>
								<input type="text" name="services[<?php echo esc_attr( $service_id ); ?>][api-key]"
									   value="<?php echo esc_attr( $service['api_key'] ?? '' ); ?>"
									   placeholder="<?php echo esc_attr( $strings['key_placeholder'] ); ?>"
									   size="40" />
							<?php endif; ?>

							<p class="notice inline notice-warning" <?php echo 'fixerio' !== $service_id ? 'style="display:none"' : ''; ?>>
								<?php echo esc_html( $strings['fixerio_warning'] ); ?>
							</p>
							<p class="notice inline notice-error" id="service-error-<?php echo esc_attr( $service_id ); ?>" <?php echo ! $service['last_error'] ? 'style="display:none"' : ''; ?>>
							<?php if ( $service['last_error'] ) : ?>
								<?php echo esc_html( $service['last_error']['text'] ); ?> <i>(<?php echo esc_html( $service['last_error']['time'] ); ?>)</i>
							<?php endif; ?>
							</p>

						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>

		<div class="wcml-section-content-inner">
			<h4><?php echo esc_html( $strings['lifting_label'] ); ?></h4>
			<p><?php echo esc_html( $strings['lifting_details1'] ); ?></p>
			<input type="number" name="lifting_charge" value="<?php echo esc_attr( $settings['lifting_charge'] ?? '' ); ?>" step="any" style="width:64px" /> %
			<p><i><?php echo esc_html( sprintf( $strings['lifting_details2'], $services[ $settings['service'] ]['name'] ?? '' ) ); ?></i></p>
		</div>

		<div class="wcml-section-content-inner">

			<h4><?php echo esc_html( $strings['frequency'] ); ?></h4>

			<ul>
				<li>
					<input type="radio" id="update-frequency-daily" name="update-schedule" value="daily"
						   <?php echo 'daily' === $settings['schedule'] ? 'checked="checked"' : ''; ?>/>
					<label for="update-frequency-daily"><?php echo esc_html( $strings['daily'] ); ?></label>
				</li>

				<li>
					<input type="radio" id="update-frequency-hourly" name="update-schedule" value="hourly"
						   <?php echo 'hourly' === $settings['schedule'] ? 'checked="checked"' : ''; ?>/>
					<label for="update-frequency-hourly"><?php echo esc_html( $strings['hourly'] ); ?></label>
					<p class="notice inline notice-warning" <?php echo 'hourly' === $settings['schedule'] ? 'style="display:none"' : ''; ?>>
						<?php echo esc_html( $strings['daily_warning'] ); ?>
					</p>
				</li>

				<li>
					<input type="radio" id="update-frequency-weekly" name="update-schedule" value="weekly"
						   <?php echo 'weekly' === $settings['schedule'] ? 'checked="checked"' : ''; ?> />
					<label for="update-frequency-weekly"><?php echo esc_html( $strings['weekly'] ); ?></label>
					<select name="update-weekly-day"
							<?php echo 'weekly' !== $settings['schedule'] ? 'disabled' : ''; ?>>
						<?php foreach ( range( 0, 6 ) as $i ) : ?>
							<option value="<?php echo esc_attr( (string) $i ); ?>"<?php echo (int) $settings['week_day'] === $i ? ' selected="selected"' : ''; ?>><?php echo esc_html( $get_weekday( $i ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</li>

				<li>
					<input type="radio" id="update-frequency-monthly" name="update-schedule" value="monthly"
						   <?php echo 'monthly' === $settings['schedule'] ? 'checked="checked"' : ''; ?> />
					<label for="update-frequency-monthly"><?php echo esc_html( $strings['monthly'] ); ?></label>
					<select name="update-monthly-day"
							<?php echo 'monthly' !== $settings['schedule'] ? 'disabled' : ''; ?>>
						<?php foreach ( range( 1, 31 ) as $i ) : ?>
							<?php  ?>
							<option value="<?php echo esc_attr( (string) $i ); ?>"<?php echo (int) $settings['month_day'] === $i ? ' selected="selected"' : ''; ?>><?php echo esc_html( (string) $i ); ?><?php echo 1 === $i ? 'st' : ( 2 === $i ? 'nd' : 'th' ); ?></option>
						<?php endforeach; ?>
					</select>
				</li>

				<li>
					<input type="radio" id="update-frequency-manual" name="update-schedule" value="manual"
						   <?php echo 'manual' === $settings['schedule'] ? 'checked="checked"' : ''; ?> />
					<label for="update-frequency-manual"><?php echo esc_html( $strings['manually'] ); ?></label>
				</li>
			</ul>
		</div>
	</div>
</div>
</div>
