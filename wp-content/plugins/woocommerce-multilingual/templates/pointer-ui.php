<?php
?>
<div class="wcml-pointer-block" data-selector="<?php echo esc_attr( $selector ); ?>" data-insert-method="<?php echo esc_attr( $insert_method ); ?>" style="display:none;">
	<a id="wcml-pointer-target-<?php echo esc_attr( $pointer ); ?>" href="javascript:void(0)" class="otgs-ico-wpml wcml-pointer-link"
		data-wcml-open-pointer="wcml-pointer-<?php echo esc_attr( $pointer ); ?>" title="<?php echo esc_attr( $description['trnsl_title'] ); ?>"><?php echo esc_html( $description['trnsl_title'] ); ?></a>

	<div id="wcml-pointer-<?php echo esc_attr( $pointer ); ?>" style="display:none;">
		<div class="wcml-pointer-inner">
			<p class="wcml-information-paragraph">
				<?php echo wp_kses_post( $description['content'] ); ?>
			</p>
			<?php if ( $description['doc_link'] ) : ?>
				<p class="wcml-information-link">
					<a class="wcml-external-link" href="<?php echo esc_url( $description['doc_link'] ); ?>" target="_blank">
						<?php echo esc_html( $description['doc_link_text'] ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
	</div>
</div>
