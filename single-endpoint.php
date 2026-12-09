<?php
global $post;
$current_slug = $post->post_name;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/activity-log/
 * This provides all the activity log that was recorded
 * ----------------------------------------------------------------
 */

if ($current_slug == 'activity-log') :

	header('Content-Type: application/json; charset=utf-8');

	$webActivityArr = ebo_getActivityLog();
	echo json_encode($webActivityArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/activity-log-mobile/
 * This provides all the mobile activity log that was recorded
 * (read counterpart to /endpoints/record-mobile-activity/).
 * ----------------------------------------------------------------
 */

if ($current_slug == 'activity-log-mobile') :

	header('Content-Type: application/json; charset=utf-8');

	$mobileActivityArr = ebo_getActivityLogMobile();
	echo json_encode($mobileActivityArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/all-libraries/
 * All (non-decommissioned) libraries, transient-cached (pattern from lote4kids)
 * ----------------------------------------------------------------
 */

if ($current_slug == 'all-libraries') :

	header('Content-Type: application/json; charset=utf-8');

	$libraryArr = ebo_getAllLibrariesForEndpoint();
	echo json_encode($libraryArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/profile-collections/?profile=<slug>
 * All collections mapped to the given profile slug
 * ----------------------------------------------------------------
 */

if ($current_slug == 'profile-collections') :

	header('Content-Type: application/json; charset=utf-8');

	$profileSlug    = isset($_GET['profile']) ? sanitize_text_field(wp_unslash($_GET['profile'])) : '';
	$collectionsArr = ebo_getProfileCollections($profileSlug);
	echo json_encode($collectionsArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/book-details/?bookId=<id>
 * The book's video_sources details (pattern from lote4kids)
 * ----------------------------------------------------------------
 */

if ($current_slug == 'book-details') :

	header('Content-Type: application/json; charset=utf-8');

	$bookId = isset($_GET['bookId']) ? absint($_GET['bookId']) : 0;
	if (!$bookId) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'bookId parameter is required'], JSON_PRETTY_PRINT);
		exit;
	}

	$bookDetails = ebo_getBookDetails($bookId);
	if ($bookDetails === null) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'No book found for that bookId'], JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode($bookDetails, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/collection-books/?collection=<collection-slug>&grouping=<grouping-slug>
 * All featured books for the collection (optionally filtered to a grouping),
 * in the app's nested category shape.
 * ----------------------------------------------------------------
 */

if ($current_slug == 'collection-books') :

	header('Content-Type: application/json; charset=utf-8');

	$slug = isset($_GET['collection']) ? sanitize_title(wp_unslash($_GET['collection'])) : '';
	if (!$slug) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'collection parameter is required'], JSON_PRETTY_PRINT);
		exit;
	}

	$grouping = isset($_GET['grouping']) ? sanitize_title(wp_unslash($_GET['grouping'])) : '';

	$collectionBooks = ebo_getCollectionBooks($slug, $grouping);
	if ($collectionBooks === null) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'No collection or grouping found for those slugs'], JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode($collectionBooks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/grouping-books/?collection=<collection-slug>&grouping=<grouping-slug>
 * All featured books for one grouping within a collection, in the same nested
 * category shape as /endpoints/collection-books/. Both slugs are required.
 * ----------------------------------------------------------------
 */

if ($current_slug == 'grouping-books') :

	header('Content-Type: application/json; charset=utf-8');

	$collectionSlug = isset($_GET['collection']) ? sanitize_title(wp_unslash($_GET['collection'])) : '';
	$groupingSlug   = isset($_GET['grouping']) ? sanitize_title(wp_unslash($_GET['grouping'])) : '';
	if (!$collectionSlug || !$groupingSlug) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'collection and grouping parameters are both required'], JSON_PRETTY_PRINT);
		exit;
	}

	$groupingBooks = ebo_getGroupingBooks($collectionSlug, $groupingSlug);
	if ($groupingBooks === null) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'No collection or grouping found for those slugs'], JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode($groupingBooks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/learning-journey-mobile/?barcode=<barcode>&libraryId=<id>&profileId=<id>
 * Everything the mobile app needs to render the Learning Journey grid 
 * for the learning journey homepage
 * ----------------------------------------------------------------
 */

if ($current_slug == 'learning-journey-mobile') :

	header('Content-Type: application/json; charset=utf-8');

	$barcode   = isset($_GET['barcode']) ? sanitize_text_field(wp_unslash($_GET['barcode'])) : '';
	$libraryId = isset($_GET['libraryId']) ? absint($_GET['libraryId']) : 0;
	$profileId = isset($_GET['profileId']) ? absint($_GET['profileId']) : 0;
	// Real mobile-app calls only — the web trail map never sends this, so it
	// stays on the exact same response it's always gotten (see the docblock
	// on ebo_lj_getMobileJourneyData()).
	$isMobile  = isset($_GET['isMobile']) ? filter_var(wp_unslash($_GET['isMobile']), FILTER_VALIDATE_BOOLEAN) : false;
	if (!$barcode || !$libraryId) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'barcode and libraryId parameters are both required'], JSON_PRETTY_PRINT);
		exit;
	}

	$journeyData = ebo_lj_getMobileJourneyData($barcode, $libraryId, $profileId, $isMobile);
	if ($journeyData === null) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'No Learning Journey profile found for that libraryId'], JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode($journeyData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;


/**
 * ----------------------------------------------------------------
 * Output for /endpoints/learning-journey-progress/?barcode=<barcode>&libraryId=<id>&profileId=<id>&bookId=<id>
 * Everything the mobile app needs to render the Learning Journey progress
 * for the learning journey pages
 * ----------------------------------------------------------------
 */

if ($current_slug == 'learning-journey-progress') :

	header('Content-Type: application/json; charset=utf-8');

	$barcode   = isset($_GET['barcode']) ? sanitize_text_field(wp_unslash($_GET['barcode'])) : '';
	$libraryId = isset($_GET['libraryId']) ? absint($_GET['libraryId']) : 0;
	$profileId = isset($_GET['profileId']) ? absint($_GET['profileId']) : 0;
	$bookId = isset($_GET['bookId']) ? absint($_GET['bookId']) : 0;
	// Real mobile-app calls only — the web trail map never sends this, so it
	// stays on the exact same response it's always gotten (see the docblock
	// on ebo_lj_getMobileJourneyProgress()).
	$isMobile = isset($_GET['isMobile']) ? filter_var(wp_unslash($_GET['isMobile']), FILTER_VALIDATE_BOOLEAN) : false;
	if (!$barcode || !$libraryId) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'barcode and libraryId parameters are both required'], JSON_PRETTY_PRINT);
		exit;
	}

	if (!$bookId) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'bookId parameter is required'], JSON_PRETTY_PRINT);
		exit;
	}

	$journeyProgress = ebo_lj_getMobileJourneyProgress($barcode, $libraryId, $profileId, $bookId, $isMobile);
	if ($journeyProgress === null) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'No Learning Journey profile found for that libraryId, or bookId is not part of it'], JSON_PRETTY_PRINT);
		exit;
	}

	// Book exists but isn't unlocked yet (same rule as the web grid's lock
	// modal — see ebo_lj_isBookUnlocked()). The app should run its own
	// recaptcha-unlock flow and call this same endpoint again afterward.
	if (!empty($journeyProgress['locked'])) {
		http_response_code(423);
		echo json_encode(['error' => 'locked', 'message' => 'This book is not unlocked yet.'] + $journeyProgress, JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode($journeyProgress, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;


/**
 * ----------------------------------------------------------------
 * Output for /endpoints/learning-journey-mobile-content/?barcode=<barcode>&libraryId=<id>&profileId=<id>&bookId=<id>
 * Stage content + progress for one book, gated and persisted entirely by the
 * mobile app's OWN `mobile_progress` — so a book mobile has unlocked still
 * returns content even if web has it locked, and web's `progress` is never
 * touched. Mobile should use this instead of learning-journey-progress.
 * ----------------------------------------------------------------
 */

if ($current_slug == 'learning-journey-mobile-content') :

	header('Content-Type: application/json; charset=utf-8');

	$barcode   = isset($_GET['barcode']) ? sanitize_text_field(wp_unslash($_GET['barcode'])) : '';
	$libraryId = isset($_GET['libraryId']) ? absint($_GET['libraryId']) : 0;
	$profileId = isset($_GET['profileId']) ? absint($_GET['profileId']) : 0;
	$bookId    = isset($_GET['bookId']) ? absint($_GET['bookId']) : 0;

	if (!$barcode || !$libraryId || !$bookId) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'barcode, libraryId and bookId parameters are all required'], JSON_PRETTY_PRINT);
		exit;
	}

	$bookContent = ebo_lj_getMobileBookContent($barcode, $libraryId, $profileId, $bookId);
	if ($bookContent === null) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'No Learning Journey profile found for that libraryId, or bookId is not part of it'], JSON_PRETTY_PRINT);
		exit;
	}
	if ($bookContent === false) {
		http_response_code(500);
		echo json_encode(['error' => 'save_failed', 'message' => 'Could not save mobile progress — check the PHP error log.'], JSON_PRETTY_PRINT);
		exit;
	}

	// Not unlocked in mobile_progress yet — same 423 as learning-journey-progress;
	// the app runs learning-journey-recaptcha-unlock, then calls this again.
	if (!empty($bookContent['locked'])) {
		http_response_code(423);
		echo json_encode(['error' => 'locked', 'message' => 'This book is not unlocked yet.'] + $bookContent, JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode($bookContent, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;


/**
 * ----------------------------------------------------------------
 * Output for /endpoints/learning-journey-progress-save/ (POST)
 * Body: barcode, libraryId, profileId (optional), bookId, stageNum, deviceId
 * Advances/completes that book's stage in the mobile app's OWN `mobile_progress` column — never touches web's `progress`.
 * ----------------------------------------------------------------
 */

if ($current_slug == 'learning-journey-progress-save') :

	header('Content-Type: application/json; charset=utf-8');

	$barcode   = isset($_POST['barcode']) ? sanitize_text_field(wp_unslash($_POST['barcode'])) : '';
	$libraryId = isset($_POST['libraryId']) ? absint($_POST['libraryId']) : 0;
	$profileId = isset($_POST['profileId']) ? absint($_POST['profileId']) : 0;
	$bookId    = isset($_POST['bookId']) ? absint($_POST['bookId']) : 0;
	$stageNum  = isset($_POST['stageNum']) ? absint($_POST['stageNum']) : 0;
	$deviceId  = isset($_POST['deviceId']) ? sanitize_text_field(wp_unslash($_POST['deviceId'])) : '';

	if (!$barcode || !$libraryId || !$bookId || $stageNum < 1 || $stageNum > 4) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'barcode, libraryId, bookId are required, and stageNum must be 1-4'], JSON_PRETTY_PRINT);
		exit;
	}

	$profileId = $profileId ?: (int) get_field('profile', $libraryId);
	if (!$profileId) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'No Learning Journey profile found for that libraryId'], JSON_PRETTY_PRINT);
		exit;
	}

	// Same "book is part of this profile's journey at all" check the other
	// mobile endpoints use, before writing anything.
	$entry = ebo_lj_getEntryForBook($profileId, $bookId);
	if (!$entry) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'bookId is not part of this profile\'s Learning Journey'], JSON_PRETTY_PRINT);
		exit;
	}
	$bookId = $entry['book_id']; // normalize to the entry's primary variant, same reason as the other mobile endpoints

	$mobileData = ebo_lj_markMobileStageComplete($barcode, $libraryId, $profileId, $bookId, $stageNum, $deviceId);
	if ($mobileData === null) {
		http_response_code(500);
		echo json_encode(['error' => 'save_failed', 'message' => 'Could not save mobile progress — check the PHP error log.'], JSON_PRETTY_PRINT);
		exit;
	}

	$isComplete = in_array($bookId, $mobileData['completed_books'] ?? [], true);
	$current    = $isComplete ? 5 : (int) ($mobileData['in_progress'][(string) $bookId]['current_stage'] ?? 1);
	$stagesDone = [];
	for ($s = 1; $s <= 4; $s++) { $stagesDone[$s] = $isComplete || $s < $current ? 1 : 0; }

	echo json_encode([
		'book_id'           => $bookId,
		'stage'             => $stageNum,
		'is_completed'      => $isComplete,
		'stages_done'       => $stagesDone,
		'journey_completed' => !empty($mobileData['completed']),
		'mobile_progress'   => $mobileData,
	], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;


/**
 * ----------------------------------------------------------------
 * Output for /endpoints/learning-journey-recaptcha-unlock/ (POST)
 * Body: barcode, libraryId, profileId (optional), bookId, deviceId, h-captcha-response
 * Mobile's param-based equivalent of web's ebo_lj_ajax_unlock_recaptcha() —
 * unlocks exactly that one book in `mobile_progress.recaptcha_unlocked_books`,
 * never touches web's `progress`.
 * ----------------------------------------------------------------
 */

if ($current_slug == 'learning-journey-recaptcha-unlock') :

	header('Content-Type: application/json; charset=utf-8');

	$barcode   = isset($_POST['barcode']) ? sanitize_text_field(wp_unslash($_POST['barcode'])) : '';
	$libraryId = isset($_POST['libraryId']) ? absint($_POST['libraryId']) : 0;
	$profileId = isset($_POST['profileId']) ? absint($_POST['profileId']) : 0;
	$bookId    = isset($_POST['bookId']) ? absint($_POST['bookId']) : 0;
	$deviceId  = isset($_POST['deviceId']) ? sanitize_text_field(wp_unslash($_POST['deviceId'])) : '';
	$captcha   = isset($_POST['h-captcha-response']) ? wp_unslash($_POST['h-captcha-response']) : '';

	if (!$barcode || !$libraryId || !$bookId) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'barcode, libraryId, bookId are required'], JSON_PRETTY_PRINT);
		exit;
	}

	$profileId = $profileId ?: (int) get_field('profile', $libraryId);
	if (!$profileId) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'No Learning Journey profile found for that libraryId'], JSON_PRETTY_PRINT);
		exit;
	}

	$entry = ebo_lj_getEntryForBook($profileId, $bookId);
	if (!$entry) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'bookId is not part of this profile\'s Learning Journey'], JSON_PRETTY_PRINT);
		exit;
	}
	$bookId = $entry['book_id']; // normalize to the entry's primary variant, same reason as the other mobile endpoints

	// Verify BEFORE writing anything — an unverified call must never unlock.
	$captchaResult = ebo_lj_verifyHcaptchaToken($captcha);
	if ($captchaResult !== true) {
		http_response_code(403);
		echo json_encode(['error' => 'captcha_failed', 'message' => $captchaResult], JSON_PRETTY_PRINT);
		exit;
	}

	$mobileData = ebo_lj_unlockMobileRecaptcha(strtoupper(trim($barcode)), $libraryId, $profileId, $bookId, $deviceId);
	if ($mobileData === null) {
		http_response_code(500);
		echo json_encode(['error' => 'save_failed', 'message' => 'Could not save mobile progress — check the PHP error log.'], JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode([
		'book_id'         => $bookId,
		'unlocked'        => true,
		'mobile_progress' => $mobileData,
	], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;


/**
 * ----------------------------------------------------------------
 * Output for /endpoints/mobile-user-login-logs/
 * Records a mobile user login (POST, x-www-form-urlencoded). The response
 * body isn't consumed by the app — any 2xx means success.
 *
 * Body: alert_code, barcode, library_group, region, language, os_type,
 *       device_type, status
 * ----------------------------------------------------------------
 */

if ($current_slug == 'mobile-user-login-logs') :

	header('Content-Type: application/json; charset=utf-8');

	// must be a POST with at least an alert_code + barcode
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['alert_code']) || empty($_POST['barcode'])) {
		http_response_code(400);
		echo json_encode(['success' => false, 'error' => 'POST with alert_code and barcode is required'], JSON_PRETTY_PRINT);
		exit;
	}

	$id = ebo_addUserLoginActivity(
		sanitize_text_field(wp_unslash($_POST['alert_code'])),
		strtoupper(sanitize_text_field(wp_unslash($_POST['barcode']))),
		sanitize_text_field(wp_unslash($_POST['library_group'] ?? '')),
		sanitize_text_field(wp_unslash($_POST['region'] ?? '')),
		sanitize_text_field(wp_unslash($_POST['language'] ?? '')),
		current_time('mysql'),
		sanitize_text_field(wp_unslash($_POST['os_type'] ?? '')),
		sanitize_text_field(wp_unslash($_POST['device_type'] ?? '')),
		sanitize_text_field(wp_unslash($_POST['status'] ?? ''))
	);

	echo json_encode(['success' => true, 'id' => (int) $id], JSON_PRETTY_PRINT);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/record-mobile-activity/
 * Records a general mobile-app activity event (POST). The mobile counterpart to
 * the web activity log — alert_code is the activity type, `data` carries the
 * per-activity detail blob, and time is set server-side. The response body isn't
 * consumed by the app — any 2xx means success. (Pattern from lote4kids.)
 *
 * Body: alert_code, barcode, library_name, library_region, data, ip,
 *       os_type, device_type, status
 * ----------------------------------------------------------------
 */

if ($current_slug == 'record-mobile-activity') :

	header('Content-Type: application/json; charset=utf-8');

	// must be a POST with at least an alert_code
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['alert_code'])) {
		http_response_code(400);
		echo json_encode(['success' => false, 'error' => 'POST with alert_code is required'], JSON_PRETTY_PRINT);
		exit;
	}

	$id = ebo_addMobileActivity(
		sanitize_text_field(wp_unslash($_POST['alert_code'])),
		strtoupper(sanitize_text_field(wp_unslash($_POST['barcode'] ?? ''))),
		sanitize_text_field(wp_unslash($_POST['library_name'] ?? '')),
		sanitize_text_field(wp_unslash($_POST['library_region'] ?? '')),
		sanitize_textarea_field(wp_unslash($_POST['data'] ?? '')),
		sanitize_text_field(wp_unslash($_POST['ip'] ?? '')),
		sanitize_text_field(wp_unslash($_POST['os_type'] ?? '')),
		sanitize_text_field(wp_unslash($_POST['device_type'] ?? '')),
		sanitize_text_field(wp_unslash($_POST['status'] ?? ''))
	);

	echo json_encode(['success' => true, 'id' => (int) $id], JSON_PRETTY_PRINT);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/collection-groupings/?collection=<collection-slug>
 * The collection's groupings (ordered), each with its featured-book count.
 * ----------------------------------------------------------------
 */

