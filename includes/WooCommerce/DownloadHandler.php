<?php

namespace WCBunnySecureDownloads\WooCommerce;

use InvalidArgumentException;
use WCBunnySecureDownloads\Bunny\SignedUrlGenerator;
use WCBunnySecureDownloads\Security\PathSanitizer;
use WCBunnySecureDownloads\Settings;
use WCBunnySecureDownloads\Support\Logger;

defined( 'ABSPATH' ) || exit;

final class DownloadHandler {
	private const METHOD = 'wcbsd_bunny_redirect';

	public function register(): void {
		add_filter( 'woocommerce_file_download_method', array( $this, 'select_download_method' ), 10, 3 );
		add_filter( 'allowed_redirect_hosts', array( $this, 'allow_cdn_redirect_host' ) );
		add_action( 'woocommerce_download_file_' . self::METHOD, array( $this, 'redirect_to_signed_url' ), 10, 2 );
	}

	public function select_download_method( string $method, int $product_id, string $file_path ): string {
		if ( Settings::is_enabled() && str_starts_with( strtolower( $file_path ), 'bunny://' ) ) {
			return self::METHOD;
		}

		return $method;
	}

	/**
	 * @param array<int, string> $hosts
	 * @return array<int, string>
	 */
	public function allow_cdn_redirect_host( array $hosts ): array {
		$parsed = wp_parse_url( 'https://' . (string) Settings::get( 'cdn_hostname' ) );
		$host   = is_array( $parsed ) ? (string) ( $parsed['host'] ?? '' ) : '';
		if ( '' !== $host && ! in_array( $host, $hosts, true ) ) {
			$hosts[] = $host;
		}

		return $hosts;
	}

	public function redirect_to_signed_url( string $file_path, string $filename = '' ): void {
		try {
			$relative_path = PathSanitizer::from_bunny_uri( $file_path );
			$hostname      = (string) Settings::get( 'cdn_hostname' );
			$token_key     = Settings::secret( 'cdn_token_key' );

			if ( '' === $hostname || '' === $token_key ) {
				throw new InvalidArgumentException( 'Missing CDN configuration.' );
			}

			$generator = new SignedUrlGenerator(
				$hostname,
				$token_key,
				(string) Settings::get( 'root_path' )
			);
			$expiry    = time() + (int) Settings::get( 'expiry_seconds' );
			$signed_url = $generator->generate_signed_url( $relative_path, $expiry );

			Logger::debug(
				'Bunny download redirect generated.',
				array(
					'path'       => $relative_path,
					'expires_at' => $expiry,
				)
			);

			nocache_headers();
			if ( ! wp_safe_redirect( $signed_url, 302, 'In-Spiration Bunny.net Secure Downloads for WooCommerce' ) ) {
				throw new \RuntimeException( 'The signed CDN redirect was rejected.' );
			}
			exit;
		} catch ( \Throwable $throwable ) {
			Logger::debug(
				'Bunny download redirect failed.',
				array(
					'error' => $throwable->getMessage(),
					'path'  => $file_path,
				)
			);

			if ( class_exists( 'WC_Download_Handler' ) ) {
				\WC_Download_Handler::download_error(
					__( 'A védett letöltési link jelenleg nem hozható létre. Kérjük, jelezd az oldal üzemeltetőjének.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
					__( 'Letöltési hiba', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
					500
				);
			}

			wp_die(
				esc_html__( 'A védett letöltési link jelenleg nem hozható létre.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				esc_html__( 'Letöltési hiba', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				array( 'response' => 500 )
			);
		}
	}
}
