<?php
/**
 * What comes here from other plugins. The page that does it is in move.php.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Cookie banners: two together ask twice.
 *
 * @return array[] See sdk/INTERFACE.md.
 */
function moves() {
	return Move::same(
		array(
			'Complianz' => array( 'complianz-gdpr/complianz-gpdr.php', 'complianz-gdpr-premium/complianz-gpdr-premium.php' ),
			'CookieYes' => array( 'cookie-law-info/cookie-law-info.php' ),
			'Cookie Notice' => array( 'cookie-notice/cookie-notice.php' ),
			'iubenda' => array( 'iubenda-cookie-law-solution/iubenda_cookie_solution.php' ),
			'Real Cookie Banner' => array( 'real-cookie-banner/index.php', 'real-cookie-banner-pro/index.php' ),
			'GDPR Cookie Compliance' => array( 'gdpr-cookie-compliance/moove-gdpr.php' ),
			'Cookiebot' => array( 'cookiebot/cookiebot.php' ),
		),
		__( 'Visitors choose again with the new banner. If you must show the consents given until today, export them from there first.', 'openplug-consent' )
	);
}
