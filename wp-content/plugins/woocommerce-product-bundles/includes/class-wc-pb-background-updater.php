<?php
/**
 * WC_PB_Background_Updater class
 *
 * @package  WooCommerce Product Bundles
 * @since    5.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_PB_Background_Process', false ) ) {
	include_once WC_PB_ABSPATH . 'includes/class-wc-pb-background-process.php';
}

/**
 * Background Updater.
 *
 * Uses the https://github.com/A5hleyRich/wp-background-processing queue to
 * handle DB updates in the background. Queued updates are run by Action
 * Scheduler instead of loopback requests.
 *
 * @class    WC_PB_Background_Updater
 * @version  8.7.0
 */
class WC_PB_Background_Updater extends WC_PB_Background_Process {
	/**
	 * Whether this updater added the callback that stops a restarted batch.
	 *
	 * @var bool
	 */
	private $added_time_limit_filter = false;

	/**
	 * Initiate new background process.
	 */
	public function __construct() {

		// Uses unique prefix per blog so each blog has its own queue.
		$this->prefix = 'wp_' . get_current_blog_id();
		$this->action = 'wc_pb_updater';

		parent::__construct();
	}

	/**
	 * Returns the cron action identifier.
	 *
	 * @since  5.7.1
	 *
	 * @return string
	 */
	public function get_cron_hook_identifier() {
		return $this->cron_hook_identifier;
	}

	/**
	 * Dispatch updater.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function dispatch() {
		if ( ! as_enqueue_async_action( $this->cron_hook_identifier, array(), 'woocommerce-pb' ) ) {
			$error = new WP_Error( 'wc_pb_update_queue_failed', __( 'Unable to queue database updates.', 'woocommerce-product-bundles' ) );
			WC_PB_Core_Compatibility::log( sprintf( 'Unable to dispatch WooCommerce Product Bundles updater: %s', $error->get_error_message() ), 'error', 'wc_pb_db_updates' );
			return $error;
		}

		// Preserve the result shape WordPress returns for a successful non-blocking HTTP request.
		return array(
			'headers'       => array(),
			'body'          => '',
			'response'      => array(
				'code'    => false,
				'message' => false,
			),
			'cookies'       => array(),
			'http_response' => null,
		);
	}

	/**
	 * Run queued updates.
	 *
	 * Restart the background process if not already running and data exists in the queue.
	 *
	 * @return void
	 */
	public function handle_cron_healthcheck() {
		if ( $this->is_queue_empty() ) {
			// No data to process.
			$this->clear_scheduled_event();
			return;
		}

		// Keep an action pending while updates remain, to resume if this run gets interrupted.
		$this->schedule_event();

		if ( $this->is_process_running() ) {
			// Background process already running.
			return;
		}

		$this->handle();
	}

	/**
	 * Run queued updates within the time and memory limits, without ending the request.
	 *
	 * @since 8.7.0
	 */
	protected function handle() {
		$this->lock_process();
		try {
			do {
				$batch = $this->get_batch();

				foreach ( $batch->data as $key => $value ) {
					$task = $this->task( $value );

					if ( false !== $task ) {
						$batch->data[ $key ] = $task;
					} else {
						unset( $batch->data[ $key ] );
					}

					if ( $this->time_exceeded() || $this->memory_exceeded() ) {
						break;
					}
				}

				if ( ! empty( $batch->data ) ) {
					$this->update( $batch->key, $batch->data );
				} else {
					$this->delete( $batch->key );
				}
			} while ( ! $this->time_exceeded() && ! $this->memory_exceeded() && ! $this->is_queue_empty() );
		} finally {
			$this->unlock_process();
			if ( $this->added_time_limit_filter && 10 === has_filter( $this->identifier . '_time_exceeded', '__return_true' ) ) {
				remove_filter( $this->identifier . '_time_exceeded', '__return_true', 10 );
			}
			$this->added_time_limit_filter = false;
		}

		if ( $this->is_queue_empty() ) {
			$this->complete();
		} else {
			$this->dispatch();
		}
	}

	/**
	 * Schedule event.
	 *
	 * @return void
	 */
	protected function schedule_event() {
		$args = array(
			'hook'     => $this->cron_hook_identifier,
			'group'    => 'woocommerce-pb',
			'status'   => ActionScheduler_Store::STATUS_PENDING,
			'per_page' => 1,
		);

		if ( ! as_get_scheduled_actions( $args, 'ids' ) ) {
			as_schedule_single_action( time() + MINUTE_IN_SECONDS, $this->cron_hook_identifier, array(), 'woocommerce-pb' );
		}
	}