if ($current_slug == 'collection-groupings') :

	header('Content-Type: application/json; charset=utf-8');

	$slug = isset($_GET['collection']) ? sanitize_title(wp_unslash($_GET['collection'])) : '';
	if (!$slug) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'collection parameter is required'], JSON_PRETTY_PRINT);
		exit;
	}

	$groupings = ebo_getCollectionGroupings($slug);
	if ($groupings === null) {
		http_response_code(404);
		echo json_encode(['error' => 'not_found', 'message' => 'No collection found for that slug'], JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode($groupings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/mobile-app-version/
 * The current store versions set in the CMS (Mobile Settings options page).
 * Mirrors the lote4kids mobile-app-version endpoint.
 * ----------------------------------------------------------------
 */

if ($current_slug == 'mobile-app-version') :

	header('Content-Type: application/json; charset=utf-8');

	// shared with the legacy /wp-json/v2/mobile/versions route so the two
	// responses can never drift (see functions-redirect.php)
	echo json_encode(ebo_getMobileAppVersions(), JSON_PRETTY_PRINT);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/mobile-notification/
 *   ?library_name=&device_id=&os_type=&device_type=
 * The announcement set in the CMS (Mobile Settings options page), plus whether
 * this device has been shown it. Registers the device on first call.
 * Mirrors the lote4kids mobile-notification endpoint.
 * ----------------------------------------------------------------
 */

if ($current_slug === 'mobile-notification') :

	header('Content-Type: application/json; charset=utf-8');

	foreach (['library_name', 'device_id', 'os_type', 'device_type'] as $param) {
		if (empty($_GET[$param])) {
			http_response_code(400);
			echo json_encode([
				'error'   => 'missing_parameters',
				'message' => "{$param} parameter is required"
			], JSON_PRETTY_PRINT);
			exit;
		}
	}

	$mobileNotificationArr = ebo_getMobileAppNotification(
		sanitize_text_field($_GET['library_name']),
		sanitize_text_field($_GET['device_id']),
		sanitize_text_field($_GET['os_type']),
		sanitize_text_field($_GET['device_type'])
	);

	echo json_encode($mobileNotificationArr, JSON_PRETTY_PRINT);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Staff usage reporting — JSON micro-endpoints (one per chart).
 * Each validates params + manage_options permission via ebo_reporting_endpoint().
 * ----------------------------------------------------------------
 */

if ($current_slug === 'logins-each-month') :
	ebo_reporting_endpoint('ebo_reporting_logins_month');
endif;

if ($current_slug === 'usage-by-weekday') :
	ebo_reporting_endpoint('ebo_reporting_weekday');
endif;

if ($current_slug === 'usage-by-hour') :
	ebo_reporting_endpoint('ebo_reporting_hour');
endif;

if ($current_slug === 'usage-by-activity-type') :
	ebo_reporting_endpoint('ebo_reporting_activity_breakdown');
endif;

if ($current_slug === 'engagement-by-month') :
	ebo_reporting_endpoint('ebo_reporting_engagement_month');
endif;

if ($current_slug === 'usage-by-book-type') :
	ebo_reporting_endpoint('ebo_reporting_book_type');
endif;

if ($current_slug === 'usage-by-device-type') :
	ebo_reporting_endpoint('ebo_reporting_device_type');
endif;

if ($current_slug === 'usage-by-language') :
	ebo_reporting_endpoint('ebo_reporting_language');
endif;

if ($current_slug === 'usage-kpis') :
	ebo_reporting_endpoint('ebo_reporting_kpis');
endif;

/**
 * ----------------------------------------------------------------
 * Staff Usage Report — full HTML dashboard (iframeable)
 * URL: /endpoints/staff-usage-report/
 * Access: super-admin, OR a logged-in staff user whose ACF `library` matches
 * (scope locked to that library), OR sales token (?lib_id=&auth_token=).
 * ----------------------------------------------------------------
 */

if ($current_slug === 'staff-usage-report') :

	// Sales team token-based access: ?lib_id=<library_id>&auth_token=<REPORT_TOKEN>
	$rpt_sales_token      = sanitize_text_field($_GET['auth_token'] ?? '');
	$rpt_sales_library_id = absint($_GET['lib_id'] ?? 0);
	$rpt_is_sales_access  = $rpt_sales_library_id > 0
		&& defined('REPORT_TOKEN')
		&& hash_equals(REPORT_TOKEN, $rpt_sales_token);

	$rpt_user_library_id = $rpt_is_sales_access
		? $rpt_sales_library_id
		: (is_user_logged_in() ? get_field('library', 'user_' . get_current_user_id()) : null);

	$rpt_is_super_admin = !$rpt_is_sales_access && current_user_can('manage_options');
	$rpt_is_staff       = !empty($rpt_user_library_id);

	if (!$rpt_is_super_admin && !$rpt_is_staff) {
		wp_die('Unauthorized access.', 'Access Denied', ['response' => 403]);
	}

	$rpt_params = ebo_reporting_get_parameters_with_defaults();

	// Empty library name (input cleared) means "All"
	if (empty($rpt_params['library'])) $rpt_params['library'] = 'all';

	// Per-library staff filter settings (ACF group 'staff_dashboard_filter_settings' on the
	// Library post type) — only consulted for a plain staff login. Admin and sales access
	// see barcode/consort unconditionally.
	$rpt_show_barcode_filter = true;
	$rpt_show_consort_filter = true;
	if ($rpt_is_staff && !$rpt_is_super_admin && !$rpt_is_sales_access) {
		$rpt_staff_filters       = (array) get_field('staff_dashboard_filter_settings', $rpt_user_library_id);
		$rpt_show_barcode_filter = !empty($rpt_staff_filters['show_barcode_filter']);
		$rpt_show_consort_filter = !empty($rpt_staff_filters['show_consort_filter']);
	}

	// Lock library scope for staff and sales — cannot be changed via GET
	if ($rpt_is_staff && !$rpt_is_super_admin) {
		$rpt_params['library'] = get_the_title($rpt_user_library_id);
		if (!$rpt_is_sales_access) {
			if (!$rpt_show_barcode_filter) $rpt_params['barcode'] = 'all';
			if (!$rpt_show_consort_filter) $rpt_params['consort'] = 'all';
		}
	}

	// $rpt_locked — hides the library dropdown (locked to one library)
	$rpt_locked = $rpt_is_staff && !$rpt_is_super_admin;

	$rpt_setting     = $rpt_params['setting'];
	$rpt_value       = $rpt_params['value'];
	$rpt_unit        = $rpt_params['unit'];
	$rpt_library     = $rpt_params['library'];
	$rpt_consort     = $rpt_params['consort'];
	$rpt_barcode     = $rpt_params['barcode'];
	$rpt_custom_from = $rpt_params['date_from'] ?? '';
	$rpt_custom_to   = $rpt_params['date_to']   ?? '';

	if (!empty($rpt_custom_from) && !empty($rpt_custom_to)) {
		$rpt_range = [$rpt_custom_from . ' 00:00:00', $rpt_custom_to . ' 23:59:59'];
	} else {
		$rpt_range = ebo_generate_date_range($rpt_value, $rpt_unit, $rpt_setting);
	}

	$rpt_date_from = !empty($rpt_range[0]) ? date('n/j/Y', strtotime($rpt_range[0])) : '';
	$rpt_date_to   = !empty($rpt_range[1]) ? date('n/j/Y', strtotime($rpt_range[1])) : '';

	$dashboard_data = ebo_get_dashboard_data($rpt_params);
	$rpt_kpis       = $dashboard_data['kpis'];

	$rpt_all_libraries   = ebo_reporting_libraries();
	$rpt_consort_options = array_unique(array_filter(array_column($rpt_all_libraries, 'group_name')));
	sort($rpt_consort_options);
	$rpt_barcode_options = ebo_reporting_barcode_options($rpt_library);

	// When specific libraries are selected, narrow consort to only those libraries' groups
	if ($rpt_library !== 'all') {
		$rpt_selected_lib_names = array_map('trim', explode(',', $rpt_library));
		$consorts = [];
		foreach ($rpt_all_libraries as $lib) {
			if (in_array($lib['title'], $rpt_selected_lib_names) && !empty($lib['group_name'])) {
				$consorts[] = $lib['group_name'];
			}
		}
		$rpt_consort_options = array_unique($consorts);
	}

	// Flat, scoped title list for the Library combo — the same shape the
	// staff-filter-options endpoint returns, so the initial render and any later
	// re-scope build their options identically
	$rpt_library_options = ebo_reporting_filter_options($rpt_library, $rpt_consort)['libraries'];

	// Discard any buffered content so nothing flushes after our HTML.
	while (ob_get_level() > 0) { ob_end_clean(); }

	require get_stylesheet_directory() . '/single-staff-report.php';
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Endpoint /endpoints/staff-dashboard-data/  — JSON for AJAX cross-filters
 * ----------------------------------------------------------------
 */

if ($current_slug === 'staff-dashboard-data') :

	$cf_sales_token      = sanitize_text_field($_GET['auth_token'] ?? '');
	$cf_sales_library_id = absint($_GET['lib_id'] ?? 0);
	$cf_is_sales_access  = $cf_sales_library_id > 0
		&& defined('REPORT_TOKEN')
		&& hash_equals(REPORT_TOKEN, $cf_sales_token);

	$cf_user_library_id = $cf_is_sales_access
		? $cf_sales_library_id
		: (is_user_logged_in() ? get_field('library', 'user_' . get_current_user_id()) : null);

	$cf_is_admin = !$cf_is_sales_access && current_user_can('manage_options');
	$cf_is_staff = !empty($cf_user_library_id);

	if (!$cf_is_admin && !$cf_is_staff) {
		wp_send_json_error('Unauthorized', 403);
	}

	$params = ebo_reporting_get_parameters_with_defaults();

	// Lock scope for staff and sales — prevent URL manipulation to fetch other libraries' data
	if ($cf_is_staff && !$cf_is_admin) {
		$params['library'] = get_the_title($cf_user_library_id);
		if (!$cf_is_sales_access) {
			$params['barcode'] = 'all';
			$params['consort'] = 'all';
		}
	}

	wp_send_json_success(ebo_get_dashboard_data($params));
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Endpoint /endpoints/staff-filter-options/  — JSON option lists for the
 * Library / Barcode / Consort combos, re-scoped to whatever is pending in the
 * form. Lets the three narrow each other before anything is submitted.
 * ----------------------------------------------------------------
 */

if ($current_slug === 'staff-filter-options') :

	$fo_sales_token      = sanitize_text_field($_GET['auth_token'] ?? '');
	$fo_sales_library_id = absint($_GET['lib_id'] ?? 0);
	$fo_is_sales_access  = $fo_sales_library_id > 0
		&& defined('REPORT_TOKEN')
		&& hash_equals(REPORT_TOKEN, $fo_sales_token);

	$fo_user_library_id = $fo_is_sales_access
		? $fo_sales_library_id
		: (is_user_logged_in() ? get_field('library', 'user_' . get_current_user_id()) : null);

	$fo_is_admin = !$fo_is_sales_access && current_user_can('manage_options');
	$fo_is_staff = !empty($fo_user_library_id);

	if (!$fo_is_admin && !$fo_is_staff) {
		wp_send_json_error('Unauthorized', 403);
	}

	$fo_library = sanitize_text_field($_GET['libname'] ?? 'all');
	$fo_consort = sanitize_text_field($_GET['consort'] ?? 'all');

	// staff and sales sessions are pinned to their own library — the combos
	// they see must not offer anything else
	if ($fo_is_staff && !$fo_is_admin) {
		$fo_library = get_the_title($fo_user_library_id);
		if (!$fo_is_sales_access) { $fo_consort = 'all'; }
	}

	wp_send_json_success(ebo_reporting_filter_options($fo_library, $fo_consort));
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Endpoint /endpoints/staff-export-csv/  — the selected charts of the current
 * dashboard view as a CSV download. Reuses the dashboard's cached data, so the
 * file always matches what was on screen.
 * ----------------------------------------------------------------
 */

if ($current_slug === 'staff-export-csv') :

	$ex_sales_token      = sanitize_text_field($_GET['auth_token'] ?? '');
	$ex_sales_library_id = absint($_GET['lib_id'] ?? 0);
	$ex_is_sales_access  = $ex_sales_library_id > 0
		&& defined('REPORT_TOKEN')
		&& hash_equals(REPORT_TOKEN, $ex_sales_token);

	$ex_user_library_id = $ex_is_sales_access
		? $ex_sales_library_id
		: (is_user_logged_in() ? get_field('library', 'user_' . get_current_user_id()) : null);

	$ex_is_admin = !$ex_is_sales_access && current_user_can('manage_options');
	$ex_is_staff = !empty($ex_user_library_id);

	if (!$ex_is_admin && !$ex_is_staff) {
		wp_send_json_error('Unauthorized', 403);
	}

	$ex_params = ebo_reporting_get_parameters_with_defaults();

	// same scope lock as staff-dashboard-data — an export must not be a way
	// around the library restriction
	if ($ex_is_staff && !$ex_is_admin) {
		$ex_params['library'] = get_the_title($ex_user_library_id);
		if (!$ex_is_sales_access) {
			$ex_params['barcode'] = 'all';
			$ex_params['consort'] = 'all';
		}
	}

	$ex_requested = array_filter(array_map('trim', explode(',', sanitize_text_field($_GET['charts'] ?? ''))));
	if (empty($ex_requested)) {
		$ex_requested = ['engagement', 'logins', 'language', 'book_type', 'device_type', 'activity', 'hour', 'weekday'];
	}

	// Discard buffered content so the CSV is the only thing in the response
	while (ob_get_level() > 0) { ob_end_clean(); }

	ebo_export_csv(ebo_get_export_data($ex_requested, $ex_params));
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/playlist-mobile/?collectionId=<id>
 * Playlists that belong to a collection (ported from lote4kids playlist-mobile,
 * where a language ~ an EBO collection).
 * ----------------------------------------------------------------
 */

if ($current_slug == 'playlist-mobile') :

	header('Content-Type: application/json; charset=utf-8');

	if (!isset($_GET['collectionId'])) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'collectionId parameter is required'], JSON_PRETTY_PRINT);
		exit;
	}

	$collectionId = absint($_GET['collectionId']);
	if ($collectionId === 0) {
		http_response_code(400);
		echo json_encode(['error' => 'invalid_parameter', 'message' => 'collectionId must be valid'], JSON_PRETTY_PRINT);
		exit;
	}

	$playlists = ebo_getPlaylistsForMobile($collectionId);
	echo wp_json_encode($playlists, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/playlist-books-mobile/?playlistId=<id>
 * Read-along videos within a playlist (ported from lote4kids
 * playlist-books-mobile), each with progressive Vimeo MP4 URLs.
 * ----------------------------------------------------------------
 */

if ($current_slug == 'playlist-books-mobile') :

	header('Content-Type: application/json; charset=utf-8');

	if (!isset($_GET['playlistId'])) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'playlistId parameter is required'], JSON_PRETTY_PRINT);
		exit;
	}

	$playlistId = absint($_GET['playlistId']);
	if ($playlistId === 0) {
		http_response_code(400);
		echo json_encode(['error' => 'invalid_parameter', 'message' => 'playlistId must be valid'], JSON_PRETTY_PRINT);
		exit;
	}

	$books = ebo_getPlaylistBooksForMobile($playlistId);
	echo wp_json_encode($books, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Output for /endpoints/book-comments/?post_id=<id>
 * The comments on a book, in the mobile app shape. Returns an empty
 * array when the book has none.
 * ----------------------------------------------------------------
 */

if ($current_slug == 'book-comments') :

	header('Content-Type: application/json; charset=utf-8');

	if (!isset($_GET['post_id'])) {
		http_response_code(400);
		echo json_encode(['error' => 'missing_parameters', 'message' => 'post_id parameter is required'], JSON_PRETTY_PRINT);
		exit;
	}

	$post_id = absint($_GET['post_id']);
	if (!$post_id) {
		http_response_code(400);
		echo json_encode(['error' => 'invalid_parameter', 'message' => 'post_id must be a valid ID'], JSON_PRETTY_PRINT);
		exit;
	}

	// library_id (optional): the app's member library, so a switched-off
	// library sees no comments here either. Omitted/unrecognised = on.
	$comments = ebo_libraryCommentsEnabled(absint($_GET['library_id'] ?? 0)) ? ebo_getComments($post_id) : [];
	echo json_encode($comments, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Update for /endpoints/mobile-post-comment/
 * Creates a pending comment on a book from the mobile app (POST). Accepts a
 * JSON body or form-encoded fields.
 *
 * Body: post_id, author_name, comment_author_email, content, library (optional),
 * library_id (optional — the app's member library; a switched-off library is
 * refused here the same way its comment form is hidden on web)
 * ----------------------------------------------------------------
 */

if ($current_slug == 'mobile-post-comment') :

	header('Content-Type: application/json; charset=utf-8');

	// Allow only POST
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		http_response_code(405);
		echo json_encode(['error' => 'method_not_allowed', 'message' => 'POST method required'], JSON_PRETTY_PRINT);
		exit;
	}

	// Get JSON or form data
	$raw  = file_get_contents('php://input');
	$body = json_decode($raw, true);

	if (json_last_error() !== JSON_ERROR_NONE) {
		$body = $_POST; // fallback for form-encoded
	}
	$body = is_array($body) ? $body : [];

	if (!ebo_libraryCommentsEnabled(absint($body['library_id'] ?? 0))) {
		http_response_code(403);
		echo json_encode(['error' => 'comments_disabled', 'message' => 'Comments are turned off for this library'], JSON_PRETTY_PRINT);
		exit;
	}

	$response = ebo_updatePostComment($body);

	// Handle WP_Error
	if (is_wp_error($response)) {
		http_response_code($response->get_error_data()['status'] ?? 500);
		echo json_encode([
			'error'   => $response->get_error_code(),
			'message' => $response->get_error_message()
		], JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode($response, JSON_PRETTY_PRINT);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Update for /endpoints/mobile-submit-form/
 * Emails a "Contact Us" submission from the mobile app to the admins (POST).
 * Accepts a JSON body or form-encoded fields. (Pattern from lote4kids.)
 *
 * Body: name, email, message, library_name
 * ----------------------------------------------------------------
 */

if ($current_slug == 'mobile-submit-form') :

	header('Content-Type: application/json; charset=utf-8');

	// Allow only POST
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		http_response_code(405);
		echo json_encode(['error' => 'method_not_allowed', 'message' => 'POST method required'], JSON_PRETTY_PRINT);
		exit;
	}

	// Get JSON or form data
	$raw  = file_get_contents('php://input');
	$body = json_decode($raw, true);

	if (json_last_error() !== JSON_ERROR_NONE) {
		$body = $_POST; // fallback for form-encoded
	}

	$response = ebo_submitForm(is_array($body) ? $body : []);

	// Handle WP_Error
	if (is_wp_error($response)) {
		http_response_code($response->get_error_data()['status'] ?? 500);
		echo json_encode([
			'success' => false,
			'error'   => $response->get_error_code(),
			'message' => $response->get_error_message()
		], JSON_PRETTY_PRINT);
		exit;
	}

	echo json_encode($response, JSON_PRETTY_PRINT);
	exit;

endif;

/**
 * ----------------------------------------------------------------
 * Endpoint /endpoints/updraft-backups/
 * UpdraftPlus's backups of this site (what's in each, sizes, where it's
 * kept), the schedule and the last run, for STP Studio's Automations
 * page. The reading is ebo_getUpdraftBackups() in functions-retrieve.php.
 * Pattern from lote4kids' endpoint of the same name.
 *
 * Only for Studio: it sends STUDIO_BACKUPS_SECRET (wp-config.php) in an
 * X-App-Secret header. A header, not ?secret=, so the secret doesn't end
 * up in access logs. Without the constant the endpoint is off (503).
 * ----------------------------------------------------------------
 */

if ($current_slug === 'updraft-backups') :

	header('Content-Type: application/json; charset=utf-8');
	nocache_headers(); // always the current list, never a cached copy

	if (!defined('STUDIO_BACKUPS_SECRET') || !is_string(STUDIO_BACKUPS_SECRET) || STUDIO_BACKUPS_SECRET === '') {
		status_header(503);
		echo json_encode(['error' => 'not-configured', 'message' => 'STUDIO_BACKUPS_SECRET is not set in wp-config.php.']);
		exit;
	}

	// hash_equals, not !== : constant-time, so the secret can't be probed a character at a time
	$updraftSecret = $_SERVER['HTTP_X_APP_SECRET'] ?? '';
	if (!is_string($updraftSecret) || !hash_equals(STUDIO_BACKUPS_SECRET, $updraftSecret)) {
		status_header(401);
		echo json_encode(['error' => 'unauthorized', 'message' => 'Invalid or missing X-App-Secret.']);
		exit;
	}

	echo json_encode(ebo_getUpdraftBackups(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;

endif;
