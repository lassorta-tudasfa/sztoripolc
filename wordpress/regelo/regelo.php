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

require_once plugin_dir_path( __FILE__ ) . 'includes/mesek.php';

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
	// A mesék végpontja (a mesék szövege nincs az oldalban, innen jön).
	$pos = stripos( $html, '<head>' );
	if ( false !== $pos ) {
		$html = substr( $html, 0, $pos + 6 ) . "\n" . regelo_api_script() . substr( $html, $pos + 6 );
	}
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
	if ( 200 === $meta['status'] && ! is_user_logged_in() ) {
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
		'regelo',
		'regelo_onallo_cim',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_title',
			'default'           => '',
		)
	);
	register_setting(
		'regelo',
		'regelo_zarolas',
		array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		)
	);
	register_setting(
		'regelo',
		'regelo_ingyenes_db',
		array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 2,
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

			<h2>3. Ingyenes mesék és zárolás</h2>
			<p>
				<label>
					<input type="checkbox" name="regelo_zarolas" value="1" <?php checked( regelo_locking_enabled() ); ?> />
					Zárolás bekapcsolva: az ingyenes mesék után a többi mese csak előfizetőknek olvasható
				</label>
			</p>
			<p>
				<label for="regelo_ingyenes_db">Ingyenes mesék száma látogatónként:</label>
				<input type="number" min="0" max="50" id="regelo_ingyenes_db" name="regelo_ingyenes_db" value="<?php echo esc_attr( regelo_free_limit() ); ?>" class="small-text" />
			</p>
			<p class="description">Bármelyik mese számít, amit a látogató először megnyit. Kikapcsolt zárolásnál mindenki minden mesét olvashat. Csak akkor kapcsold be, ha az előfizetés már működik. A szerkesztők és adminok mindig mindent látnak.</p>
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

require_once plugin_dir_path( REGELO_FILE ) . 'includes/visszajelzes.php';
