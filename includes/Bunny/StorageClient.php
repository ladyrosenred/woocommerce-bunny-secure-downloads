<?php

namespace WCBunnySecureDownloads\Bunny;

use WP_Error;
use WCBunnySecureDownloads\Security\PathSanitizer;

defined( 'ABSPATH' ) || exit;

final class StorageClient {
	public function __construct(
		private readonly string $endpoint,
		private readonly string $storage_zone,
		private readonly string $access_key,
		private readonly string $root_path = ''
	) {
	}

	/**
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function list_files( string $relative_path = '' ) {
		if ( '' === $this->storage_zone || '' === $this->access_key ) {
			return new WP_Error(
				'wcbsd_missing_storage_configuration',
				__( 'A Storage Zone neve és a Storage Access Key megadása kötelező.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' )
			);
		}

		try {
			$relative_path = PathSanitizer::normalize( $relative_path, true );
			$storage_path  = PathSanitizer::join( $this->root_path, $relative_path );
		} catch ( \InvalidArgumentException $exception ) {
			return new WP_Error( 'wcbsd_invalid_path', __( 'A megadott mappaútvonal érvénytelen.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) );
		}

		$url = 'https://' . $this->endpoint . '/' . rawurlencode( $this->storage_zone ) . '/';
		if ( '' !== $storage_path ) {
			$url .= PathSanitizer::encode( $storage_path ) . '/';
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'headers'     => array(
					'AccessKey' => $this->access_key,
					'Accept'    => 'application/json',
				),
				'timeout'     => 15,
				'redirection' => 0,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'wcbsd_storage_request_failed',
				__( 'A Bunny Storage nem érhető el. Ellenőrizd az endpointot és a hálózati kapcsolatot.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' )
			);
		}

		$status = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			$message = match ( $status ) {
				401 => __( 'A Bunny Storage elutasította a hozzáférést. Ellenőrizd a Storage Access Key értékét.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				404 => __( 'A Storage Zone vagy a megadott mappa nem található.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				default => sprintf(
					/* translators: %d: HTTP status code. */
					__( 'A Bunny Storage hibát adott vissza (HTTP %d).', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
					$status
				),
			};
			return new WP_Error( 'wcbsd_storage_http_error', $message );
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'wcbsd_storage_invalid_response',
				__( 'A Bunny Storage válasza nem értelmezhető.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' )
			);
		}

		$items = array();
		foreach ( $decoded as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['ObjectName'] ) || '' === (string) $item['ObjectName'] ) {
				continue;
			}

			try {
				$name = PathSanitizer::normalize( (string) $item['ObjectName'], false );
				if ( str_contains( $name, '/' ) ) {
					continue;
				}
				$item_path = PathSanitizer::join( $relative_path, $name );
			} catch ( \InvalidArgumentException $exception ) {
				continue;
			}

			$items[] = array(
				'name'          => $name,
				'path'          => $item_path,
				'is_directory'  => ! empty( $item['IsDirectory'] ),
				'size'          => max( 0, (int) ( $item['Length'] ?? 0 ) ),
				'last_modified' => sanitize_text_field( (string) ( $item['LastChanged'] ?? '' ) ),
			);
		}

		usort(
			$items,
			static function ( array $left, array $right ): int {
				if ( $left['is_directory'] !== $right['is_directory'] ) {
					return $left['is_directory'] ? -1 : 1;
				}
				return strnatcasecmp( $left['name'], $right['name'] );
			}
		);

		return $items;
	}
}
