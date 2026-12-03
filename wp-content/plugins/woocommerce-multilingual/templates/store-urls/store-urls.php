<?php
?>
<div>
	<p><?php echo esc_html( $strings['notice'] ); ?></p>
	<p><?php echo wp_kses_post( $strings['notice_defaults'] ); ?></p>
</div>
<table class="widefat wpml-list-table wp-list-table striped" cellspacing="0">
	<thead>
		<tr>
			<th scope="col"><?php echo esc_html( $strings['slug_type'] ); ?></th>
			<th scope="col" id="date" class="wpml-col-url">
				<?php echo esc_html( $strings['orig_slug'] ); ?>
			</th>
			<th scope="col" class="wpml-col-languages">
				<?php foreach ( $data['flags'] as $flag ) : ?>
					<span title="<?php echo esc_attr( $flag['name'] ); ?>">
							<img src="<?php echo esc_url( $flag['flag_url'] ); ?>"  alt="<?php echo esc_attr( $flag['name'] ); ?>"/>
						</span>
				<?php endforeach; ?>
			</th>
		</tr>
	</thead>
	<tbody>
		<?php
		$rows = [
			[ 'label' => $strings['shop'], 'base' => $shop_base ],
			[ 'label' => $strings['product'], 'base' => $product_base ],
			[ 'label' => $strings['category'], 'base' => $cat_base ],
			[ 'label' => $strings['tag'], 'base' => $tag_base ],
			[ 'label' => $strings['attr'], 'base' => $attr_base ],
		];
		foreach ( $endpoints_base as $endpoint ) {
			$rows[] = [ 'label' => sprintf( $strings['endpoint'], $endpoint['key'] ), 'base' => $endpoint ];
		}
		foreach ( $attribute_slugs as $slug ) {
			$rows[] = [ 'label' => sprintf( $strings['attribute_slug'], $slug['label'] ), 'base' => $slug ];
		}
		foreach ( $rows as $row ) :
			?>
		<tr>
			<td>
				<strong>
					<?php echo esc_html( $row['label'] ); ?>
				</strong>
			</td>

			<td class="wpml-col-url">
				<img src="<?php echo esc_url( $row['base']['flag'] ); ?>" />
				<strong><?php echo esc_html( $row['base']['orig_value'] ); ?></strong>
			</td>

			<td class="wpml-col-languages">
				<?php $row['base']['statuses']->show(); ?>
			</td>
		</tr>
		<?php endforeach; ?>
	</tbody>
</table>


<?php
wp_nonce_field( 'wcml_edit_base', 'wcml_edit_base_nonce' );
wp_nonce_field( 'wcml_update_base_translation', 'wcml_update_base_nonce' );
