<?php
?>

<?php
foreach ( $active_languages as $language ) :
	$dialog_id = 'wcml-edit-base-slug-' . $base . '-' . $language['code'];

	if ( $language['code'] === $source_language ) :
		?>
		<span title="<?php echo esc_attr( $language['english_name'] ); ?>: <?php echo esc_attr( $strings['orig_lang'] ); ?>">
					<i class="otgs-ico-original"></i>
		</span>
	<?php else : ?>
		<?php $base_edit_dialog( $language['code'] )->show(); ?>

		<a class="js-wcml-dialog-trigger <?php echo $value ? '' : 'dis_base'; ?>" id="<?php echo esc_attr( $dialog_id ); ?>-link"
		   data-dialog="<?php echo esc_attr( $dialog_id ); ?>"
		   data-content="<?php echo esc_attr( $dialog_id ); ?>"  data-width="700" data-height="150"

			<?php if ( 'upd' === $language['status'] ) : ?>
				title="<?php echo esc_attr( $language['english_name'] ); ?>: <?php echo esc_attr( $strings['update'] ); ?>">
					<i class="otgs-ico-refresh"></i>
			<?php elseif ( 'add' === $language['status'] ) : ?>
				title="<?php echo esc_attr( $language['english_name'] ); ?>: <?php echo esc_attr( $strings['add'] ); ?>">
					<i class="otgs-ico-add"></i>
			<?php elseif ( 'edit' === $language['status'] ) : ?>
				title="<?php echo esc_attr( $language['english_name'] ); ?>: <?php echo esc_attr( $strings['edit'] ); ?>">
				<i class="otgs-ico-edit"></i>
			<?php endif; ?>
		</a>
	<?php endif; ?>
<?php endforeach; ?>
