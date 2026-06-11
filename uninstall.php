<?php
/**
 * Uninstall cleanup: remove all plugin options, post meta, and cron events.
 * Capturable-side data (projects, assets, videos) is intentionally untouched —
 * it belongs to the merchant's Capturable account.
 *
 * @package CapturableVideo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'capturable_api_key' );
delete_option( 'capturable_api_base' );
delete_option( 'capturable_defaults' );
delete_option( 'capturable_models_cache' );
delete_option( 'capturable_pending_products' );

wp_clear_scheduled_hook( 'capturable_poll_jobs' );

global $wpdb;
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN (
		'_capturable_asset',
		'_capturable_branding',
		'_capturable_photo_jobs',
		'_capturable_video',
		'_capturable_generated'
	)"
);
