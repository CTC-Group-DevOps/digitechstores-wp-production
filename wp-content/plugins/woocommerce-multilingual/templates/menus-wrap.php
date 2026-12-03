<?php
?>
<div class="wrap">
	<h1><?php echo esc_html( $strings['title'] ); ?></h1>

	<?php if ( $is_bonded ) : ?>
		<?php  ?>
	<?php elseif ( $is_standalone ) : ?>
		<?php include __DIR__ . '/nav-menus-standalone.php'; ?>
	<?php elseif ( $set_up_wizard_run ) : ?>
		<?php include __DIR__ . '/nav-menus-full.php'; ?>
	<?php else : ?>
		<nav class="wcml-tabs wpml-tabs"></nav>
	<?php endif; ?>

	<div class="wcml-wrap">
	<?php $show_content(); ?>
	</div>
</div>
