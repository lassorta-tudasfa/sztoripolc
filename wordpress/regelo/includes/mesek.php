<?php
/**
 * Mesék a szerverről: a mesék szövege nincs benne a böngészőnek küldött
 * oldalban. A Regélő szakaszonként kéri le őket ezen a végponton:
 *
 *   GET /wp-json/regelo/v1/mese/<id>?szakasz=<szakasz>
 *   GET /wp-json/regelo/v1/mese/<id>?szakaszok=<a,b,c>   (PDF-hez, a megtett út)
 *
 * Ki olvashat:
 * - ha a zárolás ki van kapcsolva (Beállítások → Regélő), mindenki mindent;
 * - előfizető (és szerkesztő/admin) mindent;
 * - más bármelyik N mesét (alapból 2), amit először megnyit. Ezt bejelentkezés
 *   nélkül egy aláírt süti, bejelentkezve a felhasználó adatai őrzik.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'REGELO_FREE_COOKIE', 'regelo_ingyenes' );

function regelo_stories_dir() {
	return plugin_dir_path( REGELO_FILE ) . 'adat/mesek/';
}

/**
 * Egy mese adatai (start, nodes), vagy null.
 */
function regelo_load_story( $id ) {
	static $cache = array();
	if ( ! preg_match( '/^[a-z0-9-]+$/', (string) $id ) ) {
		return null;
	}
	if ( array_key_exists( $id, $cache ) ) {
		return $cache[ $id ];
	}
	$cache[ $id ] = null;
	$file         = regelo_stories_dir() . $id . '.php';
	if ( is_readable( $file ) ) {
		$raw = (string) file_get_contents( $file );
		$nl  = strpos( $raw, "\n" );
		$raw = false === $nl ? '' : substr( $raw, $nl + 1 );
		$data = json_decode( $raw, true );
		if ( is_array( $data ) && isset( $data['start'], $data['nodes'] ) && is_array( $data['nodes'] ) ) {
			$cache[ $id ] = $data;
		}
	}
	return $cache[ $id ];
}

/* -------------------------------------------------------------------------
 * Beállítások
 * ---------------------------------------------------------------------- */

function regelo_locking_enabled() {
	return (bool) get_option( 'regelo_zarolas', false );
}

function regelo_free_limit() {
	return max( 0, (int) get_option( 'regelo_ingyenes_db', 2 ) );
}

/**
 * Előfizető-e (minden mesét olvashat). A szerkesztők és adminok mindig.
 * Az előfizetés bővítmény a `regelo_teljes_hozzaferes` szűrővel kapcsolódik be.
 */
function regelo_has_full_access( $user_id = null ) {
	$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
	$full    = $user_id && user_can( $user_id, 'edit_posts' );
	return (bool) apply_filters( 'regelo_teljes_hozzaferes', $full, $user_id );
}

/* -------------------------------------------------------------------------
 * Ingyenes mesék nyilvántartása
 * ---------------------------------------------------------------------- */

function regelo_free_sign( $ids ) {
	return hash_hmac( 'sha256', 'regelo-ingyenes|' . $ids, wp_salt( 'auth' ) );
}

function regelo_clean_ids( $ids ) {
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id = (string) $id;
		if ( preg_match( '/^[a-z0-9-]+$/', $id ) && ! in_array( $id, $out, true ) ) {
			$out[] = $id;
		}
	}
	return $out;
}

/** A sütiben tárolt, aláírt ingyenes mesék. */
function regelo_free_from_cookie() {
	if ( empty( $_COOKIE[ REGELO_FREE_COOKIE ] ) ) {
		return array();
	}
	$value = sanitize_text_field( wp_unslash( $_COOKIE[ REGELO_FREE_COOKIE ] ) );
	$parts = explode( '|', $value, 2 );
	if ( 2 !== count( $parts ) || ! hash_equals( regelo_free_sign( $parts[0] ), $parts[1] ) ) {
		return array();
	}
	return regelo_clean_ids( explode( '.', $parts[0] ) );
}

/** Az ebben a kérésben már elmentett lista (a süti csak a következő kérésben látszik). */
function regelo_free_override( $ids = null ) {
	static $saved = null;
	if ( null !== $ids ) {
		$saved = $ids;
	}
	return $saved;
}

function regelo_free_stories() {
	$saved = regelo_free_override();
	if ( null !== $saved ) {
		return $saved;
	}
	$ids     = regelo_free_from_cookie();
	$user_id = get_current_user_id();
	if ( $user_id ) {
		$ids = regelo_clean_ids( array_merge( (array) get_user_meta( $user_id, 'regelo_ingyenes', true ), $ids ) );
	}
	return $ids;
}

