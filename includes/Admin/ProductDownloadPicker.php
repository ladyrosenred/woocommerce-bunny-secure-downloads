<?php

namespace WCBunnySecureDownloads\Admin;

use InvalidArgumentException;
use WCBunnySecureDownloads\Bunny\SignedUrlGenerator;
use WCBunnySecureDownloads\Bunny\StorageClient;
use WCBunnySecureDownloads\Security\PathSanitizer;
use WCBunnySecureDownloads\Settings;

defined( 'ABSPATH' ) || exit;

final class ProductDownloadPicker {
	private const NONCE_ACTION = 'wcbsd_admin';

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_product_assets' ) );
		add_action( 'admin_footer', array( $this, 'render_modal' ) );
		add_action( 'wp_ajax_wcbsd_list_storage', array( $this, 'ajax_list_storage' ) );
		add_action( 'wp_ajax_wcbsd_test_storage', array( $this, 'ajax_test_storage' ) );
		add_action( 'wp_ajax_wcbsd_test_signed_url', array( $this, 'ajax_test_signed_url' ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function localized_data( bool $product_screen, bool $settings_screen ): array {
		return array(
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( self::NONCE_ACTION ),
			'productScreen'  => $product_screen,
			'settingsScreen' => $settings_screen,
			'i18n'           => array(
				'browse'         => __( 'Tallózás Bunny Storage-ból', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				'loading'        => __( 'Betöltés…', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				'networkError'   => __( 'Hálózati hiba történt.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				'emptyFolder'    => __( 'A mappa üres.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				'connectionOk'   => __( 'A Bunny Storage kapcsolat működik.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				'signedUrlReady' => __( 'A rövid lejáratú teszt URL elkészült:', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
			),
		);
	}

	public function enqueue_product_assets(): void {
		if ( ! $this->is_product_screen() || ! $this->can_manage() ) {
			return;
		}

		wp_enqueue_style( 'wcbsd-admin', WCBSD_URL . 'assets/admin.css', array(), WCBSD_VERSION );
		wp_enqueue_script( 'wcbsd-admin', WCBSD_URL . 'assets/admin.js', array(), WCBSD_VERSION, true );
		wp_localize_script( 'wcbsd-admin', 'wcbsdAdmin', self::localized_data( true, false ) );
	}

	public function render_modal(): void {
		if ( ! $this->is_product_screen() || ! $this->can_manage() ) {
			return;
		}
		?>
		<div class="wcbsd-modal-overlay" id="wcbsd-storage-modal" hidden>
			<div class="wcbsd-modal" role="dialog" aria-modal="true" aria-labelledby="wcbsd-modal-title">
				<div class="wcbsd-modal-header">
					<div>
						<h2 id="wcbsd-modal-title"><?php esc_html_e( 'Bunny Storage fájl kiválasztása', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></h2>
						<code id="wcbsd-current-path">/</code>
					</div>
					<button type="button" class="button-link wcbsd-modal-close" aria-label="<?php esc_attr_e( 'Bezárás', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?>"><span class="dashicons dashicons-no-alt"></span></button>
				</div>
				<div class="wcbsd-modal-toolbar">
					<button type="button" class="button" id="wcbsd-folder-up" disabled>&larr; <?php esc_html_e( 'Vissza', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></button>
				</div>
				<p id="wcbsd-browser-status" class="wcbsd-browser-status" aria-live="polite"></p>
				<div id="wcbsd-browser-list" class="wcbsd-browser-list"></div>
			</div>
		</div>
		<?php
	}

	public function ajax_list_storage(): void {
		$this->authorize_ajax();
		$path   = sanitize_text_field( wp_unslash( $_POST['path'] ?? '' ) );
		$result = $this->storage_client()->list_files( $path );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'path'  => $path,
				'items' => $result,
			)
		);
	}

	public function ajax_test_storage(): void {
		$this->authorize_ajax();
		$result = $this->storage_client()->list_files( '' );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'message' => __( 'A Bunny Storage kapcsolat működik.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
				'count'   => count( $result ),
			)
		);
	}

	public function ajax_test_signed_url(): void {
		$this->authorize_ajax();
		$raw_path = sanitize_text_field( wp_unslash( $_POST['path'] ?? '' ) );

		try {
			$path = str_starts_with( strtolower( $raw_path ), 'bunny://' )
				? PathSanitizer::from_bunny_uri( $raw_path )
				: PathSanitizer::normalize( $raw_path, false );
			$key = Settings::secret( 'cdn_token_key' );
			if ( '' === $key || '' === Settings::get( 'cdn_hostname' ) ) {
				throw new InvalidArgumentException( 'Missing CDN configuration.' );
			}

			$generator = new SignedUrlGenerator(
				(string) Settings::get( 'cdn_hostname' ),
				$key,
				(string) Settings::get( 'root_path' )
			);
			$url = $generator->generate_signed_url( $path, time() + (int) Settings::get( 'expiry_seconds' ) );
		} catch ( \Throwable $throwable ) {
			wp_send_json_error(
				array( 'message' => __( 'A signed URL nem hozható létre. Ellenőrizd az útvonalat, a CDN hostname-et és a Token Authentication Key értékét.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) ),
				400
			);
		}

		wp_send_json_success( array( 'url' => $url ) );
	}

	private function storage_client(): StorageClient {
		return new StorageClient(
			(string) Settings::get( 'storage_endpoint' ),
			(string) Settings::get( 'storage_zone' ),
			Settings::secret( 'storage_access_key' ),
			(string) Settings::get( 'root_path' )
		);
	}

	private function authorize_ajax(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! $this->can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Nincs jogosultságod ehhez a művelethez.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) ), 403 );
		}
	}

	private function can_manage(): bool {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	private function is_product_screen(): bool {
		$screen = get_current_screen();
		return $screen && 'product' === $screen->post_type && in_array( $screen->base, array( 'post', 'post-new' ), true );
	}
}
