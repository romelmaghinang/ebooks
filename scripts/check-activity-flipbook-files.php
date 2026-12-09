<?php
/**
 * One-off check: for every published Journey entry's stage_1/stage_2
 * repeater rows where item_type = "Flipbook", verify the referenced PDF
 * file actually exists on disk (local-uploads URLs only).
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

$uploadsBaseUrl = wp_upload_dir()['baseurl'];
$uploadsBaseDir = wp_upload_dir()['basedir'];

$rows = [];

foreach ($journeyIds as $journeyId) {
    $profileId = (int) get_field('profile', $journeyId);
    $title     = get_the_title($journeyId);
    $region    = $profileId === 194 ? 'US' : ($profileId === 196 ? 'AU' : $profileId);

    foreach (['stage_1', 'stage_2'] as $stageKey) {
        $stageRows = get_field($stageKey, $journeyId) ?: [];
        foreach ($stageRows as $i => $row) {
            $itemType = strtolower($row['item_type'] ?? '');
            if ($itemType !== 'flipbook') { continue; }

            $url  = $row['url'] ?? '';
            $name = $row['name'] ?? '';
            $label = "$stageKey[$i]";

            if (!$url) {
                $rows[] = [$region, $title, $label, $name, 'MISSING (url empty)', ''];
                continue;
            }

            if (strpos($url, $uploadsBaseUrl) === 0) {
                $relative = substr($url, strlen($uploadsBaseUrl));
                $path     = $uploadsBaseDir . $relative;
                $exists   = file_exists($path);
                $rows[] = [$region, $title, $label, $name, $exists ? 'OK' : 'MISSING on disk', ltrim($relative, '/')];
            } else {
                $rows[] = [$region, $title, $label, $name, 'external URL (not checked)', $url];
            }
        }
    }
}

usort($rows, function ($a, $b) { return [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]; });

echo "region\tjourney_title\tstage_slot\tactivity_name\tstatus\trelative_uploads_path_or_url\n";
foreach ($rows as $r) {
    echo implode("\t", $r) . "\n";
}
echo "\nTotal activity-flipbook items: " . count($rows) . " | missing: " . count(array_filter($rows, fn($r) => strpos($r[4], 'MISSING') === 0)) . "\n";
