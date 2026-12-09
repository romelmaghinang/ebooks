<?php
/**
 * One-off check: for every published Journey entry's book variants,
 * verify the flipbook PDF file (book_type=flipbook -> pdf_file) actually
 * exists. Local-uploads URLs are checked on disk; anything else (legacy
 * CDN, etc.) is just listed separately since it can't be checked this way.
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

$checked = [];
$rows    = [];

foreach ($journeyIds as $journeyId) {
    $profileId = (int) get_field('profile', $journeyId);
    $title     = get_the_title($journeyId);
    $bookVariantIds = array_values(array_filter(array_map('intval', (array) get_field('book', $journeyId))));

    foreach ($bookVariantIds as $bookId) {
        if (isset($checked[$bookId])) { continue; }
        $checked[$bookId] = true;

        $bookType = get_post_meta($bookId, 'book_type', true);
        if ($bookType !== 'flipbook') { continue; }

        $pdfUrl    = get_field('pdf_file', $bookId);
        $bookTitle = get_the_title($bookId);
        $region    = $profileId === 194 ? 'US' : ($profileId === 196 ? 'AU' : $profileId);

        if (!$pdfUrl) {
            $rows[] = [$region, $title, $bookId, $bookTitle, 'MISSING (field empty)', ''];
            continue;
        }

        $uploadsBaseUrl = wp_upload_dir()['baseurl'];
        $uploadsBaseDir = wp_upload_dir()['basedir'];

        if (strpos($pdfUrl, $uploadsBaseUrl) === 0) {
            $relative = substr($pdfUrl, strlen($uploadsBaseUrl));
            $path     = $uploadsBaseDir . $relative;
            $exists   = file_exists($path);
            $rows[] = [$region, $title, $bookId, $bookTitle, $exists ? 'OK' : 'MISSING on disk', ltrim($relative, '/')];
        } else {
            $rows[] = [$region, $title, $bookId, $bookTitle, 'external URL (not checked)', $pdfUrl];
        }
    }
}

usort($rows, function ($a, $b) { return [$a[0], $a[1]] <=> [$b[0], $b[1]]; });

echo "region\tjourney_title\tbook_id\tbook_title\tstatus\trelative_uploads_path_or_url\n";
foreach ($rows as $r) {
    echo implode("\t", $r) . "\n";
}
echo "\nTotal flipbook books: " . count($rows) . " | missing: " . count(array_filter($rows, fn($r) => strpos($r[4], 'MISSING') === 0)) . "\n";
