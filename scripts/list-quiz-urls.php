<?php
// Local's site DB listens on a non-standard port that only Local's own
// PHP-FPM process knows how to reach — override before wp-config.php's own
// define() so this CLI run can connect too (define() no-ops on a constant
// that's already set, so this one wins).
define('DB_HOST', '127.0.0.1:10017');

require_once __DIR__ . '/../../../../wp-load.php';

// profile 194 / 196 confirmed earlier in this session — swap if these turn
// out to be the other way around for your actual AU/US library mapping
$profiles = ['194' => 'profile_194', '196' => 'profile_196'];

foreach ($profiles as $profileId => $label) {
    echo "=== $label ===\n";
    foreach (ebo_lj_getEntriesByLevel((int) $profileId) as $levelKey => $entries) {
        foreach ($entries as $entry) {
            $quizRow = ebo_getDownloadLinkRow($entry['book_id'], 'Quiz');
            $embed   = $quizRow['pdf'] ?? '';
            $src     = '';
            if ($embed && preg_match('/src=["\']([^"\']+)["\']/i', $embed, $m)) {
                $src = $m[1];
            }
            echo "$levelKey | {$entry['title']} (book_id={$entry['book_id']}) => " . ($src ?: '(no quiz row / no src found)') . "\n";
        }
    }
    echo "\n";
}
