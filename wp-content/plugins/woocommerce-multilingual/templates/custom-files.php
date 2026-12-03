<?php
?>
<?php if ( $is_variation ) : ?>
	<tr><td>
<?php endif; ?>

<div class="wcml-downloadable-options">

	<input type="checkbox" name="wcml_file_path_option[<?php echo esc_attr( (string) $product_id ); ?>]" id="wcml_file_path_option" <?php echo $sync_custom ? ' checked="checked"' : ''; ?> />
	<label for="wcml_file_path_option"><?php echo esc_html( $strings['use_custom'] ); ?></label>

	<ul <?php echo empty( $sync_custom ) ? ' style="display: none"' : ''; ?>>
		<li>
			<input type="radio" name="wcml_file_path_sync[<?php echo esc_attr( (string) $product_id ); ?>]" value="auto"
					<?php echo 'auto' == $sync_custom || empty( $sync_custom ) ? ' checked="checked"' : ''; ?> id="wcml_file_path_sync_auto" />
			<label for="wcml_file_path_sync_auto"><?php echo esc_html( $strings['use_same'] ); ?></label>
		</li>
		<li>
			<input type="radio" name="wcml_file_path_sync[<?php echo esc_attr( (string) $product_id ); ?>]" value="self"
					<?php echo 'self' == $sync_custom ? ' checked="checked"' : ''; ?> id="wcml_file_path_sync_self" />
			<label for="wcml_file_path_sync_self"><?php echo esc_html( $strings['separate'] ); ?></label>
		</li>
	</ul>
	<p></p>
	<?php wp_nonce_field( 'wcml_save_files_option', 'wcml_save_files_option_nonce' ); ?>
</div>

<?php if ( $is_variation ) : ?>
	</td></tr>
<?php endif; ?>
