<?php
?>
<select class="wcml-currencies">
	<?php foreach ( $active_currencies as $currency ) : ?>
		<option value="<?php echo esc_attr( $currency ); ?>" <?php echo $currency === $selected_currency ? 'selected="selected"' : ''; ?>><?php echo esc_html( $currency ); ?></option>
	<?php endforeach; ?>
</select>
