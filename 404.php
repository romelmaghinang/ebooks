<?php
// 404 page (pattern from lote4kids, without the smart-404 suggestion engine):
// centered avatar logo, "Oops!" heading and a message pointing back home.
get_header(); ?>

<div class='main-mid'>
	<div class='_maxwrap extra-small'>

		<div class='error-wrap'>
			<img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="Era Books Online" width="650" height="650" />
			<div class='error-head'>Oops!</div>
			<div class='error-sub'>Something went wrong</div>
			<div class='error-msg'>The page you are looking for is no longer here, or never existed in the first place (bummer). You can always start over from the <a href='<?php echo home_url(); ?>'>Home</a> page.</div>
		</div>

	</div>
</div>

<?php get_footer(); ?>
