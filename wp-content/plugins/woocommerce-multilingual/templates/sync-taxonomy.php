<?php
?>
<div class="icl_tt_main_bottom" style="display: none;">
	<br/>
	<?php if ( $attribute_taxonomies ) : ?>
		<form id="wcml_tt_sync_variations" method="post">
			<input type="hidden" name="action" value="wcml_sync_product_variations" />
			<?php  ?>
			<input type="hidden" id="warn_title" value="" />
			<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>" />
			<?php wp_nonce_field( 'wcml_sync_product_variations', 'wcml_nonce', false ); ?>
			<input type="hidden" name="last_post_id" value="" />
			<input type="hidden" name="languages_processed" value="0" />
			<?php  ?>
			<div id="wcml_tt_sync_assignment" style="" >
				<p>
					<input class="wpml-button base-btn" type="submit" value="<?php echo esc_attr( $strings['sync_update'] ); ?>" />
					<img src="<?php echo esc_url( $loader_url ); ?>" alt="loading" height="16" width="16" class="wcml_tt_spinner" />
				</p>
				<span class="errors icl_error_text"></span>
			</div>
			<div class="wcml_tt_sycn_preview"></div>
		</form>

		<div id="wcml_tt_sync_desc" style="<?php echo esc_attr( $display_attr ); ?>">
			<p><?php echo esc_html( $strings['auto_generate'] ); ?></p>
			<?php  ?>
			<?php if ( false !== $vars_to_create ) : ?>
				<p>
					<?php echo esc_html( sprintf( $strings['vars_to_create'], $vars_to_create ) ); ?>
				</p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<form id="wcml_tt_sync_assignment" style="<?php echo esc_attr( $display_tax ); ?>" data-sync="<?php echo $display_tax ? '0' : '1'; ?>">
			<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>"/>
			<?php wp_nonce_field( 'wcml_sync_taxonomies_in_content_preview', 'wcml_sync_taxonomies_in_content_preview_nonce', false ); ?>
			<p>
				<input class="wpml-button base-btn" type="submit" value="<?php echo esc_attr( sprintf( $strings['sync_in_cont'], $tax_name ) ); ?>"/>
				<img src="<?php echo esc_url( $loader_url ); ?>" alt="loading" height="16" width="16" class="wcml_tt_spinner"/>
			</p>
			<span class="errors icl_error_text"></span>
		</form>
		<div id="wcml_tt_sync_preview"></div>


		<p id="wcml_tt_sync_desc" style="<?php echo esc_attr( $display_tax ); ?>">
			<?php echo wp_kses_post( sprintf( $strings['auto_apply'], $tax_singular_name ) ); ?>
		</p>
	<?php endif; ?>
</div>
