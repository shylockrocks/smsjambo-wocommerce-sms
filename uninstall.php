<?php
/**
 * Deleting the plugin removes its settings, including the saved API key.
 * Order notes about SMS already sent stay with the orders.
 *
 * @package SmsJambo_WC
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$smsjambo_wc_options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'smsjambo_wc_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
foreach ( $smsjambo_wc_options as $smsjambo_wc_option ) {
	delete_option( $smsjambo_wc_option );
}
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'smsjambo_wc_send' );
}
