<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if( !function_exists( 'tutor' ) || !defined( 'TUTOR_VERSION' ) ){
	return;
}

class ACUI_Tutor_LMS{
	const DISMISS_META = 'acui_dismissed_tutor_lms_card';

	function __construct(){
		add_action( 'acui_documentation_after_plugins_activated', array( $this, 'documentation' ) );
		add_action( 'acui_homepage_start', array( $this, 'card_import' ) );
		add_action( 'acui_export_start', array( $this, 'card_export' ) );
		add_action( 'acui_homepage_sidebar_info', array( $this, 'sidebar' ) );
		add_action( 'admin_post_acui_dismiss_tutor_lms_card', array( $this, 'dismiss' ) );
	}

	static function addon_active(){
		return defined( 'ACUI_TUTOR_VERSION' );
	}

	static function count_students(){
		global $wpdb;

		$count = get_transient( 'acui_tutor_lms_students' );

		if( $count === false ){
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( DISTINCT post_author ) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'completed'", 'tutor_enrolled' ) );
			set_transient( 'acui_tutor_lms_students', $count, HOUR_IN_SECONDS );
		}

		return (int) $count;
	}

	function dismiss(){
		check_admin_referer( 'acui_dismiss_tutor_lms_card' );

		if( !current_user_can( apply_filters( 'acui_capability', 'create_users' ) ) )
			wp_die( __( 'You are not allowed to do this.', 'import-users-from-csv-with-meta' ) );

		update_user_meta( get_current_user_id(), self::DISMISS_META, time() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'tools.php?page=acui' ) );
		exit;
	}

	function card_import(){
		$this->card( 'homepage-tutor-lms-card', __( 'Using Tutor LMS? Import your students with all their progress', 'import-users-from-csv-with-meta' ) );
	}

	function card_export(){
		$this->card( 'export-tutor-lms-card', __( 'Using Tutor LMS? Export your students with all their progress', 'import-users-from-csv-with-meta' ) );
	}

	function card( $campaign, $title ){
		if( self::addon_active() || get_user_meta( get_current_user_id(), self::DISMISS_META, true ) )
			return;

		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=acui_dismiss_tutor_lms_card' ), 'acui_dismiss_tutor_lms_card' );
		$students = self::count_students();
		$features = array(
			__( '<strong>Enrolled courses</strong> of each student, with the enrollment date', 'import-users-from-csv-with-meta' ),
			__( '<strong>Lessons completed</strong>, each one with its date', 'import-users-from-csv-with-meta' ),
			__( '<strong>Quiz attempts</strong> with points, percentage and passed or failed', 'import-users-from-csv-with-meta' ),
			__( '<strong>Completed courses</strong> and <strong>instructors</strong> with their courses', 'import-users-from-csv-with-meta' ),
		);
		?>
		<style>
		.acui-tutor-card{ position:relative; display:flex; gap:18px; align-items:flex-start; background:#fff; border:1px solid #c3c4c7; border-left:4px solid #3e64de; border-radius:4px; box-shadow:0 1px 3px rgba(0,0,0,.07); padding:18px 44px 18px 18px; margin:16px 0 20px; }
		.acui-tutor-card-icon{ flex-shrink:0; width:48px; height:48px; border-radius:50%; background:#e9eefc; color:#3e64de; display:flex; align-items:center; justify-content:center; }
		.acui-tutor-card-icon .dashicons{ font-size:28px; width:28px; height:28px; }
		.acui-tutor-card-body{ flex:1; min-width:0; }
		.acui-tutor-card-body h3{ margin:0 0 4px; font-size:15px; }
		.acui-tutor-card-body p{ margin:0 0 10px; color:#50575e; }
		.acui-tutor-card-features{ display:grid; grid-template-columns:repeat( 2, minmax( 0, 1fr ) ); gap:4px 20px; margin:0 0 12px; }
		.acui-tutor-card-features li{ margin:0; padding-left:22px; position:relative; }
		.acui-tutor-card-features li .dashicons{ position:absolute; left:0; top:1px; color:#00a32a; font-size:18px; width:18px; height:18px; }
		.acui-tutor-card-example{ display:block; background:#f6f7f7; border:1px solid #dcdcde; border-radius:3px; padding:6px 10px; margin:0 0 12px; font-size:12px; overflow-x:auto; white-space:nowrap; }
		.acui-tutor-card-actions{ display:flex; align-items:center; gap:14px; flex-wrap:wrap; }
		.acui-tutor-card-actions .button-primary{ background:#3e64de; border-color:#3e64de; }
		.acui-tutor-card-actions .button-primary:hover,
		.acui-tutor-card-actions .button-primary:focus{ background:#2f50bd; border-color:#2f50bd; }
		.acui-tutor-card-dismiss{ position:absolute; top:10px; right:10px; color:#787c82; text-decoration:none; }
		.acui-tutor-card-dismiss:hover{ color:#d63638; }
		@media (max-width:782px){ .acui-tutor-card{ flex-direction:column; } .acui-tutor-card-features{ grid-template-columns:1fr; } }
		</style>
		<div class="acui-tutor-card">
			<a class="acui-tutor-card-dismiss" href="<?php echo esc_url( $dismiss_url ); ?>" title="<?php esc_attr_e( 'Do not show again', 'import-users-from-csv-with-meta' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><span class="screen-reader-text"><?php _e( 'Do not show again', 'import-users-from-csv-with-meta' ); ?></span></a>
			<div class="acui-tutor-card-icon"><span class="dashicons dashicons-welcome-learn-more" aria-hidden="true"></span></div>
			<div class="acui-tutor-card-body">
				<h3><?php echo esc_html( $title ); ?></h3>
				<p>
					<?php if( $students > 0 ): ?>
						<?php printf( esc_html( _n( 'Your site has %s student enrolled in Tutor LMS courses.', 'Your site has %s students enrolled in Tutor LMS courses.', $students, 'import-users-from-csv-with-meta' ) ), '<strong>' . number_format_i18n( $students ) . '</strong>' ); ?>
					<?php endif; ?>
					<?php _e( 'The <strong>Tutor LMS addon</strong> moves them between sites, or lets you fill their data by hand in a spreadsheet, using course, lesson and quiz titles instead of IDs:', 'import-users-from-csv-with-meta' ); ?>
				</p>
				<ul class="acui-tutor-card-features">
					<?php foreach( $features as $feature ): ?>
					<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php echo wp_kses( $feature, array( 'strong' => array() ) ); ?></li>
					<?php endforeach; ?>
				</ul>
				<code class="acui-tutor-card-example">WordPress for Beginners &gt; Final quiz = 9/10 points, 90%, passed [2026-09-20 18:00]</code>
				<div class="acui-tutor-card-actions">
					<a class="button button-primary" href="<?php echo esc_url( ACUIHelper()->premium_url( 'tutor-lms-addon', $campaign ) ); ?>" target="_blank"><?php _e( 'Get the Tutor LMS addon', 'import-users-from-csv-with-meta' ); ?></a>
					<span class="description"><?php _e( 'Old progress is imported with its dates and without emailing your students.', 'import-users-from-csv-with-meta' ); ?></span>
				</div>
			</div>
		</div>
		<?php
	}

	function sidebar(){
		if( self::addon_active() )
			return;
		?>
		<p><span class="dashicons dashicons-welcome-learn-more" style="color:#3e64de;" aria-hidden="true"></span> <?php printf( __( 'Using <strong>Tutor LMS</strong>? Move your students with their courses, progress and quiz results with the <a href="%s" target="_blank">Tutor LMS addon</a>.', 'import-users-from-csv-with-meta' ), esc_url( ACUIHelper()->premium_url( 'tutor-lms-addon', 'homepage-sidebar-tutor-lms' ) ) ); ?></p>
		<?php
	}

	function documentation(){
		if( self::addon_active() )
			return;
		?>
		<tr valign="top">
			<th scope="row"><?php _e( 'Tutor LMS is activated', 'import-users-from-csv-with-meta' ); ?></th>
			<td>
				<?php printf( __( 'To move students between sites with their enrolled courses, lessons completed, quiz results and completion dates, and instructors with their courses, or to fill them by hand with course titles instead of IDs, use the <a href="%s" target="_blank">Tutor LMS addon</a>.', 'import-users-from-csv-with-meta' ), esc_url( ACUIHelper()->premium_url( 'tutor-lms-addon', 'documentation-tutor-lms' ) ) ); ?>
			</td>
		</tr>
		<?php
	}
}

new ACUI_Tutor_LMS();
