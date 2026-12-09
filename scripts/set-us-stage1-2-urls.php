<?php
// Opt-in only — see set-stage4-quiz-urls.php for why this doesn't default to
// anything (would break STG's own correct DB_HOST if left on).
if (getenv('EBO_DB_HOST')) {
    define('DB_HOST', getenv('EBO_DB_HOST'));
}

require_once __DIR__ . '/../../../../wp-load.php';

// Same browser-execution guard as set-stage4-quiz-urls.php — STG is FTP-only,
// no SSH/WP-CLI, so this has to be runnable by visiting its URL directly.
if (php_sapi_name() !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    if (!is_user_logged_in() || !current_user_can('manage_options')) {
        http_response_code(403);
        echo "Forbidden — log into wp-admin as an administrator first, then reload this URL.\n";
        exit;
    }
}

// Repoints Stage 1/2 "Matching"/"Sounds Fun"/"Word Search" rows that still
// point at production (erabooksonline.com / aiovg_videos) to the local
// journey/us/ copies. Matched by normalized STORY TITLE + normalized ROW
// NAME (the Display Name column) — not by array index or post ID, since
// those aren't stable across local/STG databases. Only rewrites a row if its
// current url does NOT already contain "/journey/" (already-local rows are
// left untouched, so this is safe to re-run on ANY environment regardless of
// how far along its own DB already is — e.g. local's stage_2 Word Search
// rows were already migrated in an earlier session, so this script no-ops
// on those there, but STG's separate database might still have some
// pointing at production, and this same run will actually fix those there.
// Keys here are already in NORMALIZED form (no colon/punctuation) since
// they're compared against ebo_normalizeText($row['name']) below, which
// strips punctuation — "Matching: Music" normalizes to "matching music".
$stage1Updates = [
    'the band'              => ['matching music'    => 'the-band-matching-music'],
    'up and down'           => ['matching direction' => 'up-and-down-matching-directions'],
    'the park'              => ['matching playground' => 'the-park-matching-playground'],
    'what shape is this'    => [
        'matching shapes'    => 'what-shape-is-this-ra-matching-shapes',
        'sounds fun shapes'  => 'what-shape-is-this-sounds-fun',
    ],
    'two white dogs'        => ['matching colours'   => 'two-white-dogs-matching-colors'],
    'pet day'               => ['matching pets'      => 'pet-day-matching-pets'],
    'oh henry'              => ['matching jobs'      => 'oh-henry-matching-jobs'],
    'wake up'               => ['matching animals'   => 'wake-up-matching-animals'],
    'colors'                => ['matching colours'   => 'colors-matching-colors'],
    'here comes the sun'    => ['matching weather'   => 'here-comes-the-sun-matching-weather'],
    'fruit fun'             => ['matching fruit'     => 'fruit-fun-matching-fruit'],
    'vegetables'            => ['matching vegetables' => 'vegetables-matching-vegetables'],
    'the queen s breakfast' => ['matching people'    => 'queens-breakfast-matching-people'],
    'bones'                 => ['matching body'      => 'bones-matching-body'],
];

// Stage 2's "High-frequency Word Search" row, per story — bones/vegetables/
// the queen's breakfast are deliberately absent, they have no Stage 2
// Activity row at all (confirmed via DB audit earlier this session).
$stage2Updates = [
    'the bird feeder'    => ['high frequency word search' => 'the-bird-feeder-word-search'],
    'the band'           => ['high frequency word search' => 'the-band-word-search'],
    'up and down'        => ['high frequency word search' => 'up-and-down-word-search'],
    'the park'           => ['high frequency word search' => 'the-park-word-search'],
    'what shape is this' => ['high frequency word search' => 'what-shape-is-this-word-search'],
    'two white dogs'     => ['high frequency word search' => 'two-white-dogs-word-search'],
    'pet day'            => ['high frequency word search' => 'pet-day-word-search'],
    'oh henry'           => ['high frequency word search' => 'oh-henry-word-search'],
    'wake up'            => ['high frequency word search' => 'wake-up-word-search'],
    'colors'             => ['high frequency word search' => 'colors-word-search'],
    'here comes the sun' => ['high frequency word search' => 'here-comes-the-sun-word-search'],
    'fruit fun'          => ['high frequency word search' => 'fruit-fun-word-search'],
];

function ebo_normalizeText($s) {
    $t = html_entity_decode($s, ENT_QUOTES);
    $t = strtolower($t);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
    return trim($t);
}

// Resolve the US Profile by title, not a hardcoded ID — see
// set-stage4-quiz-urls.php for why (doesn't match between local and STG).
$profilePosts = get_posts(['post_type' => 'profile', 'posts_per_page' => -1, 'post_status' => 'publish']);
$usProfileId  = null;
foreach ($profilePosts as $p) {
    if (strpos(strtolower($p->post_title), 'learning journey us') !== false) { $usProfileId = $p->ID; break; }
}
if (!$usProfileId) {
    echo "No 'Learning Journey US' Profile post found — aborting.\n";
    exit(1);
}

$updatedRows = 0;
$touchedEntries = [];

// Same repointing logic for both stages — just a different field name and
// a different title=>rowname=>slug map per stage.
$stagesToProcess = [
    'stage_1' => $stage1Updates,
    'stage_2' => $stage2Updates,
];

foreach (ebo_lj_getEntriesByLevel($usProfileId) as $levelKey => $entries) {
    foreach ($entries as $entry) {
        $titleKey  = ebo_normalizeText($entry['title']);
        $journeyId = $entry['journey_id'];

        foreach ($stagesToProcess as $stageField => $rowUpdates) {
            if (!isset($rowUpdates[$titleKey])) { continue; }

            $stageRows = get_field($stageField, $journeyId) ?: [];
            $changed   = false;

            foreach ($stageRows as $i => $row) {
                $nameKey = ebo_normalizeText($row['name'] ?? '');
                if (!isset($rowUpdates[$titleKey][$nameKey])) { continue; }
                if (strpos($row['url'] ?? '', '/journey/') !== false) {
                    echo "SKIP (already local): {$entry['title']} [$stageField] — {$row['name']}\n";
                    continue;
                }
                $newUrl = home_url('/journey/us/' . $rowUpdates[$titleKey][$nameKey] . '/');
                echo "{$entry['title']} [$stageField] — {$row['name']}: {$row['url']} => $newUrl\n";
                $stageRows[$i]['url'] = $newUrl;
                $changed = true;
                $updatedRows++;
            }

            if ($changed) {
                update_field($stageField, $stageRows, $journeyId);
                $touchedEntries[$journeyId] = true;
            }
        }
    }
}

// Same cache gotcha as the quiz script — without this the just-written URLs
// wouldn't show up anywhere until the hour-long transient expires on its own.
delete_transient('ebo_lj_entries_' . $usProfileId);

echo "\nRows updated: $updatedRows across " . count($touchedEntries) . " entries.\n";
