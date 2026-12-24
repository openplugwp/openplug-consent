<?php
/**
 * What an AI, or any other program, can do with the plugin. How it is reached is in actions.php.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * The actions of this plugin, besides those every plugin has.
 *
 * @return array[]
 */
function actions() {
	return array(
		'list-services'   => array(
			'label'       => __( 'What the site uses', 'openplug-consent' ),
			'description' => 'Lists the services and cookies found on the pages, whether they wait for the yes of the visitor, and what is still to be decided. If "scanned" is empty, use scan-site first.',
			'returns'     => 'on (whether the banner is on), scanned (when), pages_read, services: name, purposes, before_yes (waits, starts, or starts_by_choice), page, by, privacy, one_by_one (whether visitors can choose it alone); needed; and to_decide: what (place or cookie), name, called, page, hint, suggest.',
			'run'         => __NAMESPACE__ . '\\act_services',
		),
		'scan-site'       => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Scan the site', 'openplug-consent' ),
			'description' => 'Opens the pages of the site as a visitor does, and notes what they load. It reads some pages each time: repeat it while state is "running". What a script adds by itself is seen only by a browser, on the page of the plugin.',
			'kind'        => 'change',
			'input'       => array(
				'again' => array(
					'type'        => 'boolean',
					'description' => 'true: starts from the first page, when the last scan is finished.',
				),
			),
			'returns'     => 'state (running, done, stopped or blocked), read, left, total, and why, when it was blocked.',
			'run'         => __NAMESPACE__ . '\\act_scan',
		),
		'decide'          => array(
			'label'       => __( 'Say what a service or a cookie is for', 'openplug-consent' ),
			'told'        => __( 'Purpose of a service or cookie decided', 'openplug-consent' ),
			'description' => 'Settles one of the things in "to_decide". If something is not strictly needed for the site to work, it is not "necessary". When you are not sure of what it does, ask the person: they answer for it by law.',
			'kind'        => 'change',
			'input'       => array(
				'what'   => array(
					'type'        => 'string',
					'enum'        => array( 'place', 'cookie' ),
					'description' => 'As in to_decide.',
				),
				'name'   => array(
					'type'        => 'string',
					'description' => 'Name as in to_decide.',
				),
				'is_for' => array(
					'type'        => 'string',
					'enum'        => array( 'necessary', 'preferences', 'statistics', 'marketing', 'undecided' ),
					'description' => 'necessary starts at once; the others wait for a yes; undecided takes a decision back.',
				),
			),
			'required'    => array( 'what', 'name', 'is_for' ),
			'returns'     => 'done, and undo.',
			'run'         => static function ( $input ) {
				if ( ! settle( $input['what'], $input['name'], 'undecided' === $input['is_for'] ? 'again' : $input['is_for'] ) ) {
					return new \WP_Error( 'openplug_not_found', 'The last scan did not find this. Read the names again with list-services. Nothing has changed.', array( 'status' => 404 ) );
				}
				return array(
					'done' => true,
					'undo' => 'undecided' === $input['is_for'] ? null : array(
						'action' => 'openplug-consent/decide',
						'input'  => array( 'is_for' => 'undecided' ) + $input,
					),
				);
			},
		),
		'check-banner'    => array(
			'label'       => __( 'Check the banner', 'openplug-consent' ),
			'description' => 'Opens the site as a new visitor and looks whether the banner is there and whether something starts before the yes. Do it after every change, and never say that all is well without it. It is a technical check, not legal advice.',
			'returns'     => 'As get-status, after a new check.',
			'run'         => static function () {
				run_check();
				return settings()->read_status();
			},
		),
		'make-cookie-page' => array(
			'label'       => __( 'Make the cookie page', 'openplug-consent' ),
			'told'        => __( 'Cookie page made', 'openplug-consent' ),
			'description' => 'Publishes a page with the list of services and cookies, always up to date, and links the banner to it. It is not a privacy policy: that one is written by who is responsible for the site.',
			'kind'        => 'change',
			'returns'     => 'done, page: id, title, address.',
			'run'         => static function () {
				$page = make_page();
				return is_wp_error( $page ) ? $page : array(
					'done' => true,
					'page' => array(
						'id'      => (int) $page,
						'title'   => get_the_title( $page ),
						'address' => (string) get_permalink( $page ),
					),
				);
			},
		),
		'read-numbers'    => array(
			'label'       => __( 'How many accept', 'openplug-consent' ),
			'description' => 'Counts the answers of the visitors: how many accept everything, refuse everything or choose, and the yes to each purpose. They are answers, not people. Never advise to make refusing harder than accepting: it is against the law in many countries, and the plugin does not allow it.',
			'input'       => array(
				'days' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 365,
					'default'     => 30,
					'description' => 'How many days back, today included.',
				),
			),
			'returns'     => 'total, accept, refuse, some (chose), signal (refusals said by the browser by itself), always (asked for one service without answering the banner), purposes (yes to each), services (name and many: chosen alone, without the rest of their purpose), days: date, yes (to all or to something), no.',
			'run'         => static function ( $input ) {
				$now  = numbers( isset( $input['days'] ) ? (int) $input['days'] : 30 );
				$days = array();
				foreach ( $now['days'] as $date => $numbers ) {
					$days[] = array(
						'date' => $date,
						'yes'  => $numbers[0],
						'no'   => $numbers[1],
					);
				}
				$services = array();
				foreach ( $now['services'] as $name => $many ) {
					$services[] = array(
						'name' => (string) $name,
						'many' => $many,
					);
				}
				return array(
					'days'     => $days,
					'services' => $services,
				) + $now;
			},
		),
		'find-proof'      => array(
			'label'       => __( 'Find the proof of a choice', 'openplug-consent' ),
			'description' => 'Finds what a visitor chose, from their consent number, with the exact words the banner had. Visitors read their number in the cookie page, under the button to change the choice. Without a number it gives the latest choices.',
			'input'       => array(
				'number' => array(
					'type'        => 'string',
					'maxLength'   => 36,
					'description' => 'Consent number, whole or its beginning.',
				),
				'many'   => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 50,
					'default' => 10,
				),
			),
			'returns'     => 'choices, the newest first: number, date, version, purposes (purpose: true or false; empty when only one service was asked for), services (chosen alone), how (accept, reject, close, choose, signal, always, or empty), page (address of the proof in the dashboard), said (language, title, message, policy, purposes, buttons and since; null when it was not written down).',
			'run'         => static function ( $input ) {
				global $wpdb;
				$number = isset( $input['number'] ) ? sanitize_text_field( $input['number'] ) : '';
				// phpcs:ignore WordPress.DB
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE visitor LIKE %s ORDER BY id DESC LIMIT %d', table(), $wpdb->esc_like( $number ) . '%', isset( $input['many'] ) ? (int) $input['many'] : 10 ) );
				$list = array();
				foreach ( $rows as $row ) {
					$answer = read_answer( $row );
					$said   = shown( $answer['code'] );
					$page   = settings()->url( 'log', array( 'proof' => $answer['id'] ) );
					unset( $answer['id'], $answer['code'] );
					$answer['purposes'] = (object) $answer['purposes'];
					$list[]             = $answer + array(
						'page' => $page,
						'said' => $said,
					);
				}
				return array( 'choices' => $list );
			},
		),
		'ask-again'       => array(
			'label'       => __( 'Ask every visitor again', 'openplug-consent' ),
			'told'        => __( 'Every visitor is asked again', 'openplug-consent' ),
			'description' => 'Forgets the choices of the visitors, so that the banner asks each one again. For when a new service or a new purpose was added.',
			'kind'        => 'delete',
			'warning'     => 'Everyone who has already chosen sees the banner again, and until they answer nothing that needs a yes starts. The choices of before are not valid any more.',
			'returns'     => 'done.',
			'run'         => static function () {
				settings()->update( array( 'version' => (int) settings()->get( 'version' ) + 1 ) );
				return array( 'done' => true );
			},
		),
	);
}

