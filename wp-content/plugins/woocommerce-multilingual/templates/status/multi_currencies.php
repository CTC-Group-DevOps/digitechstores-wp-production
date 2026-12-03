<?php
?>
<div class="wcml-section">
	<div class="wcml-section-header">
		<h3>
			<?php echo esc_html( $strings['mc_missing'] ); ?>
		</h3>
	</div>
	<div class="wcml-section-content">
		<ul class="wcml-status-list">
			<li>
				<?php if ( ! $mc_enabled ) : ?>
					<i><?php echo esc_html( $strings['not_enabled'] ); ?></i>
				<?php elseif ( '' === $sec_currencies ) : ?>
					<i class="otgs-ico-warning"></i>
					<?php echo esc_html( $strings['no_secondary'] ); ?>

					<p>
						<a class="button-secondary aligncenter wpml-button base-btn wpml-button--outlined" href="<?php echo esc_url( $add_cur_link ); ?>">
							<?php echo esc_html( $strings['add_cur'] ); ?>
						</a>
					</p>

				<?php else : ?>
					<i class="otgs-ico-ok"></i>
					<?php echo esc_html( sprintf( $strings['sec_currencies'], $sec_currencies ) ); ?>
				<?php endif; ?>
			</li>
		</ul>
	</div>
</div>
