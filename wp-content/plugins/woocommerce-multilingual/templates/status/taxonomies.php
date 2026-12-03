<?php
?>
<div class="wcml-section wc-missing-translation-section">
	<div class="wcml-section-header">
		<h3>
			<?php echo esc_html( $strings['tax_missing'] ); ?>
			<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $strings['run_site'] ); ?>"></i>
		</h3>
	</div>
	<div class="wcml-section-content js-tax-translation">
		<ul class="wcml-status-list wcml-tax-translation-list">
			<?php foreach ( $taxonomies as $taxonomy_status ) : ?>
				<li class="js-tax-translation-<?php echo esc_attr( $taxonomy_status['tax'] ); ?>">
					<?php if ( $taxonomy_status['untranslated'] ) : ?>
						<?php if ( $taxonomy_status['fully_trans'] ) : ?>
							<i class="otgs-ico-ok"></i>
							<?php echo esc_html( sprintf( $strings['not_req_trnsl'], $taxonomy_status['name'] ) ); ?>
						<?php else : ?>
							<i class="otgs-ico-warning"></i>
							<?php if ( 1 === (int) $taxonomy_status['untranslated'] ) : ?>
								<?php echo esc_html( sprintf( $strings['miss_trnsl_one'], $taxonomy_status['untranslated'], $taxonomy_status['name_singular'] ) ); ?>
							<?php else : ?>
								<?php echo esc_html( sprintf( $strings['miss_trnsl_more'], $taxonomy_status['untranslated'], $taxonomy_status['name'] ) ); ?>
							<?php endif; ?>
							<a class="button button-secondary button-small wpml-button base-btn wpml-button--outlined" href="<?php echo esc_url( $taxonomy_status['url'] ); ?>">
								<?php echo esc_html( sprintf( $strings['trnsl'], $taxonomy_status['name'] ) ); ?>
							</a>
						<?php endif; ?>
					<?php else : ?>
						<i class="otgs-ico-ok"></i>
						<?php echo esc_html( sprintf( $strings['all_trnsl'], $taxonomy_status['name'] ) ); ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
			<?php if ( ! $taxonomies ) : ?>
				<li>
					<i class="otgs-ico-ok"></i>
					<?php echo esc_html( $strings['not_to_trnsl'] ); ?>
				</li>
			<?php endif; ?>
		</ul>
		<span><?php echo wp_kses_post( $strings['conf_warning'] ); ?></span>
	</div>
</div>
