<?php
/**
 * Bulk-update stage_1/stage_2 activity URLs on Journey CPT entries to point
 * at the new dedicated journey/au/ + journey/us/ copies instead of the
 * original shared game folders (see functions-learning-journey.php's
 * ebo_lj_getEntryForBook() history / conversation for why the shared copies
 * couldn't be edited directly).
 *
 * DRY RUN by default — only prints what would change. Set APPLY=1 to
 * actually write:
 *   wp eval-file wp-content/themes/erabooksonline-child/scripts/update-activity-urls-to-journey-folder.php
 *   APPLY=1 wp eval-file wp-content/themes/erabooksonline-child/scripts/update-activity-urls-to-journey-folder.php
 *
 * Deliberately excludes:
 *  - US "The Bird Feeder" (journey post 6374) — currently points at AU's
 *    content by mistake; needs that content bug fixed first, not a URL swap.
 *  - Anything under /aiovg_videos/ (AU Colours' matching/sounds-fun, US
 *    "What Shape is This"'s matching/sounds-fun) — not available locally,
 *    never copied into journey/, so left untouched.
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "Run this via WP-CLI: wp eval-file <path-to-this-file>\n");
    exit(1);
}

$apply = getenv('APPLY') === '1';

// local testing points at this install's own copy under /journey/ so changes
// can be debugged without a round-trip through the live server; swap back to
// the production base once verified locally
$NEW_BASE = home_url('journey');

// [journey_post_id, meta_key, old_url_substring_to_match, new_folder_slug_under region]
$updates = [
    // AU (profile 196)
    [6372, 'stage_1_1_url', 'sounds-fun-body', 'au/bones-sounds-fun/'],
    [6345, 'stage_2_0_url', 'word-search-colours', 'au/colours-word-search/'],
    [6364, 'stage_1_1_url', 'sounds-fun-fruit', 'au/fruit-fun-sounds-fun/'],
    [6364, 'stage_2_0_url', 'word-search-fruit-fun', 'au/fruit-fun-word-search/'],
    [6362, 'stage_1_1_url', 'ra-sounds-fun-weather', 'au/here-comes-the-sun-sounds-fun/'],
    [6362, 'stage_2_0_url', 'word-search-here-comes-the-sun', 'au/here-comes-the-sun-word-search/'],
    [6341, 'stage_1_1_url', 'sounds-fun-jobs', 'au/oh-henry-sounds-fun/'],
    [6341, 'stage_2_0_url', 'word-search-oh-henry', 'au/oh-henry-word-search/'],
    [6339, 'stage_1_1_url', 'sounds-fun-pets1', 'au/pet-day-sounds-fun/'],
    [6339, 'stage_2_0_url', 'word-search-pet-day', 'au/pet-day-word-search/'],
    [6316, 'stage_1_1_url', 'sounds-fun-music', 'au/the-band-sounds-fun/'],
    [6316, 'stage_2_0_url', 'learning-journeys/ws', 'au/the-band-word-search/'],
    [6315, 'stage_1_1_url', 'ra-sounds-fun-numbers', 'au/the-bird-feeder-sounds-fun/'],
    [6315, 'stage_2_0_url', 'word-search-the-bird-feeder', 'au/the-bird-feeder-word-search/'],
    [6325, 'stage_1_1_url', 'sounds-fun-playground', 'au/the-park-sounds-fun/'],
    [6325, 'stage_2_0_url', 'word-search-the-park', 'au/the-park-word-search/'],
    [6370, 'stage_1_1_url', 'sounds-fun-people', 'au/queens-breakfast-sounds-fun/'],
    [6336, 'stage_1_1_url', 'ra-sounds-fun-colours', 'au/two-white-dogs-sounds-fun/'],
    [6336, 'stage_2_0_url', 'word-search-two-white-dogs', 'au/two-white-dogs-word-search/'],
    [6317, 'stage_1_1_url', 'sounds-fun-directions', 'au/up-and-down-sounds-fun/'],
    [6317, 'stage_2_0_url', 'word-search-up-and-down', 'au/up-and-down-word-search/'],
    [6368, 'stage_1_1_url', 'sounds-fun-vegetables', 'au/vegetables-sounds-fun/'],
    [6343, 'stage_1_1_url', 'sounds-fun-animals', 'au/wake-up-sounds-fun/'],
    [6343, 'stage_2_0_url', 'word-search-wake-up', 'au/wake-up-word-search/'],
    [6330, 'stage_1_1_url', 'ra-sounds-fun-shapes', 'au/what-shape-is-this-sounds-fun/'],
    [6330, 'stage_2_0_url', 'word-search-what-shape-is-this', 'au/what-shape-is-this-word-search/'],

    // US (profile 194) — 6374 (Bird Feeder) deliberately excluded, see docblock
    [6410, 'stage_1_1_url', 'sounds-fun/body', 'us/bones-sounds-fun/'],
    [6401, 'stage_1_1_url', 'sounds-fun/colors', 'us/colors-sounds-fun/'],
    [6401, 'stage_2_0_url', 'word-search/colors', 'us/colors-word-search/'],
    [6404, 'stage_1_1_url', 'sounds-fun/fruit', 'us/fruit-fun-sounds-fun/'],
    [6404, 'stage_2_0_url', 'word-search/fruit-fun', 'us/fruit-fun-word-search/'],
    [6402, 'stage_1_1_url', 'sounds-fun/weather', 'us/here-comes-the-sun-sounds-fun/'],
    [6402, 'stage_2_0_url', 'word-search/here-comes-the-sun', 'us/here-comes-the-sun-word-search/'],
    [6397, 'stage_1_1_url', 'sounds-fun/jobs', 'us/oh-henry-sounds-fun/'],
    [6397, 'stage_2_0_url', 'word-search/oh-henry', 'us/oh-henry-word-search/'],
    [6395, 'stage_1_1_url', 'sounds-fun/pets', 'us/pet-day-sounds-fun/'],
    [6395, 'stage_2_0_url', 'word-search/pet-day', 'us/pet-day-word-search/'],
    [6375, 'stage_1_1_url', 'sounds-fun/music', 'us/the-band-sounds-fun/'],
    [6375, 'stage_2_0_url', 'word-search/the-band', 'us/the-band-word-search/'],
    [6379, 'stage_1_1_url', 'sounds-fun/playground', 'us/the-park-sounds-fun/'],
    [6379, 'stage_2_0_url', 'word-search/the-park', 'us/the-park-word-search/'],
    [6408, 'stage_1_1_url', 'sounds-fun/people', 'us/queens-breakfast-sounds-fun/'],
    [6383, 'stage_1_1_url', 'sounds-fun/colors', 'us/colors-sounds-fun/'], // shares Colors' own game, intentional
    [6383, 'stage_2_0_url', 'word-search/two-white-dogs', 'us/two-white-dogs-word-search/'],
    [6377, 'stage_1_1_url', 'sounds-fun/directions', 'us/up-and-down-sounds-fun/'],
    [6377, 'stage_2_0_url', 'word-search/up-and-down', 'us/up-and-down-word-search/'],
    [6406, 'stage_1_1_url', 'sounds-fun/vegetables', 'us/vegetables-sounds-fun/'],
    [6399, 'stage_1_1_url', 'sounds-fun/animals', 'us/wake-up-sounds-fun/'],
    [6399, 'stage_2_0_url', 'word-search/wake-up', 'us/wake-up-word-search/'],
    [6381, 'stage_2_0_url', 'word-search/what-shape-is-this', 'us/what-shape-is-this-word-search/'],
];

$changed = 0;
$skipped = 0;

foreach ($updates as [$postId, $metaKey, $mustContain, $newSlug]) {
    $current = get_post_meta($postId, $metaKey, true);
    $title   = get_the_title($postId);

    if ($current === '' || $current === false) {
        echo "SKIP   [$postId] $title.$metaKey — field is empty, nothing to replace\n";
        $skipped++;
        continue;
    }

    // matches either the original pre-migration URL or an already-migrated
    // one pointing at some other base (e.g. re-running this to switch from
    // the production journey/ base to the local one, or vice versa)
    if (stripos($current, $mustContain) === false && stripos($current, $newSlug) === false) {
        echo "SKIP   [$postId] $title.$metaKey — expected URL doesn't match what's stored (stored: $current)\n";
        $skipped++;
        continue;
    }

    $newUrl = "$NEW_BASE/$newSlug";

    if ($current === $newUrl) {
        echo "SKIP   [$postId] $title.$metaKey — already updated\n";
        $skipped++;
        continue;
    }

    echo ($apply ? "UPDATE " : "WOULD-UPDATE ") . "[$postId] $title.$metaKey\n";
    echo "    old: $current\n";
    echo "    new: $newUrl\n";

    if ($apply) {
        update_post_meta($postId, $metaKey, $newUrl);
    }

    $changed++;
}

echo "\n" . ($apply ? "Applied" : "Would apply") . " $changed change(s), skipped $skipped.\n";
if (!$apply) {
    echo "This was a DRY RUN — re-run with APPLY=1 to actually write these changes.\n";
}
