<?php wp_nonce_field( 'wccc_save_meta', 'wccc_meta_nonce' ); ?>

<?php
global $post;

// vars
$groups = get_post_meta( $post->ID, 'wccc_rule', true );

// A condition set names conditions; a content block applies content to them.
$is_condition_set = isset( $post->post_type ) && WCCC_Condition_Sets::POST_TYPE === $post->post_type;


// at lease 1 location rule
if ( empty( $groups ) ) {
	$groups = WCCC_Condition_Sets::default_rules();
}
?>

<div class="wccc-rules-builder woocommerce_options_panel">

    <div class="label">
        <h4><?php esc_html_e( "Rules", 'wc_conditional_content' ); ?></h4>
        <p class="description"><?php echo esc_html( $is_condition_set ? __( 'Create the rules this set matches.', 'wc_conditional_content' ) : __( "Create a set of rules to determine when the content defined above will be displayed.", 'wc_conditional_content' ) ); ?></p>
    </div>

    <div id="wccc-rules-groups">
        <div class="wccc-rule-group-target">
			<?php if ( is_array( $groups ) ): ?>
			<?php
			$group_counter = 0;
			foreach ( $groups as $group_id => $group ):
				if ( empty( $group_id ) ) {
					$group_id = 'group' . $group_id;
				}
				?>

                <div class="wccc-rule-group-container" data-groupid="<?php echo esc_attr($group_id); ?>">
                    <div class="wccc-rule-group-header">
						<?php if ( $group_counter == 0 ): ?>
                            <h4><?php echo esc_html( $is_condition_set ? __( 'This set matches when these conditions are met:', 'wc_conditional_content' ) : __( 'Apply this content when these conditions are matched:', 'wc_conditional_content' ) ); ?></h4>
						<?php else: ?>
                            <h4><?php esc_html_e( 'or when these conditions are matched', 'wc_conditional_content' ); ?></h4>
						<?php endif; ?>
                        <a href="#"
                           class="wccc-remove-rule-group button"><?php esc_html_e( 'Remove', 'wc_conditional_content' ); ?></a>
                    </div>
					<?php if ( is_array( $group ) ): ?>
                        <table class="wccc-rules" data-groupid="<?php echo esc_attr($group_id); ?>">
                            <tbody>
							<?php
							foreach ( $group as $rule_id => $rule ) :
								if ( empty( $rule_id ) ) {
									$rule_id = 'rule' . $rule_id;
								}
								?>
                                <tr data-ruleid="<?php echo esc_attr($rule_id); ?>" class="wccc-rule">
                                    <td class="rule-type"><?php
										// allow custom location rules; a set keeps a hidden type only on a row that uses it
										$types = WCCC_Condition_Sets::rule_types_for( $post->post_type, $rule['rule_type'] ?? '' );

										// a stored type that is not available stays selected, so a save keeps the rule
										$stored_type = $rule['rule_type'] ?? '';
										if ( is_string( $stored_type ) && preg_match( '/^[A-Za-z0-9_]+$/', $stored_type ) && ! WC_Conditional_Content_Admin_Controller::rule_type_is_available( $stored_type ) ) {
											/* translators: %s: rule type slug */
											$types = array( '' => array( $stored_type => esc_html( sprintf( __( '%s (unavailable)', 'wc_conditional_content' ), $stored_type ) ) ) ) + $types;
										}

										// create field
										$args = [
											'input'   => 'select',
											'name'    => 'wccc_rule[' . $group_id . '][' . $rule_id . '][rule_type]',
											'class'   => 'rule_type',
											'choices' => $types,
										];

										WC_Conditional_Content_Input_Builder::create_input_field( $args, $rule['rule_type'] ?? 'general_always');
										?>
                                    </td>

									<?php
									WC_Conditional_Content_Admin_Controller::instance()->ajax_render_rule_choice( [
										'group_id'  => $group_id,
										'rule_id'   => $rule_id,
										'rule_type' => $rule['rule_type'] ?? 'general_always',
										'condition' => $rule['condition'] ?? false,
										'operator'  => $rule['operator'] ?? false
									] );
									?>
                                    <td class="loading" colspan="2"
                                        style="display:none;"><?php esc_html_e( 'Loading...', 'wc_conditional_content' ); ?></td>
                                    <td class="add">
                                        <a href="#"
                                           class="wccc-add-rule button"><?php esc_html_e( "and", 'wc_conditional_content' ); ?></a>
                                    </td>
                                    <td class="remove">
                                        <div>
                                            <a href="#" class="wccc-remove-rule wccc-button-remove"
                                               title="<?php esc_attr_e( 'Remove condition', 'wc_conditional_content' ); ?>"><?php esc_html_e( 'remove', 'wc_conditional_content' ); ?></a>
                                        </div>
                                    </td>
                                </tr>
							<?php endforeach; ?>
                            </tbody>
                        </table>
					<?php endif; ?>
                </div>
				<?php $group_counter ++; ?>
			<?php endforeach; ?>
        </div>

        <button class="button button-primary wccc-add-rule-group"
                title="<?php esc_attr_e( 'Add a set of conditions', 'wc_conditional_content' ); ?>"><?php esc_html_e( "Add Rule Set", 'wc_conditional_content' ); ?></button>
		<?php endif; ?>
    </div>
</div>

<script type="text/template" id="wccc-rule-template">
	<?php include 'metabox-rules-rule-template.php'; ?>
</script>
