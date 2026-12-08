<?php
/**
 * Lábléc.
 */
?>
<footer class="site-footer wrap">
	<div>&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></div>
	<div class="flinks">
		<?php
		wp_nav_menu(
			array(
				'theme_location' => 'lablec',
				'container'      => false,
				'depth'          => 1,
				'fallback_cb'    => 'regelo_tema_default_menu',
			)
		);
		?>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
