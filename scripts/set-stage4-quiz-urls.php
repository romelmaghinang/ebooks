<?php
// Opt-in only — Local's site DB listens on a non-standard port that only
// Local's own PHP-FPM process knows how to reach, so a bare CLI run needs an
// override to connect (define() no-ops on a constant that's already set, so
// this wins over wp-config.php's own DB_HOST). Deliberately does NOT default
// to anything: on STG, wp-config.php's own DB_HOST is already correct, and
// forcing this local value there would break the DB connection instead.
// Run locally via CLI as: EBO_DB_HOST=127.0.0.1:10017 php script.php
if (getenv('EBO_DB_HOST')) {
    define('DB_HOST', getenv('EBO_DB_HOST'));
}

require_once __DIR__ . '/../../../../wp-load.php';

// No terminal access on STG, so this has to be runnable by visiting its URL
// in a browser — gate it behind an actual logged-in admin so nobody else who
// stumbles on the URL can trigger it. CLI runs (e.g. locally) always pass —
// there's no HTTP request/cookies to check there in the first place.
if (php_sapi_name() !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    if (!is_user_logged_in() || !current_user_can('manage_options')) {
        http_response_code(403);
        echo "Forbidden — log into wp-admin as an administrator first, then reload this URL.\n";
        exit;
    }
}

// Deliberately NOT keyed by numeric post ID or profile ID — those are
// per-database auto-increment values that won't match between local and
// STG. Matched by normalized title instead, which is stable content.
// Region-specific spelling (Colours/Colors) already disambiguates itself.
$slugByNormalizedTitle = [
    'the bird feeder'        => '01-the-bird-feeder',
    'the band'                => '01-the-band',
    'up and down'             => '02-up-and-down',
    'the park'                => '02-the-park',
    'what shape is this'      => '03-what-shape-is-this',
    'two white dogs'          => '03-two-white-dogs',
    'pet day'                 => '04-pet-day',
    'oh henry'                => '05-oh-henry',
    'wake up'                 => '07-wake-up',
    'colours'                 => '07-colours',
    'colors'                  => '07-colors',
    'here comes the sun'      => '08-here-comes-the-sun',
    'fruit fun'               => '11-fruit-fun',
    'vegetables'              => '14-vegetables',
    'the queen s breakfast'   => '15-the-queens-breakfast',
    'bones'                   => '20-bones',
];

function ebo_normalizeQuizTitle($title) {
    $t = html_entity_decode($title, ENT_QUOTES);
    $t = strtolower($t);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
    return trim($t);
}

// Resolve region by Profile title instead of a hardcoded profile ID — the
// two Profile posts are named "Learning Journey AU" / "Learning Journey US"
// in both environments; only their numeric IDs differ.
$profilePosts = get_posts([
    'post_type'      => 'profile',
    'posts_per_page' => -1,
    'post_status'    => 'publish',
]);

$profileRegion = [];
foreach ($profilePosts as $p) {
    $title = strtolower($p->post_title);
    if (strpos($title, 'learning journey au') !== false) { $profileRegion[$p->ID] = 'au'; }
    if (strpos($title, 'learning journey us') !== false) { $profileRegion[$p->ID] = 'us'; }
}

if (!$profileRegion) {
    echo "No 'Learning Journey AU'/'Learning Journey US' Profile posts found — aborting.\n";
    exit(1);
}

$updated = 0;
$skipped = [];

foreach ($profileRegion as $profileId => $region) {
    foreach (ebo_lj_getEntriesByLevel($profileId) as $levelKey => $entries) {
        foreach ($entries as $entry) {
            $key = ebo_normalizeQuizTitle($entry['title']);
            if (!isset($slugByNormalizedTitle[$key])) {
                $skipped[] = "profile=$profileId ($region) title=\"{$entry['title']}\" normalized=\"$key\" — no slug mapping";
                continue;
            }
            $url = home_url('/journey/quizzes/' . $region . '/' . $slugByNormalizedTitle[$key] . '/');
            $ok  = update_field('stage_4_quiz_url', $url, $entry['journey_id']);
            echo "journey_id={$entry['journey_id']} ($region {$entry['title']}) => $url [" . ($ok ? 'OK' : 'no-op/already-set') . "]\n";
            $updated++;
        }
    }

    // ebo_lj_getEntriesByLevel() caches its result for an hour per profile —
    // without this, the just-written URLs wouldn't show up anywhere on the
    // site until that cache happens to expire on its own.
    delete_transient('ebo_lj_entries_' . $profileId);
}

echo "\nTotal updated: $updated\n";
if ($skipped) {
    echo "Skipped (no mapping found):\n" . implode("\n", $skipped) . "\n";
}
