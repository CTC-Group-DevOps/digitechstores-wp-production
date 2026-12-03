<?php
?>
<div class="wcml-dialog hidden" id="wcml-edit-base-slug-<?php echo esc_attr( $original_base ); ?>-<?php echo esc_attr( $language ); ?>" title="<?php echo esc_attr( $data['label_name'] ); ?>">
	<form class="wcml-slug-dialog" >

		<h3 class="wpml-header-original"><?php echo esc_html( $strings['orig'] ); ?>:
				<span class="wpml-title-flag">
					<img src="<?php echo esc_url( $orig_flag_url ); ?>" alt="<?php echo esc_attr( $orig_display_name ); ?>"/>
				</span>
			<strong><?php echo esc_html( $orig_display_name ); ?></strong>
		</h3>

		<h3 class="wpml-header-translation"><?php echo esc_html( $strings['trnsl_to'] ); ?>:
				<span class="wpml-title-flag">
					<img src="<?php echo esc_url( $trnsl_flag_url ); ?>" alt="<?php echo esc_attr( $trnsl_display_name ); ?>"/>
				</span>
			<strong><?php echo esc_html( $trnsl_display_name ); ?></strong>
		</h3>

		<div class="wpml-form-row">
			<input readonly id="base-original" class="original_value" value="<?php echo esc_attr( $data['original_base_value'] ); ?>"
				   type="text">

			<input id="base-translation"
				   class="translated_value"
				   name="base_translation" value="<?php echo esc_attr( $data['translated_base_value'] ); ?>" type="text"/>
		</div>

		<footer class="wpml-dialog-footer">
			<input type="button" class="cancel wcml-dialog-close-button wpml-dialog-close-button wcml_cancel_base alignleft"
				   value="<?php echo esc_attr( $strings['cancel'] ); ?>" />
			<input type="submit" class="wcml-dialog-close-button wpml-dialog-close-button button-primary wcml_save_base alignright"
				   value="<?php echo esc_attr( $strings['save'] ); ?>" data-base="<?php echo esc_attr( $original_base ); ?>" data-language="<?php echo esc_attr( $language ); ?>"/>
		</footer>
	</form>
</div>
