<?php
/**
 * Settings screen.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Admin;

use Traveeka\LeadBridge\Core\Odoo\Connection_Config;
use Traveeka\LeadBridge\Core\Odoo_Exception;
use Traveeka\LeadBridge\WP\Email_Service;
use Traveeka\LeadBridge\WP\Odoo_Service;
use Traveeka\LeadBridge\WP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings API registration, rendering and the "Test connection" AJAX action.
 */
final class Settings_Page {

	public const SLUG        = 'lead_bridge_odoo';
	public const GROUP       = 'lead_bridge_odoo';
	public const AJAX_ACTION = 'lead_bridge_odoo_test_connection';

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_test_connection' ) );
	}

	/**
	 * Register setting, sections and fields.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);

		add_settings_section( 'lead_bridge_odoo_delivery', __( 'Delivery', 'traveeka-lead-bridge-for-odoo-crm' ), '__return_false', self::SLUG );
		add_settings_section( 'lead_bridge_odoo_connection', __( 'Odoo connection (API only)', 'traveeka-lead-bridge-for-odoo-crm' ), array( $this, 'render_connection_intro' ), self::SLUG );
		add_settings_section( 'lead_bridge_odoo_leads', __( 'Leads (API only)', 'traveeka-lead-bridge-for-odoo-crm' ), '__return_false', self::SLUG );
		add_settings_section( 'lead_bridge_odoo_tracking', __( 'Attribution, queue and privacy', 'traveeka-lead-bridge-for-odoo-crm' ), '__return_false', self::SLUG );

		$fields = array(
			'delivery'            => array( 'lead_bridge_odoo_delivery', __( 'Send leads via', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'alias_email'         => array( 'lead_bridge_odoo_delivery', __( 'E-mail address of the sales team', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'email_sender'        => array( 'lead_bridge_odoo_delivery', __( 'Sender of the e-mail', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'url'                 => array( 'lead_bridge_odoo_connection', __( 'Odoo URL', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'database'            => array( 'lead_bridge_odoo_connection', __( 'Database', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'api_key'             => array( 'lead_bridge_odoo_connection', __( 'API key', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'protocol'            => array( 'lead_bridge_odoo_connection', __( 'API protocol', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'username'            => array( 'lead_bridge_odoo_connection', __( 'Username (XML-RPC only)', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'lead_type'           => array( 'lead_bridge_odoo_leads', __( 'Create as', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'team_id'             => array( 'lead_bridge_odoo_leads', __( 'Sales team ID', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'create_partner'      => array( 'lead_bridge_odoo_leads', __( 'Contacts', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'capture_attribution' => array( 'lead_bridge_odoo_tracking', __( 'UTM / gclid capture', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'resolve_utm'         => array( 'lead_bridge_odoo_tracking', __( 'UTM records', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'gclid_field'         => array( 'lead_bridge_odoo_tracking', __( 'gclid field in Odoo', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'max_attempts'        => array( 'lead_bridge_odoo_tracking', __( 'Max attempts', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'failure_email'       => array( 'lead_bridge_odoo_tracking', __( 'Report failures to', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'log_retention_days'  => array( 'lead_bridge_odoo_tracking', __( 'Keep log for', 'traveeka-lead-bridge-for-odoo-crm' ) ),
		);

		foreach ( $fields as $key => [ $section, $label ] ) {
			add_settings_field(
				'lead_bridge_odoo_' . $key,
				$label,
				array( $this, 'render_field' ),
				self::SLUG,
				$section,
				array(
					'key'       => $key,
					'label_for' => in_array( $key, array( 'create_partner', 'capture_attribution', 'resolve_utm' ), true ) ? null : 'lead_bridge_odoo_' . $key,
				)
			);
		}
	}

	/**
	 * Sanitize the settings array.
	 *
	 * @param mixed $input Raw input.
	 *
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ): array {
		$old   = Settings::all();
		$input = is_array( $input ) ? $input : array();
		$out   = Settings::defaults();

		$raw_alias           = trim( (string) ( $input['alias_email'] ?? '' ) );
		$out['delivery']     = 'email' === ( $input['delivery'] ?? '' ) ? 'email' : 'api';
		$out['alias_email']  = sanitize_email( $raw_alias );
		$out['email_sender'] = 'visitor' === ( $input['email_sender'] ?? '' ) ? 'visitor' : 'site';
		if ( ( '' !== $raw_alias || 'email' === $out['delivery'] ) && ! is_email( $out['alias_email'] ) ) {
			add_settings_error( Settings::OPTION, 'lead_bridge_odoo_alias', __( 'Enter a valid e-mail address for the Odoo sales team.', 'traveeka-lead-bridge-for-odoo-crm' ) );
		}

		// A URL from wp-config.php is stored as well, so a saved key stays bound to it when the constant is removed.
		$raw_url         = Settings::url_from_constant() ? Settings::url() : trim( (string) ( $input['url'] ?? '' ) );
		$out['url']      = untrailingslashit( esc_url_raw( $raw_url, array( 'https', 'http' ) ) );
		$out['database'] = sanitize_text_field( (string) ( $input['database'] ?? '' ) );
		$out['username'] = sanitize_text_field( (string) ( $input['username'] ?? '' ) );

		// The key is never printed back; an empty field keeps the stored key.
		$new_key = trim( sanitize_text_field( (string) ( $input['api_key'] ?? '' ) ) );
		if ( ! empty( $input['api_key_clear'] ) ) {
			$out['api_key'] = '';
		} elseif ( '' !== $new_key ) {
			$out['api_key'] = $new_key;
		} elseif ( '' !== (string) $old['api_key'] && Connection_Config::origin( (string) $old['url'] ) !== Connection_Config::origin( $out['url'] ) ) {
			// Never send a stored key to another server than the one it was entered for.
			$out['api_key'] = '';
			add_settings_error( Settings::OPTION, 'lead_bridge_odoo_api_key_cleared', __( 'The Odoo URL now points to another server, so the stored API key was removed. Enter the API key for the new server.', 'traveeka-lead-bridge-for-odoo-crm' ), 'warning' );
		} else {
			$out['api_key'] = (string) $old['api_key'];
		}

		$protocol        = sanitize_key( (string) ( $input['protocol'] ?? '' ) );
		$out['protocol'] = in_array( $protocol, array( Connection_Config::PROTOCOL_AUTO, Connection_Config::PROTOCOL_JSON2, Connection_Config::PROTOCOL_XMLRPC ), true ) ? $protocol : Connection_Config::PROTOCOL_AUTO;

		$out['lead_type']           = 'opportunity' === ( $input['lead_type'] ?? '' ) ? 'opportunity' : 'lead';
		$out['team_id']             = absint( $input['team_id'] ?? 0 );
		$out['create_partner']      = ! empty( $input['create_partner'] );
		$out['capture_attribution'] = ! empty( $input['capture_attribution'] );
		$out['resolve_utm']         = ! empty( $input['resolve_utm'] );
		$out['max_attempts']        = min( 10, max( 1, absint( $input['max_attempts'] ?? 10 ) ) );
		$out['log_retention_days']  = min( 3650, absint( $input['log_retention_days'] ?? 90 ) );

		// An empty field switches the notification off; an invalid address keeps the old one.
		$raw_failure          = trim( (string) ( $input['failure_email'] ?? '' ) );
		$out['failure_email'] = sanitize_email( $raw_failure );
		if ( '' !== $raw_failure && ! is_email( $out['failure_email'] ) ) {
			$out['failure_email'] = (string) $old['failure_email'];
			add_settings_error( Settings::OPTION, 'lead_bridge_odoo_failure_email', __( 'The e-mail address for failure reports is not valid. The previous value was kept.', 'traveeka-lead-bridge-for-odoo-crm' ) );
		}

		$gclid = sanitize_key( (string) ( $input['gclid_field'] ?? '' ) );
		if ( '' !== $gclid && ! preg_match( '/^x_[a-z0-9_]+$/', $gclid ) ) {
			add_settings_error( Settings::OPTION, 'lead_bridge_odoo_gclid', __( 'The gclid field must be a custom Odoo field starting with "x_". The value was not saved.', 'traveeka-lead-bridge-for-odoo-crm' ) );
			$gclid = '';
		}
		$out['gclid_field'] = $gclid;

		if ( '' !== $raw_url && '' === $out['url'] ) {
			add_settings_error( Settings::OPTION, 'lead_bridge_odoo_url', __( 'The Odoo URL is not valid.', 'traveeka-lead-bridge-for-odoo-crm' ) );
		}
		if ( Connection_Config::PROTOCOL_XMLRPC === $out['protocol'] && ( '' === $out['username'] || '' === $out['database'] ) ) {
			add_settings_error( Settings::OPTION, 'lead_bridge_odoo_xmlrpc', __( 'XML-RPC needs both a database name and a username.', 'traveeka-lead-bridge-for-odoo-crm' ), 'warning' );
		}

		// Connection details changed: forget the detected Odoo version.
		delete_transient( Settings::VERSION_CACHE );

		return $out;
	}

	/**
	 * Section intro.
	 *
	 * @return void
	 */
	public function render_connection_intro(): void {
		echo '<p>' . esc_html__( 'Create an API key in Odoo under Preferences → Account Security → New API Key. Odoo 19+ uses the JSON-2 API; older versions fall back to XML-RPC.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
	}

	/**
	 * Render one field.
	 *
	 * @param array{key: string} $args Field args.
	 *
	 * @return void
	 */
	public function render_field( array $args ): void {
		$key   = $args['key'];
		$value = Settings::get( $key );
		$name  = Settings::OPTION . '[' . $key . ']';
		$id    = 'lead_bridge_odoo_' . $key;

		switch ( $key ) {
			case 'delivery':
				$this->render_select(
					$id,
					$name,
					(string) $value,
					array(
						'api'   => __( 'Odoo API (recommended)', 'traveeka-lead-bridge-for-odoo-crm' ),
						'email' => __( 'E-mail to the sales team', 'traveeka-lead-bridge-for-odoo-crm' ),
					)
				);
				echo '<p class="description">' . esc_html__( 'E-mail is meant for Odoo Online plans without the API. Phone, company and campaign data are then only in the message, and the plugin cannot check whether Odoo created the lead.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'alias_email':
				printf( '<input type="email" class="regular-text code" id="%1$s" name="%2$s" value="%3$s" placeholder="info@example.odoo.com" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				echo '<p class="description">' . esc_html__( 'E-mail only. In Odoo: CRM → Configuration → Sales Teams → Email Alias. Accept e-mails from Everyone.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'email_sender':
				$this->render_select(
					$id,
					$name,
					(string) $value,
					array(
						'site'    => __( 'This website', 'traveeka-lead-bridge-for-odoo-crm' ),
						'visitor' => __( 'The visitor', 'traveeka-lead-bridge-for-odoo-crm' ),
					)
				);
				echo '<p class="description">' . esc_html__( 'E-mail only. This website: most reliable, but Odoo shows the address of the website on the lead; the address of the visitor is in the message. The visitor: Odoo shows the right address, but mail servers may refuse the e-mail and many SMTP plugins replace the sender.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'url':
				if ( Settings::url_from_constant() ) {
					echo '<p><code>' . esc_html( Settings::url() ) . '</code></p>';
					echo '<p class="description"><code>LEAD_BRIDGE_ODOO_URL</code> ' . esc_html__( 'is defined in wp-config.php and is used instead of a stored URL.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
					break;
				}
				printf( '<input type="url" class="regular-text code" id="%1$s" name="%2$s" value="%3$s" placeholder="https://example.odoo.com" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;

			case 'database':
				printf( '<input type="text" class="regular-text code" id="%1$s" name="%2$s" value="%3$s" autocomplete="off" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				echo '<p class="description">' . esc_html__( 'Required for XML-RPC and for Odoo servers hosting several databases.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'username':
				printf( '<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s" autocomplete="off" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				echo '<p class="description">' . esc_html__( 'Login of the Odoo user that owns the API key. Only used for Odoo 18 and older.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'api_key':
				if ( Settings::api_key_from_constant() ) {
					echo '<p><code>LEAD_BRIDGE_ODOO_API_KEY</code> ' . esc_html__( 'is defined in wp-config.php and is used instead of a stored key.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
					break;
				}
				if ( Settings::has_api_key_constant() ) {
					echo '<p><code>LEAD_BRIDGE_ODOO_API_KEY</code> ' . esc_html__( 'is ignored: on a multisite network it is only used when LEAD_BRIDGE_ODOO_URL is also defined in wp-config.php.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				}
				$has_key = '' !== (string) $value;
				printf(
					'<input type="password" class="regular-text code" id="%1$s" name="%2$s" value="" autocomplete="new-password" placeholder="%3$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $has_key ? __( 'Saved – leave empty to keep', 'traveeka-lead-bridge-for-odoo-crm' ) : '' )
				);
				if ( $has_key ) {
					printf(
						'<p><label><input type="checkbox" name="%1$s" value="1" /> %2$s</label></p>',
						esc_attr( Settings::OPTION . '[api_key_clear]' ),
						esc_html__( 'Remove the stored API key', 'traveeka-lead-bridge-for-odoo-crm' )
					);
				}
				echo '<p class="description">' . esc_html__( 'Odoo 20 and newer: choose the RPC scope when you create the key, not MCP, and do not use a read-only key.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				echo '<p class="description">' . esc_html__( 'The key is stored in the WordPress database and is never shown again. It is removed when the Odoo URL changes to another server. For extra safety, define LEAD_BRIDGE_ODOO_API_KEY and LEAD_BRIDGE_ODOO_URL in wp-config.php instead.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'protocol':
				$options = array(
					Connection_Config::PROTOCOL_AUTO   => __( 'Automatic (detect Odoo version)', 'traveeka-lead-bridge-for-odoo-crm' ),
					Connection_Config::PROTOCOL_JSON2  => __( 'JSON-2 API (Odoo 19+)', 'traveeka-lead-bridge-for-odoo-crm' ),
					Connection_Config::PROTOCOL_XMLRPC => __( 'XML-RPC (Odoo 18 and older)', 'traveeka-lead-bridge-for-odoo-crm' ),
				);
				$this->render_select( $id, $name, (string) $value, $options );
				break;

			case 'lead_type':
				$this->render_select(
					$id,
					$name,
					(string) $value,
					array(
						'lead'        => __( 'Lead', 'traveeka-lead-bridge-for-odoo-crm' ),
						'opportunity' => __( 'Opportunity', 'traveeka-lead-bridge-for-odoo-crm' ),
					)
				);
				echo '<p class="description">' . esc_html__( 'Choose Opportunity when the Leads option is disabled in the Odoo CRM settings.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'team_id':
				printf( '<input type="number" min="0" step="1" class="small-text" id="%1$s" name="%2$s" value="%3$d" />', esc_attr( $id ), esc_attr( $name ), absint( $value ) );
				echo '<p class="description">' . esc_html__( 'Optional. Leave 0 to let Odoo pick the default sales team.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'create_partner':
				$this->render_checkbox( $name, (bool) $value, __( 'Create a contact in Odoo when no contact with the same e-mail address exists. Existing contacts are always linked instead of duplicated.', 'traveeka-lead-bridge-for-odoo-crm' ) );
				break;

			case 'capture_attribution':
				$this->render_checkbox( $name, (bool) $value, __( 'Remember utm_source, utm_medium, utm_campaign, utm_term, utm_content and gclid of the first visit in a first-party cookie (lbo_attribution).', 'traveeka-lead-bridge-for-odoo-crm' ) );
				echo '<p class="description">' . esc_html__( 'This is a marketing cookie: mention it in your cookie policy, or use the lead_bridge_odoo_capture_attribution filter to tie it to your consent tool.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'resolve_utm':
				$this->render_checkbox( $name, (bool) $value, __( 'Link the lead to Odoo UTM source, medium and campaign records (created when missing).', 'traveeka-lead-bridge-for-odoo-crm' ) );
				break;

			case 'gclid_field':
				printf( '<input type="text" class="regular-text code" id="%1$s" name="%2$s" value="%3$s" placeholder="x_gclid" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				echo '<p class="description">' . esc_html__( 'Optional custom field on crm.lead. The gclid is always added to the lead description as well.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'max_attempts':
				printf( '<input type="number" min="1" max="10" class="small-text" id="%1$s" name="%2$s" value="%3$d" />', esc_attr( $id ), esc_attr( $name ), absint( $value ) );
				echo '<p class="description">' . esc_html__( 'Failed sends are retried with exponential backoff (1, 2, 4, 8… minutes). With 10 attempts the plugin keeps trying for about 8.5 hours.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'failure_email':
				printf( '<input type="email" class="regular-text" id="%1$s" name="%2$s" value="%3$s" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				echo '<p class="description">' . esc_html__( 'Receives an e-mail when a lead could not be sent and the plugin has stopped trying, at most once per hour. Leave empty to switch this off.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;

			case 'log_retention_days':
				printf( '<input type="number" min="0" max="3650" class="small-text" id="%1$s" name="%2$s" value="%3$d" /> %4$s', esc_attr( $id ), esc_attr( $name ), absint( $value ), esc_html__( 'days', 'traveeka-lead-bridge-for-odoo-crm' ) );
				echo '<p class="description">' . esc_html__( 'Sent and failed entries contain personal data and are deleted after this period. 0 keeps them forever.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';
				break;
		}
	}

	/**
	 * Render a select.
	 *
	 * @param string                $id      Id.
	 * @param string                $name    Name.
	 * @param string                $current Current value.
	 * @param array<string, string> $options Options.
	 *
	 * @return void
	 */
	private function render_select( string $id, string $name, string $current, array $options ): void {
		printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );
		foreach ( $options as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Render a checkbox.
	 *
	 * @param string $name    Name.
	 * @param bool   $checked Checked.
	 * @param string $label   Label.
	 *
	 * @return void
	 */
	private function render_checkbox( string $name, bool $checked, string $label ): void {
		printf(
			'<label><input type="checkbox" name="%1$s" value="1"%2$s /> %3$s</label>',
			esc_attr( $name ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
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
		?>
		<div class="wrap lbo-wrap">
			<h1><?php esc_html_e( 'Traveeka Lead Bridge for Odoo CRM', 'traveeka-lead-bridge-for-odoo-crm' ); ?></h1>
			<?php settings_errors( Settings::OPTION ); ?>
			<form method="post" action="options.php">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::SLUG );
				submit_button();
				?>
			</form>

			<hr />
			<h2><?php esc_html_e( 'Test connection', 'traveeka-lead-bridge-for-odoo-crm' ); ?></h2>
			<p><?php esc_html_e( 'Uses the saved settings. Save your changes first.', 'traveeka-lead-bridge-for-odoo-crm' ); ?>
				<?php
				if ( Settings::uses_email() ) {
					esc_html_e( 'This sends a test lead by e-mail.', 'traveeka-lead-bridge-for-odoo-crm' );
				}
				?>
			</p>
			<p>
				<button type="button" class="button button-secondary" id="lbo-test-connection"><?php esc_html_e( 'Test connection', 'traveeka-lead-bridge-for-odoo-crm' ); ?></button>
				<span class="spinner" id="lbo-test-spinner"></span>
			</p>
			<div id="lbo-test-result" role="status" aria-live="polite"></div>

			<hr />
			<p class="description lbo-disclaimer"><?php esc_html_e( 'Traveeka Lead Bridge for Odoo CRM is developed by Traveeka BV, an independent third party. It is not developed, endorsed or supported by Odoo S.A. Odoo is a trademark of Odoo S.A.', 'traveeka-lead-bridge-for-odoo-crm' ); ?></p>
		</div>
		<?php
	}

	/**
	 * AJAX: test the connection.
	 *
	 * @return void
	 */
	public function ajax_test_connection(): void {
		check_ajax_referer( self::AJAX_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'traveeka-lead-bridge-for-odoo-crm' ) ), 403 );
		}

		try {
			if ( Settings::uses_email() ) {
				( new Email_Service() )->test();
				/* translators: %s: e-mail address. */
				wp_send_json_success( array( 'message' => sprintf( __( 'Test e-mail sent to %s. Check in Odoo whether a lead was created.', 'traveeka-lead-bridge-for-odoo-crm' ), (string) Settings::get( 'alias_email' ) ) ) );
			}
			$result = ( new Odoo_Service() )->test();
		} catch ( Odoo_Exception $e ) {
			wp_send_json_error(
				array(
					/* translators: %s: error message returned by Odoo or the HTTP layer. */
					'message' => sprintf( __( 'Connection failed: %s', 'traveeka-lead-bridge-for-odoo-crm' ), $e->getMessage() ),
				)
			);
		}

		$protocol = Connection_Config::PROTOCOL_JSON2 === $result['protocol'] ? 'JSON-2' : 'XML-RPC';
		$message  = null !== $result['version']
			/* translators: 1: Odoo major version, 2: protocol name, 3: number of leads, 4: number of contacts. */
			? sprintf( __( 'Connected to Odoo %1$d via %2$s. Access OK: %3$d leads, %4$d contacts visible.', 'traveeka-lead-bridge-for-odoo-crm' ), $result['version'], $protocol, $result['leads'], $result['partners'] )
			/* translators: 1: protocol name, 2: number of leads, 3: number of contacts. */
			: sprintf( __( 'Connected via %1$s. Access OK: %2$d leads, %3$d contacts visible.', 'traveeka-lead-bridge-for-odoo-crm' ), $protocol, $result['leads'], $result['partners'] );

		wp_send_json_success( array( 'message' => $message ) );
	}
}
