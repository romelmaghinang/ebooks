<?php
if (getenv('EBO_DB_HOST')) {
    define('DB_HOST', getenv('EBO_DB_HOST'));
}
require_once __DIR__ . '/../../../../wp-load.php';

if (php_sapi_name() !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    if (!is_user_logged_in() || !current_user_can('manage_options')) {
        http_response_code(403);
        echo "Forbidden\n";
        exit;
    }
}

$profilePosts = get_posts(['post_type' => 'profile', 'posts_per_page' => -1, 'post_status' => 'publish']);
$profileRegion = [];
foreach ($profilePosts as $p) {
    $t = strtolower($p->post_title);
    if (strpos($t, 'learning journey au') !== false) { $profileRegion[$p->ID] = 'au'; }
    if (strpos($t, 'learning journey us') !== false) { $profileRegion[$p->ID] = 'us'; }
}

foreach ($profileRegion as $profileId => $region) {
    foreach (ebo_lj_getEntriesByLevel($profileId) as $levelKey => $entries) {
        foreach ($entries as $entry) {
            foreach (['stage_1', 'stage_2'] as $stageKey) {
                foreach ($entry[$stageKey] as $i => $row) {
                    $url = $row['url'] ?? '';
                    $isLocal = (strpos($url, '/journey/') !== false);
                    echo sprintf(
                        "%s | %-20s | %s[%d] | %-10s | %-25s | %s | %s\n",
                        $region, $entry['title'], $stageKey, $i, $row['item_type'] ?? '',
                        $row['name'] ?? '', $isLocal ? 'LOCAL' : 'PRODUCTION', $url
                    );
                }
            }
        }
    }
}