function regelo_save_free_stories( $ids ) {
	$ids     = regelo_clean_ids( $ids );
	regelo_free_override( $ids );
	$user_id = get_current_user_id();
	if ( $user_id ) {
		update_user_meta( $user_id, 'regelo_ingyenes', $ids );
	}
	$joined = implode( '.', $ids );
	if ( ! headers_sent() ) {
		setcookie(
			REGELO_FREE_COOKIE,
			$joined . '|' . regelo_free_sign( $joined ),
			array(
				'expires'  => time() + YEAR_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}

/**
 * Olvashatja-e az aktuális látogató a mesét. Ha még van ingyenes keret, és
 * $use igaz, a mesét felírja az ingyenesek közé.
 */
function regelo_can_read( $id, $use = true ) {
	if ( ! regelo_locking_enabled() || regelo_has_full_access() ) {
		return true;
	}
	$free = regelo_free_stories();
	if ( in_array( $id, $free, true ) ) {
		return true;
	}
	if ( count( $free ) < regelo_free_limit() ) {
		if ( $use ) {
			$free[] = $id;
			regelo_save_free_stories( $free );
		}
		return true;
	}
	return false;
}

/** Az olvasónak szóló állapot (mit mutasson a felület). */
function regelo_reader_state() {
	$locking = regelo_locking_enabled();
	$full    = regelo_has_full_access();
	return array(
		'zarolas'     => $locking,
		'elofizeto'   => $full,
		'pdf'         => ! $locking || $full,
		'ingyenes'    => $locking ? regelo_free_stories() : array(),
		'ingyenes_db' => regelo_free_limit(),
		'belepve'     => is_user_logged_in(),
		// A PDF vízjeléhez (csak a saját címét kapja meg).
		'email'       => is_user_logged_in() ? wp_get_current_user()->user_email : '',
	);
}

/* -------------------------------------------------------------------------
 * REST végpont
 * ---------------------------------------------------------------------- */

function regelo_register_rest_routes() {
	register_rest_route(
		'regelo/v1',
		'/mese/(?P<id>[a-z0-9-]+)',
		array(
			'methods'             => 'GET',
			'callback'            => 'regelo_rest_story',
			'permission_callback' => '__return_true', // A jogosultságot a callback ellenőrzi mesénként.
			'args'                => array(
				'szakasz'   => array(
					'type'    => 'string',
					'default' => '',
				),
				'szakaszok' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'regelo_register_rest_routes' );

function regelo_rest_story( WP_REST_Request $request ) {
	$id    = (string) $request['id'];
	$story = regelo_load_story( $id );
	if ( ! $story ) {
		return new WP_Error( 'regelo_nincs', 'Ez a mese nem található.', array( 'status' => 404 ) );
	}

	$many = trim( (string) $request['szakaszok'] );

	if ( '' !== $many ) {
		// A teljes megtett út (PDF): csak akinek a PDF jár.
		$state = regelo_reader_state();
		if ( ! $state['pdf'] || ! regelo_can_read( $id, false ) ) {
			return new WP_Error(
				'regelo_zarolt',
				'A PDF-mentés az előfizetők extrája.',
				array(
					'status'  => 403,
					'allapot' => $state,
				)
			);
		}
		$nodes = array();
		foreach ( array_slice( array_unique( explode( ',', $many ) ), 0, 300 ) as $node_id ) {
			if ( isset( $story['nodes'][ $node_id ] ) ) {
				$nodes[ $node_id ] = $story['nodes'][ $node_id ];
			}
		}
		return rest_ensure_response(
			array(
				'id'      => $id,
				'start'   => $story['start'],
				'nodes'   => (object) $nodes,
				'allapot' => $state,
			)
		);
	}

	$node_id = trim( (string) $request['szakasz'] );
	if ( '' === $node_id ) {
		$node_id = $story['start'];
	}
	if ( ! isset( $story['nodes'][ $node_id ] ) ) {
		return new WP_Error( 'regelo_nincs', 'Ez a szakasz nem található.', array( 'status' => 404 ) );
	}

	if ( ! regelo_can_read( $id ) ) {
		return new WP_Error(
			'regelo_zarolt',
			'Ez a mese az előfizetőké.',
			array(
				'status'  => 403,
				'allapot' => regelo_reader_state(),
			)
		);
	}

	return rest_ensure_response(
		array(
			'id'      => $id,
			'start'   => $story['start'],
			'szakasz' => $node_id,
			'node'    => $story['nodes'][ $node_id ],
			'allapot' => regelo_reader_state(),
		)
	);
}

/** A mesék válaszai soha ne kerüljenek gyorsítótárba. */
function regelo_rest_no_cache( $response, $server, $request ) {
	if ( 0 === strpos( $request->get_route(), '/regelo/v1/' ) && $response instanceof WP_HTTP_Response ) {
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( 'X-Robots-Tag', 'noindex' );
	}
	return $response;
}
add_filter( 'rest_post_dispatch', 'regelo_rest_no_cache', 10, 3 );

/**
 * Az oldalba írt beállítás: hol a végpont, és a bejelentkezett felhasználó
 * biztonsági kódja (enélkül a REST nem ismeri fel a bejelentkezést).
 */
function regelo_api_script() {
	$config = array(
		'url'   => esc_url_raw( rest_url( 'regelo/v1/' ) ),
		'ajax'  => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
		'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
	);
	return '<script>window.REGELO_API=' . wp_json_encode( $config ) . ';</script>';
}
