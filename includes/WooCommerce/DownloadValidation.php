<?php

namespace WCBunnySecureDownloads\WooCommerce;

use Automattic\WooCommerce\Internal\ProductDownloads\ApprovedDirectories\Register as ApprovedDirectories;
use Automattic\WooCommerce\Internal\Utilities\URL;
use InvalidArgumentException;
use WCBunnySecureDownloads\Security\PathSanitizer;
use WCBunnySecureDownloads\Settings;

defined( 'ABSPATH' ) || exit;

final class DownloadValidation {
	public function register(): void {
		add_filter( 'woocommerce_downloadable_file_exists', array( $this, 'allow_bunny_virtual_files' ), 10, 2 );
		add_action( 'woocommerce_process_product_meta', array( $this, 'register_submitted_bunny_directories' ), 5, 2 );
	}

	public function allow_bunny_virtual_files( bool $exists, string $file_path ): bool {
		if ( ! Settings::is_enabled() || ! $this->is_bunny_uri( $file_path ) ) {
			return $exists;
		}

		try {
			PathSanitizer::from_bunny_uri( $file_path );
			return true;
		} catch ( InvalidArgumentException $exception ) {
			return false;
		}
	}

	public function register_submitted_bunny_directories( int $post_id, \WP_Post $post ): void {
		unset( $post_id, $post );

		if ( ! Settings::is_enabled() || ! function_exists( 'wc_get_container' ) ) {
			return;
		}

		$directories = wc_get_container()->get( ApprovedDirectories::class );
		if ( $directories->get_mode() !== ApprovedDirectories::MODE_ENABLED ) {
			return;
		}

		foreach ( $this->submitted_download_urls() as $file_path ) {
			$this->approve_bunny_parent_directory( $directories, $file_path );
		}
	}

	/**
	 * @return string[]
	 */
	private function submitted_download_urls(): array {
		$download_urls = array();
		$sources       = array(
			$_POST['_wc_file_urls'] ?? array(),
			$_POST['_wc_variation_file_urls'] ?? array(),
		);

		array_walk_recursive(
			$sources,
			static function ( $value ) use ( &$download_urls ): void {
				if ( is_string( $value ) ) {
					$download_urls[] = trim( wp_unslash( $value ) );
				}
			}
		);

		return array_values( array_unique( array_filter( $download_urls ) ) );
	}

	private function approve_bunny_parent_directory( ApprovedDirectories $directories, string $file_path ): void {
		if ( ! $this->is_bunny_uri( $file_path ) ) {
			return;
		}

		try {
			PathSanitizer::from_bunny_uri( $file_path );
			$parent_directory = ( new URL( $file_path ) )->get_parent_url();
			if ( false === $parent_directory ) {
				return;
			}

			$directories->add_approved_directory( $parent_directory, true );
		} catch ( \Throwable $throwable ) {
			return;
		}
	}

	private function is_bunny_uri( string $file_path ): bool {
		return str_starts_with( strtolower( $file_path ), 'bunny://' );
	}
}
