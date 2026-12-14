<?php
/**
 * Personal data export/erase integration.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the log table into Tools → Export/Erase Personal Data and adds
 * suggested privacy policy text. Data already sent to Odoo must be handled in Odoo.
 */
final class Privacy {

	/**
	 * Constructor.
	 *
	 * @param Log_Repository $log Repository.
	 */
	public function __construct( private readonly Log_Repository $log ) {
	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'policy_text' ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 *
	 * @return array<string, mixed>
	 */
	public function register_exporter( array $exporters ): array {
		$exporters['traveeka-lead-bridge-for-odoo-crm'] = array(
			'exporter_friendly_name' => __( 'Traveeka Lead Bridge for Odoo CRM log', 'traveeka-lead-bridge-for-odoo-crm' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 *
	 * @return array<string, mixed>
	 */
	public function register_eraser( array $erasers ): array {
		$erasers['traveeka-lead-bridge-for-odoo-crm'] = array(
			'eraser_friendly_name' => __( 'Traveeka Lead Bridge for Odoo CRM log', 'traveeka-lead-bridge-for-odoo-crm' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export log entries for an e-mail address.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page number; WordPress asks for the next page until "done" is true.
	 *
	 * @return array{data: array<int, mixed>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		$items = array();
		$rows  = $this->log->find_by_email( $email, $page );
		foreach ( $rows as $row ) {
			$payload = json_decode( (string) $row['payload'], true );
			$data    = array(
				array(
					'name'  => __( 'Date', 'traveeka-lead-bridge-for-odoo-crm' ),
					'value' => (string) $row['created_at'],
				),
				array(
					'name'  => __( 'Form', 'traveeka-lead-bridge-for-odoo-crm' ),
					'value' => (string) $row['form_title'],
				),
			);
			foreach ( (array) ( $payload['lead'] ?? array() ) as $field => $value ) {
				$data[] = array(
					'name'  => (string) $field,
					'value' => (string) $value,
				);
			}
			foreach ( (array) ( $payload['attribution'] ?? array() ) as $field => $value ) {
				$data[] = array(
					'name'  => (string) $field,
					'value' => (string) $value,
				);
			}

			$items[] = array(
				'group_id'    => 'traveeka-lead-bridge-for-odoo-crm',
				'group_label' => __( 'Form submissions sent to Odoo', 'traveeka-lead-bridge-for-odoo-crm' ),
				'item_id'     => 'lbo-' . (int) $row['id'],
				'data'        => $data,
			);
		}

		return array(
			'data' => $items,
			'done' => count( $rows ) < Log_Repository::PRIVACY_BATCH,
		);
	}

	/**
	 * Erase log entries for an e-mail address.
	 *
	 * @param string $email E-mail.
	 *
	 * @return array{items_removed: int, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( string $email ): array {
		// Erased rows disappear from the query, so every call reads the first batch.
		$ids      = array_map( static fn( $row ) => (int) $row['id'], $this->log->find_by_email( $email ) );
		$removed  = $this->log->delete( $ids );
		$retained = array() !== $ids && 0 === $removed;

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $removed > 0 ? array( __( 'Leads already created in Odoo are not removed; erase them in Odoo.', 'traveeka-lead-bridge-for-odoo-crm' ) ) : array(),
			// Stop when nothing can be deleted, otherwise WordPress would keep calling.
			'done'           => $retained || count( $ids ) < Log_Repository::PRIVACY_BATCH,
		);
	}

	/**
	 * Suggested privacy policy text.
	 *
	 * @return void
	 */
	public function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . __( 'When you submit a contact form, the information you enter (such as your name, e-mail address, phone number and message) is sent to our CRM system (Odoo) so we can follow up on your request. A copy is kept temporarily on this website to guarantee delivery.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
		if ( Attribution_Tracker::enabled() ) {
			$text .= '<p>' . __( 'If you arrive through an advertising or campaign link, a first-party cookie (lbo_attribution, 90 days) stores the campaign parameters of that first visit (utm_source, utm_medium, utm_campaign, utm_term, utm_content, gclid) and sends them along with your form submission.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
		}
		wp_add_privacy_policy_content( __( 'Traveeka Lead Bridge for Odoo CRM', 'traveeka-lead-bridge-for-odoo-crm' ), wp_kses_post( $text ) );
	}
}