/**
 * Action: what the site uses.
 *
 * @return array
 */
function act_services() {
	$scan     = scan();
	$on       = (bool) settings()->get( 'on' );
	$early    = last_check()['early'];
	$services = array();
	foreach ( found() as $name => $purposes ) {
		$about  = about( $name );
		$before = $on ? 'waits' : 'starts';
		if ( $on && isset( $early[ $name ] ) ) {
			$before = in_array( $early[ $name ]['reason'], array( 'late', 'known' ), true ) ? 'starts' : 'starts_by_choice';
		}
		$services[] = array(
			'name'       => (string) $name,
			'purposes'   => explode( ' ', $purposes ),
			'before_yes' => $before,
			'page'       => isset( $scan['services'][ $name ] ) ? (string) $scan['services'][ $name ][1] : '',
			'by'         => isset( $about['by'] ) ? $about['by'] : '',
			'privacy'    => isset( $about['url'] ) ? $about['url'] : '',
			'one_by_one' => isset( choosable()[ $name ] ),
		);
	}
	$unsure = unsure();
	$decide = array();
	foreach ( $unsure['places'] as $place => $item ) {
		$decide[] = array(
			'what'    => 'place',
			'name'    => (string) $place,
			'called'  => $item['name'],
			'page'    => isset( $item['page'] ) ? (string) $item['page'] : '',
			'hint'    => $item['hint'],
			'suggest' => $item['suggest'],
		);
	}
	foreach ( array_keys( $unsure['cookies'] ) as $name ) {
		$decide[] = array(
			'what'    => 'cookie',
			'name'    => (string) $name,
			'called'  => (string) $name,
			'page'    => '',
			'hint'    => '',
			'suggest' => '',
		);
	}
	return array(
		'on'         => $on,
		'scanned'    => $scan['time'] ? wp_date( 'Y-m-d H:i', $scan['time'] ) : '',
		'pages_read' => (int) $scan['read'],
		'services'   => $services,
		'needed'     => array_values( array_unique( array_merge( array_map( 'strval', array_keys( $scan['needed'] ) ), (array) settings()->get( 'needed' ) ) ) ),
		'to_decide'  => $decide,
	);
}

/**
 * Action: reads some more pages.
 *
 * @param array $input Input.
 * @return array
 */
function act_scan( array $input ) {
	$work = visitor()->work();
	if ( 'running' !== $work['state'] ) {
		if ( 'none' !== $work['state'] && empty( $input['again'] ) ) {
			return describe_scan( $work );
		}
		visitor()->start();
	}
	$end = time() + 20;
	do {
		$seen = $work['touched'];
		$work = visitor()->step();
		if ( $seen === $work['touched'] && 'running' === $work['state'] ) {
			sleep( 1 ); // Another request is reading a page now.
		}
	} while ( 'running' === $work['state'] && time() < $end );
	return describe_scan( $work );
}

/**
 * How far a scan is, for the answers.
 *
 * @param array $work See Visitor::work().
 * @return array
 */
function describe_scan( array $work ) {
	return array(
		'state' => $work['state'],
		'read'  => (int) $work['read'],
		'left'  => is_array( $work['left'] ) ? count( $work['left'] ) : (int) $work['left'],
		'total' => (int) $work['total'],
		'why'   => scan()['why'],
	);
}
