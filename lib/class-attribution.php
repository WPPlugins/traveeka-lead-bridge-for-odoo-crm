<?php
/**
 * Marketing attribution (UTM / gclid).
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * First-touch attribution data.
 */
final class Attribution {

	/**
	 * Recognised keys.
	 */
	public const KEYS = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'landing_page', 'referrer' );

	/**
	 * Clean values keyed by KEYS.
	 *
	 * @var array<string, string>
	 */
	private array $values = array();

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $values Raw values; unknown keys are dropped.
	 */
	public function __construct( array $values = array() ) {
		foreach ( self::KEYS as $key ) {
			if ( ! isset( $values[ $key ] ) || ! is_scalar( $values[ $key ] ) ) {
				continue;
			}
			$clean = self::clean( (string) $values[ $key ], in_array( $key, array( 'landing_page', 'referrer' ), true ) ? 500 : 150 );
			if ( '' !== $clean ) {
				$this->values[ $key ] = $clean;
			}
		}
	}

	/**
	 * Get a value.
	 *
	 * @param string $key Key.
	 *
	 * @return string
	 */
	public function get( string $key ): string {
		return $this->values[ $key ] ?? '';
	}

	/**
	 * Whether no attribution was captured.
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		return array() === $this->values;
	}

	/**
	 * Export.
	 *
	 * @return array<string, string>
	 */
	public function to_array(): array {
		return $this->values;
	}

	/**
	 * Strip control characters and markup, trim and cap the length.
	 *
	 * @param string $value Value.
	 * @param int    $max   Max length.
	 *
	 * @return string
	 */
	private static function clean( string $value, int $max ): string {
		$value = strip_tags( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- CMS-agnostic library.
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value );
		$value = trim( $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}
}
