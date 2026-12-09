<?php
// Local's site DB listens on a non-standard port that only Local's own
// PHP-FPM process knows how to reach — override before wp-config.php's own
// define() so this CLI run can connect too (define() no-ops on a constant
// that's already set, so this one wins).
define('DB_HOST', '127.0.0.1:10017');

require_once __DIR__ . '/../../../../wp-load.php';

$tests = [
    [196, 3173], // Bones AU primary
    [196, 800],  // Bones AU other variant
    [194, 3008], // Bones US primary
    [194, 3434], // Bones US other variant
    [196, 601],  // some other book, should be false
];

foreach ($tests as [$profileId, $bookId]) {
    $result = ebo_lj_isLastBookOfJourney($profileId, $bookId);
    echo "profile=$profileId bookId=$bookId => isLastBookOfJourney=" . ($result ? 'TRUE' : 'FALSE') . "\n";
}

echo "\n--- ebo_lj_getEntryForBook checks ---\n";
foreach ([[196, 3173], [194, 3008]] as [$profileId, $bookId]) {
    $entry = ebo_lj_getEntryForBook($profileId, $bookId);
    echo "profile=$profileId bookId=$bookId => entry title=" . ($entry['title'] ?? 'NULL') . " entry.book_id=" . ($entry['book_id'] ?? 'NULL') . "\n";
}
