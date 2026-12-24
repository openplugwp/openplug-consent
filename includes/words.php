<?php
/**
 * What visitors read, in the language of the page: what the owner wrote, or a ready text.
 *
 * The language follows the page and not the browser, so a page kept by a cache is right for everybody.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * The texts in English, or as a translation file or a filter of the site says them.
 *
 * @param bool $only_changed Only those that a translation has changed.
 * @return array Name => text.
 */
function default_words( $only_changed = false ) {
	$changed = array();
	$spy     = static function ( $translation, $text ) use ( &$changed ) {
		if ( $translation !== $text ) {
			$changed[ $translation ] = true;
		}
		return $translation;
	};
	add_filter( 'gettext_openplug-consent', $spy, PHP_INT_MAX, 2 );
	$words = array(
		'title'            => __( 'Your choice about cookies', 'openplug-consent' ),
		'message'          => __( 'We use cookies that make the site work and, only if you agree, others for the purposes below. You can change your mind at any time.', 'openplug-consent' ),
		'accept'           => __( 'Accept', 'openplug-consent' ),
		'reject'           => __( 'Reject', 'openplug-consent' ),
		'choose'           => __( 'Choose', 'openplug-consent' ),
		'save'             => __( 'Save my choice', 'openplug-consent' ),
		'reopen'           => __( 'Cookies', 'openplug-consent' ),
		'close'            => __( 'Close and reject', 'openplug-consent' ),
		'again'            => __( 'Close without changes', 'openplug-consent' ),
		'change'           => __( 'Change your cookie choice', 'openplug-consent' ),
		/* translators: %s: name of a service, such as YouTube. Keep %s as it is. */
		'blocked'          => __( 'This content comes from %s, which may use cookies.', 'openplug-consent' ),
		'show'             => __( 'Show this', 'openplug-consent' ),
		/* translators: %s: name of a service, such as YouTube. Keep %s as it is. */
		'always'           => __( 'Always show %s', 'openplug-consent' ),
		'purposes'         => __( 'Purposes', 'openplug-consent' ),
		'needed'           => __( 'Necessary', 'openplug-consent' ),
		'needed_text'      => __( 'Make the site work. Always on.', 'openplug-consent' ),
		'preferences'      => __( 'Preferences', 'openplug-consent' ),
		'preferences_text' => __( 'Remember choices such as language or region, and show content from other sites such as maps.', 'openplug-consent' ),
		'statistics'       => __( 'Statistics', 'openplug-consent' ),
		'statistics_text'  => __( 'Count visits and show which pages work.', 'openplug-consent' ),
		'marketing'        => __( 'Marketing', 'openplug-consent' ),
		'marketing_text'   => __( 'Show ads that match your interests, on this site and on others.', 'openplug-consent' ),
		'service'          => __( 'Service', 'openplug-consent' ),
		'purpose'          => __( 'Purpose', 'openplug-consent' ),
		'company'          => __( 'Company', 'openplug-consent' ),
		'cookies'          => __( 'Cookies', 'openplug-consent' ),
		'session'          => __( 'until the browser closes', 'openplug-consent' ),
		'site'             => __( 'This site', 'openplug-consent' ),
		'remember'         => __( 'Remembers your choice about cookies.', 'openplug-consent' ),
		'page'             => __( 'Cookies', 'openplug-consent' ),
		'page_text'        => __( 'The services this site uses, what they are for, and a button to change your choice.', 'openplug-consent' ),
		'services'         => __( 'Services', 'openplug-consent' ),
		'policy'           => __( 'Privacy policy', 'openplug-consent' ),
		'number'           => __( 'Your consent number', 'openplug-consent' ),
		/* translators: %s: date. */
		'updated'          => __( 'Updated on %s', 'openplug-consent' ),
	);
	remove_filter( 'gettext_openplug-consent', $spy, PHP_INT_MAX );
	return $only_changed ? array_filter(
		$words,
		static function ( $word ) use ( $changed ) {
			return isset( $changed[ $word ] );
		}
	) : $words;
}

/**
 * Setting where the owner can write a text of his own.
 *
 * @param string $name Name of the text.
 * @return string Empty when it can't be changed from the settings.
 */
function setting_of( $name ) {
	if ( in_array( $name, array( 'title', 'message' ), true ) ) {
		return $name;
	}
	$own = array( 'accept', 'reject', 'choose', 'save', 'reopen', 'blocked', 'show', 'always', 'needed', 'needed_text', 'preferences', 'preferences_text', 'statistics', 'statistics_text', 'marketing', 'marketing_text' );
	return in_array( $name, $own, true ) ? 'word_' . $name : '';
}

