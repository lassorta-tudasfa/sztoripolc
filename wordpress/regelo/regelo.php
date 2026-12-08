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
 * Tiszta URL-ek: /tortenetek, /tortenetek/kategoria/<kat>, /tortenetek/<mese>,
 * /sztorijaim. Mesénként saját cím, leírás, kép (og) és sitemap.
 * A mesék szövege itt szándékosan nem kerül a HTML fejlécébe.
 * ---------------------------------------------------------------------- */

define( 'REGELO_REWRITE_VERSION', '1' );

/**
 * A kártyák és kategóriák (app/routes.json, a build szkript készíti).
 */
function regelo_routes() {
	static $routes = null;
	if ( null === $routes ) {
		$routes = array(
			'kategoriak' => array(),
			'mesek'      => array(),
		);
		$file = plugin_dir_path( REGELO_FILE ) . 'app/routes.json';
		if ( is_readable( $file ) ) {
			$data = json_decode( (string) file_get_contents( $file ), true );
			if ( is_array( $data ) ) {
				$routes['kategoriak'] = isset( $data['kategoriak'] ) ? (array) $data['kategoriak'] : array();
				foreach ( isset( $data['mesek'] ) ? (array) $data['mesek'] : array() as $mese ) {
					if ( ! empty( $mese['id'] ) ) {
						$routes['mesek'][ $mese['id'] ] = $mese;
					}
				}
			}
		}
	}
	return $routes;
}

function regelo_url( $path = '' ) {
	return home_url( '/' . ltrim( $path, '/' ) );
}

function regelo_add_rewrite_rules() {
	add_rewrite_rule( '^tortenetek/?$', 'index.php?regelo_app=tortenetek', 'top' );
	add_rewrite_rule( '^tortenetek/kategoria/([a-z0-9-]+)/?$', 'index.php?regelo_app=kategoria&regelo_id=$matches[1]', 'top' );
	add_rewrite_rule( '^tortenetek/([a-z0-9-]+)(/[a-z0-9_]+)?(/[a-z]+)?/?$', 'index.php?regelo_app=mese&regelo_id=$matches[1]&regelo_resz=$matches[2]', 'top' );
	add_rewrite_rule( '^sztorijaim/?$', 'index.php?regelo_app=sztorijaim', 'top' );
}

function regelo_init_rewrites() {
	regelo_add_rewrite_rules();
	// Frissítés után (az automatikus frissítés nem futtatja az aktiválási kódot)
	// egyszer újraépítjük a szabályokat.
	if ( get_option( 'regelo_rewrite_version' ) !== REGELO_REWRITE_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'regelo_rewrite_version', REGELO_REWRITE_VERSION );
	}
}
add_action( 'init', 'regelo_init_rewrites' );

function regelo_query_vars( $vars ) {
	$vars[] = 'regelo_app';
	$vars[] = 'regelo_id';
	$vars[] = 'regelo_resz';
	return $vars;
}
add_filter( 'query_vars', 'regelo_query_vars' );

function regelo_activate() {
	regelo_add_rewrite_rules();
	flush_rewrite_rules( false );
	update_option( 'regelo_rewrite_version', REGELO_REWRITE_VERSION );
}
register_activation_hook( REGELO_FILE, 'regelo_activate' );

function regelo_deactivate() {
	delete_option( 'regelo_rewrite_version' );
	flush_rewrite_rules( false );
}
register_deactivation_hook( REGELO_FILE, 'regelo_deactivate' );

/**
 * Az aktuális oldal adatai: cím, leírás, kanonikus cím, kép, státusz.
 *
 * @param string $view home | tortenetek | kategoria | mese | sztorijaim.
 */
