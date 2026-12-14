<?php
/**
 * Log list table.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Admin;

use Traveeka\LeadBridge\WP\Log_Repository;
use Traveeka\LeadBridge\WP\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * WP_List_Table for the send log.
 */
final class Log_List_Table extends \WP_List_Table {

	/**
	 * Constructor.
	 *
	 * @param Log_Repository $log Repository.
	 */
	public function __construct( private readonly Log_Repository $log ) {
		parent::__construct(
			array(
				'singular' => 'lead_bridge_odoo_log_entry',
				'plural'   => 'lead_bridge_odoo_log_entries',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'created_at' => __( 'Date', 'traveeka-lead-bridge-for-odoo-crm' ),
			'form_title' => __( 'Form', 'traveeka-lead-bridge-for-odoo-crm' ),
			'email'      => __( 'E-mail', 'traveeka-lead-bridge-for-odoo-crm' ),
			'status'     => __( 'Status', 'traveeka-lead-bridge-for-odoo-crm' ),
			'attempts'   => __( 'Attempts', 'traveeka-lead-bridge-for-odoo-crm' ),
			'odoo'       => __( 'Odoo', 'traveeka-lead-bridge-for-odoo-crm' ),
			'last_error' => __( 'Message', 'traveeka-lead-bridge-for-odoo-crm' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'created_at' => array( 'created_at', true ),
			'form_title' => array( 'form_title', false ),
			'email'      => array( 'email', false ),
			'status'     => array( 'status', false ),
			'attempts'   => array( 'attempts', false ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions() {
		return array(
			'retry'  => __( 'Retry', 'traveeka-lead-bridge-for-odoo-crm' ),
			'delete' => __( 'Delete', 'traveeka-lead-bridge-for-odoo-crm' ),
		);
	}

	/**
	 * Status labels.
	 *
	 * @return array<string, string>
	 */
	public static function status_labels(): array {
		return array(
			Log_Repository::STATUS_PENDING  => __( 'Queued', 'traveeka-lead-bridge-for-odoo-crm' ),
			Log_Repository::STATUS_RETRYING => __( 'Retrying', 'traveeka-lead-bridge-for-odoo-crm' ),
			Log_Repository::STATUS_SUCCESS  => __( 'Sent', 'traveeka-lead-bridge-for-odoo-crm' ),
			Log_Repository::STATUS_FAILED   => __( 'Failed', 'traveeka-lead-bridge-for-odoo-crm' ),
		);
	}

	/**
	 * Status filter links.
	 *
	 * @return array<string, string>
	 */
	protected function get_views() {
		$counts  = $this->log->count_by_status();
		$current = $this->current_status();
		$base    = admin_url( 'admin.php?page=' . Log_Page::SLUG );

		$views = array(
			'all' => sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
				esc_url( $base ),
				'' === $current ? ' class="current" aria-current="page"' : '',
				esc_html__( 'All', 'traveeka-lead-bridge-for-odoo-crm' ),
				array_sum( $counts )
			),
		);
		foreach ( self::status_labels() as $status => $label ) {
			$views[ $status ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
				esc_url( add_query_arg( 'status', $status, $base ) ),
				$current === $status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				$counts[ $status ] ?? 0
			);
		}
		return $views;
	}

	/**
	 * Current status filter.
	 *
	 * @return string
	 */
	private function current_status(): string {
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return in_array( $status, Log_Repository::statuses(), true ) ? $status : '';
	}

	/**
	 * Load items.
	 *
	 * @return void
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list parameters (sorting, paging, search).
		$per_page = $this->get_items_per_page( 'lead_bridge_odoo_log_per_page', 20 );
		$result   = $this->log->query(
			array(
				'status'   => $this->current_status(),
				'search'   => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
				'orderby'  => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id',
				'order'    => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc',
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);
		// phpcs:enable

		$this->items           = $result['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'created_at' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $result['total'] / $per_page ),
			)
		);
	}

	/**
	 * Empty state.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No submissions logged yet.', 'traveeka-lead-bridge-for-odoo-crm' );
	}

	/**
	 * Checkbox column.
	 *
	 * @param array<string, mixed> $item Row.
	 *
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="ids[]" value="%d" />', absint( $item['id'] ) );
	}

	/**
	 * Date column with row actions.
	 *
	 * @param array<string, mixed> $item Row.
	 *
	 * @return string
	 */
	protected function column_created_at( $item ) {
		$timestamp = strtotime( (string) $item['created_at'] . ' UTC' );
		$date      = false === $timestamp ? '' : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );

		$actions = array();
		if ( Log_Repository::STATUS_SUCCESS !== $item['status'] ) {
			$actions['retry'] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( Log_Page::action_url( 'retry', (int) $item['id'] ) ),
				esc_html__( 'Retry now', 'traveeka-lead-bridge-for-odoo-crm' )
			);
		}
		$actions['delete'] = sprintf(
			'<a href="%1$s" class="submitdelete">%2$s</a>',
			esc_url( Log_Page::action_url( 'delete', (int) $item['id'] ) ),
			esc_html__( 'Delete', 'traveeka-lead-bridge-for-odoo-crm' )
		);

		return sprintf( '%1$s <span class="lbo-id">#%2$d</span>%3$s', esc_html( (string) $date ), absint( $item['id'] ), $this->row_actions( $actions ) );
	}

	/**
	 * Form column.
	 *
	 * @param array<string, mixed> $item Row.
	 *
	 * @return string
	 */
	protected function column_form_title( $item ) {
		$title = '' !== (string) $item['form_title'] ? (string) $item['form_title'] : '#' . $item['form_id'];
		return esc_html( $title ) . '<br /><span class="description">' . esc_html( (string) $item['source'] ) . '</span>';
	}

	/**
	 * Status column.
	 *
	 * @param array<string, mixed> $item Row.
	 *
	 * @return string
	 */
	protected function column_status( $item ) {
		$labels = self::status_labels();
		$status = (string) $item['status'];
		$html   = sprintf( '<span class="lbo-badge lbo-badge--%1$s">%2$s</span>', esc_attr( $status ), esc_html( $labels[ $status ] ?? $status ) );

		if ( Log_Repository::STATUS_RETRYING === $status && ! empty( $item['next_attempt_at'] ) ) {
			$next = strtotime( (string) $item['next_attempt_at'] . ' UTC' );
			if ( false !== $next ) {
				/* translators: %s: human readable time difference, e.g. "5 mins". */
				$html .= '<br /><span class="description">' . esc_html( sprintf( __( 'next in %s', 'traveeka-lead-bridge-for-odoo-crm' ), human_time_diff( time(), $next ) ) ) . '</span>';
			}
		}
		return $html;
	}

	/**
	 * Odoo link column.
	 *
	 * @param array<string, mixed> $item Row.
	 *
	 * @return string
	 */
	protected function column_odoo( $item ) {
		$lead_id = (int) $item['odoo_lead_id'];
		if ( $lead_id <= 0 ) {
			if ( Log_Repository::STATUS_SUCCESS === $item['status'] ) {
				return esc_html__( 'Sent by e-mail', 'traveeka-lead-bridge-for-odoo-crm' );
			}
			return '&mdash;';
		}
		$base = Settings::url();
		$url  = $base . '/web#id=' . $lead_id . '&model=crm.lead&view_type=form';

		/* translators: %d: Odoo lead id. */
		$label = sprintf( __( 'Lead #%d', 'traveeka-lead-bridge-for-odoo-crm' ), $lead_id );

		return '' === $base ? esc_html( $label ) : sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>', esc_url( $url ), esc_html( $label ) );
	}

	/**
	 * Message column.
	 *
	 * @param array<string, mixed> $item Row.
	 *
	 * @return string
	 */
	protected function column_last_error( $item ) {
		$message = (string) $item['last_error'];
		if ( '' === $message ) {
			return '';
		}
		$short = mb_strlen( $message ) > 160 ? mb_substr( $message, 0, 160 ) . '…' : $message;
		return sprintf( '<span title="%1$s">%2$s</span>', esc_attr( $message ), esc_html( $short ) );
	}

	/**
	 * Default column.
	 *
	 * @param array<string, mixed> $item        Row.
	 * @param string               $column_name Column.
	 *
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return esc_html( (string) ( $item[ $column_name ] ?? '' ) );
	}
}
