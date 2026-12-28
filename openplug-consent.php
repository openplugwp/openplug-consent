<?php
/**
 * Plugin Name:       OPConsent
 * Description:       Cookie banner that holds back scripts, videos and maps until visitors agree.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OpenPlugWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openplug-consent
 * Update URI:        https://openplugwp.com/plugins/openplug-consent/
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.0';
const TABLE   = '1.0.0-2'; // Of the tables: it changes only when they do.

require_once __DIR__ . '/includes/suite.php';
require_once __DIR__ . '/includes/actions.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/language.php';
require_once __DIR__ . '/includes/visitor.php';
require_once __DIR__ . '/includes/services.php';
require_once __DIR__ . '/includes/words.php';
require_once __DIR__ . '/includes/look.php';
require_once __DIR__ . '/includes/each.php';
require_once __DIR__ . '/includes/covers.php';
require_once __DIR__ . '/includes/block.php';
require_once __DIR__ . '/includes/banner.php';
require_once __DIR__ . '/includes/records.php';
require_once __DIR__ . '/includes/proof.php';
require_once __DIR__ . '/includes/place.php';
require_once __DIR__ . '/includes/scan.php';
require_once __DIR__ . '/includes/check.php';
require_once __DIR__ . '/includes/privacy.php';

/**
 * Loads what only the dashboard needs, and who asks for it from outside: see actions.php.
 */
function load_admin() {
	require_once __DIR__ . '/includes/setup.php';
	require_once __DIR__ . '/includes/admin.php';
	require_once __DIR__ . '/includes/abilities.php';
	require_once __DIR__ . '/includes/moves.php';
}
if ( is_admin() ) {
	load_admin();
}

/**
 * Settings of the plugin.
 *
 * @return Settings
 */
function settings() {
	static $settings = null;
	if ( null === $settings ) {
		$settings = new Settings(
			'openplug_consent',
			array(
				'on'          => 0,
				'position'    => 'bar',
				'look'        => 'theme',
				'back'        => '',
				'button'      => '',
				'round'       => 'look',
				'title'       => '',
				'message'     => '',
				'policy'      => 0,
				'categories'  => array( 'preferences', 'statistics', 'marketing' ),
				'each'        => 1,
				'covers'      => '', // Not said yet. Then 1 or 0.
				'days'        => 180,
				'reopen'      => 1,
				'gpc'         => 1,
				'place'       => '',
				'known'       => 1,
				'google'      => 'block',
				'preferences' => array(),
				'statistics'  => array(),
				'marketing'   => array(),
				'needed'      => array(),
				'never'       => array(),
				'cookies'     => array(),
				'ignored'     => array(),
				'version'     => 1,
				'record'      => 1,
				'keep'        => 365,
			),
			__NAMESPACE__ . '\\settings_page'
		);
	}
	return $settings;
}
settings();

/**
 * Categories visitors can choose, with name and explanation.
 *
 * @param bool $all Whether to include those turned off.
 * @return array
 */
function categories( $all = false ) {
	$categories = array(
		'preferences' => array( __( 'Preferences', 'openplug-consent' ), __( 'Remember choices such as language or region, and show content from other sites such as maps.', 'openplug-consent' ) ),
		'statistics'  => array( __( 'Statistics', 'openplug-consent' ), __( 'Count visits and show which pages work.', 'openplug-consent' ) ),
		'marketing'   => array( __( 'Marketing', 'openplug-consent' ), __( 'Show ads that match your interests, on this site and on others.', 'openplug-consent' ) ),
	);
	return $all ? $categories : array_intersect_key( $categories, array_flip( (array) settings()->get( 'categories' ) ) );
}

register_activation_hook(
	__FILE__,
	function () {
		if ( false === get_option( 'openplug_consent_db' ) ) {
			settings()->begin();
		}
		install();
	}
);
register_deactivation_hook(
	__FILE__,
	function ( $network ) {
		foreach ( $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
			$site && switch_to_blog( $site );
			foreach ( array( 'openplug_consent_daily', 'openplug_consent_look', 'openplug_consent_recheck', 'openplug_consent_covers' ) as $job ) {
				wp_clear_scheduled_hook( $job );
			}
			$site && restore_current_blog();
		}
	}
);