function regelo_page_meta( $view, $id = '', $resz = '' ) {
	$site   = get_bloginfo( 'name' );
	$tag    = get_bloginfo( 'description' );
	$routes = regelo_routes();
	$meta   = array(
		'title'       => $site . ( $tag ? ' – ' . $tag : '' ),
		'description' => $tag ? $tag : 'Interaktív, elágazó mesék magyarul: te döntöd el, merre halad a történet.',
		'canonical'   => regelo_url( '/' ),
		'image'       => '',
		'type'        => 'website',
		'status'      => 200,
		'noindex'     => false,
		'redirect'    => '',
	);

	switch ( $view ) {
		case 'tortenetek':
			$meta['title']       = 'Történetek – ' . $site;
			$meta['description'] = 'A Sztoripolc teljes gyűjteménye: népmesék, rejtélyek, kalandok és bűnügyi történetek, ahol te döntesz.';
			$meta['canonical']   = regelo_url( 'tortenetek' );
			break;

		case 'kategoria':
			if ( ! isset( $routes['kategoriak'][ $id ] ) ) {
				$meta['status']  = 404;
				$meta['noindex'] = true;
				$meta['title']   = 'Nem található – ' . $site;
				break;
			}
			$label               = $routes['kategoriak'][ $id ];
			$meta['title']       = $label . ' – Történetek – ' . $site;
			$meta['description'] = $label . ': interaktív, elágazó történetek a Sztoripolcon.';
			$meta['canonical']   = regelo_url( 'tortenetek/kategoria/' . $id );
			break;

		case 'mese':
			if ( ! isset( $routes['mesek'][ $id ] ) ) {
				$meta['status']  = 404;
				$meta['noindex'] = true;
				$meta['title']   = 'Nem található – ' . $site;
				break;
			}
			$mese = $routes['mesek'][ $id ];
			if ( empty( $mese['olvashato'] ) ) {
				// Még nem olvasható mese: a kategóriájához irányítunk.
				$meta['redirect'] = regelo_url( 'tortenetek/kategoria/' . $mese['kategoria'] );
				break;
			}
			$meta['title']       = $mese['cim'] . ' – ' . $site;
			$meta['description'] = $mese['leiras'];
			$meta['canonical']   = regelo_url( 'tortenetek/' . $id );
			$meta['type']        = 'article';
			if ( ! empty( $mese['kep'] ) ) {
				$meta['image'] = regelo_app_url() . $mese['kep'];
			}
			if ( '' !== $resz ) {
				// A mese egy későbbi szakasza: ne kerüljön külön a keresőkbe.
				$meta['noindex'] = true;
			}
			break;

		case 'sztorijaim':
			$meta['title']     = 'Sztorijaim – ' . $site;
			$meta['canonical'] = regelo_url( 'sztorijaim' );
			$meta['noindex']   = true;
			break;
	}

	return apply_filters( 'regelo_page_meta', $meta, $view, $id, $resz );
}

/**
 * A Regélő oldal tiszta URL-ekkel és a nézethez illő fejléccel.
 * A Regélő téma kezdőlapja és a /tortenetek... címek ezt használják.
 */
function regelo_render_app( $view = 'home', $id = '', $resz = '' ) {
	$html = regelo_standalone_html();
	if ( '' === $html ) {
		return '';
	}
	$meta   = regelo_page_meta( $view, $id, $resz );
	$routes = regelo_routes();

	$titles = array(
		'stories' => array(),
		'cats'    => (object) $routes['kategoriak'],
	);
	foreach ( $routes['mesek'] as $mid => $mese ) {
		$titles['stories'][ $mid ] = $mese['cim'];
	}
	$titles['stories'] = (object) $titles['stories'];

	$home_meta = regelo_page_meta( 'home' );
	$config    = array(
		'cleanUrls' => true,
		'base'      => (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ),
		'siteName'  => get_bloginfo( 'name' ),
		'homeTitle' => $home_meta['title'],
		'titles'    => $titles,
	);

	$head  = '<script>window.REGELO_CONFIG=' . wp_json_encode( $config ) . ';</script>' . "\n";
	$head .= '<title>' . esc_html( $meta['title'] ) . '</title>' . "\n";
	$head .= '<meta name="description" content="' . esc_attr( wp_strip_all_tags( $meta['description'] ) ) . '">' . "\n";
	if ( $meta['noindex'] ) {
		$head .= '<meta name="robots" content="noindex,follow">' . "\n";
	}
	$head .= '<link rel="canonical" href="' . esc_url( $meta['canonical'] ) . '">' . "\n";
	$head .= '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";
	$head .= '<meta property="og:locale" content="hu_HU">' . "\n";
	$head .= '<meta property="og:type" content="' . esc_attr( $meta['type'] ) . '">' . "\n";
	$head .= '<meta property="og:title" content="' . esc_attr( $meta['title'] ) . '">' . "\n";
	$head .= '<meta property="og:description" content="' . esc_attr( wp_strip_all_tags( $meta['description'] ) ) . '">' . "\n";
	$head .= '<meta property="og:url" content="' . esc_url( $meta['canonical'] ) . '">' . "\n";
	if ( $meta['image'] ) {
		$head .= '<meta property="og:image" content="' . esc_url( $meta['image'] ) . '">' . "\n";
		$head .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
	}
	if ( function_exists( 'get_site_icon_url' ) && get_site_icon_url() ) {
		$head .= '<link rel="icon" href="' . esc_url( get_site_icon_url( 32 ) ) . '">' . "\n";
	}

	// Az oldal saját <title>Regélő</title> címkéje helyett a fenti.
	$html = preg_replace( '#<title>[^<]*</title>#', '', $html, 1 );
	$pos  = stripos( $html, '<head>' );
	if ( false !== $pos ) {
		$html = substr( $html, 0, $pos + 6 ) . "\n" . $head . substr( $html, $pos + 6 );
	} else {
		$html = $head . $html;
	}
	return $html;
}

