<?php
?>
<span id="<?php echo esc_attr( $strings['step_id'] ); ?>">
<h1><?php echo esc_html( $strings['heading'] ); ?></h1>

<p><?php echo wp_kses_post( $strings['description_1'] ); ?></p>
<p><?php echo esc_html( $strings['description_2'] ); ?></p>

<?php if ( $attributes ) : ?>
	<ul class="no-bullets" >
	<?php foreach ( $attributes as $attribute ) : ?>
	<li>
		<label>
			<input type="hidden" name="attributes[<?php echo esc_attr( $attribute['name'] ); ?>]" value="0" />
			<input type="checkbox" name="attributes[<?php echo esc_attr( $attribute['name'] ); ?>]" value="1" <?php if ( $attribute['translated'] ) : ?>checked="checked"<?php endif; ?> />
			<?php echo esc_html( $attribute['label'] ); ?>
		</label>
	</li>
	<?php endforeach; ?>
	</ul>
<?php else : ?>
	<p><i><?php echo esc_html( $strings['no_attributes'] ); ?></i></p>
<?php endif; ?>

<p class="wcml-setup-actions step">
	<a href="<?php echo esc_url( $go_back_url ); ?>" class="go-back"><?php echo esc_html( $strings['go_back'] ); ?></a>
	<a href="<?php echo esc_url( $continue_url ); ?>" class="button button-large button-primary submit"><?php echo esc_html( $strings['continue'] ); ?></a>
</p>
</span>
