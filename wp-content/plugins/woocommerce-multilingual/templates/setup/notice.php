<?php
?>
<div id="wcml-setup-wizard" class="notice otgs-installer-notice otgs-installer-notice-wpml otgs-installer-notice-plugin-recommendation otgs-is-dismissible wcml-notice">
	<div class="otgs-installer-notice-content">
		<h2><?php echo esc_html( $text['prepare'] ); ?></h2>
		<p><?php echo wp_kses_post( $text['help'] ); ?></p>
		<div class="otgs-installer-notice-status">
			<a class="otgs-installer-notice-status-item otgs-installer-notice-status-item-btn" href="<?php echo esc_url( $setup_url ); ?>"><?php echo esc_html( $text['start'] ); ?></a>
		</div>
	</div>
</div>
