<?php
?>
<style>
    .wcml-directory-page  { background: #fff; border: 1px solid #c3c4c7; padding: 20px 24px; font-size: 13px; color: #1d2327; margin-bottom: 1rem; }
    .wcml-directory-page h2 { font-size: 1.2em; font-weight: 600; margin: 0 0 14px; padding-bottom: 8px; border-bottom: 1px solid #e5e7eb; }
    .wcml-directory-card  { border: 1px solid #c3c4c7; background: #f6f7f7; padding: 1rem; margin-bottom: 1rem; }
    .wcml-directory-card:last-child { margin-bottom: 0; }
    .wcml-directory-card h3 { font-size: 1em; font-weight: 600; margin: 0 0 4px; }
    .wcml-directory-card p  { color: #50575e; margin: 0 0 12px; }
    .wcml-directory-intro   { color: #50575e; margin-bottom: 1rem; }
</style>

<p class="wcml-directory-intro"><?php echo esc_html( $intro ); ?></p>

<?php foreach ( $sections as $section ) : ?>
	<div class="wcml-directory-page">
		<h2><?php echo esc_html( $section['title'] ); ?></h2>
		<?php foreach ( $section['items'] as $item ) : ?>
			<div class="wcml-directory-card">
				<h3><?php echo esc_html( $item['title'] ); ?></h3>
				<p><?php echo esc_html( $item['description'] ); ?></p>
				<?php if ( $item['url'] ) : ?>
					<a href="<?php echo esc_url( $item['url'] ); ?>" class="button button-secondary"><?php echo esc_html( $item['label'] ); ?></a>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
<?php endforeach; ?>
