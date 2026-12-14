<?php
/**
 * Admin menu and assets.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin menu and enqueues admin assets on our screens only.
 */
final class Admin {

	/**
	 * Hook suffixes of our pages.
	 *
	 * @var string[]
	 */
	private array $hooks = array();

	/**
	 * Constructor.
	 *
	 * @param Settings_Page $settings Settings page.
	 * @param Forms_Page    $forms    Forms page.
	 * @param Log_Page      $log      Log page.
	 */
	public function __construct(
		private readonly Settings_Page $settings,
		private readonly Forms_Page $forms,
		private readonly Log_Page $log
	) {
	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->settings->register();
		$this->forms->register();
		$this->log->register();

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'set-screen-option', array( $this, 'save_screen_option' ), 10, 3 );
		add_filter( 'plugin_action_links_' . plugin_basename( LEAD_BRIDGE_ODOO_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Admin menu.
	 *
	 * @return void
	 */
	public function menu(): void {
		$this->hooks[] = (string) add_menu_page(
			__( 'Traveeka Lead Bridge for Odoo CRM', 'traveeka-lead-bridge-for-odoo-crm' ),
			__( 'Lead Bridge', 'traveeka-lead-bridge-for-odoo-crm' ),
			'manage_options',
			Settings_Page::SLUG,
			array( $this->settings, 'render' ),
			'dashicons-randomize',
			81
		);
		$this->hooks[] = (string) add_submenu_page( Settings_Page::SLUG, __( 'Settings', 'traveeka-lead-bridge-for-odoo-crm' ), __( 'Settings', 'traveeka-lead-bridge-for-odoo-crm' ), 'manage_options', Settings_Page::SLUG, array( $this->settings, 'render' ) );
		$this->hooks[] = (string) add_submenu_page( Settings_Page::SLUG, __( 'Forms', 'traveeka-lead-bridge-for-odoo-crm' ), __( 'Forms', 'traveeka-lead-bridge-for-odoo-crm' ), 'manage_options', Forms_Page::SLUG, array( $this->forms, 'render' ) );

		$log_hook      = (string) add_submenu_page( Settings_Page::SLUG, __( 'Log', 'traveeka-lead-bridge-for-odoo-crm' ), __( 'Log', 'traveeka-lead-bridge-for-odoo-crm' ), 'manage_options', Log_Page::SLUG, array( $this->log, 'render' ) );
		$this->hooks[] = $log_hook;
		add_action( 'load-' . $log_hook, array( $this->log, 'on_load' ) );
	}

	/**
	 * Enqueue admin CSS/JS on our screens.
	 *
	 * @param string $hook_suffix Current screen.
	 *
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, $this->hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'traveeka-lead-bridge-for-odoo-crm-admin', LEAD_BRIDGE_ODOO_PLUGIN_URL . 'assets/css/admin.css', array(), LEAD_BRIDGE_ODOO_VERSION );
		wp_enqueue_script(
			'traveeka-lead-bridge-for-odoo-crm-admin',
			LEAD_BRIDGE_ODOO_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			LEAD_BRIDGE_ODOO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'traveeka-lead-bridge-for-odoo-crm-admin',
			'leadBridgeOdooAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => Settings_Page::AJAX_ACTION,
				'nonce'   => wp_create_nonce( Settings_Page::AJAX_ACTION ),
				'i18n'    => array(
					'testing' => __( 'Testing…', 'traveeka-lead-bridge-for-odoo-crm' ),
					'failed'  => __( 'The request failed. Check your network connection.', 'traveeka-lead-bridge-for-odoo-crm' ),
					'confirm' => __( 'Delete this log entry permanently?', 'traveeka-lead-bridge-for-odoo-crm' ),
				),
			)
		);
	}

	/**
	 * Persist the per-page screen option.
	 *
	 * @param mixed  $status Default.
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 *
	 * @return mixed
	 */
	public function save_screen_option( $status, $option, $value ) {
		return 'lead_bridge_odoo_log_per_page' === $option ? min( 200, max( 1, absint( $value ) ) ) : $status;
	}

	/**
	 * "Settings" link on the plugins screen.
	 *
	 * @param string[] $links Links.
	 *
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=' . Settings_Page::SLUG ) ), esc_html__( 'Settings', 'traveeka-lead-bridge-for-odoo-crm' ) )
		);
		return $links;
	}
}
