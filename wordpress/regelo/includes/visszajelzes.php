<?php
/**
 * Visszajelzés-fül: a jobb szélen egy „Visszajelzés” gomb, egy kis ablakkal
 * (opcionális e-mail + pár sor szöveg). A beküldött üzenetek a WordPress
 * adminban, a „Visszajelzések” menüben látszanak, és e-mail értesítő is megy.
 *
 * Spamvédelem captcha nélkül: rejtett csapdamező, minimális kitöltési idő,
 * és IP-nkénti korlát (az IP-cím csak hash-elve, ideiglenesen tárolódik).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'REGELO_VJ_POST_TYPE', 'regelo_visszajelzes' );

/**
 * Az értesítő címzettje. Szűrővel módosítható.
 */
function regelo_vj_recipient() {
	return (string) apply_filters( 'regelo_visszajelzes_cimzett', 'hello@sztoripolc.hu' );
}

/* ---------------------------------------------------------------------
 * Tárolás: nem nyilvános bejegyzéstípus, csak az adminban látszik.
 * ------------------------------------------------------------------ */

function regelo_vj_register_post_type() {
	register_post_type(
		REGELO_VJ_POST_TYPE,
		array(
			'labels'          => array(
				'name'          => 'Visszajelzések',
				'singular_name' => 'Visszajelzés',
				'menu_name'     => 'Visszajelzések',
				'all_items'     => 'Összes visszajelzés',
				'edit_item'     => 'Visszajelzés',
				'search_items'  => 'Keresés a visszajelzésekben',
				'not_found'     => 'Még nincs visszajelzés.',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'show_in_rest'    => false,
			'menu_position'   => 26,
			'menu_icon'       => 'dashicons-format-chat',
			'supports'        => array( 'title', 'editor' ),
			'capability_type' => 'post',
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			'map_meta_cap'    => true,
		)
	);
}
add_action( 'init', 'regelo_vj_register_post_type' );

function regelo_vj_columns( $columns ) {
	return array(
		'cb'              => isset( $columns['cb'] ) ? $columns['cb'] : '',
		'title'           => 'Üzenet',
		'regelo_vj_email' => 'E-mail',
		'regelo_vj_oldal' => 'Oldal',
		'date'            => 'Dátum',
	);
}
add_filter( 'manage_' . REGELO_VJ_POST_TYPE . '_posts_columns', 'regelo_vj_columns' );

function regelo_vj_column_content( $column, $post_id ) {
	if ( 'regelo_vj_email' === $column ) {
		$email = get_post_meta( $post_id, '_regelo_vj_email', true );
		echo $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : '—';
	}
	if ( 'regelo_vj_oldal' === $column ) {
		$url = get_post_meta( $post_id, '_regelo_vj_oldal', true );
		echo $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $url, PHP_URL_PATH ) ? wp_parse_url( $url, PHP_URL_PATH ) : '/' ) . '</a>' : '—';
	}
}
add_action( 'manage_' . REGELO_VJ_POST_TYPE . '_posts_custom_column', 'regelo_vj_column_content', 10, 2 );

function regelo_vj_meta_box() {
	add_meta_box(
		'regelo_vj_adatok',
		'Beküldő',
		function ( $post ) {
			$email = get_post_meta( $post->ID, '_regelo_vj_email', true );
			$url   = get_post_meta( $post->ID, '_regelo_vj_oldal', true );
			echo '<p><strong>E-mail:</strong> ' . ( $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : '—' ) . '</p>';
			echo '<p><strong>Oldal:</strong> ' . ( $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a>' : '—' ) . '</p>';
		},
		REGELO_VJ_POST_TYPE,
		'side'
	);
}
add_action( 'add_meta_boxes', 'regelo_vj_meta_box' );

/* ---------------------------------------------------------------------
 * Beküldés: POST /wp-json/regelo/v1/visszajelzes
 * ------------------------------------------------------------------ */

function regelo_vj_register_route() {
	register_rest_route(
		'regelo/v1',
		'/visszajelzes',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => 'regelo_vj_submit',
		)
	);
}
add_action( 'rest_api_init', 'regelo_vj_register_route' );

function regelo_vj_client_key() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	return 'regelo_vj_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
}

