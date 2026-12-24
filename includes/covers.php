<?php
/**
 * What is seen in the place of a video or a map that waits: its picture, its title, its address on the map.
 *
 * Pictures are copied once by the server of this site, only if its owner says so, and kept here. Visitors contact nobody.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'openplug_consent_covers', __NAMESPACE__ . '\\fetch_covers' );

/**
 * The video an address shows, if we know how to find its picture.
 *
 * @param string $address Address of the frame.
 * @return string Such as youtube:abc or vimeo:123, or empty.
 */
function video_of( $address ) {
	if ( preg_match( '~^(?:https?:)?//(?:www\.)?youtube(?:-nocookie)?\.com/embed/(?!videoseries)([\w-]{6,20})(?:[?/#]|$)~i', $address, $match ) ) {
		return 'youtube:' . $match[1];
	}
	if ( preg_match( '~^(?:https?:)?//player\.vimeo\.com/video/(\d+)~i', $address, $match ) ) {
		// A video that only who has the link can see says so in its address.
		return 'vimeo:' . $match[1] . ( preg_match( '~[?&]h=([a-f0-9]+)~i', $address, $hash ) ? '/' . $hash[1] : '' );
	}
	return '';
}

/**
 * Where the copies are.
 *
 * @return array{0:string,1:string} Folder and address.
 */
function covers_place() {
	$uploads = wp_upload_dir( null, false );
	return array( $uploads['basedir'] . '/openplug-consent', set_url_scheme( $uploads['baseurl'] . '/openplug-consent' ) );
}

/**
 * The picture of a video, for the page being shown. If it is not here yet, it is asked for later: nobody waits for it.
 *
 * @param string $address Address of the frame.
 * @return string Address of the copy, or empty.
 */
function cover_of( $address ) {
	$video = 1 === (int) settings()->get( 'covers' ) ? video_of( $address ) : '';
	if ( '' === $video ) {
		return '';
	}
	list( $folder, $url ) = covers_place();
	$file                 = md5( $video ) . '.jpg';
	if ( is_file( $folder . '/' . $file ) ) {
		return $url . '/' . $file;
	}
	$covers = covers();
	$failed = isset( $covers['failed'][ $video ] ) && $covers['failed'][ $video ] > time() - WEEK_IN_SECONDS;
	if ( ! $failed && ! in_array( $video, $covers['wanted'], true ) && count( $covers['wanted'] ) < 200 ) {
		$covers['wanted'][] = $video;
		update_option( 'openplug_consent_covers', $covers, false );
	}
	if ( ! $failed && ! wp_next_scheduled( 'openplug_consent_covers' ) ) {
		wp_schedule_single_event( time(), 'openplug_consent_covers' );
	}
	return '';
}

/**
 * The pictures to ask for, and those that did not come.
 *
 * @return array wanted (videos) and failed (video => when).
 */
function covers() {
	$covers = get_option( 'openplug_consent_covers' );
	return ( is_array( $covers ) ? $covers : array() ) + array(
		'wanted' => array(),
		'failed' => array(),
	);
}

/**
 * Asks for the pictures, a few at a time, then has the pages made again.
 */
function fetch_covers() {
	if ( 1 !== (int) settings()->get( 'covers' ) ) {
		return;
	}
	$end  = time() + 15;
	$got  = 0;
	$tried = array();
	foreach ( covers()['wanted'] as $video ) {
		if ( time() >= $end ) {
			break;
		}
		$tried[ $video ] = fetch_cover( $video );
		$got            += (int) $tried[ $video ];
		usleep( 200000 );
	}
	wp_cache_delete( 'openplug_consent_covers', 'options' ); // Other pages may have asked for theirs in the meantime.
	$covers           = covers();
	$covers['wanted'] = array_values( array_diff( $covers['wanted'], array_map( 'strval', array_keys( $tried ) ) ) );
	$covers['failed'] = array_slice( array_diff_key( $covers['failed'], $tried ) + array_fill_keys( array_keys( $tried, false, true ), time() ), -200, null, true );
	update_option( 'openplug_consent_covers', $covers, false );
	if ( $covers['wanted'] ) {
		wp_schedule_single_event( time() + 30, 'openplug_consent_covers' );
	} elseif ( $got ) {
		clear_caches(); // Once, at the end.
	}
}

/**
 * Asks for something at one of the addresses we know, without saying which site it is for.
 *
 * @param string $address Address.
 * @return string Empty when it did not work.
 */
function ask_for_cover( $address ) {
	if ( ! preg_match( '~^https://(?:i\.ytimg\.com|vimeo\.com|i\.vimeocdn\.com)/~', $address ) ) {
		return '';
	}
	$response = wp_safe_remote_get(
		$address,
		array(
			'timeout'             => 8,
			'redirection'         => 0,
			'limit_response_size' => 2 * MB_IN_BYTES,
			'user-agent'          => 'Mozilla/5.0 (compatible; OPConsent)',
			'headers'             => array( 'Accept' => 'image/jpeg,application/json' ),
		)
	);
	return ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ? (string) wp_remote_retrieve_body( $response ) : '';
}

/**
 * Copies one picture to this site.
 *
 * @param string $video See video_of().
 * @return bool
 */
function fetch_cover( $video ) {
	list( $folder ) = covers_place();
	$file           = $folder . '/' . md5( $video ) . '.jpg';
	if ( is_file( $file ) ) {
		return true;
	}
	list( $who, $id ) = array_pad( explode( ':', $video, 2 ), 2, '' );
	$address          = 'https://i.ytimg.com/vi/' . rawurlencode( $id ) . '/hqdefault.jpg';
	if ( 'vimeo' === $who ) {
		$about   = json_decode( ask_for_cover( 'https://vimeo.com/api/oembed.json?width=1280&url=' . rawurlencode( 'https://vimeo.com/' . $id ) ), true );
		$address = is_array( $about ) && isset( $about['thumbnail_url'] ) && is_string( $about['thumbnail_url'] ) ? $about['thumbnail_url'] : '';
	}
	$picture = ask_for_cover( $address );
	// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- What arrives may not be a picture; a failed write only means no picture.
	$size = '' !== $picture ? @getimagesizefromstring( $picture ) : false;
	if ( ! $size || IMAGETYPE_JPEG !== $size[2] || ! wp_mkdir_p( $folder ) ) {
		return false;
	}
	is_file( $folder . '/index.html' ) || @file_put_contents( $folder . '/index.html', '' );
	$new = $file . '.' . wp_generate_password( 8, false ) . '.tmp';
	if ( strlen( $picture ) === @file_put_contents( $new, $picture ) && @rename( $new, $file ) ) {
		return true;
	}
	is_file( $new ) && @unlink( $new );
	return false;
	// phpcs:enable
}

/**
 * Deletes the copies.
 */
function delete_covers() {
	wp_clear_scheduled_hook( 'openplug_consent_covers' );
	delete_option( 'openplug_consent_covers' );
	list( $folder ) = covers_place();
	foreach ( is_dir( $folder ) ? array_merge( (array) glob( $folder . '/*.jpg' ), (array) glob( $folder . '/*.tmp' ), array( $folder . '/index.html' ) ) : array() as $file ) {
		is_file( $file ) && wp_delete_file( $file );
	}
	is_dir( $folder ) && @rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- Stays if somebody put something else in it.
}

/**
 * Whether to ask the owner about the pictures: there are videos, and nothing was said yet.
 *
 * @return bool
 */
function covers_undecided() {
	return '' === (string) settings()->get( 'covers' ) && array_intersect_key( found(), array( 'YouTube' => 1, 'Vimeo' => 1 ) );
}
