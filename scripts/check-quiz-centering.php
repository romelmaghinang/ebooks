<?php
/**
 * One-off check: for every Book referenced by a published Journey entry,
 * pull its Quiz embed src URL, map it to the already-downloaded local
 * quizzes/ folder, and check that folder's quiz.css for the same
 * position:fixed + hardcoded left offset bug found on The Park's quiz.
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "Run this via WP-CLI: wp eval-file <path-to-this-file>\n");
    exit(1);
}

$journeyIds = get_posts([
    'post_type'      => 'journey',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);

$quizzesRoot = ABSPATH . 'quizzes';
$checked = [];
$rows = [];

foreach ($journeyIds as $journeyId) {
    $profileId = (int) get_field('profile', $journeyId);
    $region    = $profileId === 194 ? 'US' : ($profileId === 196 ? 'AU' : $profileId);
    $bookVariantIds = array_values(array_filter(array_map('intval', (array) get_field('book', $journeyId))));

    foreach ($bookVariantIds as $bookId) {
        if (isset($checked[$bookId])) { continue; }
        $checked[$bookId] = true;

        $bookTitle = get_the_title($bookId);
        $quizSrc   = null;

        // find the download_links row titled "Quiz" and pull its iframe src
        $i = 0;
        while (($rowTitle = get_field("download_links_{$i}_title", $bookId)) !== null) {
            if (trim($rowTitle) === 'Quiz') {
                $embed = get_field("download_links_{$i}_pdf", $bookId);
                if ($embed && preg_match('/src=["\']([^"\']+)["\']/', $embed, $m)) {
                    $quizSrc = $m[1];
                }
                break;
            }
            $i++;
        }

        if (!$quizSrc) {
            $rows[] = [$region, $bookTitle, $bookId, 'NO QUIZ ROW', ''];
            continue;
        }

        // map https://erabooksonline.com/quizzes/read-along/au/level-02/02-the-park/ -> quizzes/read-along/au/level-02/02-the-park
        $path = trim(parse_url($quizSrc, PHP_URL_PATH), '/');
        if (strpos($path, 'quizzes/') === 0) {
            $path = substr($path, strlen('quizzes/'));
        }
        $localDir = $quizzesRoot . '/' . $path;
        $cssFile  = $localDir . '/css/quiz.css';

        if (!is_dir($localDir)) {
            $rows[] = [$region, $bookTitle, $bookId, 'LOCAL FOLDER NOT FOUND', $path];
            continue;
        }
        if (!file_exists($cssFile)) {
            $rows[] = [$region, $bookTitle, $bookId, 'NO quiz.css FOUND', $path];
            continue;
        }

        $css = file_get_contents($cssFile);
        // pull the .background-fill block specifically
        $isBuggy = false;
        if (preg_match('/\.background-fill\s*\{([^}]*)\}/s', $css, $m)) {
            $block = $m[1];
            if (preg_match('/position:\s*fixed/i', $block) && preg_match('/left:\s*\d/i', $block)) {
                $isBuggy = true;
            }
        }

        $rows[] = [$region, $bookTitle, $bookId, $isBuggy ? 'NEEDS FIX (fixed+left offset)' : 'OK (no fixed-position issue)', $path];
    }
}

usort($rows, function ($a, $b) { return [$a[0], $a[1]] <=> [$b[0], $b[1]]; });

echo "region\tbook_title\tbook_id\tstatus\tlocal_path\n";
foreach ($rows as $r) {
    echo implode("\t", $r) . "\n";
}
$needsFix = array_filter($rows, fn($r) => strpos($r[3], 'NEEDS FIX') === 0);
echo "\nTotal checked: " . count($rows) . " | needs fix: " . count($needsFix) . "\n";
