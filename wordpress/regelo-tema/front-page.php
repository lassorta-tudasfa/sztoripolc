<?php
/**
 * Kezdőlap: maga a Regélő (a Regélő bővítményből).
 * Ha a bővítmény nincs bekapcsolva, a szokásos oldal/bejegyzéslista jelenik meg.
 */

if ( function_exists( 'regelo_render_app' ) ) {
	$regelo_html = regelo_render_app( 'home' );
} elseif ( function_exists( 'regelo_standalone_html' ) ) {
	$regelo_html = regelo_standalone_html();
}
if ( isset( $regelo_html ) ) {
	if ( '' !== $regelo_html ) {
		echo $regelo_html; // phpcs:ignore WordPress.Security.EscapeOutput -- a bővítmény statikus oldala.
		return;
	}
}

if ( 'page' === get_option( 'show_on_front' ) ) {
	require __DIR__ . '/singular.php';
} else {
	require __DIR__ . '/index.php';
}
