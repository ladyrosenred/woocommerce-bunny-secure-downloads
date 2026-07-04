<?php

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/in-spiration-bunny-net-secure-downloads-for-woocommerce.php';

use Automattic\WooCommerce\Internal\ProductDownloads\ApprovedDirectories\Register as ApprovedDirectories;
use Automattic\WooCommerce\Internal\Utilities\URL;

$handler = new \WCBunnySecureDownloads\WooCommerce\DownloadHandler();
$validation = new \WCBunnySecureDownloads\WooCommerce\DownloadValidation();

$handler->register();
$validation->register();

if ( 'wcbsd_bunny_redirect' !== $handler->select_download_method( 'force', 1, 'bunny://test.pdf' ) ) {
	throw new RuntimeException( 'The bunny:// download method was not selected.' );
}

if ( 'force' !== $handler->select_download_method( 'force', 1, 'https://example.com/test.pdf' ) ) {
	throw new RuntimeException( 'A non-Bunny download method was changed.' );
}

if ( ! $validation->allow_bunny_virtual_files( false, 'bunny://PDF/teszt/file.pdf' ) ) {
	throw new RuntimeException( 'The bunny:// virtual file validation was not allowed.' );
}

if ( $validation->allow_bunny_virtual_files( false, 'bunny://PDF/../bad.pdf' ) ) {
	throw new RuntimeException( 'The bunny:// virtual file validation accepted a traversal path.' );
}

$directories = wc_get_container()->get( ApprovedDirectories::class );
$mode_before = $directories->get_mode();
$unique_uri  = 'bunny://wcbsd-smoke-' . wp_generate_password( 8, false, false ) . '/file.pdf';
$parent_url  = trailingslashit( (string) ( new URL( $unique_uri ) )->get_parent_url() );
$dummy_post  = get_post( 1 );

if ( ! $dummy_post instanceof \WP_Post ) {
	$dummy_post = new \WP_Post(
		(object) array(
			'ID' => 1,
		)
	);
}

$_POST['_wc_file_urls'] = array( $unique_uri );

try {
	$directories->set_mode( ApprovedDirectories::MODE_ENABLED );
	$validation->register_submitted_bunny_directories( 1, $dummy_post );

	$download = new \WC_Product_Download();
	$download->set_id( 'smoke-test' );
	$download->set_name( 'Smoke test' );
	$download->set_file( $unique_uri );
	$download->check_is_valid( true );
} finally {
	global $wpdb;
	$wpdb->delete( $directories->get_table(), array( 'url' => $parent_url ) );
	$directories->set_mode( $mode_before );
	unset( $_POST['_wc_file_urls'] );
}

wp_set_current_user( 1 );
$settings_page = new \WCBunnySecureDownloads\Admin\SettingsPage();
$sanitized     = $settings_page->sanitize_settings(
	array(
		'enabled'            => '1',
		'storage_zone'       => '',
		'storage_endpoint'   => 'https://storage.bunnycdn.com/blackfit-videotar',
		'storage_access_key' => 'storage-secret-value',
		'cdn_hostname'       => 'https://files.example.com/copied/path/?from=paste',
		'cdn_token_key'      => 'cdn-secret-value',
		'expiry_seconds'     => '300',
		'root_path'          => '/downloads/',
	)
);

if ( 'downloads' !== $sanitized['root_path']
	|| 'blackfit-videotar' !== $sanitized['storage_zone']
	|| 'storage.bunnycdn.com' !== $sanitized['storage_endpoint']
	|| 'files.example.com' !== $sanitized['cdn_hostname']
	|| str_contains( $sanitized['storage_access_key'], 'storage-secret-value' )
	|| 'storage-secret-value' !== \WCBunnySecureDownloads\Security\Encryption::decrypt( $sanitized['storage_access_key'] )
) {
	throw new RuntimeException( 'WordPress settings sanitization or encryption failed.' );
}

$sanitized_again = $settings_page->sanitize_settings( $sanitized );
if ( $sanitized['storage_access_key'] !== $sanitized_again['storage_access_key']
	|| $sanitized['cdn_token_key'] !== $sanitized_again['cdn_token_key']
) {
	throw new RuntimeException( 'Secret sanitization must be idempotent.' );
}

echo "WordPress/WooCommerce smoke test: OK\n";