/**
 * Finds the ready texts for a language.
 *
 * @param string $language Code, such as it, pt-br or de_DE_formal.
 * @return string Name of the file, en, or empty when there are none.
 */
function ready_language( $language ) {
	$code  = strtolower( str_replace( '_', '-', $language ) );
	$short = strtok( $code, '-' );
	$same  = array(
		'no' => 'nb',
		'nn' => 'nb',
	);
	foreach ( array( $code, $short, isset( $same[ $short ] ) ? $same[ $short ] : '' ) as $try ) {
		if ( 'en' === $try || ( preg_match( '/^[a-z]{2,3}(?:-[a-z]{2})?$/', (string) $try ) && is_readable( __DIR__ . '/words/' . $try . '.php' ) ) ) {
			return $try;
		}
	}
	return '';
}

/**
 * Language of the page being shown, whoever manages the languages.
 *
 * @return string
 */
function page_language() {
	$language = current_language();
	return '' !== $language ? $language : get_locale();
}

/**
 * Ready texts in a language.
 *
 * @param string $language Code.
 * @return array Name => text. In English when there are none.
 */
function ready_words( $language ) {
	static $kept = array();
	if ( ! isset( $kept[ $language ] ) ) {
		$file  = ready_language( $language );
		$words = default_words();
		if ( '' !== $file && 'en' !== $file ) {
			// A translation file of the site, for the language WordPress is in, wins over ours.
			$here  = ready_language( determine_locale() ) === $file ? default_words( true ) : array();
			$words = $here + (array) require __DIR__ . '/words/' . $file . '.php';
		}
		$kept[ $language ] = $words;
	}
	return $kept[ $language ];
}

/**
 * A text for visitors.
 *
 * @param string $name     Name of the text. See default_words().
 * @param string $language Code, or empty for the language of the page.
 * @return string
 */
function word( $name, $language = '' ) {
	$all      = languages();
	$language = '' !== $language ? $language : current_language();
	$setting  = setting_of( $name );
	$text     = '';
	if ( '' !== $setting ) {
		$others = (array) settings()->get( '_lang' );
		if ( ! $all || '' === $language || array_key_first( $all ) === $language ) {
			$text = trim( (string) settings()->get( $setting ) );
		} elseif ( isset( $others[ $language ][ $setting ] ) ) {
			$text = trim( (string) $others[ $language ][ $setting ] );
		}
	}
	if ( '' === $text ) {
		$text = ready_words( '' !== $language ? $language : page_language() )[ $name ];
	}

	/** This filter is documented in includes/settings.php */
	return (string) apply_filters( 'openplug_text', $text, 'openplug_consent[' . ( '' !== $setting ? $setting : 'word_' . $name ) . ']', $language );
}

/**
 * Languages of the site for which there is no ready text and the owner wrote none: visitors read English.
 *
 * @return array Code => name.
 */
function languages_without_words() {
	$all = languages();
	if ( ! $all ) {
		// Its name, when the server knows it.
		$name = class_exists( 'Locale' ) ? \Locale::getDisplayLanguage( get_locale(), get_user_locale() ) : '';
		$all  = array( '' => $name ? $name : get_locale() );
	}
	$main   = array_key_first( $all );
	$others = (array) settings()->get( '_lang' );
	foreach ( $all as $language => $name ) {
		$written = $main === $language ? settings()->get( 'message' ) : ( isset( $others[ $language ]['message'] ) ? $others[ $language ]['message'] : '' );
		if ( '' !== ready_language( '' === $language ? get_locale() : $language ) || '' !== trim( (string) $written ) || isset( default_words( true )['message'] ) ) {
			unset( $all[ $language ] );
		}
	}
	return $all;
}

/**
 * How long something stays, in the language of the page: WordPress has already translated these words.
 *
 * @param string $time s, or a number with h, d, m or y.
 * @return string
 */
function duration( $time ) {
	if ( ! preg_match( '/^(\d+)([hdmy])$/', $time, $match ) ) {
		return 's' === $time ? word( 'session' ) : '';
	}
	$units = array(
		'h' => array( '%s hour', '%s hours' ),
		'd' => array( '%s day', '%s days' ),
		'm' => array( '%s month', '%s months' ),
		'y' => array( '%s year', '%s years' ),
	);
	$unit  = $units[ $match[2] ];
	return sprintf( get_translations_for_domain( 'default' )->translate_plural( $unit[0], $unit[1], (int) $match[1] ), number_format_i18n( (int) $match[1] ) );
}
