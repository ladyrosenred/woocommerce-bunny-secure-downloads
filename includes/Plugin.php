<?php

namespace WCBunnySecureDownloads;

use WCBunnySecureDownloads\Admin\ProductDownloadPicker;
use WCBunnySecureDownloads\Admin\SettingsPage;
use WCBunnySecureDownloads\WooCommerce\DownloadHandler;
use WCBunnySecureDownloads\WooCommerce\DownloadValidation;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	private static ?self $instance = null;

	private bool $initialized = false;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function init(): void {
		if ( $this->initialized ) {
			return;
		}

		$this->initialized = true;
		Settings::ensure_option();

		load_plugin_textdomain(
			'in-spiration-bunny-net-secure-downloads-for-woocommerce',
			false,
			dirname( plugin_basename( WCBSD_FILE ) ) . '/languages'
		);

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'render_woocommerce_missing_notice' ) );
			return;
		}

		( new DownloadHandler() )->register();
		( new DownloadValidation() )->register();

		if ( is_admin() ) {
			( new SettingsPage() )->register();
			( new ProductDownloadPicker() )->register();
		}
	}

	public function render_woocommerce_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p>
				<?php esc_html_e( 'Az In-Spiration Bunny.net Secure Downloads for WooCommerce használatához aktív WooCommerce plugin szükséges.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?>
			</p>
		</div>
		<?php
	}
}
