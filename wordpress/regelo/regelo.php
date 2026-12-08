<?php
/**
 * Plugin Name:       Regélő
 * Plugin URI:        https://github.com/lassorta-tudasfa/sztoripolc
 * Description:       A Regélő mesepolc megjelenítése WordPressen. Rövidkód: [regelo]. Az új mesék a GitHubról, bővítményfrissítésként érkeznek.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Sztoripolc
 * License:           GPL-2.0-or-later
 * Text Domain:       regelo
 * Update URI:        https://github.com/lassorta-tudasfa/sztoripolc
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'REGELO_FILE', __FILE__ );
define( 'REGELO_REPO', 'lassorta-tudasfa/sztoripolc' );
define( 'REGELO_ASSET', 'regelo.zip' );

function regelo_version() {
	static $version = null;
	if ( null === $version ) {
		$data    = get_file_data( REGELO_FILE, array( 'Version' => 'Version' ) );
		$version = $data['Version'];
	}
	return $version;
}

function regelo_app_url() {
	return plugins_url( 'app/', REGELO_FILE );
}

/* -------------------------------------------------------------------------
 * Rövidkód: [regelo magassag="100vh"]
 * ---------------------------------------------------------------------- */

function regelo_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'magassag' => '100vh',
		),
		$atts,
		'regelo'
	);

	$height = preg_match( '/^\d+(\.\d+)?(px|vh|%|em|rem)$/', $atts['magassag'] ) ? $atts['magassag'] : '100vh';
	$src    = add_query_arg( 'v', rawurlencode( regelo_version() ), regelo_app_url() . 'index.html' );

	return sprintf(
		'<div class="regelo-beagyazas" style="width:100%%;max-width:100%%;">'
		. '<iframe src="%1$s" title="Regélő" loading="lazy" allow="fullscreen; clipboard-write" '
		. 'style="display:block;width:100%%;height:%2$s;border:0;"></iframe></div>',
		esc_url( $src ),
		esc_attr( $height )
	);
}
add_shortcode( 'regelo', 'regelo_shortcode' );

/* -------------------------------------------------------------------------
 * Önálló, teljes képernyős oldal (pl. https://oldalad.hu/regelo/)
 * ---------------------------------------------------------------------- */

function regelo_standalone_slug() {
	return trim( (string) get_option( 'regelo_onallo_cim', '' ), '/ ' );
}

/**
 * A Regélő teljes oldala, a képek abszolút útvonalával. A Regélő téma a
 * kezdőlapon is ezt jeleníti meg. Bővíthető a `regelo_html` szűrővel.
 */
function regelo_standalone_html() {
	$file = plugin_dir_path( REGELO_FILE ) . 'app/index.html';
	if ( ! is_readable( $file ) ) {
		return '';
	}
	$html = file_get_contents( $file );
	// A képek relatív útvonalát a bővítmény mappájára irányítjuk.
	$html = str_replace( "img:'kepek/", "img:'" . esc_url_raw( regelo_app_url() ) . 'kepek/', $html );
	return (string) apply_filters( 'regelo_html', $html );
}

function regelo_maybe_serve_standalone() {
	$slug = regelo_standalone_slug();
	if ( '' === $slug || is_admin() ) {
		return;
	}

	$request = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path    = trim( (string) wp_parse_url( $request, PHP_URL_PATH ), '/' );
	$home    = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( '' !== $home && 0 === strpos( $path, $home ) ) {
		$path = trim( substr( $path, strlen( $home ) ), '/' );
	}
	if ( rawurldecode( $path ) !== $slug ) {
		return;
	}

	$html = regelo_standalone_html();
	if ( '' === $html ) {
		return;
	}

	status_header( 200 );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- saját, statikus oldal.
	exit;
}
add_action( 'template_redirect', 'regelo_maybe_serve_standalone', 0 );

/* -------------------------------------------------------------------------
 * Beállítások: Beállítások → Regélő
 * ---------------------------------------------------------------------- */

function regelo_admin_menu() {
	add_options_page( 'Regélő', 'Regélő', 'manage_options', 'regelo', 'regelo_settings_page' );
}
add_action( 'admin_menu', 'regelo_admin_menu' );

function regelo_register_settings() {
	register_setting(
		'regelo',
		'regelo_onallo_cim',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_title',
			'default'           => '',
		)
	);
}
add_action( 'admin_init', 'regelo_register_settings' );

