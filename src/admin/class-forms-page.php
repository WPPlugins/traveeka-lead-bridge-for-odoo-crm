<?php
/**
 * Form mapping screen.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Admin;

use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Mapping\Field_Mapping;
use Traveeka\LeadBridge\WP\Field_Discovery;
use Traveeka\LeadBridge\WP\Integrations\Integration_Registry;
use Traveeka\LeadBridge\WP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Lists forms of active integrations and edits their crm.lead mapping.
 */
final class Forms_Page {

	public const SLUG        = 'lead_bridge_odoo_forms';
	public const SAVE_ACTION = 'lead_bridge_odoo_save_mapping';

	/**
	 * Constructor.
	 *
	 * @param Integration_Registry $registry Integrations.
	 */
	public function __construct( private readonly Integration_Registry $registry ) {
	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
	}

	/**
	 * Labels of the supported lead fields.
	 *
	 * @return array<string, array{0: string, 1: string}> Field => [label, help].
	 */
	private function lead_fields(): array {
		return array(
			'name'         => array( __( 'Lead title', 'traveeka-lead-bridge-for-odoo-crm' ), __( 'Empty: "Form title: contact name".', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'contact_name' => array( __( 'Contact name', 'traveeka-lead-bridge-for-odoo-crm' ), __( 'Select first and last name to combine them.', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'email_from'   => array( __( 'E-mail', 'traveeka-lead-bridge-for-odoo-crm' ), __( 'Used to find an existing contact in Odoo.', 'traveeka-lead-bridge-for-odoo-crm' ) ),
			'phone'        => array( __( 'Phone', 'traveeka-lead-bridge-for-odoo-crm' ), '' ),
			'partner_name' => array( __( 'Company name', 'traveeka-lead-bridge-for-odoo-crm' ), '' ),
			'description'  => array( __( 'Notes / message', 'traveeka-lead-bridge-for-odoo-crm' ), __( 'Several fields are added with their label.', 'traveeka-lead-bridge-for-odoo-crm' ) ),
		);
	}

	/**
	 * Render list or edit screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'traveeka-lead-bridge-for-odoo-crm' ) );
		}

		// Read-only navigation parameter; the save handler verifies a nonce.
		$form_key = isset( $_GET['form'] ) ? sanitize_text_field( wp_unslash( $_GET['form'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap lbo-wrap">';
		if ( '' !== $form_key && $this->resolve( $form_key ) ) {
			$this->render_edit( $form_key );
		} else {
			$this->render_list();
		}
		echo '</div>';
	}

	/**
	 * Split a form key and check the integration is available.
	 *
	 * @param string $form_key Form key.
	 *
	 * @return array{0: \Traveeka\LeadBridge\WP\Integrations\Form_Integration, 1: string}|null
	 */
	private function resolve( string $form_key ): ?array {
		$parts = explode( ':', $form_key, 2 );
		if ( 2 !== count( $parts ) || '' === $parts[1] ) {
			return null;
		}
		$integration = $this->registry->get( $parts[0] );
		return null === $integration ? null : array( $integration, $parts[1] );
	}

	/**
	 * Overview of all forms.
	 *
	 * @return void
	 */
	private function render_list(): void {
		echo '<h1>' . esc_html__( 'Forms', 'traveeka-lead-bridge-for-odoo-crm' ) . '</h1>';

		$this->render_notice();

		$available = $this->registry->available();
		if ( array() === $available ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'No supported form plugin is active. Supported: Contact Form 7, WPForms, Gravity Forms, Elementor Pro Forms and Fluent Forms.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p></div>';
			return;
		}

		echo '<p>' . esc_html__( 'Only forms with an enabled mapping that includes an e-mail or phone field are sent to Odoo.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p>';

		$mappings = Settings::mappings();

		foreach ( $available as $integration ) {
			echo '<h2>' . esc_html( $integration->get_label() ) . '</h2>';

			try {
				$forms = $integration->get_forms();
			} catch ( \Throwable $e ) {
				$forms = array();
			}

			if ( array() === $forms ) {
				echo '<p class="description">';
				if ( 'elementor' === $integration->get_id() ) {
					esc_html_e( 'No Elementor forms found yet. Forms appear here once they are published or after the first submission.', 'traveeka-lead-bridge-for-odoo-crm' );
				} else {
					esc_html_e( 'No forms found.', 'traveeka-lead-bridge-for-odoo-crm' );
				}
				echo '</p>';
				continue;
			}

			echo '<table class="widefat striped lbo-forms"><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Form', 'traveeka-lead-bridge-for-odoo-crm' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'ID', 'traveeka-lead-bridge-for-odoo-crm' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Status', 'traveeka-lead-bridge-for-odoo-crm' ) . '</th>';
			echo '<th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'traveeka-lead-bridge-for-odoo-crm' ) . '</span></th>';
			echo '</tr></thead><tbody>';

			foreach ( $forms as $form_id => $title ) {
				$key     = Form_Submission::make_form_key( $integration->get_id(), (string) $form_id );
				$mapping = isset( $mappings[ $key ] ) ? Field_Mapping::from_array( $mappings[ $key ] ) : null;

				if ( null === $mapping ) {
					$status = '<span class="lbo-badge">' . esc_html__( 'Not configured', 'traveeka-lead-bridge-for-odoo-crm' ) . '</span>';
				} elseif ( $mapping->is_usable() ) {
					$status = '<span class="lbo-badge lbo-badge--success">' . esc_html__( 'Active', 'traveeka-lead-bridge-for-odoo-crm' ) . '</span>';
				} elseif ( ! $mapping->enabled ) {
					$status = '<span class="lbo-badge">' . esc_html__( 'Disabled', 'traveeka-lead-bridge-for-odoo-crm' ) . '</span>';
				} else {
					$status = '<span class="lbo-badge lbo-badge--warning">' . esc_html__( 'Incomplete: map e-mail or phone', 'traveeka-lead-bridge-for-odoo-crm' ) . '</span>';
				}

				$url = add_query_arg(
					array(
						'page' => self::SLUG,
						'form' => rawurlencode( $key ),
					),
					admin_url( 'admin.php' )
				);

				printf(
					'<tr><td><strong>%1$s</strong></td><td><code>%2$s</code></td><td>%3$s</td><td><a class="button" href="%4$s">%5$s</a></td></tr>',
					esc_html( '' !== $title ? $title : '#' . $form_id ),
					esc_html( (string) $form_id ),
					wp_kses_post( $status ),
					esc_url( $url ),
					esc_html__( 'Edit mapping', 'traveeka-lead-bridge-for-odoo-crm' )
				);
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Mapping editor.
	 *
	 * @param string $form_key Form key.
	 *
	 * @return void
	 */
	private function render_edit( string $form_key ): void {
		[ $integration, $form_id ] = $this->resolve( $form_key );

		$forms  = $integration->get_forms();
		$title  = $forms[ $form_id ] ?? '#' . $form_id;
		$fields = $integration->get_fields( $form_id ) + Field_Discovery::fields_for( $form_key );

		$mapping = Settings::mapping( $form_key ) ?? new Field_Mapping( false, array() );

		printf(
			'<h1>%1$s</h1><p><a href="%2$s">&larr; %3$s</a></p>',
			/* translators: 1: form plugin name, 2: form title. */
			esc_html( sprintf( __( 'Mapping: %1$s – %2$s', 'traveeka-lead-bridge-for-odoo-crm' ), $integration->get_label(), $title ) ),
			esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
			esc_html__( 'All forms', 'traveeka-lead-bridge-for-odoo-crm' )
		);

		if ( array() === $fields ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The fields of this form could not be read. Submit the form once and reload this page.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p></div>';
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
			<input type="hidden" name="form_key" value="<?php echo esc_attr( $form_key ); ?>" />
			<?php wp_nonce_field( self::SAVE_ACTION . '|' . $form_key, '_lead_bridge_odoo_nonce' ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Send to Odoo', 'traveeka-lead-bridge-for-odoo-crm' ); ?></th>
					<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $mapping->enabled ); ?> /> <?php esc_html_e( 'Create a lead in Odoo for every submission of this form', 'traveeka-lead-bridge-for-odoo-crm' ); ?></label></td>
				</tr>
				<?php
				foreach ( $this->lead_fields() as $lead_field => [ $label, $help ] ) :
					$selected = $mapping->keys_for( $lead_field );
					$multiple = in_array( $lead_field, array( 'contact_name', 'description' ), true );
					$id       = 'lead_bridge_odoo_map_' . $lead_field;
					?>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br /><code class="lbo-odoo-field"><?php echo esc_html( $lead_field ); ?></code></th>
						<td>
							<select id="<?php echo esc_attr( $id ); ?>" name="map[<?php echo esc_attr( $lead_field ); ?>][]"<?php echo $multiple ? ' multiple size="5" class="lbo-multi"' : ''; ?>>
								<?php if ( ! $multiple ) : ?>
									<option value=""><?php esc_html_e( '— not mapped —', 'traveeka-lead-bridge-for-odoo-crm' ); ?></option>
								<?php endif; ?>
								<?php foreach ( $fields as $field_key => $field_label ) : ?>
									<option value="<?php echo esc_attr( (string) $field_key ); ?>" <?php selected( in_array( (string) $field_key, $selected, true ) ); ?>><?php echo esc_html( $field_label . ' (' . $field_key . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php if ( '' !== $help ) : ?>
								<p class="description"><?php echo esc_html( $help ); ?><?php echo $multiple ? ' ' . esc_html__( 'Hold Ctrl/Cmd to select several fields.', 'traveeka-lead-bridge-for-odoo-crm' ) : ''; ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Other fields', 'traveeka-lead-bridge-for-odoo-crm' ); ?></th>
					<td><label><input type="checkbox" name="append_unmapped" value="1" <?php checked( $mapping->append_unmapped ); ?> /> <?php esc_html_e( 'Add all other filled-in fields to the lead notes', 'traveeka-lead-bridge-for-odoo-crm' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save mapping', 'traveeka-lead-bridge-for-odoo-crm' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Save handler (admin-post).
	 *
	 * @return void
	 */
	public function handle_save(): void {
		$form_key = isset( $_POST['form_key'] ) ? sanitize_text_field( wp_unslash( $_POST['form_key'] ) ) : '';

		check_admin_referer( self::SAVE_ACTION . '|' . $form_key, '_lead_bridge_odoo_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'traveeka-lead-bridge-for-odoo-crm' ), '', array( 'response' => 403 ) );
		}

		if ( null === $this->resolve( $form_key ) ) {
			wp_die( esc_html__( 'Unknown form.', 'traveeka-lead-bridge-for-odoo-crm' ), '', array( 'response' => 400 ) );
		}

		$map = array();
		if ( isset( $_POST['map'] ) && is_array( $_POST['map'] ) ) {
			$raw = map_deep( wp_unslash( $_POST['map'] ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by map_deep().
			foreach ( Field_Mapping::LEAD_FIELDS as $lead_field ) {
				if ( isset( $raw[ $lead_field ] ) ) {
					$map[ $lead_field ] = array_values( array_filter( array_map( 'strval', (array) $raw[ $lead_field ] ) ) );
				}
			}
		}

		$mapping = new Field_Mapping( ! empty( $_POST['enabled'] ), $map, ! empty( $_POST['append_unmapped'] ) );
		Settings::save_mapping( $form_key, $mapping );

		$notice = $mapping->enabled && ! $mapping->is_usable() ? 'incomplete' : 'saved';

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                    => self::SLUG,
					'lead_bridge_odoo_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Notice after saving.
	 *
	 * @return void
	 */
	private function render_notice(): void {
		$notice = isset( $_GET['lead_bridge_odoo_notice'] ) ? sanitize_key( wp_unslash( $_GET['lead_bridge_odoo_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag.

		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Mapping saved.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p></div>';
		} elseif ( 'incomplete' === $notice ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Mapping saved, but nothing will be sent until an e-mail or phone field is mapped.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p></div>';
		}
	}
}
