<?php
?>
<div class="wrap wcml_trblsh">
	<?php if ( $visible['header'] ) : ?>
	<h2><?php echo esc_html( $header['title'] ); ?></h2>
	<div class="wcml_trbl_warning">
		<h3><?php echo esc_html( $header['warning'] ); ?></h3>
	</div>
	<?php endif; ?>
	<?php if ( $visible['status'] ) : ?>
	<div class="wcml_trbl_status">
			<h3><?php echo esc_html( $status['title'] ); ?></h3>
			<ul class="ul-square">
			<?php foreach ( $status['items'] as $status_item ) : ?>
				<li><?php echo wp_kses_post( $status_item ); ?></li>
			<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
		<?php if ( $visible['synchronize_data'] ) : ?>
		<div class="wcml_trbl_section">
			<h3><?php echo esc_html( $synchronize_data['title'] ); ?></h3>
			<ul>
				<li>
					<label>
						<input type="checkbox" id="wcml_sync_product_variations" />
						<?php echo esc_html( $synchronize_data['items']['variations'] ); ?>
					</label>
					<span class="counter"><?php echo wp_kses_post( $counter ); ?></span>
				</li>
				<?php if ( $synchronize_data['galleryEnable'] ) : ?>
					<li>
						<label>
							<input type="checkbox" id="wcml_sync_gallery_images" />
							<?php echo esc_html( $synchronize_data['items']['gallery'] ); ?>
						</label>
						<span class="counter"><?php echo wp_kses_post( $counter ); ?></span>
					</li>
				<?php endif; ?>
				<li>
					<label>
						<input type="checkbox" id="wcml_sync_categories" />
						<?php echo esc_html( $synchronize_data['items']['categoriesMetadata'] ); ?>
					</label>
					<span class="counter"><?php echo wp_kses_post( $counter ); ?></span>
				</li>
				<li>
					<label>
						<input type="checkbox" id="wcml_sync_stock" />
						<?php echo esc_html( $synchronize_data['items']['stock'] ); ?>
					</label>
					<span class="counter"><?php echo wp_kses_post( $counter ); ?></span>
				</li>
				<?php if ( $synchronize_data['copiedFieldsEnable'] ) : ?>
					<li>
						<label>
							<input type="checkbox" id="wcml_fix_copied_fields" />
							<?php echo esc_html( $synchronize_data['items']['copiedFields'] ); ?>
						</label>
						<span class="counter"><?php echo wp_kses_post( $counter ); ?></span>
					</li>
				<?php endif; ?>
			</ul>
		</div>
		<?php endif; ?>
		<?php if ( $visible['connect'] ) : ?>
		<div class="wcml_trbl_section">
			<h3><?php echo esc_html( $connect['title'] ); ?></h3>
			<ul>
				<li>
					<label>
						<input type="checkbox" id="wcml_fix_relationships" />
						<?php echo esc_html( $connect['items']['variations'] ); ?>
					</label>
					<span class="counter"><?php echo wp_kses_post( $counter ); ?></span>
				</li>
			</ul>
		</div>
		<?php endif; ?>
		<?php if ( $visible['taxonomies'] ) : ?>
		<div class="wcml_trbl_section">
			<h3><?php echo esc_html( $taxonomies['title'] ); ?></h3>
			<ul>
				<?php if ( $taxonomies['productTypeEnable'] ) : ?>
					<li>
						<label>
						<input type="checkbox" id="wcml_translate_product_type" />
						<?php echo esc_html( $taxonomies['items']['productType'] ); ?>
						</label>
						<span class="doing"><?php echo esc_html( $doing ); ?></span>
						<span class="done"><?php echo esc_html( $done ); ?></span>
					</li>
				<?php endif; ?>
				<li>
					<label>
							<input type="checkbox" id="wcml_duplicate_terms" <?php echo empty( $taxonomies['data']['attributes'] ) ? 'disabled="disabled"' : ''; ?> />
							<?php echo esc_html( $taxonomies['items']['attributes'] ); ?>
							<select id="attr_to_duplicate" <?php echo empty( $taxonomies['data']['attributes'] ) ? 'disabled="disabled"' : ''; ?> >
								<?php if ( empty( $taxonomies['data']['attributes'] ) ) : ?>
									<option value="0" ><?php echo esc_html( $taxonomies['data']['none'] ); ?></option>
								<?php endif; ?>
								<?php  ?>
								<?php foreach ( $taxonomies['data']['attributes'] as $product_taxonomy ) : ?>
									<?php
									$attribute_label = $product_taxonomy->labels->name;
									$attribute_label = function_exists( 'mb_strtoupper' )
										? mb_strtoupper( mb_substr( $attribute_label, 0, 1 ) ) . mb_strtolower( mb_substr( $attribute_label, 1 ) )
										: ucfirst( strtolower( $attribute_label ) );
									?>
									<option value="<?php echo esc_attr( $product_taxonomy->tax_key ); ?>">
										<?php echo esc_html( $attribute_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
					</label>
					<span class="counter"><?php echo wp_kses_post( $counter ); ?></span>
				</li>
				<li><?php echo wp_kses_post( $taxonomies['link'] ); ?></li>
			</ul>
		</div>
		<?php endif; ?>
		<?php if ( $visible['reviews'] && $reviews['reviewsEnable'] ) : ?>
			<div class="wcml_trbl_section">
				<h3><?php echo esc_html( $reviews['title'] ); ?></h3>
				<ul>
					<li>
						<label>
							<input type="checkbox" id="register_reviews_in_st" />
							<?php echo esc_html( $reviews['items']['register'] ); ?>
						</label>
						<span class="doing"><?php echo esc_html( $doing ); ?></span>
						<span class="done"><?php echo esc_html( $done ); ?></span>
					</li>
					<li><?php echo wp_kses_post( $reviews['link'] ); ?></li>
				</ul>
			</div>
		<?php endif; ?>
		<?php if ( $visible['cleanup'] ) : ?>
		<div class="wcml_trbl_section">
			<h3><?php echo esc_html( $cleanup['title'] ); ?></h3>
			<ul>
				<li>
					<label>
							<input type="checkbox" id="wcml_sync_deleted_meta" />
							<?php echo esc_html( $cleanup['items']['orphanedMeta'] ); ?>
					</label>
					<span class="counter"><?php echo wp_kses_post( $counter ); ?></span>
				</li>
			</ul>
		</div>
		<?php endif; ?>
		<?php if ( $visible['run'] ) : ?>
		<div class="wcml_trbl_action">
			<button type="button" class="button-primary wpml-button base-btn" id="wcml_trbl_run"><?php echo esc_html( $run['start'] ); ?></button>
			<span class="spinner"></span>
		</div>
		<div class="wcml_trbl_warning wcml_trbl_error">
		<h3><?php echo esc_html( $error ); ?></h3>
	</div>
		<div>
			<ul>
				<li>
					<?php  ?>
					<?php wp_nonce_field( 'trbl_sync_variations', 'trbl_sync_variations_nonce' ); ?>
					<?php wp_nonce_field( 'trbl_gallery_images', 'trbl_gallery_images_nonce' ); ?>
					<?php wp_nonce_field( 'trbl_sync_categories', 'trbl_sync_categories_nonce' ); ?>
					<?php wp_nonce_field( 'trbl_product_type_terms', 'trbl_product_type_terms_nonce' ); ?>
					<?php wp_nonce_field( 'trbl_duplicate_terms', 'trbl_duplicate_terms_nonce' ); ?>
					<?php wp_nonce_field( 'trbl_sync_stock', 'trbl_sync_stock_nonce' ); ?>
					<?php wp_nonce_field( 'fix_relationships', 'fix_relationships_nonce' ); ?>
					<?php wp_nonce_field( 'sync_deleted_meta', 'sync_deleted_meta_nonce' ); ?>
					<?php wp_nonce_field( 'register_reviews_in_st', 'register_reviews_in_st_nonce' ); ?>
					<?php if ( $synchronize_data['copiedFieldsEnable'] ) : ?>
						<?php wp_nonce_field( 'trbl_copied_fields', 'trbl_copied_fields_nonce' ); ?>
					<?php endif; ?>
				</li>
			</ul>
	</div>
		<?php endif; ?>
		<?php if ( $visible['settings'] ) : ?>
		<div class="wcml_trbl_status">
	  <h3><?php echo esc_html( $settings['title'] ); ?></h3>
			<textarea style="font-size:12px;width:100%;margin-bottom:10px" wrap="off" rows="16" readonly="readonly"><?php echo esc_html( $settings['data'] ); ?></textarea>
		</div>
		<?php endif; ?>
</div>
