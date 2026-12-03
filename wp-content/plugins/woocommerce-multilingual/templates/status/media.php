<?php
?>
<div class="wcml-section">
	<div class="wcml-section-header">
		<h3>
			<?php echo esc_html( $strings['heading'] ); ?>
			<i class="otgs-ico-help wcml-tip" data-tip="<?php echo esc_attr( $strings['media_tip'] ); ?>"></i>
		</h3>
	</div>
	<div class="wcml-section-content">
		<ul class="wcml-status-list wcml-plugins-status-list">
			<li>
				<?php if ( $media_translation_active ) : ?>
					<i class="otgs-ico-ok"></i>
					<?php echo wp_kses_post( $strings['using_media_translation'] ); ?>
				<?php else : ?>
					<i class="otgs-ico-help"></i>
					<?php echo wp_kses_post( $strings['not_using_media_translation'] ); ?>
					<p class="description"><?php echo esc_html( $strings['why_use_media_translation'] ); ?></p>
				<?php endif; ?>
			</li>
		</ul>
	</div>
</div>
