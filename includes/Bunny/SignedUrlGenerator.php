<?php

namespace WCBunnySecureDownloads\Bunny;

use InvalidArgumentException;
use WCBunnySecureDownloads\Security\PathSanitizer;

defined( 'ABSPATH' ) || exit;

final class SignedUrlGenerator {
	public function __construct(
		private readonly string $hostname,
		private readonly string $token_key,
		private readonly string $root_path = ''
	) {
		if ( '' === $this->hostname || '' === $this->token_key ) {
			throw new InvalidArgumentException( 'CDN hostname and token key are required.' );
		}
	}

	public function generate_signed_url( string $relative_path, int $expires_at ): string {
		if ( $expires_at <= time() ) {
			throw new InvalidArgumentException( 'The expiry timestamp must be in the future.' );
		}

		$path           = PathSanitizer::join( $this->root_path, $relative_path );
		$encoded_path   = PathSanitizer::encode( $path );
		$signature_path = '/' . $encoded_path;
		$signature      = hash_hmac(
			'sha256',
			$signature_path . $expires_at,
			$this->token_key,
			true
		);
		$token = 'HS256-' . rtrim( strtr( base64_encode( $signature ), '+/', '-_' ), '=' );

		return sprintf(
			'https://%1$s%2$s?%3$s',
			$this->hostname,
			$signature_path,
			http_build_query(
				array(
					'token'   => $token,
					'expires' => $expires_at,
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			)
		);
	}
}
