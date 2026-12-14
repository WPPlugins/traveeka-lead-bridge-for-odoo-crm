<?php
/**
 * Log screen.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Admin;

use Traveeka\LeadBridge\WP\Action_Scheduler_Queue;
use Traveeka\LeadBridge\WP\Log_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the send log and handles retry/delete actions.
 */
final class Log_Page {

	public const SLUG   = 'lead_bridge_odoo_log';
	public const NONCE  = 'lead_bridge_odoo_log_action';
	public const ACTION = 'lead_bridge_odoo_log_action';

	/**
	 * Constructor.
	 *
	 * @param Log_Repository         $log   Repository.
	 * @param Action_Scheduler_Queue $queue Queue.
	 */
	public function __construct(
		private readonly Log_Repository $log,
		private readonly Action_Scheduler_Queue $queue
	) {
	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_single_action' ) );
	}

	/**
	 * Called on load-{page}: handles bulk actions before output and adds screen options.
	 *
	 * @return void
	 */
	public function on_load(): void {
		add_screen_option(
			'per_page',
			array(
				'default' => 20,
				'option'  => 'lead_bridge_odoo_log_per_page',
			)
		);

		$this->handle_bulk_action();
	}

	/**
	 * Nonce-protected URL for a row action.
	 *
	 * @param string $action retry|delete.
	 * @param int    $id     Row id.
	 *
	 * @return string
	 */
	public static function action_url( string $action, int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'                  => self::ACTION,
					'lead_bridge_odoo_action' => $action,
					'id'                      => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE . '|' . $action . '|' . $id
		);
	}

	/**
	 * Row action handler (admin-post).
	 *
	 * @return void
	 */
	public function handle_single_action(): void {
		$action = isset( $_GET['lead_bridge_odoo_action'] ) ? sanitize_key( wp_unslash( $_GET['lead_bridge_odoo_action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( self::NONCE . '|' . $action . '|' . $id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'traveeka-lead-bridge-for-odoo-crm' ), '', array( 'response' => 403 ) );
		}

		$done = $this->apply( $action, array( $id ) );
		$this->redirect( $action, $done );
	}

	/**
	 * Bulk action handler.
	 *
	 * @return void
	 */
	private function handle_bulk_action(): void {
		if ( empty( $_POST['ids'] ) ) {
			return;
		}

		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		if ( '-1' === $action || '' === $action ) {
			$action = isset( $_POST['action2'] ) ? sanitize_key( wp_unslash( $_POST['action2'] ) ) : '';
		}
		if ( ! in_array( $action, array( 'retry', 'delete' ), true ) ) {
			return;
		}

		check_admin_referer( 'bulk-lead_bridge_odoo_log_entries' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'traveeka-lead-bridge-for-odoo-crm' ), '', array( 'response' => 403 ) );
		}

		$ids  = array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) );
		$done = $this->apply( $action, $ids );
		$this->redirect( $action, $done );
	}

	/**
	 * Perform an action.
	 *
	 * @param string $action retry|delete.
	 * @param int[]  $ids    Row ids.
	 *
	 * @return int Rows affected.
	 */
	private function apply( string $action, array $ids ): int {
		$ids = array_values( array_filter( $ids ) );

		if ( 'delete' === $action ) {
			foreach ( $ids as $id ) {
				$this->queue->cancel( $id );
			}
			return $this->log->delete( $ids );
		}

		if ( 'retry' === $action ) {
			$count = 0;
			foreach ( $ids as $id ) {
				if ( $this->log->reset_for_retry( $id ) ) {
					$this->queue->cancel( $id );
					$this->queue->enqueue( $id );
					++$count;
				}
			}
			return $count;
		}

		return 0;
	}

	/**
	 * Redirect back to the list with a notice.
	 *
	 * @param string $action Action.
	 * @param int    $count  Rows affected.
	 *
	 * @return void
	 */
	private function redirect( string $action, int $count ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                   => self::SLUG,
					'lead_bridge_odoo_done'  => $action,
					'lead_bridge_odoo_count' => $count,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'traveeka-lead-bridge-for-odoo-crm' ) );
		}

		$table = new Log_List_Table( $this->log );
		$table->prepare_items();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only notice flags.
		$done  = isset( $_GET['lead_bridge_odoo_done'] ) ? sanitize_key( wp_unslash( $_GET['lead_bridge_odoo_done'] ) ) : '';
		$count = isset( $_GET['lead_bridge_odoo_count'] ) ? absint( $_GET['lead_bridge_odoo_count'] ) : 0;
		// phpcs:enable
		?>
		<div class="wrap lbo-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Odoo Lead Log', 'traveeka-lead-bridge-for-odoo-crm' ); ?></h1>
			<hr class="wp-header-end" />
			<?php
			if ( 'retry' === $done ) {
				/* translators: %d: number of entries. */
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d entry queued for sending.', '%d entries queued for sending.', $count, 'traveeka-lead-bridge-for-odoo-crm' ), $count ) ) . '</p></div>';
			} elseif ( 'delete' === $done ) {
				/* translators: %d: number of entries. */
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d entry deleted.', '%d entries deleted.', $count, 'traveeka-lead-bridge-for-odoo-crm' ), $count ) ) . '</p></div>';
			}
			$table->views();
			?>
			<form method="post">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<?php
				$table->search_box( __( 'Search', 'traveeka-lead-bridge-for-odoo-crm' ), 'lbo-log' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}
}
