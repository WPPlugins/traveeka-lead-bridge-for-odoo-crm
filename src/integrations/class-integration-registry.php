<?php
/**
 * Integration registry.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Holds all adapters and boots the ones whose form plugin is active.
 */
final class Integration_Registry {

	/**
	 * Adapters keyed by id.
	 *
	 * @var array<string, Form_Integration>|null
	 */
	private ?array $integrations = null;

	/**
	 * All registered adapters (available or not).
	 *
	 * @return array<string, Form_Integration>
	 */
	public function all(): array {
		if ( null === $this->integrations ) {
			$list = array(
				new Contact_Form_7(),
				new WPForms(),
				new Gravity_Forms(),
				new Elementor_Pro(),
				new Fluent_Forms(),
			);

			/**
			 * Filters the form integrations. Add your own Form_Integration here.
			 *
			 * @param Form_Integration[] $list Integrations.
			 */
			$list = apply_filters( 'lead_bridge_odoo_integrations', $list );

			$this->integrations = array();
			foreach ( (array) $list as $integration ) {
				if ( $integration instanceof Form_Integration ) {
					$this->integrations[ $integration->get_id() ] = $integration;
				}
			}
		}
		return $this->integrations;
	}

	/**
	 * Adapters whose form plugin is active.
	 *
	 * @return array<string, Form_Integration>
	 */
	public function available(): array {
		return array_filter( $this->all(), static fn( Form_Integration $i ): bool => $i->is_available() );
	}

	/**
	 * One adapter (only if available).
	 *
	 * @param string $id Id.
	 *
	 * @return Form_Integration|null
	 */
	public function get( string $id ): ?Form_Integration {
		$available = $this->available();
		return $available[ $id ] ?? null;
	}

	/**
	 * Hook every available adapter.
	 *
	 * @param callable $handler Submission handler.
	 *
	 * @return void
	 */
	public function register( callable $handler ): void {
		foreach ( $this->available() as $integration ) {
			$integration->register( $handler );
		}
	}
}
