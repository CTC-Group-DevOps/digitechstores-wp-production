<?php
?>

<span id="<?php echo esc_attr( $strings['step_id'] ); ?>">
<h1><?php echo esc_html( $strings['heading'] ); ?></h1>

<div><?php echo esc_html( $strings['description']['title'] ); ?></div>
<ul>
	<li><?php echo esc_html( $strings['description']['step1'] ); ?></li>
	<li><?php echo esc_html( $strings['description']['step2'] ); ?></li>
	<li><?php echo esc_html( $strings['description']['step3'] ); ?></li>
	<li><?php echo esc_html( $strings['description']['step4'] ); ?></li>
</ul>

<p class="wcml-setup-actions step">
	<a href="<?php echo esc_url( $later_url ); ?>" class="setup_later"><?php echo esc_html( $strings['later'] ); ?></a>
	<a href="<?php echo esc_url( $continue_url ); ?>" class="button button-primary button-large"><?php echo esc_html( $strings['continue'] ); ?></a>
</p>
</span>
