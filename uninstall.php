<?php
/**
 * Removes settings and choices.
 *
 * @package OpenPlug\Consent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require __DIR__ . '/includes/leave.php';

( static function () {
	$sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $sites as $site ) {
		$site && switch_to_blog( $site );
		global $wpdb;
		foreach ( array( '', '_db', '_found', '_when', '_scan', '_check', '_look', '_covers', '_signs' ) as $name ) {
			delete_option( 'openplug_consent' . $name );
		}
		// phpcs:disable WordPress.DB
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_consent_log" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_consent_shown" );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%openplug\_consent\_%'" );
		// phpcs:enable
		foreach ( array( 'daily', 'look', 'recheck', 'covers' ) as $job ) {
			wp_clear_scheduled_hook( 'openplug_consent_' . $job );
		}
		// The pictures of the videos.
		$folder = wp_upload_dir( null, false )['basedir'] . '/openplug-consent';
		foreach ( is_dir( $folder ) ? array_merge( (array) glob( $folder . '/*.jpg' ), (array) glob( $folder . '/*.tmp' ), array( $folder . '/index.html' ) ) : array() as $file ) {
			is_file( $file ) && wp_delete_file( $file );
		}
		is_dir( $folder ) && @rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- Stays if somebody put something else in it.
		$site && restore_current_blog();
	}
} )();
