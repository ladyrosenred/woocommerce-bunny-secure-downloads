<?php

namespace WCBunnySecureDownloads\Support;

use WCBunnySecureDownloads\Settings;

defined( 'ABSPATH' ) || exit;

final class Logger {
	/**
	 * @param array<string, mixed> $context
	 */
	public static function debug( string $message, array $context = array() ): void {
		if ( 'yes' !== Settings::get( 'debug' ) || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		wc_get_logger()->debug(
			$message,
			array(
				'source'  => 'in-spiration-bunny-net-secure-downloads-for-woocommerce',
				'context' => self::redact( $context ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $context
	 * @return array<string, mixed>
	 */
	private static function redact( array $context ): array {
		foreach ( $context as $key => $value ) {
			if ( preg_match( '/key|token|secret|password/i', (string) $key ) ) {
				$context[ $key ] = '[REDACTED]';
			} elseif ( is_array( $value ) ) {
				$context[ $key ] = self::redact( $value );
			}
		}
		return $context;
	}
}
