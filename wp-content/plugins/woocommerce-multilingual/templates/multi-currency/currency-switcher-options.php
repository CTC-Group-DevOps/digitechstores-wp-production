<?php
?>
<div class="wcml-section" id="currency-switcher" <?php echo ! $multi_currency_on ? 'style="display:none"' : ''; ?>>
	<div class="wcml-section-header">
		<h3><?php echo esc_html( $currency_switcher['headers']['main'] ); ?></h3>
		<p><?php echo esc_html( $currency_switcher['headers']['main_desc'] ); ?></p>
	</div>

	<div class="wcml-section-content">

		<div class="wcml-section-content-inner">
			<h4>
				<?php echo esc_html( $currency_switcher['headers']['order'] ); ?>
				<span style="display:none;" class="wcml_currencies_order_ajx_resp"></span>
			</h4>
			<p class="explanation-text"><?php echo esc_html( $currency_switcher['order_tip'] ); ?></p>
			<ul id="wcml_currencies_order" class="wcml-cs-currencies-order">
				<?php foreach ( $currency_switcher['order'] as $code ) : ?>
					<li class="wcml_currencies_order_<?php echo esc_attr( $code ); ?>" cur="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $wc_currencies[ $code ] ?? '' ); ?> (<?php echo esc_html( $get_currency_symbol( $code ) ); ?>)</li>
				<?php endforeach; ?>
			</ul>
			<input type="hidden" id="wcml_currencies_order_order_nonce" value="<?php echo esc_attr( $currency_switcher['order_nonce'] ); ?>"/>
		</div>

		<div class="wcml-section-content-inner">
			<h4><?php echo esc_html( $currency_switcher['headers']['additional_css'] ); ?></h4>
			<textarea class="large-text" name="currency_switcher_additional_css" rows="5"><?php echo esc_textarea( $currency_switcher['additional_css'] ); ?></textarea>
		</div>
	</div>
</div>