	/**
	 * Clear scheduled event.
	 *
	 * @since 8.7.0
	 */
	protected function clear_scheduled_event() {
		// WP-Cron healthcheck of an update started by an older version.
		wp_clear_scheduled_hook( $this->cron_hook_identifier );
		as_unschedule_all_actions( $this->cron_hook_identifier, array(), 'woocommerce-pb' );
	}

	/**
	 * Is the updater queue empty?
	 *
	 * @return boolean
	 */
	public function is_update_queued() {
		return ! empty( $this->data ) || false === $this->is_queue_empty();
	}

	/**
	 * Returns the update callbacks in the saved queue, in the order they run.
	 *
	 * @since  8.7.0
	 *
	 * @return string[]
	 */
	public function get_queued_callbacks() {
		global $wpdb;

		$table        = $wpdb->options;
		$column       = 'option_name';
		$key_column   = 'option_id';
		$value_column = 'option_value';

		if ( is_multisite() ) {
			$table        = $wpdb->sitemeta;
			$column       = 'meta_key';
			$key_column   = 'meta_id';
			$value_column = 'meta_value';
		}

		$batches   = $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i LIKE %s ORDER BY %i ASC', $value_column, $table, $column, $wpdb->esc_like( $this->identifier . '_batch_' ) . '%', $key_column ) );
		$callbacks = array();

		foreach ( $batches as $batch ) {
			$batch = maybe_unserialize( $batch );
			if ( is_array( $batch ) ) {
				$callbacks = array_merge( $callbacks, $batch );
			}
		}

		return array_values( array_filter( $callbacks, 'is_string' ) );
	}

	/**
	 * Is the updater actually running?
	 *
	 * @return boolean
	 */
	public function is_process_running() { // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found
		return parent::is_process_running();
	}

	/**
	 * Time exceeded.
	 *
	 * Ensures the batch never exceeds a sensible time limit.
	 * A timeout limit of 30s is common on shared hosting.
	 *
	 * @return bool
	 */
	public function time_exceeded() { // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found
		return parent::time_exceeded();
	}

	/**
	 * Memory exceeded.
	 *
	 * Ensures the batch process never exceeds 90%
	 * of the maximum WordPress memory.
	 *
	 * @return bool
	 */
	public function memory_exceeded() { // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found
		return parent::memory_exceeded();
	}

	/**
	 * Runs update tasks and creates log entries.
	 * Passes the object to task callbacks to allow in-task resource monitoring using the built-in methods.
	 * Handles multiple callback exit codes for restarting or requeuing a task.
	 *
	 * @param  string $callback Callback to run.
	 * @return mixed
	 */
	protected function task( $callback ) {

		include_once WC_PB_ABSPATH . 'includes/wc-pb-update-functions.php';

		if ( is_callable( $callback ) ) {

			WC_PB_Core_Compatibility::log( sprintf( '- Running %s callback...', $callback ), 'info', 'wc_pb_db_updates' );

			$result = call_user_func_array( $callback, array( $this ) );

			if ( -1 === $result ) {
				$message = sprintf( '- Restarting %s callback.', $callback );
				// Add this to ensure the task gets restarted right away.
				if ( false === has_filter( $this->identifier . '_time_exceeded', '__return_true' ) ) {
					add_filter( $this->identifier . '_time_exceeded', '__return_true' );
					$this->added_time_limit_filter = true;
				}
			} elseif ( -2 === $result ) {
				$message = sprintf( '- Requeuing %s callback.', $callback );
			} else {
				$message = sprintf( '- Finished %s callback.', $callback );
			}

			WC_PB_Core_Compatibility::log( $message, 'info', 'wc_pb_db_updates' );

		} else {

			$result = false;

			WC_PB_Core_Compatibility::log( sprintf( '- Could not find %s callback.', $callback ), 'notice', 'wc_pb_db_updates' );
		}

		return in_array( $result, array( -1, -2 ), true ) ? $callback : false;
	}

	/**
	 * When all tasks complete, update plugin db version and create log entry.
	 *
	 * @return void
	 */
	protected function complete() {
		WC_PB_Install::update_complete();
		parent::complete();
	}
}
