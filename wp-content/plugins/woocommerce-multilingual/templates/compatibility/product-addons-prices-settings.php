<?php
?>
<table>
	<tr class="wcml_custom_prices hidden">
		<th><label><?php echo esc_html( $strings['label'] ); ?></label></th>
		<td>
			<fieldset>
			<label for="wcml_custom_prices_auto">
				<input type="radio" name="_wcml_custom_prices" id="wcml_custom_prices_auto" value="0" class="wcml_custom_prices_input" <?php echo ! $custom_prices_on ? 'checked="checked"' : ''; ?> />
				<?php echo esc_html( $strings['auto'] ); ?>
			</label>

			<br>

			<label for="wcml_custom_prices_manually">
				<input type="radio" name="_wcml_custom_prices" value="1" id="wcml_custom_prices_manually" class="wcml_custom_prices_input" <?php echo $custom_prices_on ? 'checked="checked"' : ''; ?> />
				<?php echo esc_html( $strings['manually'] ); ?>
			</label>

			<input type="hidden" name="_wcml_custom_prices_nonce" value="<?php echo esc_attr( $nonce ); ?>"/>
			</fieldset>
		</td>
	</tr>
</table>
