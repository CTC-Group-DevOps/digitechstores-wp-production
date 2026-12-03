<?php
?>
<div class="wcml-section wc-products-section">
	<div class="wcml-section-header">
		<h3>
			<?php echo esc_html( $strings['products_missing'] ); ?>
		</h3>
	</div>
	<div class="wcml-section-content">
		<ul class="wcml-status-list wcml-plugins-status-list">
			<?php if ( ! $products ) : ?>
				<li>
					<i class="otgs-ico-ok"></i>
					<?php echo esc_html( $strings['not_to_trnsl'] ); ?>
				</li>
			<?php else : ?>
				<?php foreach ( $products as $product ) : ?>
					<li>
						<i class="otgs-ico-warning"></i>
						<span class="wpml-title-flag">
							<?php echo wp_kses_post( $product['flag'] ); ?>
						</span>
						<?php if ( 1 === (int) $product['count'] ) : ?>
							<?php echo esc_html( sprintf( $strings['miss_trnsl_one'], $product['count'], $product['display_name'] ) ); ?>
						<?php else : ?>
							<?php echo esc_html( sprintf( $strings['miss_trnsl_more'], $product['count'], $product['display_name'] ) ); ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>

				<p>
					<a class="button-secondary aligncenter wpml-button base-btn wpml-button--outlined" href="<?php echo esc_url( $trnsl_link ); ?>">
						<?php echo esc_html( $strings['transl'] ); ?>
					</a>
				</p>
			<?php endif; ?>
		</ul>
	</div>
</div>
