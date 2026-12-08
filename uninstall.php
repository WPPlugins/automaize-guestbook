<?php
/**
 * Runs when the plugin is deleted via the WordPress admin.
 * Removes the entries table and all plugin settings.
 *
 * Images uploaded with guestbook entries are regular Media Library
 * attachments and are intentionally left in place.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$automaize_gb_table = $wpdb->prefix . 'automaize_gb_entries';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $automaize_gb_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing the plugin's own table on uninstall.

delete_option( 'automaize_gb_options_general' );
delete_option( 'automaize_gb_options_form' );
delete_option( 'automaize_gb_options_antispam' );
delete_option( 'automaize_gb_db_version' );
delete_option( 'automaize_gb_db_error' );
delete_transient( 'automaize_gb_db_retry' );
