<?php
/**
 * Egy oldal vagy bejegyzés.
 */
get_header();
?>
<main id="tartalom" class="site-main wrap">
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'entry' ); ?>>
			<header class="entry-header">
				<?php if ( 'post' === get_post_type() ) : ?>
					<div class="eyebrow"><?php echo esc_html( get_the_date() ); ?></div>
				<?php endif; ?>
				<?php the_title( '<h1 class="entry-title">', '</h1>' ); ?>
			</header>
			<?php if ( has_post_thumbnail() && 'post' === get_post_type() ) : ?>
				<figure class="entry-thumb"><?php the_post_thumbnail( 'large' ); ?></figure>
			<?php endif; ?>
			<div class="entry-content">
				<?php
				the_content();
				wp_link_pages();
				?>
			</div>
			<?php
			if ( comments_open() || get_comments_number() ) {
				comments_template();
			}
			?>
		</article>
	<?php endwhile; ?>
</main>
<?php
get_footer();
