<?php
/**
 * Fejléc: ugyanaz a felépítés, mint a Regélő oldalon.
 */
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#tartalom">Ugrás a tartalomra</a>

<nav class="site-nav wrap" aria-label="Főmenü">
	<a class="logo" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="mark" aria-hidden="true"></span><?php bloginfo( 'name' ); ?></a>
	<div class="navlinks">
		<?php
		wp_nav_menu(
			array(
				'theme_location' => 'fomenu',
				'container'      => false,
				'depth'          => 1,
				'fallback_cb'    => 'regelo_tema_default_menu',
			)
		);
		?>
	</div>
	<a href="<?php echo esc_url( regelo_tema_app_link( '/sztoripolc' ) ); ?>" class="btn">Fedezd fel a Sztoripolcot</a>
</nav>
