<?php
?>
<nav class="wcml-tabs wpml-tabs">
	<a class="nav-tab <?php echo esc_attr( $menu['multilingual']['active'] ); ?>" href="<?php echo esc_url( $menu['multilingual']['url'] ); ?>"><?php echo esc_html( $menu['multilingual']['title'] ); ?></a>
	<?php if ( $can_operate_options ) : ?>
		<a class="nav-tab <?php echo esc_attr( $menu['multi_currency']['active'] ); ?>" href="<?php echo esc_url( $menu['multi_currency']['url'] ); ?>"><?php echo esc_html( $menu['multi_currency']['name'] ); ?></a>
	<?php endif; ?>
</nav>
