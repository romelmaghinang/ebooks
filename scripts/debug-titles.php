<?php
if (getenv('EBO_DB_HOST')) { define('DB_HOST', getenv('EBO_DB_HOST')); }
require_once __DIR__ . '/../../../../wp-load.php';

function ebo_normalizeText($s) {
    $t = html_entity_decode($s, ENT_QUOTES);
    $t = strtolower($t);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
    return trim($t);
}

$profilePosts = get_posts(['post_type' => 'profile', 'posts_per_page' => -1, 'post_status' => 'publish']);
$usProfileId = null;
foreach ($profilePosts as $p) {
    if (strpos(strtolower($p->post_title), 'learning journey us') !== false) { $usProfileId = $p->ID; break; }
}
echo "US profile ID: $usProfileId\n";

foreach (ebo_lj_getEntriesByLevel($usProfileId) as $levelKey => $entries) {
    foreach ($entries as $entry) {
        echo "title='{$entry['title']}' normalized='" . ebo_normalizeText($entry['title']) . "'\n";
        foreach ($entry['stage_1'] as $row) {
            echo "  row name='" . ($row['name'] ?? '') . "' normalized='" . ebo_normalizeText($row['name'] ?? '') . "' url=" . ($row['url'] ?? '') . "\n";
        }
    }
}
