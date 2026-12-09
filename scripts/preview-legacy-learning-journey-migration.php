<?php
/**
 * ----------------------------------------------------------------
 * Read-only PREVIEW of what the legacy wp_learning_journey table would
 * produce for wp_learning_journey_progress. Prints JSON to stdout — does
 * NOT write to any table. Review the output before inserting anything.
 *
 * Run via WP-CLI:
 *   wp eval-file wp-content/themes/erabooksonline-child/scripts/preview-legacy-learning-journey-migration.php
 *
 * Deliberately reuses the exact same functions the LIVE lazy-migration
 * code calls (in functions/functions-learning-journey.php):
 *   - ebo_lj_getLegacyCompletedBookIds($barcode, $profileId)
 *   - ebo_lj_getEntriesByLevel($profileId)
 *   - ebo_lj_isJourneyFullyComplete($profileId, $completedBooks)
 * so this preview can never drift out of sync with what actually happens
 * the first time a real barcode gets a progress row via ebo_lj_initProgress().
 *
 * The legacy table has no region/profile of its own, so each barcode is
 * checked against EVERY Profile — the same barcode's legacy books may
 * resolve differently (or not at all) depending on which profile's
 * Journey catalog you're checking against. You still need to supply the
 * right library_id yourself when you actually insert a row; that mapping
 * doesn't exist anywhere in the legacy data.
 * ----------------------------------------------------------------
 */

if (!defined('ABSPATH')) {
	fwrite(STDERR, "Run this via WP-CLI: wp eval-file <path-to-this-file>\n");
	exit(1);
}

global $wpdb;
$legacyTable = $wpdb->prefix . 'learning_journey';

if ($wpdb->get_var("SHOW TABLES LIKE '{$legacyTable}'") !== $legacyTable) {
	fwrite(STDERR, "Legacy table {$legacyTable} not found — nothing to preview.\n");
	exit(1);
}

$barcodes = $wpdb->get_col("SELECT DISTINCT barcode FROM `{$legacyTable}` WHERE is_completed = 1");

if (!$barcodes) {
	echo "[]\n";
	exit(0);
}

$profileIds = get_posts([
	'post_type'      => 'profile',
	'post_status'    => 'publish',
	'posts_per_page' => -1,
	'fields'         => 'ids',
]);

$output = [];

foreach ($barcodes as $barcode) {
	foreach ($profileIds as $profileId) {

		// same resolution the live ebo_lj_initProgress() would run for
		// this exact (barcode, profile) pair — post_id -> book_id via
		// _aiovg_source_id, filtered to books that have a Journey entry
		// under THIS profile, fully-completed legacy rows only
		$completedBooks = ebo_lj_getLegacyCompletedBookIds($barcode, $profileId);
		if (!$completedBooks) { continue; } // nothing under this profile for this barcode

		$firstLevel = null;
		$firstBook  = null;
		foreach (ebo_lj_getEntriesByLevel($profileId) as $levelKey => $entries) {
			$firstLevel = $levelKey;
			$firstBook  = $entries[0]['book_id'];
			break;
		}

		$isComplete = ebo_lj_isJourneyFullyComplete($profileId, $completedBooks);

		$data = [
			'version'                  => 3,
			'current_level'            => $firstLevel,
			'current_book'             => $firstBook,
			'in_progress'              => [],
			'recaptcha_unlocked_books' => [],
			'completed'                => $isComplete,
			'completed_books'          => $completedBooks,
			'started_at'               => current_time('mysql'),
			'completed_at'             => $isComplete ? current_time('mysql') : null,
		];

		$output[] = [
			'barcode'       => $barcode,
			'profile_id'    => $profileId,
			'profile_title' => get_the_title($profileId),
			// the legacy table has no library/region of its own — fill
			// this in yourself before inserting, per barcode
			'library_id'    => null,
			'data'          => $data,
		];
	}
}

echo wp_json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
echo "\n";
