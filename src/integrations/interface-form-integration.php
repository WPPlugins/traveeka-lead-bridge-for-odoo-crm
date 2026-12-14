<?php
/**
 * Form plugin adapter contract.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Integrations;

use Traveeka\LeadBridge\Core\Form_Submission;

defined( 'ABSPATH' ) || exit;

/**
 * One adapter per form plugin.
 */
interface Form_Integration {

	/**
	 * Short machine id, used in form keys (e.g. "cf7").
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human readable name.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Whether the form plugin is active.
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Hook into the form plugin. The callback receives a Form_Submission.
	 *
	 * @param callable(Form_Submission): int $handler Submission handler.
	 *
	 * @return void
	 */
	public function register( callable $handler ): void;

	/**
	 * Forms known to the plugin.
	 *
	 * @return array<string, string> Form id => title.
	 */
	public function get_forms(): array;

	/**
	 * Fields of a form.
	 *
	 * @param string $form_id Form id.
	 *
	 * @return array<string, string> Field key => label.
	 */
	public function get_fields( string $form_id ): array;
}
