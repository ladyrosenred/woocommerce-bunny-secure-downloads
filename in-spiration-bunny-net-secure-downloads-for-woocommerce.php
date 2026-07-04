<?php

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/woocommerce-bunny-secure-downloads.php';

register_activation_hook( __FILE__, array( \WCBunnySecureDownloads\Settings::class, 'activate' ) );
