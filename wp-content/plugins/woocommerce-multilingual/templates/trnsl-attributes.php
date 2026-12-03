<?php
?>
<?php if ( $edit_mode ) : ?>
	<div class="wcml-is-translatable-attr-block" style="display: none">
		<table>
			<tr class="form-field">
				<th scope="row" valign="top">
					<label for="wcml-is-translatable-attr"><?php echo esc_html( $strings['label'] ); ?></label>
				</th>
				<td>
					<input name="wcml-is-translatable-attr" id="wcml-is-translatable-attr" type="checkbox" value="1" <?php echo $checked ? ' checked="checked" ' : ''; ?> />
					<p class="description"><?php echo esc_html( $strings['description'] ); ?></p>
				</td>
			</tr>
		</table>
	</div>
	<input type="hidden" id="wcml-is-translatable-attr-notice" value="<?php echo esc_attr( $strings['notice'] ); ?>" />
<?php else : ?>
	<div class="wcml-is-translatable-attr-block" style="display: none">
		<div class="form-field">
			<label for="wcml-is-translatable-attr">
				<input name="wcml-is-translatable-attr" id="wcml-is-translatable-attr" type="checkbox" value="1" <?php echo $checked ? ' checked="checked" ' : ''; ?> />
				<?php echo esc_html( $strings['label'] ); ?>
			</label>
			<p class="description"><?php echo esc_html( $strings['description'] ); ?></p>
		</div>
	</div>
<?php endif; ?>
