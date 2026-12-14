<?php
/**
 * Receives normalised submissions from the form integrations.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Mapping\Lead_Mapper;
use Traveeka\LeadBridge\Core\Queue\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Maps, logs and enqueues. Never throws into the form plugin: a CRM problem
 * must not break the visitor's form submission.
 */
final class Submission_Handler {

	/**
	 * Constructor.
	 *
	 * @param Log_Repository $log   Log/job store.
	 * @param Queue          $queue Queue.
	 */
	public function __construct(
		private readonly Log_Repository $log,
		private readonly Queue $queue
	) {
	}

	/**
	 * Handle a submission.
	 *
	 * @param Form_Submission $submission Submission.
	 *
	 * @return int Job id, or 0 when nothing was queued.
	 */
	public function handle( Form_Submission $submission ): int {
		try {
			Field_Discovery::remember( $submission );

			$mapping = Settings::mapping( $submission->form_key() );
			if ( null === $mapping || ! $mapping->is_usable() ) {
				return 0;
			}

			/**
			 * Filters whether a submission is sent to Odoo.
			 *
			 * @param bool            $send       Whether to send.
			 * @param Form_Submission $submission Submission.
			 */
			if ( ! apply_filters( 'lead_bridge_odoo_should_send', true, $submission ) ) {
				return 0;
			}

			/* translators: Default lead title. {form} = form title, {contact} = contact name or e-mail. Keep the placeholders. */
			$title_pattern = __( '{form}: {contact}', 'traveeka-lead-bridge-for-odoo-crm' );

			$data = ( new Lead_Mapper( $title_pattern ) )->map( $submission, $mapping, Attribution_Tracker::current() );

			/**
			 * Filters the lead payload before it is queued.
			 *
			 * @param \Traveeka\LeadBridge\Core\Lead_Data $data       Payload.
			 * @param Form_Submission                     $submission Submission.
			 */
			$data = apply_filters( 'lead_bridge_odoo_lead_data', $data, $submission );

			$job_id = $this->log->create( $submission, $data );
			if ( $job_id > 0 ) {
				$this->queue->enqueue( $job_id );
			}

			return $job_id;
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Traveeka Lead Bridge for Odoo CRM: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug-only diagnostics.
			}
			return 0;
		}
	}
}
