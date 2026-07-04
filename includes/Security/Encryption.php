<?php

namespace WCBunnySecureDownloads\Security;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

final class Encryption {
	private const OPENSSL_PREFIX = 'wcbsd:v1:openssl:';
	private const SODIUM_PREFIX  = 'wcbsd:v1:sodium:';
	private const CIPHER         = 'aes-256-gcm';

	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		$key = self::key();

		if ( function_exists( 'openssl_encrypt' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
			$nonce = random_bytes( 12 );
			$tag   = '';
			$data  = openssl_encrypt(
				$plaintext,
				self::CIPHER,
				$key,
				OPENSSL_RAW_DATA,
				$nonce,
				$tag,
				'wcbsd:v1',
				16
			);

			if ( false === $data ) {
				throw new RuntimeException( 'OpenSSL encryption failed.' );
			}

			self::wipe( $key );
			return self::OPENSSL_PREFIX . base64_encode( $nonce . $tag . $data );
		}

		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$data  = sodium_crypto_secretbox( $plaintext, $nonce, $key );
			self::wipe( $key );
			return self::SODIUM_PREFIX . base64_encode( $nonce . $data );
		}

		self::wipe( $key );
		throw new RuntimeException( 'No supported authenticated encryption extension is available.' );
	}

	public static function decrypt( string $stored ): string {
		if ( '' === $stored ) {
			return '';
		}

		$key = self::key();

		if ( str_starts_with( $stored, self::OPENSSL_PREFIX ) ) {
			$decoded = self::decode( substr( $stored, strlen( self::OPENSSL_PREFIX ) ) );
			if ( strlen( $decoded ) < 29 || ! function_exists( 'openssl_decrypt' ) ) {
				self::wipe( $key );
				throw new RuntimeException( 'The encrypted value is invalid or OpenSSL is unavailable.' );
			}

			$nonce      = substr( $decoded, 0, 12 );
			$tag        = substr( $decoded, 12, 16 );
			$ciphertext = substr( $decoded, 28 );
			$plaintext  = openssl_decrypt(
				$ciphertext,
				self::CIPHER,
				$key,
				OPENSSL_RAW_DATA,
				$nonce,
				$tag,
				'wcbsd:v1'
			);
			self::wipe( $key );

			if ( false === $plaintext ) {
				throw new RuntimeException( 'The encrypted value could not be authenticated.' );
			}

			return $plaintext;
		}

		if ( str_starts_with( $stored, self::SODIUM_PREFIX ) ) {
			$decoded = self::decode( substr( $stored, strlen( self::SODIUM_PREFIX ) ) );
			if ( ! function_exists( 'sodium_crypto_secretbox_open' )
				|| strlen( $decoded ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES
			) {
				self::wipe( $key );
				throw new RuntimeException( 'The encrypted value is invalid or Sodium is unavailable.' );
			}

			$nonce      = substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$ciphertext = substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plaintext  = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );
			self::wipe( $key );

			if ( false === $plaintext ) {
				throw new RuntimeException( 'The encrypted value could not be authenticated.' );
			}

			return $plaintext;
		}

		self::wipe( $key );
		throw new RuntimeException( 'Unknown encrypted value format.' );
	}

	public static function is_encrypted_value( string $value ): bool {
		return str_starts_with( $value, self::OPENSSL_PREFIX )
			|| str_starts_with( $value, self::SODIUM_PREFIX );
	}

	private static function key(): string {
		if ( defined( 'WC_BUNNY_SECRET_KEY' ) && is_string( WC_BUNNY_SECRET_KEY ) && strlen( WC_BUNNY_SECRET_KEY ) >= 32 ) {
			$material = WC_BUNNY_SECRET_KEY;
		} else {
			$auth   = defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '';
			$secure = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '';
			$material = $auth . '|' . $secure;
		}

		if ( '' === trim( $material, '|' ) ) {
			throw new RuntimeException( 'No WordPress secret key material is available.' );
		}

		// Keep the legacy context string so existing encrypted settings remain decryptable after the slug rename.
		return hash_hmac( 'sha256', 'woocommerce-bunny-secure-downloads:v1', $material, true );
	}

	private static function decode( string $encoded ): string {
		$decoded = base64_decode( $encoded, true );
		if ( false === $decoded ) {
			throw new RuntimeException( 'Invalid base64 encrypted value.' );
		}
		return $decoded;
	}

	private static function wipe( string &$value ): void {
		if ( function_exists( 'sodium_memzero' ) && extension_loaded( 'sodium' ) ) {
			try {
				sodium_memzero( $value );
				return;
			} catch ( \Throwable $throwable ) {
				// Best-effort memory hardening.
			}
		}
		$value = str_repeat( "\0", strlen( $value ) );
	}
}
