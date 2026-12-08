<?php
/**
 * Nem található oldal.
 */
get_header();
?>
<main id="tartalom" class="site-main wrap">
	<div class="entry">
		<div class="eyebrow">404</div>
		<h1 class="entry-title">Ez a lap kimaradt a meséből</h1>
		<p>A keresett oldal nem létezik, vagy elköltözött.</p>
		<p><a class="btn" href="<?php echo esc_url( regelo_tema_app_link( '/sztoripolc' ) ); ?>">Vissza a Sztoripolcra</a></p>
	</div>
</main>
<?php
get_footer();
