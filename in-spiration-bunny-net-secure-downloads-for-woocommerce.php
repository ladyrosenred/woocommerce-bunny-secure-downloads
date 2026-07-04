<?php
/**
 * Plugin Name:       In-Spiration Bunny.net Secure Downloads for WooCommerce
 * Plugin URI:        https://github.com/ladyrosenred/woocommerce-bunny-secure-downloads
 * Description:       Expiring Bunny CDN downloads for WooCommerce downloadable products, with a Bunny Storage file picker.
 * Version:           1.0.4
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.2
 * WC tested up to:   10.9
 * Author:            In-Spiration
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       in-spiration-bunny-net-secure-downloads-for-woocommerce
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'WCBSD_VERSION', '1.0.4' );
define( 'WCBSD_FILE', __FILE__ );
define( 'WCBSD_PATH', plugin_dir_path( __FILE__ ) );
define( 'WCBSD_URL', plugin_dir_url( __FILE__ ) );

require_once WCBSD_PATH . 'includes/Security/Encryption.php';
require_once WCBSD_PATH . 'includes/Security/PathSanitizer.php';
require_once WCBSD_PATH . 'includes/Settings.php';
require_once WCBSD_PATH . 'includes/Support/Logger.php';
require_once WCBSD_PATH . 'includes/Bunny/SignedUrlGenerator.php';
require_once WCBSD_PATH . 'includes/Bunny/StorageClient.php';
require_once WCBSD_PATH . 'includes/WooCommerce/DownloadHandler.php';
require_once WCBSD_PATH . 'includes/WooCommerce/DownloadValidation.php';
require_once WCBSD_PATH . 'includes/Admin/SettingsPage.php';
require_once WCBSD_PATH . 'includes/Admin/ProductDownloadPicker.php';
require_once WCBSD_PATH . 'includes/Plugin.php';

register_activation_hook( WCBSD_FILE, array( \WCBunnySecureDownloads\Settings::class, 'activate' ) );

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				WCBSD_FILE,
				true
			);
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		\WCBunnySecureDownloads\Plugin::instance()->init();
	}
);
