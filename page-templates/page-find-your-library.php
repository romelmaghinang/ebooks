<?php /* Template Name: Find Your Library Page Template */ ?>

<?php get_header(); ?>

<?php
// ACF fields on this page:
//   main_content — wysiwyg (already formatted by ACF, echo as-is)
//   form         — post_object (wpforms), return format "id"
//   right_image  — text field holding an image URL
$mainContent = get_field('main_content');
$formID      = get_field('form');
$rightImage  = get_field('right_image');
?>

<div class='main-mid page-find-your-library'>
	<div class='_maxwrap'>

		<div class='find-library-wrap'>

			<?php // intro copy + form (60%) | image (40%) ?>
			<div class='form-image-section'>

				<div class='column form-wrap'>

					<?php if ($mainContent) : ?>
						<div class='main-text'><?php echo $mainContent; ?></div>
					<?php endif; ?>

					<?php if ($formID) : ?>
						<?php // the form carries "competition-form" from its WPForms settings;
						      // the wrapper repeats it so the styling holds if that setting is
						      // ever cleared (same pattern as single-library.php) ?>
						<div class='form competition-form'>
							<?php echo do_shortcode('[wpforms id="' . esc_attr($formID) . '" title="false"]'); ?>
						</div>
					<?php endif; ?>

				</div>

				<div class='column image-wrap'>
					<?php if ($rightImage) : ?>
						<div class='image'>
							<img 	alt='<?php echo esc_attr(get_the_title()); ?>'
									src='<?php echo esc_url($rightImage); ?>'
									loading='lazy' />
						</div>
					<?php endif; ?>
				</div>

			</div>

		</div>

	</div>
</div>

<?php get_footer(); ?>
