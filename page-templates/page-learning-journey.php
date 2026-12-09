<?php /* Template Name: Learning Journey Page Template
 *
 * Grid view (levels as signposts + book cards) + a 4-stage journey detail
 * view that opens when a card is clicked. Data comes from the `journey` CPT
 * (functions/functions-learning-journey.php) scoped to the logged-in
 * library's assigned Profile — ported from v2erabooksonline's
 * page-learning-journey.php, with the AU/US page split replaced by a single
 * page (region is just decoration, driven by $_SESSION['library_region']).
 */

// If the NEW_LJ feature flag is enabled, load the new Learning Journey template instead of this one. 
if (defined('NEW_LJ') && NEW_LJ === true) {
    get_template_part('page-templates/page-learning-journey-new');
    return;
}

ebo_checkMemberLoggedIn(); // require login (redirects home if no session) + start session
get_header();

$libraryId = !empty($_SESSION['library_id']) ? intval($_SESSION['library_id']) : 0;
$barcode   = strtoupper($_SESSION['library_barcode'] ?? '');
$region    = strtolower($_SESSION['library_region'] ?? 'au');
$profileId = $libraryId ? (int) get_field('profile', $libraryId) : 0;

$entriesByLevel = $profileId ? ebo_lj_getEntriesByLevel($profileId) : [];

// dev/testing convenience: ?reset-journey-progress clears this barcode's
// progress row (e.g. after re-pointing a Journey entry's Book field, which
// would otherwise leave current_book pointing at the old post)
if (isset($_GET['reset-journey-progress']) && $profileId && $barcode && $libraryId) {
	ebo_lj_resetProgress($barcode, $libraryId, $profileId);
}

$progress       = ($profileId && $barcode && $libraryId) ? ebo_lj_initProgress($barcode, $libraryId, $profileId) : null;
$progressData   = $progress['data'] ?? ['completed_books' => [], 'recaptcha_unlocked_books' => [], 'in_progress' => []];

$navCollections = $profileId ? (get_field('collections', $profileId) ?: []) : [];

// TODO: these still point at the legacy erabooksonline.com media library
// (same assets v2erabooksonline's page-learning-journey.php uses) — swap to
// this site's own Media Library URLs once the files are re-uploaded here
$legacyUploads  = 'https://www.erabooksonline.com/wp-content/uploads';
$signpostImages = [
	$legacyUploads . '/2025/10/post-1.png',
	$legacyUploads . '/2025/10/post-2.png',
	$legacyUploads . '/2025/10/post-3.png',
];
$lockIcon = $legacyUploads . '/2025/11/lockedv1.png';
// US congrats gif is already uploaded to this site's own Media Library
// (unlike the other decoration assets above, still pending re-upload)
$congratsGif = $region === 'us'
	? home_url('/wp-content/uploads/2026/07/ebo-us-dashboord.gif')
	: $legacyUploads . '/2025/09/ebo-au-dashboord.gif';

?>

