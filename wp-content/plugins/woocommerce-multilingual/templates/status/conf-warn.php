<?php

if ( ! $xml_config_errors && ! $miss_slug_lang ) {
	return;
}
?>
<div class="wcml-section">
	<div class="wcml-section-header">
		<h3>
			<?php echo esc_html( $strings['conf'] ); ?>
		</h3>
	</div>
	<div class="wcml-section-content">
		<ul class="wcml-status-list">
			<?php if ( $miss_slug_lang ) : ?>
				<li>
					<i class="otgs-ico-warning"></i>
					<?php echo esc_html( $strings['base_not_trnsl'] ); ?>
					<ul class="wcml-lang-list">
						<?php foreach ( $miss_slug_lang as $miss_lang ) : ?>
							<li>
								<span class="wpml-title-flag">
									<img src="<?php echo esc_url( $get_flag_url( $miss_lang['code'] ) ); ?>" alt="<?php echo esc_attr( $miss_lang['english_name'] ); ?>" />
								</span>
								<?php echo esc_html( \WCML\functions\capitalizeFirst( $miss_lang['display_name'] ) ); ?>
							</li>
						<?php endforeach; ?>
					</ul>
					<a class="button-secondary wpml-button base-btn wpml-button--outlined" href="<?php echo esc_url( $slugs_tab ); ?>">
						<?php echo esc_html( $strings['trsl_urls'] ); ?>
					</a>
				</li>
			<?php endif; ?>

			<?php if ( $xml_config_errors ) : ?>
				<li class="wcml_xml_config_warnings">
					<i class="otgs-ico-warning"></i>
					<strong><?php echo esc_html( $strings['over_sett'] ); ?></strong>
					<p>
						<?php echo wp_kses_post( sprintf( $strings['check_conf'], $strings['cont_set'] ) ); ?>
					</p>
					<ul>
						<?php foreach ( $xml_config_errors as $config_error ) : ?>
							<li><?php echo wp_kses_post( $config_error ); ?></li>
						<?php endforeach; ?>
					</ul>
				</li>
			<?php endif; ?>
		</ul>
	</div>
</div>
