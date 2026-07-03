<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$settings = get_option( 'wcbsd_settings', array() );
if ( is_array( $settings ) && 'yes' === ( $settings['delete_on_uninstall'] ?? 'no' ) ) {
	delete_option( 'wcbsd_settings' );
}
