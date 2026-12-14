<?php
/**
 * First-touch UTM / gclid capture.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Attribution;

defined( 'ABSPATH' ) || exit;

/**
 * Sets a first-party cookie client-side (works behind full-page caches) and
 * reads it back server-side when a form is submitted.
 */
final class Attribution_Tracker {

	public const COOKIE = 'lbo_attribution';

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether capture is enabled.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		/**
		 * Filters whether UTM/gclid attribution is captured (e.g. to respect a consent tool).
		 *
		 * @param bool $enabled Setting value.
		 */
		return (bool) apply_filters( 'lead_bridge_odoo_capture_attribution', (bool) Settings::get( 'capture_attribution' ) );
	}

	/**
	 * Enqueue the tiny capture script.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! self::enabled() ) {
			return;
		}

		wp_enqueue_script(
			'traveeka-lead-bridge-for-odoo-crm-attribution',
			LEAD_BRIDGE_ODOO_PLUGIN_URL . 'assets/js/attribution.js',
			array(),
			LEAD_BRIDGE_ODOO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		/**
		 * Filters the attribution cookie lifetime in days.
		 *
		 * @param int $days Days.
		 */
		$days = (int) apply_filters( 'lead_bridge_odoo_cookie_days', 90 );

		wp_localize_script(
			'traveeka-lead-bridge-for-odoo-crm-attribution',
			'leadBridgeOdoo',
			array(
				'cookie' => self::COOKIE,
				'days'   => max( 1, $days ),
				'secure' => is_ssl(),
			)
		);
	}

	/**
	 * Attribution of the current visitor.
	 *
	 * @return Attribution
	 */
	public static function current(): Attribution {
		if ( ! self::enabled() || empty( $_COOKIE[ self::COOKIE ] ) ) {
			return new Attribution();
		}

		$raw  = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return new Attribution();
		}

		$clean = array();
		foreach ( Attribution::KEYS as $key ) {
			if ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
				$clean[ $key ] = in_array( $key, array( 'landing_page', 'referrer' ), true )
					? esc_url_raw( (string) $data[ $key ] )
					: sanitize_text_field( (string) $data[ $key ] );
			}
		}

		return new Attribution( $clean );
	}
}
