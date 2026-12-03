<?php
?>
<div class="wcml-section wc-store-pages-section">
	<div class="wcml-section-header">
		<h3>
			<?php echo esc_html( $strings['store_pages'] ); ?>
			<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $strings['pages_trnsl'] ); ?>"></i>
		</h3>
	</div>
	<div class="wcml-section-content">
		<ul class="wcml-status-list">
			<?php if ( 'non_exist' === $miss_lang ) : ?>
				<li>
					<i class="otgs-ico-warning"></i>
					<?php echo esc_html( $strings['not_created'] ); ?>
				</li>
				<li>
					<a href="<?php echo esc_url( $install_link ); ?>"><?php echo esc_html( $strings['install'] ); ?></a>
				</li>
			<?php elseif ( $miss_lang ) : ?>
				<form method="post" action="<?php echo esc_url( $request_uri ); ?>">
					<?php wp_nonce_field( WCML_Store_Pages::NONCE_ACTION_CREATE_PAGES, WCML_Store_Pages::NONCE_FIELD ); ?>
					<input type="hidden" name="create_missing_pages" value="1"/>

					<?php if ( isset( $miss_lang['lang'] ) ) : ?>
						<li>
							<i class="otgs-ico-warning"></i>
							<?php echo esc_html( $strings['not_exist'] ); ?>
							<ul class="wcml-lang-list">
								<?php foreach ( $miss_lang['lang'] as $missed_lang ) : ?>
									<li>
										<span class="wpml-title-flag">
											<img src="<?php echo esc_url( $get_flag_url( $missed_lang['code'] ) ); ?>" alt="<?php echo esc_attr( $missed_lang['english_name'] ); ?>">
										</span>
										<?php echo esc_html( \WCML\functions\capitalizeFirst( $missed_lang['display_name'] ) ); ?>
									</li>
								<?php endforeach; ?>
							</ul>

							<button class="button-primary wpml-button base-btn aligncenter" type="submit" name="create_pages">
								<?php echo esc_html( $strings['create_transl'] ); ?>
							</button>
						</li>
					<?php endif; ?>

					<?php if ( isset( $miss_lang['in_progress'] ) ) : ?>
						<li>
							<i class="otgs-ico-in-progress"></i>
							<?php echo esc_html( $strings['translated_wpml'] ); ?>
							<ul class="wcml-lang-list">
								<?php foreach ( $miss_lang['in_progress'] as $in_progress_pages ) : ?>
									<li>
										<span class="wpml-title-flag"><?php echo esc_html( $in_progress_pages['page'] ); ?></span>
										<ul class="wcml-lang-list">
											<?php foreach ( $in_progress_pages['lang'] as $miss_in_progress ) : ?>
												<li>
													<span class="wpml-title-flag">
														<img src="<?php echo esc_url( $get_flag_url( $miss_in_progress['code'] ) ); ?>" alt="<?php echo esc_attr( $miss_in_progress['english_name'] ); ?>">
													</span>
													<?php echo esc_html( \WCML\functions\capitalizeFirst( $miss_in_progress['display_name'] ) ); ?>
												</li>
											<?php endforeach; ?>
										</ul>
									</li>
								<?php endforeach; ?>
							</ul>
						</li>
					<?php endif; ?>
				</form>
			<?php else : ?>
				<li>
					<i class="otgs-ico-ok"></i>
					<?php echo esc_html( $strings['translated'] ); ?>
				</li>
			<?php endif; ?>
		</ul>
	</div>
</div>