function regelo_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$slug = regelo_standalone_slug();
	?>
	<div class="wrap">
		<h1>Regélő</h1>
		<p>Jelenlegi verzió: <strong><?php echo esc_html( regelo_version() ); ?></strong></p>

		<h2>1. Beágyazás egy oldalba vagy bejegyzésbe</h2>
		<p>Írd be ezt egy oldal szövegébe (blokkszerkesztőben egy <em>Rövidkód</em> blokkba):</p>
		<p><code>[regelo]</code></p>
		<p>Magasság megadása (alapból a képernyő teljes magassága): <code>[regelo magassag="900px"]</code></p>

		<h2>2. Önálló, teljes képernyős oldal</h2>
		<form method="post" action="options.php">
			<?php settings_fields( 'regelo' ); ?>
			<p>
				<label for="regelo_onallo_cim">Az oldal címe: <code><?php echo esc_html( home_url( '/' ) ); ?></code></label>
				<input type="text" id="regelo_onallo_cim" name="regelo_onallo_cim" value="<?php echo esc_attr( $slug ); ?>" placeholder="pl. regelo" class="regular-text" />
			</p>
			<p class="description">Ha kitöltöd, a Regélő a téma keretei nélkül, teljes képernyőn nyílik meg ezen a címen. Üresen hagyva kikapcsolt. Ne egyezzen meg egy meglévő oldal címével.</p>
			<?php submit_button( 'Mentés' ); ?>
		</form>
		<?php if ( '' !== $slug ) : ?>
			<p>Megnyitás: <a href="<?php echo esc_url( home_url( '/' . $slug . '/' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( home_url( '/' . $slug . '/' ) ); ?></a></p>
		<?php endif; ?>

		<h2>Frissítések</h2>
		<p>Az új mesék a GitHubról érkeznek, a <em>Bővítmények</em> oldalon szokásos frissítésként. Ott bekapcsolhatod az automatikus frissítést is.
		Azonnali ellenőrzés: <a href="<?php echo esc_url( admin_url( 'update-core.php?force-check=1' ) ); ?>">Frissítések keresése most</a>.</p>
	</div>
	<?php
}

function regelo_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=regelo' ) ) . '">Beállítások</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( REGELO_FILE ), 'regelo_action_links' );

/* -------------------------------------------------------------------------
 * Frissítés a GitHub legújabb kiadásából (Releases → regelo.zip)
 * ---------------------------------------------------------------------- */

function regelo_latest_release() {
	$cache_key = 'regelo_github_release';

	if ( isset( $_GET['force-check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		delete_site_transient( $cache_key );
	}

	$cached = get_site_transient( $cache_key );
	if ( false !== $cached ) {
		return $cached ? $cached : null;
	}

	$response = wp_remote_get(
		'https://api.github.com/repos/' . REGELO_REPO . '/releases/latest',
		array(
			'timeout' => 10,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'regelo-wordpress-plugin',
			),
		)
	);

	$release = null;
	if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $body ) && ! empty( $body['tag_name'] ) && ! empty( $body['assets'] ) ) {
			foreach ( $body['assets'] as $asset ) {
				if ( isset( $asset['name'], $asset['browser_download_url'] ) && REGELO_ASSET === $asset['name'] ) {
					$release = array(
						'version' => ltrim( $body['tag_name'], 'vV' ),
						'package' => $asset['browser_download_url'],
						'url'     => isset( $body['html_url'] ) ? $body['html_url'] : 'https://github.com/' . REGELO_REPO,
					);
					break;
				}
			}
		}
	}

	// Hiba esetén is gyorsítótárazunk (rövidebben), hogy ne terheljük a GitHubot.
	set_site_transient( $cache_key, $release ? $release : 0, $release ? HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
	return $release;
}

function regelo_check_update( $update, $plugin_data, $plugin_file ) {
	if ( plugin_basename( REGELO_FILE ) !== $plugin_file ) {
		return $update;
	}
	$release = regelo_latest_release();
	if ( ! $release ) {
		return $update;
	}
	return array(
		'id'           => 'https://github.com/' . REGELO_REPO,
		'slug'         => 'regelo',
		'plugin'       => $plugin_file,
		'version'      => $release['version'],
		'new_version'  => $release['version'],
		'url'          => $release['url'],
		'package'      => $release['package'],
		'requires_php' => '7.4',
	);
}
add_filter( 'update_plugins_github.com', 'regelo_check_update', 10, 3 );
