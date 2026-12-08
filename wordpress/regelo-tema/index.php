<?php
/**
 * Bejegyzéslista (blog, archívum, keresés).
 */
get_header();
?>
<main id="tartalom" class="site-main wrap">
	<?php if ( is_home() && ! is_front_page() ) : ?>
		<h1 class="page-title"><?php single_post_title(); ?></h1>
	<?php elseif ( is_search() ) : ?>
		<h1 class="page-title">Keresés: <?php echo esc_html( get_search_query() ); ?></h1>
	<?php elseif ( is_archive() ) : ?>
		<?php the_archive_title( '<h1 class="page-title">', '</h1>' ); ?>
	<?php endif; ?>

	<?php if ( have_posts() ) : ?>
		<div class="post-list">
			<?php
			while ( have_posts() ) :
				the_post();
				?>
				<article id="post-<?php the_ID(); ?>" <?php post_class( 'post-card' ); ?>>
					<?php if ( has_post_thumbnail() ) : ?>
						<a href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true"><?php the_post_thumbnail( 'medium_large' ); ?></a>
					<?php endif; ?>
					<div class="inner">
						<div class="eyebrow"><?php echo esc_html( get_the_date() ); ?></div>
						<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
						<?php the_excerpt(); ?>
					</div>
				</article>
			<?php endwhile; ?>
		</div>
		<div class="pagination"><?php echo wp_kses_post( paginate_links() ); ?></div>
	<?php else : ?>
		<div class="entry">
			<h1 class="entry-title">Nincs találat</h1>
			<p>Ide még nem került semmi. Nézz körül a <a href="<?php echo esc_url( regelo_tema_app_link( '/sztoripolc' ) ); ?>">Sztoripolcon</a>!</p>
		</div>
	<?php endif; ?>
</main>
<?php
get_footer();