function regelo_output_app( $view, $id = '', $resz = '' ) {
	$meta = regelo_page_meta( $view, $id, $resz );
	if ( $meta['redirect'] ) {
		wp_safe_redirect( $meta['redirect'], 301 );
		exit;
	}
	$html = regelo_render_app( $view, $id, $resz );
	if ( '' === $html ) {
		return false;
	}
	status_header( $meta['status'] );
	header( 'Content-Type: text/html; charset=utf-8' );
	if ( 200 === $meta['status'] ) {
		header( 'Cache-Control: public, max-age=300' );
	} else {
		nocache_headers();
	}
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- saját, statikus oldal, a fejléc fent escape-elve.
	exit;
}

function regelo_maybe_serve_route() {
	$view = get_query_var( 'regelo_app' );
	if ( ! $view || is_admin() ) {
		return;
	}
	$id   = sanitize_title( (string) get_query_var( 'regelo_id' ) );
	$resz = trim( (string) get_query_var( 'regelo_resz' ), '/' );
	regelo_output_app( $view, $id, $resz );
}
add_action( 'template_redirect', 'regelo_maybe_serve_route', 0 );

/**
 * A /tortenetek... oldalak a WordPress beépített oldaltérképébe (wp-sitemap.xml).
 */
function regelo_register_sitemap() {
	if ( ! function_exists( 'wp_register_sitemap_provider' ) || ! class_exists( 'WP_Sitemaps_Provider' ) ) {
		return;
	}
	if ( ! class_exists( 'Regelo_Sitemaps_Provider' ) ) {
		require_once plugin_dir_path( REGELO_FILE ) . 'includes/class-regelo-sitemaps-provider.php';
	}
	wp_register_sitemap_provider( 'regelo', new Regelo_Sitemaps_Provider() );
}
add_action( 'init', 'regelo_register_sitemap' );

/* -------------------------------------------------------------------------
 * Beállítások: Beállítások → Regélő
 * ---------------------------------------------------------------------- */

function regelo_admin_menu() {
	add_options_page( 'Regélő', 'Regélő', 'manage_options', 'regelo', 'regelo_settings_page' );
}
add_action( 'admin_menu', 'regelo_admin_menu' );

function regelo_register_settings() {
	register_setting(
		'regelo_github',
		'regelo_github_token',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'regelo_sanitize_github_token',
			'default'           => '',
		)
	);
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

