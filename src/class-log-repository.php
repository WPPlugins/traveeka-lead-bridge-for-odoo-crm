<?php
/**
 * Log table access.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Lead_Data;
use Traveeka\LeadBridge\Core\Queue\Job;
use Traveeka\LeadBridge\Core\Queue\Job_Store;
use Traveeka\LeadBridge\Core\Submit_Result;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table; rows change constantly, so object caching would only serve stale data.

/**
 * Job store backed by the {prefix}lead_bridge_odoo_log table.
 */
final class Log_Repository implements Job_Store {

	/**
	 * Columns that may be used for sorting.
	 */
	private const SORTABLE = array( 'id', 'created_at', 'updated_at', 'status', 'attempts', 'email', 'form_title' );

	/**
	 * Rows per call of the privacy exporter/eraser.
	 */
	public const PRIVACY_BATCH = 500;

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'lead_bridge_odoo_log';
	}

	/**
	 * Store a new pending job.
	 *
	 * @param Form_Submission $submission Submission.
	 * @param Lead_Data       $data       Payload.
	 *
	 * @return int Job id (0 on failure).
	 */
	public function create( Form_Submission $submission, Lead_Data $data ): int {
		global $wpdb;

		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert(
			self::table(),
			array(
				'created_at' => $now,
				'updated_at' => $now,
				'source'     => substr( $submission->source, 0, 32 ),
				'form_id'    => substr( $submission->form_id, 0, 64 ),
				'form_title' => mb_substr( $submission->form_title, 0, 191 ),
				'email'      => mb_substr( $data->get( 'email_from' ), 0, 191 ),
				'status'     => self::STATUS_PENDING,
				'attempts'   => 0,
				'payload'    => (string) wp_json_encode( $data->to_array() ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * The database releases the lock itself when the process stops halfway. Without
	 * support for locks the answer is null, and the job is sent as usual.
	 *
	 * @param int $job_id Job id.
	 *
	 * @return bool
	 */
	public function lock( int $job_id ): bool {
		global $wpdb;
		return '0' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', self::lock_name( $job_id ) ) );
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param int $job_id Job id.
	 *
	 * @return void
	 */
	public function unlock( int $job_id ): void {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $job_id ) ) );
	}

	/**
	 * Lock names are shared by all sites on a database server and have at most 64 characters.
	 *
	 * @param int $job_id Job id.
	 *
	 * @return string
	 */
	private static function lock_name( int $job_id ): string {
		return 'lead_bridge_odoo_' . md5( DB_NAME . '|' . self::table() . '|' . $job_id );
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param int $job_id Job id.
	 *
	 * @return ?Job
	 */
	public function get_job( int $job_id ): ?Job {
		$row = $this->get_row( $job_id );
		if ( null === $row ) {
			return null;
		}

		$payload = json_decode( (string) $row['payload'], true );

		return new Job(
			(int) $row['id'],
			(string) $row['status'],
			(int) $row['attempts'],
			Lead_Data::from_array( is_array( $payload ) ? $payload : array() )
		);
	}

	/**
	 * Raw row.
	 *
	 * @param int $id Row id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_row( int $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param int           $job_id   Job id.
	 * @param int           $attempts Attempts.
	 * @param Submit_Result $result   Result.
	 *
	 * @return void
	 */
	public function mark_success( int $job_id, int $attempts, Submit_Result $result ): void {
		$this->update(
			$job_id,
			array(
				'status'          => self::STATUS_SUCCESS,
				'attempts'        => $attempts,
				'odoo_lead_id'    => $result->lead_id,
				'odoo_partner_id' => $result->partner_id,
				'last_error'      => array() === $result->warnings ? null : implode( "\n", $result->warnings ),
				'next_attempt_at' => null,
			)
		);
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param int    $job_id   Job id.
	 * @param int    $attempts Attempts.
	 * @param string $error    Error.
	 * @param int    $next_at  Next at.
	 *
	 * @return void
	 */
	public function mark_retrying( int $job_id, int $attempts, string $error, int $next_at ): void {
		$this->update(
			$job_id,
			array(
				'status'          => self::STATUS_RETRYING,
				'attempts'        => $attempts,
				'last_error'      => $error,
				'next_attempt_at' => gmdate( 'Y-m-d H:i:s', $next_at ),
			)
		);
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param int    $job_id   Job id.
	 * @param int    $attempts Attempts.
	 * @param string $error    Error.
	 *
	 * @return void
	 */
	public function mark_failed( int $job_id, int $attempts, string $error ): void {
		$this->update(
			$job_id,
			array(
				'status'          => self::STATUS_FAILED,
				'attempts'        => $attempts,
				'last_error'      => $error,
				'next_attempt_at' => null,
			)
		);
	}

	/**
	 * Reset a row so it can be sent again (manual retry).
	 *
	 * @param int $job_id Job id.
	 *
	 * @return bool Whether the row exists and is not already sent or being sent.
	 */
	public function reset_for_retry( int $job_id ): bool {
		if ( ! $this->lock( $job_id ) ) {
			return false;
		}

		try {
			$row = $this->get_row( $job_id );
			if ( null === $row || self::STATUS_SUCCESS === $row['status'] ) {
				return false;
			}

			$this->update(
				$job_id,
				array(
					'status'          => self::STATUS_PENDING,
					'attempts'        => 0,
					'next_attempt_at' => null,
				)
			);
			return true;
		} finally {
			$this->unlock( $job_id );
		}
	}

	/**
	 * Update a row.
	 *
	 * @param int                  $job_id Id.
	 * @param array<string, mixed> $data   Columns.
	 *
	 * @return void
	 */
	private function update( int $job_id, array $data ): void {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql', true );
		if ( isset( $data['last_error'] ) && is_string( $data['last_error'] ) ) {
			$data['last_error'] = mb_substr( $data['last_error'], 0, 2000 );
		}

		$wpdb->update( self::table(), $data, array( 'id' => $job_id ) );
	}

	/**
	 * Paginated list for the admin screen.
	 *
	 * @param array{status?: string, search?: string, orderby?: string, order?: string, per_page?: int, page?: int} $args Query args.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function query( array $args ): array {
		global $wpdb;

		$status = in_array( $args['status'] ?? '', self::statuses(), true ) ? (string) $args['status'] : '';
		$search = (string) ( $args['search'] ?? '' );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';

		$orderby  = in_array( $args['orderby'] ?? '', self::SORTABLE, true ) ? (string) $args['orderby'] : 'id';
		$per_page = max( 1, min( 200, (int) ( $args['per_page'] ?? 20 ) ) );
		$offset   = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $per_page;

		$table = self::table();

		// Optional filters are expressed as "( '' = %s OR … )" so every query is a fixed, fully prepared string.

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( '' = %s OR status = %s ) AND ( '' = %s OR email LIKE %s OR form_title LIKE %s OR last_error LIKE %s )",
				$table,
				$status,
				$status,
				$search,
				$like,
				$like,
				$like
			)
		);

		if ( 'ASC' === strtoupper( (string) ( $args['order'] ?? '' ) ) ) {
			$sql = $wpdb->prepare(
				"SELECT id, created_at, updated_at, source, form_id, form_title, email, status, attempts, odoo_lead_id, odoo_partner_id, last_error, next_attempt_at FROM %i WHERE ( '' = %s OR status = %s ) AND ( '' = %s OR email LIKE %s OR form_title LIKE %s OR last_error LIKE %s ) ORDER BY %i ASC LIMIT %d OFFSET %d",
				$table,
				$status,
				$status,
				$search,
				$like,
				$like,
				$like,
				$orderby,
				$per_page,
				$offset
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT id, created_at, updated_at, source, form_id, form_title, email, status, attempts, odoo_lead_id, odoo_partner_id, last_error, next_attempt_at FROM %i WHERE ( '' = %s OR status = %s ) AND ( '' = %s OR email LIKE %s OR form_title LIKE %s OR last_error LIKE %s ) ORDER BY %i DESC LIMIT %d OFFSET %d",
				$table,
				$status,
				$status,
				$search,
				$like,
				$like,
				$like,
				$orderby,
				$per_page,
				$offset
			);
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is the result of $wpdb->prepare() above.

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Row count per status.
	 *
	 * @return array<string, int>
	 */
	public function count_by_status(): array {
		global $wpdb;

		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i GROUP BY status', self::table() ), ARRAY_A );
		$counts = array_fill_keys( self::statuses(), 0 );
		foreach ( (array) $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * Jobs that still need sending, with the seconds left until their next attempt.
	 *
	 * @return array<int, int> Delay by job id.
	 */
	public function unsent_delays(): array {
		global $wpdb;

		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, next_attempt_at FROM %i WHERE status IN (%s, %s) ORDER BY id ASC LIMIT 500', self::table(), self::STATUS_PENDING, self::STATUS_RETRYING ),
			ARRAY_A
		);
		$delays = array();
		foreach ( (array) $rows as $row ) {
			$delays[ (int) $row['id'] ] = empty( $row['next_attempt_at'] ) ? 0 : max( 0, (int) strtotime( $row['next_attempt_at'] . ' UTC' ) - time() );
		}
		return $delays;
	}

	/**
	 * Delete rows.
	 *
	 * @param int[] $ids Ids.
	 *
	 * @return int Rows deleted.
	 */
	public function delete( array $ids ): int {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( array() === $ids ) {
			return 0;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		return (int) $wpdb->query(
			$wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", array_merge( array( self::table() ), $ids ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only %d placeholders.
		);
	}

	/**
	 * Delete finished rows older than N days (privacy / housekeeping).
	 *
	 * @param int $days Retention in days (0 = keep forever).
	 *
	 * @return int Rows deleted.
	 */
	public function purge_older_than( int $days ): int {
		global $wpdb;

		if ( $days <= 0 ) {
			return 0;
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return (int) $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s AND status IN (%s, %s)', self::table(), $cutoff, self::STATUS_SUCCESS, self::STATUS_FAILED )
		);
	}

	/**
	 * One batch of rows for an e-mail address (privacy exporter/eraser).
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Batch number, from 1.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function find_by_email( string $email, int $page = 1 ): array {
		global $wpdb;

		$offset = ( max( 1, $page ) - 1 ) * self::PRIVACY_BATCH;
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d', self::table(), strtolower( $email ), self::PRIVACY_BATCH, $offset ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * All statuses.
	 *
	 * @return string[]
	 */
	public static function statuses(): array {
		return array( self::STATUS_PENDING, self::STATUS_RETRYING, self::STATUS_SUCCESS, self::STATUS_FAILED );
	}
}
