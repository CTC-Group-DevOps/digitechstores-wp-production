<?php
?>
<div class="wcml-section">
	<div class="wcml-section-header">
		<h3>
			<?php echo esc_html( $strings['status'] ); ?>
			<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $strings['depends'] ); ?>"></i>
		</h3>
	</div>
	<div class="wcml-section-content">
		<ul class="wcml-status-list wcml-plugins-status-list">
			<?php if ( $icl_version ) : ?>
				<li>
					<i class="otgs-ico-ok"></i>
					<?php echo wp_kses_post( sprintf( $strings['inst_active'], $strings['wpml'] ) ); ?>
				</li>
				<?php if ( $icl_setup ) : ?>
					<li>
						<i class="otgs-ico-ok"></i>
						<?php echo wp_kses_post( sprintf( $strings['is_setup'], $strings['wpml'] ) ); ?>
					</li>
				<?php else : ?>
					<li>
						<i class="otgs-ico-warning"></i>
						<?php echo wp_kses_post( sprintf( $strings['not_setup'], $strings['wpml'] ) ); ?>
					</li>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $st_version ) : ?>
				<li>
					<i class="otgs-ico-ok"></i>
					<?php echo wp_kses_post( sprintf( $strings['inst_active'], $strings['st'] ) ); ?>
				</li>
			<?php endif; ?>
			<?php if ( $wc ) : ?>
				<li>
					<i class="otgs-ico-ok"></i>
					<?php echo wp_kses_post( sprintf( $strings['inst_active'], $strings['wc'] ) ); ?>
				</li>
			<?php endif; ?>
		</ul>
	</div>
</div>