function regelo_vj_submit( WP_REST_Request $request ) {
	$ok = new WP_REST_Response( array( 'ok' => true ), 200 );

	// Csapdamező: ember nem látja, a robot kitölti. Csendben „elfogadjuk”.
	if ( '' !== trim( (string) $request->get_param( 'weboldal' ) ) ) {
		return $ok;
	}
	// Túl gyors kitöltés (3 mp alatt): valószínűleg robot.
	if ( (int) $request->get_param( 'ido' ) < 3000 ) {
		return $ok;
	}

	$uzenet = trim( sanitize_textarea_field( (string) $request->get_param( 'uzenet' ) ) );
	$email  = trim( (string) $request->get_param( 'email' ) );
	$oldal  = esc_url_raw( (string) $request->get_param( 'oldal' ) );

	if ( mb_strlen( $uzenet ) < 2 ) {
		return new WP_REST_Response( array( 'ok' => false, 'hiba' => 'Írj legalább pár szót.' ), 400 );
	}
	if ( mb_strlen( $uzenet ) > 3000 ) {
		$uzenet = mb_substr( $uzenet, 0, 3000 );
	}
	if ( '' !== $email && ! is_email( $email ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'hiba' => 'Az e-mail cím nem tűnik helyesnek.' ), 400 );
	}
	$email = '' === $email ? '' : sanitize_email( $email );
	if ( $oldal && 0 !== strpos( $oldal, home_url() ) ) {
		$oldal = '';
	}

	// Korlát: 10 percen belül legfeljebb 5 üzenet ugyanarról a címről.
	$key   = regelo_vj_client_key();
	$count = (int) get_transient( $key );
	if ( $count >= 5 ) {
		return new WP_REST_Response( array( 'ok' => false, 'hiba' => 'Most sok üzenet érkezett tőled, próbáld újra pár perc múlva.' ), 429 );
	}
	set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

	$title   = wp_html_excerpt( preg_replace( '/\s+/', ' ', $uzenet ), 70, '…' );
	$post_id = wp_insert_post(
		array(
			'post_type'    => REGELO_VJ_POST_TYPE,
			'post_status'  => 'private',
			'post_title'   => $title,
			'post_content' => $uzenet,
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'hiba' => 'Most nem sikerült elmenteni, próbáld újra később.' ), 500 );
	}
	if ( $email ) {
		update_post_meta( $post_id, '_regelo_vj_email', $email );
	}
	if ( $oldal ) {
		update_post_meta( $post_id, '_regelo_vj_oldal', $oldal );
	}

	$body  = "Új visszajelzés érkezett a(z) " . get_bloginfo( 'name' ) . " oldalon.\n\n";
	$body .= $uzenet . "\n\n";
	$body .= 'E-mail: ' . ( $email ? $email : '(nem adta meg)' ) . "\n";
	$body .= 'Oldal: ' . ( $oldal ? $oldal : '(ismeretlen)' ) . "\n\n";
	$body .= 'Összes visszajelzés: ' . admin_url( 'edit.php?post_type=' . REGELO_VJ_POST_TYPE ) . "\n";
	$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
	if ( $email ) {
		$headers[] = 'Reply-To: ' . $email;
	}
	wp_mail( regelo_vj_recipient(), 'Új visszajelzés: ' . $title, $body, $headers );

	return $ok;
}

/* ---------------------------------------------------------------------
 * A fül és az ablak (HTML + CSS + JS egyben, külső fájl nélkül).
 * ------------------------------------------------------------------ */

