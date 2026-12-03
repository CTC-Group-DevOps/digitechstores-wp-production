<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACUI_MCP_Card{
	const DISMISS_META = 'acui_dismissed_mcp_card';

	function __construct(){
		add_action( 'acui_documentation_after_plugins_activated', array( $this, 'documentation' ) );
		add_action( 'acui_homepage_start', array( $this, 'card_import' ) );
		add_action( 'acui_export_start', array( $this, 'card_export' ) );
		add_action( 'acui_homepage_sidebar_info', array( $this, 'sidebar' ) );
		add_action( 'admin_post_acui_dismiss_mcp_card', array( $this, 'dismiss' ) );
	}

	static function addon_active(){
		return defined( 'ACUI_MCP_VERSION' );
	}

	static function adapter_active(){
		return class_exists( '\WP\MCP\Core\McpAdapter' );
	}

	function dismiss(){
		check_admin_referer( 'acui_dismiss_mcp_card' );

		if( !current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
			wp_die( __( 'You are not allowed to do this.', 'import-users-from-csv-with-meta' ) );

		update_user_meta( get_current_user_id(), self::DISMISS_META, time() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'tools.php?page=acui' ) );
		exit;
	}

	function card_import(){
		$this->card( 'homepage-mcp-card', __( 'Import users by asking your AI assistant', 'import-users-from-csv-with-meta' ), __( 'Check this CSV and tell me which users would be created', 'import-users-from-csv-with-meta' ) );
	}

	function card_export(){
		$this->card( 'export-mcp-card', __( 'Export users by asking your AI assistant', 'import-users-from-csv-with-meta' ), __( 'Export the customers registered this year with their phone', 'import-users-from-csv-with-meta' ) );
	}

	function card( $campaign, $title, $example ){
		if( self::addon_active() || get_user_meta( get_current_user_id(), self::DISMISS_META, true ) )
			return;

		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=acui_dismiss_mcp_card' ), 'acui_dismiss_mcp_card' );
		$features = array(
			__( '<strong>Checks any CSV</strong>: columns, users to create or update and errors of each row', 'import-users-from-csv-with-meta' ),
			__( '<strong>Imports</strong> users, WooCommerce customers and custom fields', 'import-users-from-csv-with-meta' ),
			__( '<strong>Exports</strong> only the users and columns you ask for', 'import-users-from-csv-with-meta' ),
			__( '<strong>Safe</strong>: every import is simulated first and secrets are never exported', 'import-users-from-csv-with-meta' ),
		);
		?>
		<style>
		.acui-mcp-card{ position:relative; display:flex; gap:18px; align-items:flex-start; background:#fff; border:1px solid #c3c4c7; border-left:4px solid #7c3aed; border-radius:4px; box-shadow:0 1px 3px rgba(0,0,0,.07); padding:18px 44px 18px 18px; margin:16px 0 20px; }
		.acui-mcp-card-icon{ flex-shrink:0; width:48px; height:48px; border-radius:50%; background:#f1eafe; color:#7c3aed; display:flex; align-items:center; justify-content:center; }
		.acui-mcp-card-icon .dashicons{ font-size:28px; width:28px; height:28px; }
		.acui-mcp-card-body{ flex:1; min-width:0; }
		.acui-mcp-card-body h3{ margin:0 0 4px; font-size:15px; }
		.acui-mcp-card-body p{ margin:0 0 10px; color:#50575e; }
		.acui-mcp-card-features{ display:grid; grid-template-columns:repeat( 2, minmax( 0, 1fr ) ); gap:4px 20px; margin:0 0 12px; }
		.acui-mcp-card-features li{ margin:0; padding-left:22px; position:relative; }
		.acui-mcp-card-features li .dashicons{ position:absolute; left:0; top:1px; color:#00a32a; font-size:18px; width:18px; height:18px; }
		.acui-mcp-card-example{ display:inline-block; background:#f6f7f7; border:1px solid #dcdcde; border-radius:12px; padding:6px 12px; margin:0 0 12px; font-style:italic; }
		.acui-mcp-card-actions{ display:flex; align-items:center; gap:14px; flex-wrap:wrap; }
		.acui-mcp-card-actions .button-primary{ background:#7c3aed; border-color:#7c3aed; }
		.acui-mcp-card-actions .button-primary:hover,
		.acui-mcp-card-actions .button-primary:focus{ background:#6427cf; border-color:#6427cf; }
		.acui-mcp-card-dismiss{ position:absolute; top:10px; right:10px; color:#787c82; text-decoration:none; }
		.acui-mcp-card-dismiss:hover{ color:#d63638; }
		@media (max-width:782px){ .acui-mcp-card{ flex-direction:column; } .acui-mcp-card-features{ grid-template-columns:1fr; } }
		</style>
		<div class="acui-mcp-card">
			<a class="acui-mcp-card-dismiss" href="<?php echo esc_url( $dismiss_url ); ?>" title="<?php esc_attr_e( 'Do not show again', 'import-users-from-csv-with-meta' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><span class="screen-reader-text"><?php _e( 'Do not show again', 'import-users-from-csv-with-meta' ); ?></span></a>
			<div class="acui-mcp-card-icon"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span></div>
			<div class="acui-mcp-card-body">
				<h3><?php echo esc_html( $title ); ?></h3>
				<p>
					<?php if( self::adapter_active() ): ?>
						<?php _e( 'Your site already has the <strong>MCP Adapter</strong>.', 'import-users-from-csv-with-meta' ); ?>
					<?php endif; ?>
					<?php _e( 'With the <strong>AI Assistants (MCP) addon</strong>, Claude, ChatGPT, Cursor and other assistants can work with the users of this site through the Model Context Protocol:', 'import-users-from-csv-with-meta' ); ?>
				</p>
				<ul class="acui-mcp-card-features">
					<?php foreach( $features as $feature ): ?>
					<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php echo wp_kses( $feature, array( 'strong' => array() ) ); ?></li>
					<?php endforeach; ?>
				</ul>
				<span class="acui-mcp-card-example">&ldquo;<?php echo esc_html( $example ); ?>&rdquo;</span>
				<div class="acui-mcp-card-actions">
					<a class="button button-primary" href="<?php echo esc_url( ACUIHelper()->premium_url( 'mcp-addon', $campaign ) ); ?>" target="_blank"><?php _e( 'Get the AI Assistants (MCP) addon', 'import-users-from-csv-with-meta' ); ?></a>
					<span class="description"><?php _e( 'The assistant works with the permissions of your WordPress user, never more.', 'import-users-from-csv-with-meta' ); ?></span>
				</div>
			</div>
		</div>
		<?php
	}

	function sidebar(){
		if( self::addon_active() )
			return;
		?>
		<p><span class="dashicons dashicons-format-chat" style="color:#7c3aed;" aria-hidden="true"></span> <?php printf( __( 'Using <strong>Claude, ChatGPT or Cursor</strong>? Let them check, import and export your users with the <a href="%s" target="_blank">AI Assistants (MCP) addon</a>.', 'import-users-from-csv-with-meta' ), esc_url( ACUIHelper()->premium_url( 'mcp-addon', 'homepage-sidebar-mcp' ) ) ); ?></p>
		<?php
	}

	function documentation(){
		if( self::addon_active() || !self::adapter_active() )
			return;
		?>
		<tr valign="top">
			<th scope="row"><?php _e( 'MCP Adapter is activated', 'import-users-from-csv-with-meta' ); ?></th>
			<td>
				<?php printf( __( 'To let AI assistants (Claude, ChatGPT, Cursor...) check, import and export the users of this site through MCP, with a simulation before every import and without exporting passwords or other secrets, use the <a href="%s" target="_blank">AI Assistants (MCP) addon</a>.', 'import-users-from-csv-with-meta' ), esc_url( ACUIHelper()->premium_url( 'mcp-addon', 'documentation-mcp' ) ) ); ?>
			</td>
		</tr>
		<?php
	}
}

new ACUI_MCP_Card();