<div class="wcml-section" id="currency-switcher-widget" <?php echo ! $multi_currency_on ? 'style="display:none"' : ''; ?>>
	<div class="wcml-section-header">
		<h3><?php echo esc_html( $currency_switcher['headers']['widget'] ); ?></h3>
	</div>
	<div class="wcml-section-content wcml-section-content__widget">
		<div class="wcml-section-content-inner">
			<table class="wcml-cs-list" <?php echo empty( $currency_switcher['widget_currency_switchers'] ) ? ' style="display: none;" ' : ''; ?>>
				<thead>
					<tr>
						<th><?php echo esc_html( $currency_switcher['headers']['preview'] ); ?></th>
						<th><?php echo esc_html( $currency_switcher['headers']['position'] ); ?></th>
						<th><?php echo esc_html( $currency_switcher['headers']['actions'] ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $currency_switcher['widget_currency_switchers'] as $widget_currency_switcher ) : ?>
						<tr>
							<td class="wcml-cs-cell-preview">
								<div class="wcml-currency-preview-wrapper">
									<div id="wcml_curr_sel_preview" class="wcml-currency-preview <?php echo esc_attr( $widget_currency_switcher['id'] ); ?>">
										<?php $show_currency_switcher( $widget_currency_switcher['id'] ); ?>
									</div>
								</div>
							</td>
							<td class="wcml-cs-widget-name">
							   <?php echo esc_html( $widget_currency_switcher['name'] ); ?>
							</td>
							<td class="wcml-cs-actions">
								<a title="<?php echo esc_attr( $currency_switcher['headers']['edit'] ); ?>"
								   class="edit_currency_switcher js-wcml-cs-dialog-trigger"
								   data-switcher="<?php echo esc_attr( $widget_currency_switcher['id'] ); ?>"
								   data-dialog="wcml_currency_switcher_options_<?php echo esc_attr( $widget_currency_switcher['id'] ); ?>"
								   data-content="wcml_currency_switcher_options_<?php echo esc_attr( $widget_currency_switcher['id'] ); ?>"
								   data-height="800" data-width="700">
									<i class="otgs-ico-edit"></i>
								</a>
								<a title="<?php echo esc_attr( $currency_switcher['headers']['delete'] ); ?>" class="delete_currency_switcher" data-switcher="<?php echo esc_attr( $widget_currency_switcher['id'] ); ?>" href="#">
									<i class="otgs-ico-delete" title="<?php echo esc_attr( $currency_switcher['headers']['delete'] ); ?>"></i>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
					<tr class="wcml-cs-empty-row" style="display: none">
						<td class="wcml-cs-cell-preview">
							<div class="wcml-currency-preview-wrapper">
								<div id="wcml_curr_sel_preview" class="wcml-currency-preview"></div>
							</div>
						</td>
						<td class="wcml-cs-widget-name">
						</td>
						<td class="wcml-cs-actions">
							<a title="<?php echo esc_attr( $currency_switcher['headers']['edit'] ); ?>"
							   class="edit_currency_switcher js-wcml-cs-dialog-trigger"
							   data-switcher=""
							   data-dialog=""
							   data-content=""
							   data-height="800" data-width="700">
								<i class="otgs-ico-edit"></i>
							</a>
							<a title="<?php echo esc_attr( $currency_switcher['headers']['delete'] ); ?>" class="delete_currency_switcher" data-switcher="" href="#">
								<i class="otgs-ico-delete" title="<?php echo esc_attr( $currency_switcher['headers']['delete'] ); ?>"></i>
							</a>
						</td>
					</tr>
				</tbody>
			</table>
			<div class="tablenav top clearfix">
				<?php if ( 'none' === $currency_switcher['widget_areas_status'] ) : ?>
					<?php echo wp_kses_post( $currency_switcher['headers']['no_sidebar'] ); ?>
				<?php else : ?>
				<?php  ?>
				<button type="button" class="button button-secondary alignright wcml_add_cs_sidebar js-wcml-cs-dialog-trigger"
						data-switcher="new_widget"
						data-dialog="wcml_currency_switcher_options_new_widget"
						data-content="wcml_currency_switcher_options_new_widget"
						data-height="800" data-width="700"
						<?php echo 'available' !== $currency_switcher['widget_areas_status'] ? 'style="display: none;"' : ''; ?>
				>
					<i class="otgs-ico-add otgs-ico-sm"></i>
					<?php echo esc_html( $currency_switcher['headers']['add_widget'] ); ?>
				</button>
				<span class="wcml-cs-sidebars-full" <?php echo 'all_used' !== $currency_switcher['widget_areas_status'] ? 'style="display: none;"' : ''; ?>>
					<?php echo wp_kses_post( $currency_switcher['headers']['sidebars_full'] ); ?>
				</span>
				<?php endif; ?>
			</div>
			<input type="hidden" id="wcml_delete_currency_switcher_nonce" value="<?php echo esc_attr( $currency_switcher['delete_nonce'] ); ?>"/>
		</div>
	</div>
</div>

<div class="wcml-section" id="currency-switcher-product" <?php echo ! $multi_currency_on ? 'style="display:none"' : ''; ?>>
	<div class="wcml-section-header">
		<h3><?php echo esc_html( $currency_switcher['headers']['product_page'] ); ?></h3>
	</div>
	<div class="wcml-section-content">
		<div class="wcml-section-content-inner">
			<ul class="wcml_curr_visibility">
				<li>
					<label>
						<input type="checkbox" name="currency_switcher_product_visibility" value="1" <?php echo $currency_switcher['visibility_on'] ? 'checked="checked"' : ''; ?>>
						<?php echo esc_html( $currency_switcher['visibility_label'] ); ?>
					</label>
				</li>
			</ul>
			<div>
				<table class="wcml-cs-list" <?php echo ! $currency_switcher['visibility_on'] ? ' style="display:none" ' : ''; ?>>
					<thead>
						<tr>
							<th><?php echo esc_html( $currency_switcher['headers']['preview'] ); ?></th>
							<th><?php echo esc_html( $currency_switcher['headers']['action'] ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td class="wcml-cs-cell-preview">
								<div class="wcml-currency-preview-wrapper">
									<div id="wcml_curr_sel_preview" class="wcml-currency-preview product">
										<?php $show_currency_switcher( 'product' ); ?>
									</div>
								</div>
							</td>

							<td class="wcml-cs-actions">
								<a title="<?php echo esc_attr( $currency_switcher['headers']['edit'] ); ?>"
								   class="edit_currency_switcher js-wcml-cs-dialog-trigger"
								   data-switcher="product"
								   data-dialog="wcml_currency_switcher_options_product"
								   data-content="wcml_currency_switcher_options_product"
								   data-height="800" data-width="700">
									<i class="otgs-ico-edit"></i>
								</a>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>
	</div>
</div>