function regelo_vj_markup() {
	$endpoint = rest_url( 'regelo/v1/visszajelzes' );
	$privacy  = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
	ob_start();
	?>
<div id="regelo-vj" class="regelo-vj" data-endpoint="<?php echo esc_url( $endpoint ); ?>">
<style>
.regelo-vj{--vj-accent:var(--accent,#c85a1a);--vj-accent-strong:var(--accent-strong,#a84a12);--vj-ink:var(--accent-ink,#fff7ec);--vj-bg:var(--bg,#f6efe1);--vj-el:var(--bg-elevated,#ece0c8);--vj-text:var(--text,#2a2032);--vj-muted:var(--text-muted,#6b5f6e);--vj-border:var(--border,#ddccae);font-family:'Montserrat',system-ui,-apple-system,sans-serif;}
.regelo-vj *{box-sizing:border-box;}
.regelo-vj-tab{position:fixed;right:0;top:50%;transform:translateY(-50%);z-index:9998;writing-mode:vertical-rl;transform-origin:center;rotate:180deg;display:flex;align-items:center;gap:8px;padding:16px 10px;border:0;border-radius:0 12px 12px 0;background:var(--vj-accent);color:var(--vj-ink);font:600 .88rem/1 'Montserrat',system-ui,sans-serif;letter-spacing:.02em;cursor:pointer;box-shadow:-2px 6px 18px -8px rgba(42,32,50,.45);transition:background .15s ease,padding .15s ease;}
.regelo-vj-tab:hover{background:var(--vj-accent-strong);padding-right:14px;}
.regelo-vj-tab:focus-visible{outline:2px solid var(--vj-text);outline-offset:2px;}
.regelo-vj-tab svg{width:16px;height:16px;rotate:90deg;flex:none;}
.regelo-vj-panel{position:fixed;right:20px;top:50%;transform:translateY(-50%);z-index:9999;width:min(380px,calc(100vw - 40px));background:var(--vj-bg);color:var(--vj-text);border:1px solid var(--vj-border);border-radius:18px;box-shadow:0 24px 60px -20px rgba(42,32,50,.55);overflow:hidden;}
.regelo-vj-panel[hidden]{display:none!important;}
.regelo-vj-head{background:var(--vj-accent);color:var(--vj-ink);padding:18px 20px 16px;position:relative;}
.regelo-vj-head h2{margin:0;font:600 1.25rem/1.25 'Fraunces',Georgia,serif;color:var(--vj-ink);}
.regelo-vj-head p{margin:6px 0 0;font-size:.82rem;opacity:.9;}
.regelo-vj-close{position:absolute;top:10px;right:10px;width:32px;height:32px;border:0;border-radius:50%;background:transparent;color:var(--vj-ink);font-size:1.4rem;line-height:1;cursor:pointer;}
.regelo-vj-close:hover{background:rgba(0,0,0,.12);}
.regelo-vj-body{padding:16px 20px 18px;display:flex;flex-direction:column;gap:10px;}
.regelo-vj-body input,.regelo-vj-body textarea{width:100%;font:400 .95rem/1.45 'Literata',Georgia,serif;color:var(--vj-text);background:var(--vj-el);border:1px solid var(--vj-border);border-radius:12px;padding:.65em .8em;-webkit-user-select:text;user-select:text;}
.regelo-vj-body textarea{min-height:120px;resize:vertical;}
.regelo-vj-body input:focus,.regelo-vj-body textarea:focus{outline:2px solid var(--vj-accent);outline-offset:0;border-color:transparent;}
.regelo-vj-hp{position:absolute!important;left:-9999px!important;width:1px;height:1px;opacity:0;}
.regelo-vj-send{border:0;border-radius:999px;padding:.8em 1.2em;background:var(--vj-accent);color:var(--vj-ink);font:600 .92rem/1 'Montserrat',system-ui,sans-serif;cursor:pointer;}
.regelo-vj-send:hover{background:var(--vj-accent-strong);}
.regelo-vj-send:disabled{opacity:.6;cursor:wait;}
.regelo-vj-note{margin:0;font-size:.74rem;color:var(--vj-muted);line-height:1.4;}
.regelo-vj-note a{color:inherit;}
.regelo-vj-msg{margin:0;font-size:.85rem;min-height:1em;}
.regelo-vj-msg.hiba{color:#b3261e;}
.regelo-vj-thanks{padding:28px 20px 30px;text-align:center;}
.regelo-vj-thanks strong{display:block;font:600 1.2rem/1.3 'Fraunces',Georgia,serif;margin-bottom:6px;}
@media (max-width:640px){
  .regelo-vj-tab{top:auto;bottom:96px;transform:none;padding:12px 7px;font-size:.78rem;opacity:.92;}
  .regelo-vj-tab svg{width:14px;height:14px;}
  .regelo-vj-panel{left:0;right:0;top:auto;bottom:0;transform:none;width:auto;border-radius:18px 18px 0 0;max-height:85vh;overflow:auto;padding-bottom:env(safe-area-inset-bottom,0px);}
}
@media print{.regelo-vj{display:none!important;}}
</style>
<button type="button" class="regelo-vj-tab" aria-haspopup="dialog" aria-controls="regelo-vj-panel">
	<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 5h16v11H8l-4 4V5z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
	Visszajelzés
</button>
<div class="regelo-vj-panel" id="regelo-vj-panel" role="dialog" aria-modal="false" aria-labelledby="regelo-vj-title" hidden>
	<div class="regelo-vj-head">
		<h2 id="regelo-vj-title">Mit gondolsz?</h2>
		<p>Írd meg pár sorban, mi tetszett, vagy min javítsunk.</p>
		<button type="button" class="regelo-vj-close" aria-label="Bezárás">&times;</button>
	</div>
	<form class="regelo-vj-body" novalidate>
		<input type="email" name="email" placeholder="E-mail címed (ha szeretnél választ)" autocomplete="email" maxlength="120">
		<textarea name="uzenet" placeholder="Mit gondolsz? Írd meg pár sorban!" required maxlength="3000"></textarea>
		<input type="text" name="weboldal" class="regelo-vj-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
		<p class="regelo-vj-msg" role="status" aria-live="polite"></p>
		<button type="submit" class="regelo-vj-send">Küldés</button>
		<p class="regelo-vj-note">Az üzenetet és az e-mail címedet csak a visszajelzés feldolgozásához és a válaszhoz használjuk.<?php if ( $privacy ) : ?> <a href="<?php echo esc_url( $privacy ); ?>">Adatvédelem</a><?php endif; ?></p>
	</form>
</div>
<script>
(function(){
  var root = document.getElementById('regelo-vj');
  if(!root || root.dataset.ready) return;
  root.dataset.ready = '1';
  var tab = root.querySelector('.regelo-vj-tab');
  var panel = root.querySelector('.regelo-vj-panel');
  var form = root.querySelector('form');
  var msg = root.querySelector('.regelo-vj-msg');
  var send = root.querySelector('.regelo-vj-send');
  var openedAt = 0;
  function open(){ panel.hidden = false; tab.setAttribute('aria-expanded','true'); openedAt = Date.now(); setTimeout(function(){ var t = form.querySelector('textarea'); if(t) t.focus(); }, 30); }
  function close(){ panel.hidden = true; tab.setAttribute('aria-expanded','false'); tab.focus(); }
  tab.addEventListener('click', function(){ panel.hidden ? open() : close(); });
  root.querySelector('.regelo-vj-close').addEventListener('click', close);
  document.addEventListener('keydown', function(e){ if(e.key === 'Escape' && !panel.hidden) close(); });
  form.addEventListener('submit', function(e){
    e.preventDefault();
    var uzenet = form.uzenet.value.trim();
    msg.className = 'regelo-vj-msg'; msg.textContent = '';
    if(uzenet.length < 2){ msg.className = 'regelo-vj-msg hiba'; msg.textContent = 'Írj legalább pár szót.'; return; }
    send.disabled = true; send.textContent = 'Küldés…';
    fetch(root.dataset.endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ email: form.email.value.trim(), uzenet: uzenet, weboldal: form.weboldal.value, oldal: location.href, ido: Date.now() - openedAt })
    }).then(function(r){ return r.json().then(function(d){ return { ok: r.ok && d && d.ok, d: d }; }); })
      .then(function(res){
        if(res.ok){
          panel.querySelector('form').outerHTML = '<div class="regelo-vj-thanks"><strong>Köszönjük!</strong>Megkaptuk az üzenetedet.</div>';
        } else {
          msg.className = 'regelo-vj-msg hiba';
          msg.textContent = (res.d && res.d.hiba) || 'Most nem sikerült elküldeni, próbáld újra.';
          send.disabled = false; send.textContent = 'Küldés';
        }
      })
      .catch(function(){
        msg.className = 'regelo-vj-msg hiba'; msg.textContent = 'Most nem sikerült elküldeni, próbáld újra.';
        send.disabled = false; send.textContent = 'Küldés';
      });
  });
})();
</script>
</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Megjelenítés: a téma oldalain a láblécben, a Regélő oldalán (ami nem
 * használja a wp_footer-t) a </body> előtt.
 */
function regelo_vj_in_footer() {
	if ( is_admin() ) {
		return;
	}
	echo regelo_vj_markup(); // phpcs:ignore WordPress.Security.EscapeOutput -- saját markup, fent escape-elve.
}
add_action( 'wp_footer', 'regelo_vj_in_footer', 50 );

function regelo_vj_in_app( $html ) {
	$pos = strripos( $html, '</body>' );
	$widget = regelo_vj_markup();
	return false === $pos ? $html . $widget : substr( $html, 0, $pos ) . $widget . substr( $html, $pos );
}
add_filter( 'regelo_html', 'regelo_vj_in_app', 20 );
