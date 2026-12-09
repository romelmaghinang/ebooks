<?php /* Template Name: Member Home Page Template */

ebo_checkMemberLoggedIn(); // require login (redirects home if no session) + start session

$libraryId   = !empty($_SESSION['library_id']) ? intval($_SESSION['library_id']) : 0;
$barcode     = strtoupper($_SESSION['library_barcode'] ?? '');
$profileId   = $libraryId ? get_field('profile', $libraryId) : 0;         // library's assigned profile (returns ID)
$collections = $profileId ? get_field('collections', $profileId) : [];    // profile's collections (array of IDs)
$map         = ebo_lj_getMemberMapData($barcode, $libraryId);              // null: no journey for this library
$reading     = ebo_getContinueReading($barcode);                     // the books they've already read, latest first

// the page background follows where the member is on the journey
// (member-home.css .mh-band-*); set before get_header() prints <body>
$band = ebo_lj_memberBackgroundBand($map['current'] ?? 0);
add_filter('body_class', function ($classes) use ($band) { $classes[] = 'mh-band-' . $band; return $classes; });

get_header();
?>

<div class='member-home-wrap'>
<div class='_maxwrap medium'>

	<h1 class='screen-reader-text'>Welcome <?php echo esc_html($_SESSION['library_name'] ?? ''); ?></h1>

	<div class='mh-split'>

		<?php // left nav: Bunji / Buddy and the profile's collections (shared with the collection pages) ?>
		<?php get_template_part('template-parts/collections-rail', null, [
			'collections' => $collections,
			'bubble'      => 'Click a stop on the map, or pick a collection.',
		]); ?>

		<?php
		/**
		 * ----------------------------------------------------------------
		 * The hero: the member's own Learning Journey (journey-slider.js),
		 * opened on the book they're up to. Each book opens on the Learning
		 * Journey page.
		 * ----------------------------------------------------------------
		 */
		?>
		<?php if ($map) : ?>
			<section class='mh-journey journey-slider' aria-roledescription='carousel' aria-label='Your Learning Journey'>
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
					<?php if ($map['lj_url']) : ?>
						<a class='mh-journey__chip' href='<?php echo esc_url($map['lj_url']); ?>'>Learning Journey</a>
					<?php endif; ?>
					<ul class='mh-journey__legend' aria-label='Map key'>
						<li><span class='mh-key is-here' aria-hidden='true'></span> You are here</li>
						<li><span class='mh-key is-done' aria-hidden='true'></span> Completed</li>
						<li><span class='mh-key is-locked' aria-hidden='true'></span> Locked</li>
					</ul>
					<?php // a locked book's popup: the Learning Journey page's own (same markup and
					      // lj-lock-modal.css), opened by journey-slider.js; inside the map's frame so it
					      // sits over the map only (member-home.css) ?>
					<div id="lj-lock-modal" class="lj-modal" style="display:none;" role="dialog" aria-modal="true" aria-label="Locked">
						<div id="lj-modal-overlay" class="lj-modal__overlay"></div>
						<div class="lj-modal__box">
							<button class="lj-modal__close lj-modal__close-x" type="button" aria-label="Close"><i class="lni lni-xmark"></i></button>
							<p class="lj-modal__msg">You should complete the previous Journey to unlock this Journey.</p>
							<div id="lj-captcha-container"></div>
							<div class="lj-modal__actions">
								<button id="lj-unlock-btn" class="_btn" type="button">Unlock Anyway</button>
								<button class="lj-modal__close _btn" type="button">Close</button>
							</div>
						</div>
					</div>
				</div>
				<?php // the Learning Journey page's level buttons; journey-slider.js fills it (they replace the dots here) ?>
				<div class='journey-slider__levels' role='group' aria-label='Jump to a level' hidden></div>
				<div class='journey-slider__dots' role='group' aria-label='Choose a part of the journey'></div>
			</section>
		<?php endif; ?>

	</div>

	<?php
	/**
	 * ----------------------------------------------------------------
	 * Continue Reading: the books the member has already read, most
	 * recent first (ebo_getContinueReading). Hidden until they've read
	 * one. Each card names its collection, in that collection's own
	 * colour. (It replaced "Try something new" -- a random book from each
	 * collection, ebo_getBookPicks(), which these cards came from.)
	 * ----------------------------------------------------------------
	 */
	?>
	<?php if ($reading) : ?>
		<section class='mh-reading' aria-labelledby='mh-reading-h'>
			<h2 class='mh-section-title' id='mh-reading-h'>Continue Reading</h2>
			<?php // six columns however many there are, so one or two books don't stretch to fill the row ?>
			<ul class='mh-reading__row' style='--mh-picks: 6;'>
				<?php foreach ($reading as $book) :
					$pillBg  = $book['collection_bg'] ?: '#e9e3d2';
				?>
					<li>
						<a class='mh-book' href='<?php echo esc_url($book['url']); ?>'>
							<?php // collection on top, then the cover, the title at the foot ?>
							<?php if ($book['collection'] !== '') : ?>
								<span class='mh-book__collection' style='background-color: <?php echo esc_attr($pillBg); ?>; color: <?php echo esc_attr(ebo_getContrastColor($pillBg)); ?>;'>
									<?php echo esc_html($book['collection']); ?><span class='screen-reader-text'>:</span>
								</span>
							<?php else : ?>
								<span class='mh-book__collection' aria-hidden='true' style='visibility: hidden;'>&nbsp;</span>
							<?php endif; ?>
							<span class='mh-book__cover'>
								<img src='<?php echo esc_url($book['image_url']); ?>' alt='' loading='lazy' decoding='async' />
							</span>
							<span class='mh-book__title'><?php echo esc_html($book['title']); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

</div>
</div>

<?php get_footer(); ?>
