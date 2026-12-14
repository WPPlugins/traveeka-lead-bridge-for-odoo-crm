<?php
/**
 * Plugin orchestrator.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Queue\Job_Processor;
use Traveeka\LeadBridge\WP\Admin\Admin;
use Traveeka\LeadBridge\WP\Admin\Forms_Page;
use Traveeka\LeadBridge\WP\Admin\Log_Page;
use Traveeka\LeadBridge\WP\Admin\Settings_Page;
use Traveeka\LeadBridge\WP\Integrations\Integration_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the core library into WordPress.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Log repository.
	 *
	 * @var Log_Repository
	 */
	private Log_Repository $log;

	/**
	 * Queue.
	 *
	 * @var Action_Scheduler_Queue
	 */
	private Action_Scheduler_Queue $queue;

	/**
	 * Integrations.
	 *
	 * @var Integration_Registry
	 */
	private Integration_Registry $integrations;

	/**
	 * Instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->log          = new Log_Repository();
		$this->queue        = new Action_Scheduler_Queue();
		$this->integrations = new Integration_Registry();
	}

	/**
	 * Boot (plugins_loaded).
	 *
	 * @return void
	 */
	public function boot(): void {
		Installer::maybe_upgrade();

		add_action( 'action_scheduler_init', array( $this, 'on_scheduler_ready' ) );
		add_action( Action_Scheduler_Queue::SEND_HOOK, array( $this, 'process_job' ) );
		add_action( Action_Scheduler_Queue::PURGE_HOOK, array( $this, 'purge_log' ) );

		( new Attribution_Tracker() )->register();
		( new Privacy( $this->log ) )->register();
		( new Failure_Notifier() )->register();

		$handler = new Submission_Handler( $this->log, $this->queue );
		$this->integrations->register(
			static function ( Form_Submission $submission ) use ( $handler ): int {
				return $handler->handle( $submission );
			}
		);

		if ( is_admin() ) {
			( new Admin(
				new Settings_Page(),
				new Forms_Page( $this->integrations ),
				new Log_Page( $this->log, $this->queue )
			) )->register();
		}
	}

	/**
	 * Action Scheduler is ready: schedule maintenance and re-queue after reactivation.
	 *
	 * @return void
	 */
	public function on_scheduler_ready(): void {
		Action_Scheduler_Queue::schedule_maintenance();

		if ( get_option( Installer::REQUEUE_OPTION ) ) {
			delete_option( Installer::REQUEUE_OPTION );
			// Keep the waiting time: after a timeout the lead may already exist in Odoo.
			foreach ( $this->log->unsent_delays() as $id => $delay ) {
				$this->queue->enqueue( $id, $delay );
			}
		}
	}

	/**
	 * Action Scheduler callback: send one job.
	 *
	 * @param int|string $job_id Job id.
	 *
	 * @return void
	 */
	public function process_job( $job_id ): void {
		$service   = Settings::uses_email() ? new Email_Service() : new Odoo_Service();
		$processor = new Job_Processor(
			$this->log,
			$this->queue,
			Settings::retry_policy(),
			array( $service, 'send' )
		);

		$status = $processor->process( (int) $job_id );

		/**
		 * Fires after a job was processed.
		 *
		 * @param int    $job_id Job id.
		 * @param string $status success|retrying|failed, or "" when skipped.
		 */
		do_action( 'lead_bridge_odoo_job_processed', (int) $job_id, $status );
	}

	/**
	 * Daily log purge.
	 *
	 * @return void
	 */
	public function purge_log(): void {
		$this->log->purge_older_than( (int) Settings::get( 'log_retention_days' ) );
	}
}
