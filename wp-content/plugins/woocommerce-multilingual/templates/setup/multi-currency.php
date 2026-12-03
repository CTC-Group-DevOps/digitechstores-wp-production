<?php
?>
<span id="<?php echo esc_attr( $strings['step_id'] ); ?>">
<h1><?php echo esc_html( $strings['heading'] ); ?></h1>

<div><strong><?php echo esc_html( $strings['description'] ); ?></strong></div>

<ul>
	<li><?php echo esc_html( $strings['bullet1'] ); ?></li>
	<li><?php echo esc_html( $strings['bullet2'] ); ?></li>
	<li><?php echo esc_html( $strings['bullet3'] ); ?></li>
	<li><a target="_blank" class="wpml-external-link" rel="noopener" href="<?php echo esc_url( $documentation_url ); ?>"><?php echo esc_html( $strings['bullet4'] ); ?></a></li>
</ul>

<p class="wcml-setup-actions step">
	<a href="<?php echo esc_url( $go_back_url ); ?>" class="go-back"><?php echo esc_html( $strings['go_back'] ); ?></a>
	<a href="<?php echo esc_url( $continue_url_multicurrency_on ); ?>" class="button button-primary submit mc-enabled"><?php echo esc_html( $strings['enable'] ); ?></a>
	<a href="<?php echo esc_url( $continue_url_multicurrency_off ); ?>" class="button button-primary submit mc-disabled"><?php echo esc_html( $strings['continue'] ); ?></a>
</p>
</span>
