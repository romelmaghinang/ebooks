<?php
/**
 * Bulk-swap the domain on EVERY stage_1/stage_2 activity URL + stage_4 quiz
 * URL across ALL Journey entries, from erabooksonline.com (any scheme, with
 * or without www.) to this install's own base (home_url()).
 *
 * Unlike update-activity-urls-to-journey-folder.php (which only touches a
 * hardcoded list of specific rows on specific entries, and deliberately
 * rewrites the whole path to a new journey/ folder), this one:
 *  - walks EVERY row of EVERY entry's stage_1/stage_2 repeater dynamically,
 *    so it also catches rows that script didn't cover at all (extra pool
 *    items beyond whatever indices that script hardcoded, and the entries
 *    its docblock explicitly excluded — US "The Bird Feeder", aiovg_videos
 *    ones), plus stage_4_quiz_url which that script doesn't touch at all
 *  - only rewrites the DOMAIN, leaving the rest of the path exactly as
 *    stored — this doesn't assume anything about where an activity lives
 *    locally, it just points the existing path at this install instead of
 *    production, so it can be tested/edited locally before the change is
 *    uploaded back up
 *
 * DRY RUN by default — only prints what would change. Set APPLY=1 to
 * actually write:
 *   wp eval-file wp-content/themes/erabooksonline-child/scripts/swap-activity-domain-to-local.php
 *   APPLY=1 wp eval-file wp-content/themes/erabooksonline-child/scripts/swap-activity-domain-to-local.php
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "Run this via WP-CLI: wp eval-file <path-to-this-file>\n");
    exit(1);
}

$apply = getenv('APPLY') === '1';

$LOCAL_BASE = untrailingslashit(home_url()); // e.g. http://erabooksonline.local
$PROD_PATTERN = '#^https?://(www\.)?erabooksonline\.com#i';

$journeyIds = get_posts([
    'post_type'      => 'journey',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);

$changed = 0;

foreach ($journeyIds as $journeyId) {
    $title = get_the_title($journeyId);

    // stage_1 / stage_2 repeaters — each row's "url" sub-field
    foreach (['stage_1', 'stage_2'] as $fieldName) {
        $rows = get_field($fieldName, $journeyId);
        if (!$rows || !is_array($rows)) { continue; }

        $dirty = false;

        foreach ($rows as $i => &$row) {
            $url = $row['url'] ?? '';
            if (!$url || !is_string($url) || !preg_match($PROD_PATTERN, $url)) { continue; }

            $newUrl = preg_replace($PROD_PATTERN, $LOCAL_BASE, $url);

            echo ($apply ? "UPDATE " : "WOULD-UPDATE ") . "[$journeyId] $title.{$fieldName}[$i].url\n";
            echo "    old: $url\n";
            echo "    new: $newUrl\n";

            $row['url'] = $newUrl;
            $dirty = true;
            $changed++;
        }
        unset($row);

        if ($dirty && $apply) {
            update_field($fieldName, $rows, $journeyId);
        }
    }

    // stage_4_quiz_url — a plain URL field, not a repeater
    $quizUrl = get_field('stage_4_quiz_url', $journeyId);
    if ($quizUrl && is_string($quizUrl) && preg_match($PROD_PATTERN, $quizUrl)) {
        $newQuizUrl = preg_replace($PROD_PATTERN, $LOCAL_BASE, $quizUrl);

        echo ($apply ? "UPDATE " : "WOULD-UPDATE ") . "[$journeyId] $title.stage_4_quiz_url\n";
        echo "    old: $quizUrl\n";
        echo "    new: $newQuizUrl\n";

        if ($apply) {
            update_field('stage_4_quiz_url', $newQuizUrl, $journeyId);
        }
        $changed++;
    }
}

echo "\n" . ($apply ? "Applied" : "Would apply") . " $changed change(s).\n";
if (!$apply) {
    echo "This was a DRY RUN — re-run with APPLY=1 to actually write these changes.\n";
}
