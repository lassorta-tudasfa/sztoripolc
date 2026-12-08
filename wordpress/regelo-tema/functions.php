<?php
/**
 * Regélő téma.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'REGELO_TEMA_REPO', 'lassorta-tudasfa/sztoripolc' );
define( 'REGELO_TEMA_ASSET', 'regelo-tema.zip' );

function regelo_tema_setup() {
	load_theme_textdomain( 'regelo-tema' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'align-wide' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'editor-styles' );
	add_editor_style( 'style.css' );
	register_nav_menus(
		array(
			'fomenu'  => 'Főmenü (fejléc)',
			'lablec'  => 'Lábléc',
		)
	);
}
add_action( 'after_setup_theme', 'regelo_tema_setup' );

function regelo_tema_fonts_url() {
	return 'https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,300;9..144,500;9..144,600;9..144,700&family=Literata:ital,wght@0,400;0,500;0,600;1,400&family=Montserrat:wght@400;500;600;700;800&display=swap';
}

function regelo_tema_assets() {
	$ver = wp_get_theme()->get( 'Version' );
	wp_enqueue_style( 'regelo-tema-betuk', regelo_tema_fonts_url(), array(), null );
	wp_enqueue_style( 'regelo-tema', get_stylesheet_uri(), array( 'regelo-tema-betuk' ), $ver );
}
add_action( 'wp_enqueue_scripts', 'regelo_tema_assets' );

/**
 * A Regélő útvonalai tiszta URL-ként (pl. /tortenetek, /sztorijaim).
 * Régi, hashtages formában is elfogadja: '/sztoripolc', '/olvas/<mese>', 'mukodes'.
 */
function regelo_tema_app_link( $hash ) {
	$hash = ltrim( $hash, '#' );
	if ( '/sztoripolc' === $hash ) {
		return home_url( '/tortenetek' );
	}
	if ( 0 === strpos( $hash, '/sztoripolc/' ) ) {
		return home_url( '/tortenetek/kategoria/' . substr( $hash, 12 ) );
	}
	if ( 0 === strpos( $hash, '/olvas/' ) ) {
		return home_url( '/tortenetek/' . substr( $hash, 7 ) );
	}
	if ( '/sztorijaim' === $hash ) {
		return home_url( '/sztorijaim' );
	}
	return home_url( '/' ) . '#' . $hash;
}

/**
 * Alapértelmezett főmenü, amíg nincs beállítva saját menü.
 */
function regelo_tema_default_menu() {
	echo '<ul>';
	printf( '<li><a href="%s">Sztoripolc</a></li>', esc_url( regelo_tema_app_link( '/sztoripolc' ) ) );
	printf( '<li><a href="%s">Sztorijaim</a></li>', esc_url( regelo_tema_app_link( '/sztorijaim' ) ) );
	printf( '<li><a href="%s">Hogyan működik</a></li>', esc_url( regelo_tema_app_link( 'mukodes' ) ) );
	echo '</ul>';
}

/**
 * A Regélő kezdőlap láblécébe beteszi a WordPress „Lábléc” menü pontjait
 * (pl. Rólunk, Adatvédelem), hogy a kezdőlapról is elérhetők legyenek.
 */
function regelo_tema_app_footer_links( $html ) {
	$locations = get_nav_menu_locations();
	if ( empty( $locations['lablec'] ) ) {
		return $html;
	}
	$items = wp_get_nav_menu_items( $locations['lablec'] );
	if ( empty( $items ) ) {
		return $html;
	}
	$links = '';
	foreach ( $items as $item ) {
		if ( (int) $item->menu_item_parent ) {
			continue;
		}
		$links .= sprintf( "\n    <a href=\"%s\">%s</a>", esc_url( $item->url ), esc_html( $item->title ) );
	}
	$marker = '<div class="flinks">';
	$pos    = strrpos( $html, $marker );
	if ( false === $pos ) {
		return $html;
	}
	$close = strpos( $html, '</div>', $pos );
	if ( false === $close ) {
		return $html;
	}
	return substr( $html, 0, $close ) . $links . "\n  " . substr( $html, $close );
}
add_filter( 'regelo_html', 'regelo_tema_app_footer_links' );

/**
 * Figyelmeztetés, ha a Regélő bővítmény nincs bekapcsolva.
 */
function regelo_tema_plugin_notice() {
	if ( function_exists( 'regelo_standalone_html' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>Regélő téma:</strong> a kezdőlapon a Regélő csak akkor jelenik meg, ha a <em>Regélő</em> bővítmény telepítve van és be van kapcsolva.</p></div>';
}
add_action( 'admin_notices', 'regelo_tema_plugin_notice' );

/* -------------------------------------------------------------------------
 * Frissítés a GitHub legújabb kiadásából (Releases → regelo-tema.zip)
 * ---------------------------------------------------------------------- */

function regelo_tema_latest_release() {
	$cache_key = 'regelo_tema_github_release';

	if ( isset( $_GET['force-check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		delete_site_transient( $cache_key );
	}

	$cached = get_site_transient( $cache_key );
	if ( false !== $cached ) {
		return $cached ? $cached : null;
	}

	$response = wp_remote_get(
		'https://api.github.com/repos/' . REGELO_TEMA_REPO . '/releases/latest',
		array(
			'timeout' => 10,
			// Privát tárolónál a Regélő bővítményben megadott tokent használja.
			'headers' => function_exists( 'regelo_github_headers' )
				? regelo_github_headers( 'regelo-wordpress-tema' )
				: array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'regelo-wordpress-tema',
				),
		)
	);

	$release = null;
	if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $body ) && ! empty( $body['tag_name'] ) && ! empty( $body['assets'] ) ) {
			foreach ( $body['assets'] as $asset ) {
				if ( isset( $asset['name'], $asset['browser_download_url'] ) && REGELO_TEMA_ASSET === $asset['name'] ) {
					$release = array(
						'version' => ltrim( $body['tag_name'], 'vV' ),
						'package' => function_exists( 'regelo_github_package_url' ) ? regelo_github_package_url( $asset ) : $asset['browser_download_url'],
						'url'     => isset( $body['html_url'] ) ? $body['html_url'] : 'https://github.com/' . REGELO_TEMA_REPO,
					);
					break;
				}
			}
		}
	}

	set_site_transient( $cache_key, $release ? $release : 0, $release ? HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
	return $release;
}

function regelo_tema_check_update( $update, $theme_data, $theme_stylesheet ) {
	if ( 'regelo-tema' !== $theme_stylesheet ) {
		return $update;
	}
	$release = regelo_tema_latest_release();
	if ( ! $release ) {
		return $update;
	}
	return array(
		'id'           => 'https://github.com/' . REGELO_TEMA_REPO,
		'theme'        => $theme_stylesheet,
		'version'      => $release['version'],
		'new_version'  => $release['version'],
		'url'          => $release['url'],
		'package'      => $release['package'],
		'requires_php' => '7.4',
	);
}
add_filter( 'update_themes_github.com', 'regelo_tema_check_update', 10, 3 );
