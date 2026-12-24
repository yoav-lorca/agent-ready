<?php
/** Settings survive removal unless the administrator asked to delete them. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
$lorca_ar = get_option( 'ar_settings' );
foreach ( array( 'ar_sync_signature', 'ar_static_files', 'ar_static_foreign', 'ar_htaccess_active', 'ar_htaccess_note', 'ar_fast_404_note', 'ar_fast_404_on', 'ar_last_check', 'ar_alert' ) as $lorca_ar_key ) {
	delete_option( $lorca_ar_key );
}
delete_transient( 'ar_probe_token' );
delete_transient( 'ar_llms_cache' );
delete_site_transient( 'ar_latest_release' );
if ( is_array( $lorca_ar ) && ! empty( $lorca_ar['delete_data'] ) ) {
	delete_option( 'ar_settings' );
	delete_option( 'ar_settings_history' );
}
