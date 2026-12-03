<?php
?>
<nav class="wcml-tabs wpml-tabs">
	<a class="nav-tab <?php echo esc_attr( $menu['translations']['active'] ); ?>" href="<?php echo esc_url( $menu['translations']['url'] ); ?>"><?php echo esc_html( $menu['translations']['title'] ); ?></a>

	<?php if ( $can_manage_options ) : ?>
		<a class="nav-tab <?php echo esc_attr( $menu['settings']['active'] ); ?>" href="<?php echo esc_url( $menu['settings']['url'] ); ?>"><?php echo esc_html( $menu['settings']['name'] ); ?></a>
	<?php endif; ?>
	<?php if ( $can_operate_options ) : ?>
		<a class="nav-tab <?php echo esc_attr( $menu['slugs']['active'] ); ?>" href="<?php echo esc_url( $menu['slugs']['url'] ); ?>"><?php echo esc_html( $menu['slugs']['name'] ); ?></a>
	<?php endif; ?>
	<?php if ( $can_manage_options ) : ?>
		<a class="nav-tab <?php echo esc_attr( $menu['status']['active'] ); ?>" href="<?php echo esc_url( $menu['status']['url'] ); ?>"><?php echo esc_html( $menu['status']['name'] ); ?></a>
		<?php if ( $menu['troubleshooting']['active'] ) : ?>
			<a class="nav-tab troubleshooting <?php echo esc_attr( $menu['troubleshooting']['active'] ); ?>" href="<?php echo esc_url( $menu['troubleshooting']['url'] ); ?>"><?php echo esc_html( $menu['troubleshooting']['name'] ); ?></a>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( $can_operate_options ) : ?>
		<a class="nav-tab <?php echo esc_attr( $menu['multi_currency']['active'] ); ?>" href="<?php echo esc_url( $menu['multi_currency']['url'] ); ?>"><?php echo esc_html( $menu['multi_currency']['name'] ); ?></a>
	<?php endif; ?>
</nav>