<div class="main-mid lj-page _maxwrap medium">

	<?php if ($navCollections) : ?>
		<div class="collections-row lj-characters">
			<?php foreach ($navCollections as $c) :
				$cid       = is_object($c) ? $c->ID : intval($c);
				if (!$cid) { continue; }
				$img       = get_field('main_image', $cid);
				$hover     = get_field('main_hover_image', $cid);
				$display   = get_field('display_title', $cid);
				$linkOut   = get_field('link_out', $cid);
				$ljHomePath = untrailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
				$ljRelPath  = static function ($url) use ($ljHomePath) {
					$p = untrailingslashit((string) wp_parse_url((string) $url, PHP_URL_PATH));
					if ($ljHomePath !== '' && strpos($p, $ljHomePath) === 0) { $p = substr($p, strlen($ljHomePath)); }
					return $p === '' ? '/' : $p;
				};
				$isCurrent = ($linkOut && $ljRelPath($linkOut) === $ljRelPath(get_permalink()));
			?>
				<a class="collection-card<?php echo $isCurrent ? ' is-current' : ''; ?>" href='<?php echo esc_url($linkOut ?: get_permalink($cid)); ?>'<?php echo ebo_isExternalLink($linkOut) ? " target='_blank' rel='noopener'" : ''; ?> data-tooltip='<?php echo esc_attr($display ?: get_the_title($cid)); ?>'<?php echo $isCurrent ? " aria-current='page'" : ''; ?><?php echo ($img && $hover) ? " data-main='" . esc_url($img) . "' data-hover='" . esc_url($hover) . "'" : ''; ?>>
					<?php if ($img) : ?>
						<div class="collection-card__img"><img src='<?php echo esc_url($img); ?>' alt='<?php echo esc_attr($display ?: get_the_title($cid)); ?>' /></div>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<!-- ════════════════════════════════════════════════════════════
	     LEVELS OVERVIEW — one signpost per level in a single row.
	     Completed levels (every book done) show in full colour; the rest
	     are greyed out.
	     ════════════════════════════════════════════════════════════ -->
	<?php if ($entriesByLevel) : ?>
		<div class="lj-levels-row">
			<?php $lvlIdx = 0; foreach ($entriesByLevel as $levelKey => $books) :
				$lvlImg = $signpostImages[$lvlIdx % 3];
				$lvlIdx++;
				// a level is "done" once every one of its books is completed
				$lvlDone = true;
				foreach ($books as $b) {
					if (!in_array((int) $b['book_id'], $progressData['completed_books'] ?? [], true)) { $lvlDone = false; break; }
				}
			?>
				<div class="lj-levels-row__item<?php echo $lvlDone ? ' is-done' : ''; ?>" data-level="<?php echo esc_attr($levelKey); ?>" role="button" tabindex="0" title="Jump to <?php echo esc_attr(ebo_lj_levelLabel($levelKey)); ?>">
					<img src='<?php echo esc_url($lvlImg); ?>' alt='' class="lj-levels-row__img" loading="lazy" />
					<span class="lj-levels-row__text"><?php echo esc_html(ebo_lj_levelLabel($levelKey)); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<!-- ════════════════════════════════════════════════════════════
	     GRID VIEW — level rows
	     ════════════════════════════════════════════════════════════ -->
	<div id="lj-grid-view">
		<div class="lj-grid">

			<?php if (empty($entriesByLevel)) : ?>
				<p class="no-books-msg">No Learning Journey books found for your library yet.</p>

			<?php else : $signpostIdx = 0; foreach ($entriesByLevel as $levelKey => $books) :
				$levelUnlocked = ebo_lj_isLevelUnlocked($levelKey, $entriesByLevel, $progressData);
				$signpostUrl   = $signpostImages[$signpostIdx % 3];
				$signpostIdx++;
			?>

				<div class="lj-level-group" data-level="<?php echo esc_attr($levelKey); ?>">

					<div class="lj-level-label">
						<img src='<?php echo esc_url($signpostUrl); ?>' alt="" class="lj-level-image" loading="lazy" />
						<span class="lj-level-text"><?php echo esc_html(ebo_lj_levelLabel($levelKey)); ?></span>
					</div>

					<div class="lj-cards">
						<?php foreach ($books as $idx => $book) :
							$bookId       = (int) $book['book_id'];
							$isLocked     = !ebo_lj_isBookUnlocked($bookId, $levelKey, $entriesByLevel, $progressData);
							$isCompleted  = in_array($bookId, $progressData['completed_books'] ?? [], true);

							$cardClass = 'lj-card';
							if ($isLocked)        { $cardClass .= ' is-locked'; }
							elseif ($isCompleted) { $cardClass .= ' is-completed'; }
							else                  { $cardClass .= ' is-open'; }
						?>
							<div class="<?php echo esc_attr($cardClass); ?>"
								data-post-id="<?php echo esc_attr($bookId); ?>"
								data-slug="<?php echo esc_attr(get_post_field('post_name', $bookId)); ?>"
								data-level="<?php echo esc_attr($levelKey); ?>"
								data-title="<?php echo esc_attr($book['title']); ?>"
								data-locked="<?php echo $isLocked ? 'true' : 'false'; ?>">

								<h4 class="lj-card__title"><?php echo esc_html($book['title']); ?></h4>

								<div class="lj-card__cover">
									<img src='<?php echo esc_url($book['image_url']); ?>' alt='<?php echo esc_attr($book['title']); ?>' loading="lazy" />

									<?php if ($isLocked) : ?>
										<div class="lj-card__lock"><img src='<?php echo esc_url($lockIcon); ?>' alt="Locked" loading="lazy" decoding="async" /></div>
									<?php endif; ?>

									<?php if ($isCompleted) : ?>
										<div class="lj-card__complete-badge">&#10003;</div>
									<?php endif; ?>
								</div>

								<?php if (!$isLocked) :
									// completed books show all four dots filled; otherwise each
									// unlocked book tracks its own stage (recaptcha can leave more
									// than one in progress at once)
									$stageAt = $isCompleted ? 5 : (int) ($progressData['in_progress'][(string) $bookId]['current_stage'] ?? 1);
								?>
									<div class="lj-card__progress-dots" aria-label="Progress">
										<?php for ($s = 1; $s <= 4; $s++) : ?>
											<span class="lj-card__dot<?php echo ($s < $stageAt) ? ' done' : ''; ?>"></span>
										<?php endfor; ?>
									</div>
								<?php endif; ?>

							</div><!-- .lj-card -->
						<?php endforeach; ?>
					</div><!-- .lj-cards -->

				</div><!-- .lj-level-group -->

			<?php endforeach; endif; ?>

		</div><!-- .lj-grid -->
	</div><!-- #lj-grid-view -->

	<!-- ════════════════════════════════════════════════════════════
	     JOURNEY DETAIL VIEW (hidden until a card is clicked)
	     ════════════════════════════════════════════════════════════ -->
	<div id="lj-journey-view" style="display:none;">
		<div class="_maxwrap">

			<div class="lj-journey-top">
				<div class="lj-journey-header">
					<h2 id="lj-journey-title" class="lj-journey-title"></h2>
					<span id="lj-journey-level" class="lj-journey-level-badge"></span>
				</div>

				<div class="lj-stages">
					<button class="lj-stage-btn locked" data-stage="1" type="button">Stage 1</button>
					<button class="lj-stage-btn locked" data-stage="2" type="button">Stage 2</button>
					<button class="lj-stage-btn locked" data-stage="3" type="button">Stage 3</button>
					<button class="lj-stage-btn locked" data-stage="4" type="button">Stage 4</button>
					<button class="lj-stage-btn lj-complete-stage locked" data-stage="5" type="button">Completed</button>
				</div><!-- .lj-stages -->
			</div><!-- .lj-journey-top -->

			<div id="lj-stage-content" class="lj-stage-content">
				<div id="lj-loading" class="lj-loading" style="display:none;">
					<div class="lj-spinner"></div>
					<span>Loading&hellip;</span>
				</div>
				<div id="lj-content-panel"></div>
			</div><!-- .lj-stage-content -->

			<div id="lj-pagination" class="lj-pagination" style="display:none;">
				<button id="lj-back-btn" class="_btn" type="button">
					<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z"/></svg>
					Back to Level Selection
				</button>
				<button id="lj-btn-prev" class="_btn lj-btn-prev" type="button">Previous Stage</button>
				<button id="lj-btn-next" class="_btn lj-btn-next" type="button">Next Stage</button>
			</div>

			<div id="lj-congratulations" class="lj-congratulations" style="display:none;">
				<div class="lj-congrats__card-wrap">
					<div class="lj-congrats__card">
						<h2 id="lj-congrats-heading" class="lj-congrats__heading">Congratulations!<br>You&rsquo;ve unlocked<br>the next Journey!</h2>
						<p id="lj-congrats-subtext" class="lj-congrats__subtext" style="display:none;">Come back and visit us soon for more!</p>
						<img class="lj-congrats__gif" src='<?php echo esc_url($congratsGif); ?>' alt="Congratulations" loading="lazy" decoding="async" />
						<div class="lj-congrats__actions">
							<button id="lj-next-journey" class="_btn" type="button">Start next Journey now</button>
							<button id="lj-restart-journey" class="lj-congrats__btn-primary" type="button" style="display:none;">Restart</button>
							<button id="lj-back-grid" class="lj-congrats__btn-secondary" type="button">Back to Learning Journeys</button>
						</div>
					</div>
				</div>
			</div>

		</div><!-- ._maxwrap -->
	</div><!-- #lj-journey-view -->

	<!-- ── Lock modal ─────────────────────────────────────────────── -->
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

</div><!-- .main-mid.lj-page -->

<?php get_footer(); ?>
