<?php
/* Template Name: Home Page Template */

// already logged in with a library session? send them to their member home
if (!empty($_SESSION['library_id'])) {
	wp_safe_redirect(home_url('/member-home'));
	exit;
}

get_header(); // display header

?>

<div class='home-wrap'>

	<div class='_maxwrap medium'>

		<?php
		/**
		 * ----------------------------------------------------------------
		 * Hero — three columns: introduction | the three characters | find
		 * my school or library (round 11 public-home mock-up). The old
		 * "Start your Learning Journey" button under the intro is gone on
		 * purpose: the brief keeps only the one on the journey slider.
		 * ----------------------------------------------------------------
		 */
		?>
		<div class='home-hero'>

			<div class='home-hero__intro'>
				<h1><?php echo get_field('main_heading'); ?></h1>
				<div class='home-panel home-content__text'><?php echo apply_filters('the_content', get_field('main_text')); ?></div>
			</div>

			<div class='home-hero__characters'>
				<img src='<?php echo esc_url(get_stylesheet_directory_uri() . '/assets/img/home-characters.png'); ?>'
				     width='550' height='297'
				     alt='The three Era Books Online characters reading books together' />
			</div>

			<?php // ids/classes below are what home.js's library search binds to — keep them ?>
			<div class='home-panel home-content__find'>
				<h2 class='home-content__find-title'>Find my School or Library</h2>
				<label class='home-content__find-label' for='lib-search'>School or library name</label>
				<div class='home-content__search'>
					<div class='home-content__search-field is-loading'>
						<input type='text'
						       id='lib-search'
						       class='search-txt'
						       autocomplete='off'
						       readonly
						       placeholder='Start typing your school or library'
						       aria-autocomplete='list'
						       aria-controls='suggestions'
						       aria-expanded='false'
						       aria-haspopup='listbox'
						       role='combobox' />
						<ul id='suggestions' class='notranslate' translate='no' role='listbox' aria-label='Suggestions'></ul>
					</div>
					<a class='_btn search-btn' href=''>Login</a>
				</div>
				<a class='home-content__find-link' href='<?php echo esc_url(home_url('/find-your-library/')); ?>'>Can't find your library or school?</a>

				<?php // Populated on demand via AJAX (ebo_getLibrariesJSON) after page load — see home.js ?>
				<ul id='lib-list' class='library-list notranslate' translate='no' hidden></ul>
			</div>

		</div>

		<?php
		/**
		 * ----------------------------------------------------------------
		 * Learning Journey slider — the hero below the fold. journey-slider.js
		 * draws the real map art and journey books (ebo_lj_getPreviewNodes)
		 * and slides through it every 5 seconds while the visitor is idle.
		 * ----------------------------------------------------------------
		 */
		?>
		<section class='home-journey journey-slider' aria-roledescription='carousel' aria-label='Learning Journey preview'>
			<div class='journey-slider__frame'>
				<div class='journey-slider__viewport'>
					<div class='journey-slider__track' aria-live='off'></div>
				</div>
				<button class='journey-slider__arrow journey-slider__arrow--prev' type='button' aria-label='Previous part of the journey'>
					<svg viewBox='0 0 24 24' width='22' height='22' aria-hidden='true'><path d='M15.4 5.4 14 4l-8 8 8 8 1.4-1.4L8.8 12z' fill='currentColor'/></svg>
				</button>
				<button class='journey-slider__arrow journey-slider__arrow--next' type='button' aria-label='Next part of the journey'>
					<svg viewBox='0 0 24 24' width='22' height='22' aria-hidden='true'><path d='M8.6 18.6 10 20l8-8-8-8-1.4 1.4 6.6 6.6z' fill='currentColor'/></svg>
				</button>
				<a class='_btn home-journey__cta' href='<?php echo esc_url(home_url('/contact-us/')); ?>'>Start your Learning Journey</a>
			</div>
			<div class='journey-slider__dots' role='group' aria-label='Choose a part of the journey'></div>
		</section>

	</div>

</div>

<?php get_footer(); ?>
