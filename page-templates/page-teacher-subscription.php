<?php
/* Template Name: Teacher Subscription Page Template */

get_header();
?>

<div class="main-mid page-teacher-subscription">
<div class="_maxwrap medium">

	<div class="teacher-wrap">

		<div class="text"><?php echo nl2br(get_field('text')); ?></div>

		<div class="form">
			<?php echo do_shortcode('[wpforms id="' . esc_attr(get_field('form')) . '" title="false"]'); ?>
		</div>

	</div>

</div>
</div>

<div class="embed__overlay terms">
	<div class="embed__wrap">
		<div class="embed__wrap__inner">
			<div class="embed__decoration"><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
			<div class="embed__decoration-2"><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
			<a class="embed__close"><i class="lni lni-xmark"></i></a>
			<?php if (get_field('terms_and_conditions_title')) : ?>
				<div class="embed__title"><?php echo get_field('terms_and_conditions_title'); ?></div>
			<?php endif; ?>
			<div class="embed__content terms">
				<?php echo get_field('terms_and_conditions'); ?>
			</div>
		</div>
	</div>
</div>

<?php get_footer(); ?>
