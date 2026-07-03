<?php

namespace WCBunnySecureDownloads\Security;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

final class PathSanitizer {
	public static function from_bunny_uri( string $uri ): string {
		if ( ! str_starts_with( strtolower( $uri ), 'bunny://' ) ) {
			throw new InvalidArgumentException( 'Not a bunny:// URI.' );
		}

		return self::normalize( substr( $uri, 8 ), false );
	}

	public static function normalize( string $path, bool $allow_empty = false ): string {
		$path = trim( $path );

		if ( false === preg_match( '//u', $path ) ) {
			throw new InvalidArgumentException( 'Paths must contain valid UTF-8.' );
		}

		if ( preg_match( '/[\x00-\x1F\x7F]/u', $path ) ) {
			throw new InvalidArgumentException( 'Control characters are not allowed in paths.' );
		}

		if ( str_contains( $path, '\\' ) || str_contains( $path, '?' ) || str_contains( $path, '#' ) ) {
			throw new InvalidArgumentException( 'Backslashes, query strings and fragments are not allowed in paths.' );
		}

		$path = ltrim( $path, '/' );
		$path = self::decode_for_validation( $path );

		if ( false === preg_match( '//u', $path )
			|| preg_match( '/[\x00-\x1F\x7F]/u', $path )
			|| str_contains( $path, '\\' )
			|| str_contains( $path, '?' )
			|| str_contains( $path, '#' )
		) {
			throw new InvalidArgumentException( 'The decoded path contains forbidden characters.' );
		}

		$path = trim( preg_replace( '#/+#', '/', $path ) ?? '', '/' );

		if ( '' === $path ) {
			if ( $allow_empty ) {
				return '';
			}
			throw new InvalidArgumentException( 'The Bunny path cannot be empty.' );
		}

		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				throw new InvalidArgumentException( 'Relative path segments are not allowed.' );
			}
		}

		return $path;
	}

	public static function join( string ...$paths ): string {
		$parts = array();
		foreach ( $paths as $path ) {
			$normalized = self::normalize( $path, true );
			if ( '' !== $normalized ) {
				$parts[] = $normalized;
			}
		}

		return implode( '/', $parts );
	}

	public static function encode( string $path ): string {
		$normalized = self::normalize( $path, false );
		return implode( '/', array_map( 'rawurlencode', explode( '/', $normalized ) ) );
	}

	private static function decode_for_validation( string $path ): string {
		for ( $iteration = 0; $iteration < 3; $iteration++ ) {
			$decoded = rawurldecode( $path );
			if ( $decoded === $path ) {
				break;
			}
			$path = $decoded;
		}

		return $path;
	}
}