/** Üresen mentve a meglévő token marad; a „törlés” jelölővel törölhető. */
function regelo_sanitize_github_token( $value ) {
	if ( ! empty( $_POST['regelo_github_token_torles'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- options.php ellenőrzi.
		delete_site_transient( 'regelo_github_release' );
		delete_site_transient( 'regelo_tema_github_release' );
		return '';
	}
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return (string) get_option( 'regelo_github_token', '' );
	}
	delete_site_transient( 'regelo_github_release' );
	delete_site_transient( 'regelo_tema_github_release' );
	return preg_replace( '/[^A-Za-z0-9_]/', '', $value );
}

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

		<h2>GitHub-hozzáférés (privát tárolóhoz)</h2>
		<form method="post" action="options.php">
			<?php settings_fields( 'regelo_github' ); ?>
			<p>
				<label for="regelo_github_token">Csak olvasási jogú GitHub-token:</label>
				<input type="password" id="regelo_github_token" name="regelo_github_token" value="" autocomplete="off" class="regular-text" placeholder="<?php echo esc_attr( '' !== regelo_github_token() ? 'Mentve (••••' . substr( regelo_github_token(), -4 ) . ')' : 'github_pat_…' ); ?>" />
			</p>
			<?php if ( '' !== regelo_github_token() ) : ?>
				<p><label><input type="checkbox" name="regelo_github_token_torles" value="1" /> Token törlése</label></p>
			<?php endif; ?>
			<p class="description">Csak akkor kell, ha a <code><?php echo esc_html( REGELO_REPO ); ?></code> tároló privát. Fine-grained token, csak ehhez a tárolóhoz, „Contents: Read-only” joggal. Üresen mentve a meglévő token marad.</p>
			<?php submit_button( 'Token mentése' ); ?>
		</form>
		<?php
		$regelo_release = regelo_latest_release();
		if ( $regelo_release ) {
			echo '<p>Legújabb elérhető kiadás a GitHubon: <strong>' . esc_html( $regelo_release['version'] ) . '</strong> ✓</p>';
		} else {
			echo '<p><strong>A GitHub-kiadás most nem érhető el.</strong> Privát tárolónál ellenőrizd a tokent.</p>';
		}
		?>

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

/* -------------------------------------------------------------------------
 * Privát GitHub-tároló: csak olvasási jogú token (Beállítások → Regélő).
 * Token nélkül a nyilvános tárolóból frissül, mint eddig.
 * ---------------------------------------------------------------------- */

function regelo_github_token() {
	if ( defined( 'REGELO_GITHUB_TOKEN' ) && REGELO_GITHUB_TOKEN ) {
		return (string) REGELO_GITHUB_TOKEN;
	}
	return trim( (string) get_option( 'regelo_github_token', '' ) );
}

function regelo_github_headers( $agent = 'regelo-wordpress-plugin' ) {
	$headers = array(
		'Accept'     => 'application/vnd.github+json',
		'User-Agent' => $agent,
	);
	$token = regelo_github_token();
	if ( '' !== $token ) {
		$headers['Authorization'] = 'Bearer ' . $token;
	}
	return $headers;
}

/** Tokennel a csatolmány API-címe kell (a böngészős letöltési cím privátnál nem működik). */
function regelo_github_package_url( $asset ) {
	if ( '' !== regelo_github_token() && ! empty( $asset['url'] ) ) {
		return $asset['url'];
	}
	return $asset['browser_download_url'];
}

/**
 * A privát csatolmány letöltése: a GitHub API tokennel átirányít egy rövid
 * ideig érvényes címre, azt már token nélkül töltjük le.
 */
function regelo_github_pre_download( $reply, $package ) {
	$prefix = 'https://api.github.com/repos/' . REGELO_REPO . '/releases/assets/';
	if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, $prefix ) ) {
		return $reply;
	}
	$headers           = regelo_github_headers();
	$headers['Accept'] = 'application/octet-stream';
	$response          = wp_remote_get(
		$package,
		array(
			'timeout'     => 30,
			'redirection' => 0,
			'headers'     => $headers,
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code     = (int) wp_remote_retrieve_response_code( $response );
	$location = wp_remote_retrieve_header( $response, 'location' );
	if ( $code < 300 || $code >= 400 || ! $location ) {
		return new WP_Error( 'regelo_github_letoltes', 'A GitHub-letöltés nem sikerült (HTTP ' . $code . '). Ellenőrizd a tokent a Beállítások → Regélő oldalon.' );
	}
	if ( ! function_exists( 'download_url' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	return download_url( $location, 300 );
}
add_filter( 'upgrader_pre_download', 'regelo_github_pre_download', 10, 2 );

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
			'headers' => regelo_github_headers( 'regelo-wordpress-plugin' ),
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
						'package' => regelo_github_package_url( $asset ),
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
