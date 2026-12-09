<?php
// Single-book sidebar (patterned from lote4kids): Learning cards, Related
// Activities, Up Next (similar books). All data prep lives in the helper. "Read
// it your way" lives under the player instead (section-book-versions.php).
$bookID = isset($args['book_id']) ? $args['book_id'] : get_the_ID();
// single-book.php passes its own copy so the Up Next popup and this list agree
$sidebar = is_array($args['sidebar'] ?? null) ? $args['sidebar'] : ebo_getBookSidebarData($bookID);

// Learning-section card art is region-specific: AU and CA libraries get the
// -au version, everyone else (US, UK, …) the -us version. The cards are animated
// WebP at 2x their 90px display size (they were ~200-320 KB GIFs; ~20-30 KB now)
// rather than video because the card art has transparent rounded corners that
// show the collection background through. Reduced-motion visitors get the
// -still.webp first frame instead. library_group_region is mirrored into
// $_SESSION['library_region'] at login (functions-ajax.php).
$sideRegion = in_array(strtoupper($_SESSION['library_region'] ?? ''), ['AU', 'CA'], true) ? 'au' : 'us';
?>

<div class='sidebar book'>

	<?php // Learning — patterned from the lote4kids "Reward-Driven Learning" cards ?>
	<div class='sidebar__item learning'>
		<div class='sidebar__label'>Learning</div>
		<div class='sidebar__links'>

			<a href='javascript: void(0);' title='Learning Dashboard' class='ld__btn' data-barcode='<?php echo esc_attr($_SESSION['library_barcode'] ?? ''); ?>' data-book-id='<?php echo esc_attr($bookID); ?>'>
				<picture><source media='(prefers-reduced-motion: reduce)' srcset='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-learning-<?php echo $sideRegion; ?>-still.webp'><img alt='Learning' src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-learning-<?php echo $sideRegion; ?>.webp' width='90' height='90' decoding='async' /></picture>
			</a>

			<?php
			// book context for the activity-log events fired on open/close (book.js)
			$sidebarBookType = get_field('book_type', $bookID);
			?>

			<?php if ($sidebar['quizEmbed']) : ?>
				<a href='javascript: void(0);' title='Quiz' class='quiz__btn' data-index='quiz-0'
					data-book-id='<?php echo esc_attr($bookID); ?>'
					data-book-title='<?php echo esc_attr($sidebar['bookTitle']); ?>'
					data-book-type='<?php echo esc_attr($sidebarBookType); ?>'>
					<picture><source media='(prefers-reduced-motion: reduce)' srcset='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-quiz-<?php echo $sideRegion; ?>-still.webp'><img alt='Quiz' src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-quiz-<?php echo $sideRegion; ?>.webp' width='90' height='90' decoding='async' /></picture>
				</a>
			<?php endif; ?>

			<?php // the Guide comes straight after the Quiz, before the Reading Assessment ?>
			<?php if ($sidebar['guideUrl']) : ?>
				<a href='<?php echo esc_url($sidebar['guideUrl']); ?>' title='Learning Guide' class='guide__btn' target='_blank' rel='noopener'
					data-book-title='<?php echo esc_attr($sidebar['bookTitle']); ?>'>
					<picture><source media='(prefers-reduced-motion: reduce)' srcset='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-guide-<?php echo $sideRegion; ?>-still.webp'><img alt='Guide' src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-guide-<?php echo $sideRegion; ?>.webp' width='90' height='90' decoding='async' /></picture>
				</a>
			<?php endif; ?>

			<?php // Reading Assessment: a download_links row embedded like the Quiz, shown after the Guide ?>
			<?php if ($sidebar['assessmentEmbed']) : ?>
				<a href='javascript: void(0);' title='Reading Assessment' class='assessment__btn' data-index='assessment-0'
					data-book-id='<?php echo esc_attr($bookID); ?>'
					data-book-title='<?php echo esc_attr($sidebar['bookTitle']); ?>'
					data-book-type='<?php echo esc_attr($sidebarBookType); ?>'>
					<picture><source media='(prefers-reduced-motion: reduce)' srcset='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-reading-<?php echo $sideRegion; ?>-still.webp'><img alt='Reading Assessment' src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-reading-<?php echo $sideRegion; ?>.webp' width='90' height='90' decoding='async' /></picture>
				</a>
			<?php endif; ?>

			<?php if ($sidebar['toolEmbed']) : ?>
				<a href='javascript: void(0);' title='Learning Tool' class='tool__btn' data-index='tool-0'
					data-book-id='<?php echo esc_attr($bookID); ?>'
					data-book-title='<?php echo esc_attr($sidebar['bookTitle']); ?>'
					data-book-type='<?php echo esc_attr($sidebarBookType); ?>'>
					<picture><source media='(prefers-reduced-motion: reduce)' srcset='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-tools-<?php echo $sideRegion; ?>-still.webp'><img alt='Learning Tool' src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/side-tools-<?php echo $sideRegion; ?>.webp' width='90' height='90' decoding='async' /></picture>
				</a>
			<?php endif; ?>

		</div>

		<!-- learning dashboard popup (pattern from lote4kids v2 — no feathers,
		     streaks or avatar; the explore grid shows the profile's OTHER
		     collections instead of languages). Populated via ajax by book.js. -->
		<div class="embed__overlay learning-dashboard" data-index="learning-dashboard" data-version="new">
			<div class="embed__wrap">
				<div class="embed__wrap__inner">
					<div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
					<div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
					<a class='embed__close'><i class="lni lni-xmark"></i></a>

					<div class="embed__title">Learning Dashboard</div>

					<div class="embed__content">

						<div class="ld-loading" id="ld-loading"><div class="_loader-small"></div></div>

						<!-- SECTION 1: TILES -->
						<div class="ld-section">
							<div class="ld-tiles">
								<div class="ld-tile">
									<div class="label"><div class="icon">📚</div> Books</div>
									<div class="value" id="tile-books"><div class="_loader-small"></div></div>
								</div>
								<div class="ld-tile">
									<div class="label"><div class="icon">📝</div> Quizzes</div>
									<div class="value" id="tile-quizzes"><div class="_loader-small"></div></div>
								</div>
								<div class="ld-tile">
									<div class="label"><div class="icon">🎨</div> Activities</div>
									<div class="value" id="tile-activities"><div class="_loader-small"></div></div>
								</div>
							</div>
						</div>

						<!-- SECTION 2: CONTINUE YOUR STORIES -->
						<div class="ld-section">
							<div class="ld-section__title">Continue Your Stories</div>
							<div id="recent-stories" class="ld-stories" data-see-all-url="<?php echo esc_url(home_url('member-home')); ?>"></div>
						</div>

						<!-- SECTION 3: PLAYLISTS PROGRESS -->
						<div class="ld-section__title ld-section__title--with-action">
							<span>Playlists Progress</span>
							<button class="ld-showall-btn" data-target="ld-playlists">Show all</button>
						</div>
						<div class="ld-section ld-section--progress">
							<div id="ld-playlists" class="ld-progress-list"></div>
						</div>

						<!-- SECTION 4: EXPLORE OTHER COLLECTIONS (all of the profile's
						     collections except the current book's — no see-all needed) -->
						<div class="ld-section ld-section--explore-collections">
							<div class="ld-section__title">Explore Other Collections</div>
							<div id="ld-explore-collections" class="ld-collection-grid">
								<div class="_loader-small"></div>
							</div>
						</div>

						<!-- SECTION 5: FOR GROWN-UPS -->
						<div class="ld-section ld-section--grownups">
							<div class="ld-grownups__toggle" id="grownups-toggle">
								For grown-ups
								<span class="ld-grownups__arrow"><i class="lni lni-plus"></i></span>
							</div>
							<div class="ld-grownups__body" id="grownups-body" style="display:none">
								<ul class="ld-grownups__list">
									<li>Books opened (all time): <span id="gu-books">–</span></li>
									<li>Quizzes started (all time): <span id="gu-quizzes">–</span></li>
									<li>Activities explored (all time): <span id="gu-activities">–</span></li>
									<li>Time spent reading (all time): <span id="gu-time">–</span> minutes</li>
								</ul>
							</div>
						</div>

					</div>

				</div>
			</div>
		</div>

		<!-- quiz popup (same embed__overlay as lote4kids) -->
		<?php if ($sidebar['quizEmbed']) : ?>
			<div class='embed__overlay quiz' data-index='quiz-0'>
				<div class='embed__wrap'>
					<div class='embed__wrap__inner'>
						<div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
						<div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
						<a class='embed__close'><i class="lni lni-xmark"></i></a>
						<div class='embed__title'>
							<?php echo esc_html($sidebar['bookTitle']); ?> - Quiz
						</div>
						<div
							class='iframe__wrap'
							data-index='quiz-0'
							data-iframe='<?php echo htmlspecialchars(ebo_forceHttpsInHtml($sidebar['quizEmbed']), ENT_QUOTES, 'UTF-8'); ?>'>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<!-- reading assessment popup (same embed__overlay as the quiz) -->
		<?php if ($sidebar['assessmentEmbed']) : ?>
			<div class='embed__overlay assessment' data-index='assessment-0'>
				<div class='embed__wrap'>
					<div class='embed__wrap__inner'>
						<div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
						<div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
						<a class='embed__close'><i class="lni lni-xmark"></i></a>
						<div class='embed__title'>
							<?php echo esc_html($sidebar['bookTitle']); ?> - Reading Assessment
						</div>
						<div
							class='iframe__wrap'
							data-index='assessment-0'
							data-iframe='<?php echo htmlspecialchars(ebo_forceHttpsInHtml($sidebar['assessmentEmbed']), ENT_QUOTES, 'UTF-8'); ?>'>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<!-- learning tool popup (same embed__overlay as the quiz) -->
		<?php if ($sidebar['toolEmbed']) : ?>
			<div class='embed__overlay tool' data-index='tool-0'>
				<div class='embed__wrap'>
					<div class='embed__wrap__inner'>
						<div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
						<div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
						<a class='embed__close'><i class="lni lni-xmark"></i></a>
						<div class='embed__title'>
							<?php echo esc_html($sidebar['bookTitle']); ?> - Learning Tool
						</div>
						<div
							class='iframe__wrap'
							data-index='tool-0'
							data-iframe='<?php echo htmlspecialchars(ebo_forceHttpsInHtml($sidebar['toolEmbed']), ENT_QUOTES, 'UTF-8'); ?>'>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>
	</div>

	<?php // Related activities — download_links rows that aren't the quiz/tool/guide
	      // (patterned from lote4kids: 2-col list of PDF-icon links) ?>
	<?php if ($sidebar['activityRows']) : ?>
		<div class='sidebar__item related-activities<?php echo $sidebar['activitiesHasLongText'] ? ' has-long-text' : ''; ?>'>
			<div class='sidebar__label'>Related Activities</div>
			<div class='sidebar__links'>
				<?php foreach ($sidebar['activityRows'] as $a) : ?>
					<a 	href='<?php echo esc_url($a['link']); ?>'
						class='activities__btn'
						data-activity-name='<?php echo esc_attr($a['title']); ?>'
						data-activity-title='<?php echo esc_attr($sidebar['bookTitle']); ?>'
						data-activity-type='<?php echo esc_attr($a['type']); ?>'
						target='_blank'>
						<img src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/icon-pdf.png' alt='PDF Icon' width='24' height='24' loading='lazy' decoding='async' />
						<span><?php echo esc_html($a['title']); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>

	<?php // Similar books — same category ?>
	<?php if ($sidebar['similarBooks']) : ?>
		<div class='sidebar__item similar-books'>
			<?php // "Up Next" for every format (a read-along also autoplays the first of these when it ends) ?>
			<div class='sidebar__label'>Up Next</div>
			<div class='sidebar__links'>
				<?php foreach ($sidebar['similarBooks'] as $b) : ?>
					<a href='<?php echo esc_url($b['permalink']); ?>'>
						<div class='img__wrap <?php echo ($b['book_type'] === 'flipbook') ? 'flipbook' : ''; ?>'>
							<?php if ($b['image_url']) : ?>
								<img src='<?php echo esc_url(ebo_forceHttps($b['image_url'])); ?>' alt='<?php echo esc_attr($b['title']); ?>' loading='lazy' decoding='async' />
							<?php endif; ?>
							<?php if ($b['book_type'] !== 'flipbook') : ?>
								<i class="lni lni-play"></i>
							<?php endif; ?>
						</div>
						<span>
							<p class='english-title'><?php echo esc_html($b['title']); ?></p>
						</span>
					</a>
				<?php endforeach; ?>

			</div>
		</div>
	<?php endif; ?>

</div>
