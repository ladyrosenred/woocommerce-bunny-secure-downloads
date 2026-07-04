<?php

namespace WCBunnySecureDownloads;

use RuntimeException;
use WCBunnySecureDownloads\Security\Encryption;

defined( 'ABSPATH' ) || exit;

final class Settings {
	public const OPTION_NAME        = 'bsdfw_settings';
	public const LEGACY_OPTION_NAME = 'wcbsd_settings';

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'              => 'yes',
			'storage_zone'         => '',
			'storage_endpoint'     => 'storage.bunnycdn.com',
			'storage_access_key'   => '',
			'cdn_hostname'         => '',
			'cdn_token_key'        => '',
			'expiry_seconds'       => 300,
			'root_path'            => '',
			'debug'                => 'no',
			'delete_on_uninstall'  => 'no',
		);
	}

	public static function activate(): void {
		self::ensure_option();
	}

	public static function ensure_option(): void {
		if ( false !== get_option( self::OPTION_NAME, false ) ) {
			return;
		}

		$legacy = get_option( self::LEGACY_OPTION_NAME, false );
		if ( is_array( $legacy ) ) {
			add_option( self::OPTION_NAME, wp_parse_args( $legacy, self::defaults() ), '', false );
			return;
		}

		add_option( self::OPTION_NAME, self::defaults(), '', false );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION_NAME, false );
		if ( false === $stored ) {
			$stored = get_option( self::LEGACY_OPTION_NAME, array() );
		}

		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * @return mixed
	 */
	public static function get( string $key ) {
		$settings = self::all();
		return $settings[ $key ] ?? null;
	}

	public static function is_enabled(): bool {
		return 'yes' === self::get( 'enabled' );
	}

	public static function has_secret( string $key ): bool {
		return in_array( $key, array( 'storage_access_key', 'cdn_token_key' ), true )
			&& '' !== (string) self::get( $key );
	}

	public static function secret( string $key ): string {
		if ( ! in_array( $key, array( 'storage_access_key', 'cdn_token_key' ), true ) ) {
			return '';
		}

		$value = (string) self::get( $key );
		if ( '' === $value ) {
			return '';
		}

		try {
			for ( $layer = 0; $layer < 3 && Encryption::is_encrypted_value( $value ); $layer++ ) {
				$value = Encryption::decrypt( $value );
			}

			return Encryption::is_encrypted_value( $value ) ? '' : $value;
		} catch ( RuntimeException $exception ) {
			return '';
		}
	}
}
