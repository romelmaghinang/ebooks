<?php
/**
 * Template Name: Learning Journey New
 *
 * Interactive scrollable trail-map replacement for the Learning Journey
 * grid view (reached via page-learning-journey.php's NEW_LJ branch, not
 * assigned to a page directly). Every node is a real `.lj-card`, so
 * learning-journey.js's click/lock/progress/stage-detail logic needs zero
 * changes — only learning-journey-map.js's browse UI is actually new.
 */

defined('ABSPATH') || exit;

ebo_checkMemberLoggedIn(); // require login (redirects home if no session) + start session
get_header();

$libraryId = !empty($_SESSION['library_id']) ? intval($_SESSION['library_id']) : 0;
$barcode   = strtoupper($_SESSION['library_barcode'] ?? '');
$region    = strtolower($_SESSION['library_region'] ?? 'au');
$profileId = $libraryId ? (int) get_field('profile', $libraryId) : 0;

// Collections rail — same profile Collections list the grid template renders
// (see its own comment for why this isn't the Journey content-source alias).
$navCollections = $profileId ? (get_field('collections', $profileId) ?: []) : [];

// The rail ticks the collection whose link_out points at this page (Learning
// Journey is a collection that links out here). Paths are compared relative
// to the WP home path, so a subfolder install still matches.
$ljHomePath = untrailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
$ljRelPath  = static function ($url) use ($ljHomePath) {
	$p = untrailingslashit((string) wp_parse_url((string) $url, PHP_URL_PATH));
	if ($ljHomePath !== '' && strpos($p, $ljHomePath) === 0) { $p = substr($p, strlen($ljHomePath)); }
	return $p === '' ? '/' : $p;
};
$currentCollection = 0;
foreach ($navCollections as $c) {
	$cid     = is_object($c) ? $c->ID : intval($c);
	$linkOut = $cid ? get_field('link_out', $cid) : '';
	if ($linkOut && $ljRelPath($linkOut) === $ljRelPath(get_permalink())) { $currentCollection = $cid; break; }
}

// TODO: legacy media-library placeholders the grid template also still
// uses — swap once real art/uploads exist for these.
$legacyUploads = 'https://www.erabooksonline.com/wp-content/uploads';
$congratsGif   = $region === 'us'
	? home_url('/wp-content/uploads/2026/07/ebo-us-dashboord.gif')
	: $legacyUploads . '/2025/09/ebo-au-dashboord.gif';

?>

<div class="main-mid lj-page lj-map-page _maxwrap medium">

	<?php // The map view is laid out like the member home: the collections rail
	      // (shared partial) on the left, the map on the right. Inside a stage the
	      // rail is hidden and the stage runs full width (learning-journey-map.css) ?>
	<div class='ljm-split'>

	<?php get_template_part('template-parts/collections-rail', null, [
		'collections' => $navCollections,
		'current'     => $currentCollection,
		'bubble'      => 'Click a stop on the map, or pick a collection.',
	]); ?>

	<div class='ljm-split__main'>

	<!-- ════════════════════════════════════════════════════════════
	     TRAIL MAP VIEW — learning-journey-map.js fetches the mobile
	     endpoint and populates this. id="lj-grid-view" kept (not renamed)
	     since learning-journey.js hardcodes it for show/hide toggling.
	     ════════════════════════════════════════════════════════════ -->
	<div id="lj-grid-view">
		<div id="ljm-root" class="ljm-root">
			<p class="no-books-msg">Loading your Learning Journey&hellip;</p>
		</div>
	</div><!-- #lj-grid-view -->

	<!-- ════════════════════════════════════════════════════════════
	     JOURNEY DETAIL VIEW (hidden until a node is clicked) — verbatim
	     copy of page-learning-journey.php's own markup and behaviour.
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

	</div><!-- .ljm-split__main -->
	</div><!-- .ljm-split -->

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

</div><!-- .main-mid.lj-map-page -->

<?php get_footer(); ?>
