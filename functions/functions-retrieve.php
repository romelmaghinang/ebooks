<?php
/**
 * ----------------------------------------------------------------
 * Retrieve all published libraries
 * Mirrors the LOTE4Kids ebo_getLibraries() pattern.
 * ----------------------------------------------------------------
 */

function ebo_getLibraries() { 

    // check first if the query results have been cached
    $cache_key = 'ebo_libraries';
    $cached = get_transient($cache_key);
    if (!isset($_GET['purge-cache'])) { if ($cached !== false) { return $cached; } }

    $libraries = get_posts([
        'post_type'      => 'library',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'title',
        'order'          => 'ASC',
        // exclude decommissioned libraries (subscription status explicitly 0);
        // libraries with no status meta yet are still included
        'meta_query'     => [
            'relation' => 'OR',
            ['key' => 'library_subscription_status', 'compare' => 'NOT EXISTS'],
            ['key' => 'library_subscription_status', 'value' => '0', 'compare' => '!='],
        ],
    ]);

    $libArr = [];

    if ($libraries) :
        foreach ($libraries as $id) :

            $libArr[] = [
                'library_id'     => $id,
                'title'          => get_the_title($id),
                'lib_permalink'  => get_permalink($id),
                'predefined_url' => get_field('library_predefined_url', $id),
            ];

        endforeach;
    endif;

    set_transient($cache_key, $libArr, 24 * HOUR_IN_SECONDS); // cache the results for 24 hours

    return $libArr;

}

/**
 * ----------------------------------------------------------------
 * All libraries in the JSON shape consumed by the /endpoints/all-libraries/
 * feed (pattern from lote4kids l4k_getLibraries(true)). Excludes decommissioned
 * libraries (subscription status explicitly 0). Transient-cached 24h;
 * ?purge-cache bypasses.
 * ----------------------------------------------------------------
 */
function ebo_getAllLibrariesForEndpoint() {

    $cache_key = 'ebo_all_libraries_endpoint';
    if (!isset($_GET['purge-cache'])) {
        $cached = get_transient($cache_key);
        if ($cached !== false) { return $cached; }
    }

    $libraries = get_posts([
        'post_type'      => 'library',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'title',
        'order'          => 'ASC',
        // exclude decommissioned libraries (subscription status explicitly 0);
        // libraries with no status meta yet are still included
        'meta_query'     => [
            'relation' => 'OR',
            ['key' => 'library_subscription_status', 'compare' => 'NOT EXISTS'],
            ['key' => 'library_subscription_status', 'value' => '0', 'compare' => '!='],
        ],
    ]);

    $libArr = [];

    if ($libraries) :
        foreach ($libraries as $id) :

            // barcodes -> bar_code_criteria (EBO has no case_sensitive subfield,
            // so it's emitted as an empty array to keep the expected shape)
            $barcodeArr = [];
            if (have_rows('library_barcodes', $id)) :
                while (have_rows('library_barcodes', $id)) : the_row();
                    $barcodeArr[] = [
                        'barcode_prefix' => get_sub_field('barcode_prefix'),
                        'barcode_length' => get_sub_field('barcode_length'),
                        'case_sensitive' => [],
                    ];
                endwhile;
            endif;

            // profile is a post_object (returns an ID); expose its slug as a string
            $profileId   = get_field('profile', $id);
            $profileSlug = $profileId ? get_post_field('post_name', is_object($profileId) ? $profileId->ID : $profileId) : '';

            $predefined = get_field('library_predefined_url', $id);

            $libArr[] = [
                'id'               => $id,
                'title'            => get_the_title($id),
                'link'             => $predefined ?: get_permalink($id),
                'logo_url'         => get_field('logo_dashboard', $id),
                'group_region'     => get_field('library_group_region', $id),
                'description'      => get_field('library_description', $id),
                'library_profile'  => $profileSlug,
                'bar_code_criteria' => $barcodeArr,
            ];

        endforeach;
    endif;

    set_transient($cache_key, $libArr, 24 * HOUR_IN_SECONDS);

    return $libArr;

}

/**
 * ----------------------------------------------------------------
 * Collections mapped to a profile (by profile slug), in the shape consumed by
 * /endpoints/profile-collections/?profile=<slug>. Each collection is emitted as
 * { title, slug, image }. Transient-cached per profile slug (24h); ?purge-cache
 * bypasses.
 * ----------------------------------------------------------------
 */
function ebo_getProfileCollections($profileSlug) {

    $profileSlug = sanitize_title($profileSlug);
    if (!$profileSlug) { return []; }

    $cache_key = 'ebo_profile_collections_' . $profileSlug;
    if (!isset($_GET['purge-cache'])) {
        $cached = get_transient($cache_key);
        if ($cached !== false) { return $cached; }
    }

    $out = [];

    $profiles = get_posts([
        'post_type'      => 'profile',
        'name'           => $profileSlug,
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'fields'         => 'ids',
    ]);

    if ($profiles) {
        // profile > collections is a (multiple) post_object — returns an array of
        // collection IDs (or objects, depending on the field's return format)
        $collections = get_field('collections', $profiles[0]);
        if (is_array($collections)) {
            foreach ($collections as $c) {
                $cid = is_object($c) ? $c->ID : (int) $c;
                if (!$cid || get_post_status($cid) !== 'publish') { continue; }
                $out[] = [
                    'id'    => $cid,
                    'title' => html_entity_decode(get_field('display_title', $cid) ?: get_the_title($cid), ENT_QUOTES, 'UTF-8'),
                    'slug'  => get_post_field('post_name', $cid),
                    'image' => get_field('main_image', $cid),
                ];
            }
        }
    }

    set_transient($cache_key, $out, 24 * HOUR_IN_SECONDS);

    return $out;

}

/**
 * Story activities of a book — every row of the `download_links` repeater, the
 * Quiz / Learning Tool / Learning Guide rows included. Those three used to be
 * skipped here because the single-book sidebar surfaces them through its own
 * builder (ebo_getBookSidebarData), but the mobile app has no other source for
 * them: book-details listed a book's activities while silently dropping its
 * quiz and guide. lote4kids lists every row too.
 *
 * `url` is the row's openable link. Embedded rows (the Quiz and Learning Tool)
 * keep iframe markup in `pdf`, so the page URL in `url_path` is the only thing
 * a client can actually open; every other row is a direct file in `pdf`.
 * `url_path` is still passed through as saved for callers wanting the raw field.
 *
 * Shared by /endpoints/book-details/ and the collection-books detail builder so
 * both stay in sync.
 */
function ebo_getStoryActivities($bookId) {

    $activities    = [];
    $downloadLinks = get_field('download_links', $bookId) ?: [];
    foreach ($downloadLinks as $row) {
        $rowTitle     = trim($row['title']);
        $activityType = trim($row['activity']);

        // Embedded rows hold an iframe in `pdf`, so their only openable link is
        // the page URL; the rest point straight at the pdf
        $isEmbedded = (strcasecmp($activityType, 'Embedded') === 0);
        $url        = $isEmbedded ? $row['url_path'] : $row['pdf'];
        if (!$rowTitle || !$url) { continue; }

        $activities[] = [
            'type'     => $activityType,
            'title'    => $rowTitle,
            'url'      => ebo_forceHttps($url),
            'url_path' => $row['url_path'],
            'image'    => '', // download_links has no per-row image on EBO
        ];
    }

    return $activities;
}

/**
 * ----------------------------------------------------------------
 * Book details for /endpoints/book-details/?bookId=<id> — the video_sources
 * shape consumed by the mobile app (pattern from lote4kids l4k_getBookDetails).
 * Not cached: "views" is live and would go stale.
 * ----------------------------------------------------------------
 */
function ebo_getBookDetails($bookId) {

    $bookId = (int) $bookId;
    if (!$bookId || get_post_type($bookId) !== 'book') { return null; }

    $type      = get_field('book_type', $bookId);
    $permalink = get_permalink($bookId);

    // audio pages -> [{ page_number, audio_file }]
    $audioFiles = [];
    if (have_rows('audio', $bookId)) {
        while (have_rows('audio', $bookId)) { the_row();
            $audioFiles[] = [
                'page_number' => get_sub_field('page_number'),
                // http:// rows are blocked as mixed content in the app's webview
                // exactly like on the site — hand the app https either way
                'audio_file'  => ebo_forceHttps(get_sub_field('audio_file')),
            ];
        }
    }

    // audio play windows -> [{ before, after }]
    $audioPlay = [];
    if (have_rows('audio_play', $bookId)) {
        while (have_rows('audio_play', $bookId)) { the_row();
            $audioPlay[] = [
                'before' => get_sub_field('before'),
                'after'  => get_sub_field('after'),
            ];
        }
    }

    // read_along books are playable Vimeo videos (URL in the `video_source`
    // ACF field) — resolve the progressive MP4s so the app plays them directly.
    // Both qualities come from one cached API call: vimeo=1080p, vimeo_360=360p.
    $videoSource = ($type === 'read_along') ? get_field('video_source', $bookId) : '';
    $vimeo1080   = $videoSource ? (ebo_getVimeoProgressiveUrl($videoSource, '1080p') ?: '') : '';
    $vimeo360    = $videoSource ? (ebo_getVimeoProgressiveUrl($videoSource, '360p')  ?: '') : '';

    // other book_types carry their own source: embedded -> game embed HTML,
    // link -> outbound URL. coming_soon has no source (the 'type' flag + image
    // are enough for the app to show a placeholder).
    $embedCode = ($type === 'embedded') ? ebo_forceHttpsInHtml(get_field('embed_code', $bookId) ?: '') : '';
    $linkOut   = ($type === 'link')     ? (get_field('link_out', $bookId)   ?: '') : '';

    $videoSources = [
        'type'           => $type,
        'flipbook'       => ($type === 'flipbook') ? $permalink : '',
        'vimeo'          => $vimeo1080,
        'vimeo_360'      => $vimeo360,
        'embed_code'     => $embedCode,
        'link_out'       => $linkOut,
        'pdfUrl'         => ebo_forceHttps(get_field('pdf_file', $bookId)),
        'audioFile'      => $audioFiles,
        'audioPlay'      => $audioPlay,
        'is_double_page' => (bool) get_field('is_double_page', $bookId),
        'cover_image'    => ebo_forceHttps(get_field('cover_image', $bookId) ?: ''),
        'cover_image_2'  => ebo_forceHttps(get_field('cover_image_2', $bookId) ?: ''),
        'image_layout'   => get_field('layout', $bookId),
        'image'          => ebo_forceHttps(get_field('book_image_url', $bookId)),
        'duration'       => get_field('duration', $bookId) ?: '',
        'link'           => $permalink,
        'views'          => get_field('additional_details_views', $bookId),
    ];

    return [
        // decode entities (wptexturize turns "-" into &#8211; etc.)
        'title'            => html_entity_decode(get_the_title($bookId), ENT_QUOTES, 'UTF-8'),
        'story_activities' => ebo_getStoryActivities($bookId),
        'video_sources'    => $videoSources,
    ];

}

/**
 * ----------------------------------------------------------------
 * The Vimeo progressive (direct MP4) URL for a Vimeo video URL, so the mobile
 * app can embed and play the file straight from the progressive source.
 * Ported from lote4kids get_vimeo_progressive_url(): resolves the numeric video
 * id, calls the Vimeo API (Bearer VIMEO_ACCESS_TOKEN) and returns the requested
 * $rendition (e.g. '1080p', '360p'), falling back to the highest rendition Vimeo
 * offers when the exact one isn't available.
 *
 * The full rendition map is transient-cached for an hour (so asking for several
 * qualities of one video is still a single API call); failures cache briefly so
 * a broken or private video doesn't hammer the API. Returns null on any
 * miss/error, and when VIMEO_ACCESS_TOKEN isn't defined in wp-config.
 * ----------------------------------------------------------------
 */
function ebo_getVimeoProgressiveUrl($vimeoUrl, $rendition = '1080p') {

    if (!$vimeoUrl || !defined('VIMEO_ACCESS_TOKEN')) { return null; }

    // pull the numeric video id out of the URL (handles vimeo.com/<id>,
    // vimeo.com/video/<id>, and trailing /<hash> private links)
    if (!preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $vimeoUrl, $m)) { return null; }
    $videoId = $m[1];

    $urls = ebo_getVimeoRenditions($videoId); // [ '1080p' => link, '720p' => link, ... ]
    if (!$urls) { return null; }

    // exact rendition if present, else the best (highest, first) one available
    return $urls[$rendition] ?? reset($urls) ?: null;

}

/**
 * Progressive renditions of a Vimeo video as an ordered [ rendition => link ]
 * map (highest quality first, as Vimeo returns them). Transient-cached for an
 * hour; an empty array is cached for 6h on any API miss/error. Backs
 * ebo_getVimeoProgressiveUrl() — call that rather than this directly.
 */
function ebo_getVimeoRenditions($videoId) {

    $cache_key = 'ebo_vimeo_renditions_' . $videoId;
    $cached    = get_transient($cache_key);
    if ($cached !== false) { return $cached; }

    $response = wp_remote_get("https://api.vimeo.com/videos/$videoId", [
        'timeout' => 5,
        'headers' => ['Authorization' => 'Bearer ' . VIMEO_ACCESS_TOKEN],
    ]);

    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        set_transient($cache_key, [], 6 * HOUR_IN_SECONDS);
        return [];
    }

    $body        = json_decode(wp_remote_retrieve_body($response), true);
    $progressive = $body['play']['progressive'] ?? [];

    $urls = [];
    foreach ($progressive as $file) {
        if (!empty($file['rendition']) && !empty($file['link'])) {
            $urls[$file['rendition']] = $file['link'];
        }
    }

    set_transient($cache_key, $urls, $urls ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS);
    return $urls;

}

/**
 * ----------------------------------------------------------------
 * Retrieve single library details (title + barcode rows for login)
 * Mirrors the LOTE4Kids ebo_getLibraryDetails() pattern.
 * ----------------------------------------------------------------
 */

function ebo_getLibraryDetails($libraryID) {

    $library = get_post($libraryID);
    if (!$library) { return null; }

    return [
        'library_id' => $library->ID,
        'title'      => $library->post_title,
        'barcodes'   => get_field('library_barcodes', $library->ID),
    ];

}

/**
 * Books linked to the given book — i.e. other books sharing its native_story.
 * Returns, per book_type present (flipbook, read_along), an array of
 * [ book_id, permalink, image_url ] (or null if that type isn't present).
 * Pass $excludeSelf = true to leave the given book out of the results.
 * Mirrors the LOTE4Kids linked-book logic.
 */
function ebo_getLinkedBooks($bookId, $excludeSelf = false) {

    $linked = ['flipbook' => null, 'read_along' => null];

    $storyId      = get_post_meta($bookId, 'native_story', true);
    $collectionId = get_post_meta($bookId, 'book_details_collection', true);
    if (!$storyId) { return $linked; }

    $ids = get_posts([
        'post_type'      => 'book',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'post__not_in'   => $excludeSelf ? [$bookId] : [],
        'meta_query'     => [
            'relation' => 'AND',
            ['key' => 'native_story', 'value' => $storyId],
            ['key' => 'book_details_collection', 'value' => $collectionId],
        ],
    ]);

    foreach ($ids as $id) {
        $type = get_post_meta($id, 'book_type', true);
        if (array_key_exists($type, $linked) && $linked[$type] === null) {
            $linked[$type] = [
                'book_id'   => $id,
                'permalink' => get_permalink($id),
                'image_url' => get_post_meta($id, 'book_image_url', true),
            ];
        }
    }

    return $linked;
}

/**
 * Books similar to the given book — same "level" (book_details_category, matched
 * on the base label, ignoring the "– Read-along" suffix) and same book_type.
 * Because flipbooks often have no category of their own, the level is taken from
 * a sibling (same native_story) when needed, and each match is mapped back to the
 * current book's type via its story. Mirrors the LOTE4Kids "similar by level" idea.
 */
function ebo_getSimilarBooks($bookId, $limit = 4) {

    $storyId  = get_post_meta($bookId, 'native_story', true);
    $bookType = get_post_meta($bookId, 'book_type', true);
    if (!$bookType) { $bookType = 'flipbook'; }

    // category label — fall back to a sibling that has one (flipbooks often don't)
    $cat = get_post_meta($bookId, 'book_details_category', true);
    if (!$cat && $storyId) {
        $sibs = get_posts([
            'post_type'      => 'book',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => [['key' => 'native_story', 'value' => $storyId]],
        ]);
        foreach ($sibs as $s) {
            $c = get_post_meta($s, 'book_details_category', true);
            if ($c) { $cat = $c; break; }
        }
    }
    if (!$cat) { return []; }

    // base level label, ignoring the type suffix (e.g. "Guided Reading : Level 01")
    $base = trim(preg_split('/\s*[-\x{2013}\x{2014}]\s+/u', $cat, 2)[0]);

    // every book in this level (whichever type carries the category), randomised
    $matchIds = get_posts([
        'post_type'      => 'book',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'rand',
        'meta_query'     => [
            ['key' => 'book_details_category', 'value' => $base, 'compare' => 'LIKE'],
        ],
    ]);

    $similar     = [];
    $seenStories = [];
    if ($storyId) { $seenStories[$storyId] = true; }

    foreach ($matchIds as $mid) {
        if (count($similar) >= $limit) { break; }

        $sid = get_post_meta($mid, 'native_story', true);
        if ($sid && isset($seenStories[$sid])) { continue; }

        // resolve the book of the current type for this story
        if (get_post_meta($mid, 'book_type', true) === $bookType) {
            $targetId = $mid;
        } else {
            $sib = $sid ? get_posts([
                'post_type'      => 'book',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_query'     => [
                    'relation' => 'AND',
                    ['key' => 'native_story', 'value' => $sid],
                    ['key' => 'book_type', 'value' => $bookType],
                ],
            ]) : [];
            $targetId = $sib ? $sib[0] : null;
        }

        if (!$targetId || $targetId == $bookId) { continue; }
        if ($sid) { $seenStories[$sid] = true; }

        $tStory = get_post_meta($targetId, 'native_story', true);
        $similar[] = [
            'book_id'   => $targetId,
            'permalink' => get_permalink($targetId),
            'image_url' => get_post_meta($targetId, 'book_image_url', true),
            'title'     => $tStory ? get_the_title($tStory) : get_the_title($targetId),
            'book_type' => $bookType,
        ];
    }

    return $similar;
}

/**
 * ----------------------------------------------------------------
 * A single row from a book's download_links repeater, matched by its title
 * (e.g. "Quiz", "Learning Guide") — used by Learning Journey's stage 4
 * to reuse the same Quiz row the single-book sidebar shows.
 * ----------------------------------------------------------------
 */

function ebo_getDownloadLinkRow($bookId, $rowTitle) {

    $downloadLinks = get_field('download_links', $bookId) ?: [];
    foreach ($downloadLinks as $row) {
        if (strcasecmp(trim($row['title']), $rowTitle) === 0) { return $row; }
    }

    return null;
}

/**
 * Use local copies of production-hosted sidebar quizzes when they exist.
 */
function ebo_localizeSidebarQuizEmbed($html) {
    if (!$html || !is_string($html) || wp_get_environment_type() !== 'local') { return $html; }

    $quizRoot = realpath(ABSPATH . 'quizzes');
    if ($quizRoot === false) { return $html; }
    $quizRoot = trailingslashit(wp_normalize_path($quizRoot));

    return preg_replace_callback(
        '#(<iframe\b[^>]*?\s+src\s*=\s*)([\'"])([^\'"]*)\2#i',
        function ($matches) use ($quizRoot) {
            $url = $matches[3];
            $parts = wp_parse_url($url);
            if (!$parts || !isset($parts['scheme'], $parts['host'], $parts['path'])
                || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
                || !in_array(strtolower($parts['host']), ['erabooksonline.com', 'www.erabooksonline.com'], true)
                || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
                || strpos($parts['path'], '/quizzes/') !== 0) {
                return $matches[0];
            }

            $localPath = realpath(ABSPATH . ltrim($parts['path'], '/'));
            if ($localPath === false) { return $matches[0]; }
            $normalizedPath = wp_normalize_path($localPath);
            if (strpos($normalizedPath . (is_dir($localPath) ? '/' : ''), $quizRoot) !== 0) {
                return $matches[0];
            }
            if (is_dir($localPath) && !is_file($localPath . DIRECTORY_SEPARATOR . 'index.html')
                && !is_file($localPath . DIRECTORY_SEPARATOR . 'index.php')) {
                return $matches[0];
            }
            if (!is_dir($localPath) && !is_file($localPath)) { return $matches[0]; }

            $localUrl = untrailingslashit(home_url()) . substr($url, strlen($parts['scheme'] . '://' . $parts['host']));
            return $matches[1] . $matches[2] . $localUrl . $matches[2];
        },
        $html
    );
}

/**
 * ----------------------------------------------------------------
 * Everything the single-book sidebar template needs, pre-computed so the
 * template stays presentation-only (see template-parts/section-sidebar-book.php).
 *
 * The Learning cards come from the download_links repeater (ported "Era Books
 * Activity"): the "Quiz" and "Learning Tool" rows open embed popups (their embed
 * code lives in the row's `pdf` sub-field), the "Learning Guide" row opens a PDF,
 * and every other row is listed under "Related Activities".
 * ----------------------------------------------------------------
 */

function ebo_getBookSidebarData($bookId) {

    $storyId   = get_post_meta($bookId, 'native_story', true);
    $bookTitle = $storyId ? get_the_title($storyId) : get_the_title($bookId);

    // pull the Quiz / Reading Assessment / Learning Tool / Learning Guide rows
    // out of the repeater
    $downloadLinks = get_field('download_links', $bookId) ?: [];
    $guideRow = $quizRow = $assessmentRow = $toolRow = null;
    foreach ($downloadLinks as $row) {
        if (!$guideRow      && strcasecmp(trim($row['title']), 'Learning Guide') === 0)     { $guideRow      = $row; }
        if (!$quizRow       && strcasecmp(trim($row['title']), 'Quiz') === 0)               { $quizRow       = $row; }
        if (!$assessmentRow && strcasecmp(trim($row['title']), 'Reading Assessment') === 0) { $assessmentRow = $row; }
        if (!$toolRow       && strcasecmp(trim($row['title']), 'Learning Tool') === 0)      { $toolRow       = $row; }
    }

    // guide link: the Learning Guide row's pdf, falling back to the guide field
    $guideUrl = $guideRow ? $guideRow['pdf'] : get_post_meta($bookId, 'native_guide_url', true);

    // every remaining row is a related activity (Embedded rows link via their page URL)
    $activityRows = [];
    foreach ($downloadLinks as $row) {
        $title = trim($row['title']);
        if (strcasecmp($title, 'Learning Guide') === 0
            || strcasecmp($title, 'Quiz') === 0
            || strcasecmp($title, 'Reading Assessment') === 0
            || strcasecmp($title, 'Learning Tool') === 0) { continue; }

        $link = (strcasecmp(trim($row['activity']), 'Embedded') === 0) ? $row['url_path'] : $row['pdf'];
        if (!$title || !$link) { continue; }

        $activityRows[] = ['title' => $title, 'link' => $link, 'type' => trim($row['activity'])];
    }

    // show related activities in alphabetical order (case-insensitive, natural sort)
    usort($activityRows, function ($a, $b) {
        return strnatcasecmp($a['title'], $b['title']);
    });

    // long titles wrap awkwardly in the 2-column layout, so when most are long we
    // drop to a single column (same heuristic as lote4kids); a tie favours single.
    $longTitleThreshold = 17;
    $longTitleCount = 0;
    foreach ($activityRows as $a) {
        if (mb_strlen($a['title']) >= $longTitleThreshold) { $longTitleCount++; }
    }
    $activitiesHasLongText = $activityRows && $longTitleCount >= (count($activityRows) / 2);

    // "Read it your way": only show the OTHER format(s) of this story
    $linkedBooks = ebo_getLinkedBooks($bookId, true);
    $currentType = get_post_meta($bookId, 'book_type', true);
    $hasLinked   = false;
    foreach ($linkedBooks as $type => $lb) {
        if ($lb && $type !== $currentType) { $hasLinked = true; break; }
    }

    return [
        'bookTitle'             => $bookTitle,
        'quizEmbed'             => $quizRow ? ebo_localizeSidebarQuizEmbed($quizRow['pdf']) : '',
        'assessmentEmbed'       => $assessmentRow ? $assessmentRow['pdf'] : '',
        'toolEmbed'             => $toolRow ? $toolRow['pdf'] : '',
        'guideUrl'              => $guideUrl,
        'activityRows'          => $activityRows,
        'activitiesHasLongText' => $activitiesHasLongText,
        'linkedBooks'           => $linkedBooks,
        'linkedLabels'          => ['flipbook' => 'Flipbook', 'read_along' => 'Read-along'],
        'currentType'           => $currentType,
        'hasLinked'             => $hasLinked,
        'similarBooks'          => ebo_getSimilarBooks($bookId, 4),
    ];
}

/**
 * ----------------------------------------------------------------
 * Get featured books linked to a collection (book_details_collection =
 * collection ID), each with its grouping (book_details_group -> grouping CPT)
 * ----------------------------------------------------------------
 */

function ebo_getBooksByCollection($collectionId) {

    // check first if the query results have been cached (same pattern as
    // ebo_getLibraries) — append ?purge-cache to any URL to bypass while testing
    // (v3: rows ordered by slug — the alphabetical default; randomization, when a
    // collection opts in, happens per request in ebo_getCollectionPageData so it
    // isn't frozen by this cache. v4: adds assessment_embed)
    $cache_key = 'ebo_books_by_collection_v4_' . intval($collectionId);
    $cached = get_transient($cache_key);
    if (!isset($_GET['purge-cache'])) { if ($cached !== false) { return $cached; } }

    $ids = get_posts([
        'post_type'      => 'book',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'name', // slug, alphabetically
        'order'          => 'ASC',
        'fields'         => 'ids',
        'meta_query'     => [
            'relation' => 'AND',
            [
                'key'     => 'book_details_collection',
                'value'   => $collectionId,
                'compare' => '=',
            ],
            [
                'key'     => 'featured',
                'value'   => '1',
                'compare' => '=',
            ],
        ],
    ]);

    $bookArr = [];

    foreach ($ids as $id) {
        $storyId = get_post_meta($id, 'native_story', true);
        $groupId = (int) get_post_meta($id, 'book_details_group', true);

        $bookArr[] = [
            'book_id'   => $id,
            'story_id'  => $storyId ? intval($storyId) : 0,
            'permalink' => get_permalink($id),
            'image_url' => get_post_meta($id, 'book_image_url', true),
            'title'     => $storyId ? get_the_title($storyId) : get_the_title($id),
            'book_type' => get_post_meta($id, 'book_type', true),
            'link_out'  => get_post_meta($id, 'link_out', true),  // outbound URL for 'link' books
            'tags'      => get_post_meta($id, 'book_details_tags', true),
            'guide_url' => get_post_meta($id, 'native_guide_url', true),
            'assessment_embed' => ebo_getBookReadingAssessment($id),
            'group_id'  => $groupId,
            'group'     => $groupId ? get_the_title($groupId) : '',
            'linked'    => ebo_getLinkedBooks($id),   // flipbook + read_along versions
        ];
    }

    set_transient($cache_key, $bookArr, 24 * HOUR_IN_SECONDS); // cache the results for 24 hours

    return $bookArr;

}

/**
 * The book's "Reading Assessment" embed (its download_links row's pdf field, an
 * <iframe>), or '' when it has none. Reads the raw repeater meta rather than
 * get_field() so a whole collection's worth of cards doesn't load every row's
 * sub-fields just to find one title (the meta is already primed: no extra queries).
 */
function ebo_getBookReadingAssessment($bookId) {
    $rows = (int) get_post_meta($bookId, 'download_links', true);
    for ($i = 0; $i < $rows; $i++) {
        $title = trim((string) get_post_meta($bookId, 'download_links_' . $i . '_title', true));
        if (strcasecmp($title, 'Reading Assessment') === 0) {
            return (string) get_post_meta($bookId, 'download_links_' . $i . '_pdf', true);
        }
    }
    return '';
}

/**
 * ----------------------------------------------------------------
 * The featured books of a collection, in the nested shape consumed by the
 * mobile app for /endpoints/collection-books/?collection=<collection-slug>.
 * Pass an optional $groupingSlug to keep only books in that grouping.
 *
 * Each entry is { id, book_details:[ { ...detail } ] } where the detail carries
 * the native_story title, description, linked-format buttons, story activities
 * and the same video_sources object as /endpoints/book-details/.
 * Not cached: video_sources.views is live (mirrors ebo_getBookDetails).
 * ----------------------------------------------------------------
 */
function ebo_getCollectionBooks($slug, $groupingSlug = '') {

    $collections = get_posts([
        'post_type'      => 'collection',
        'name'           => $slug,
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'fields'         => 'ids',
    ]);
    if (!$collections) { return null; }

    $books = ebo_getBooksByCollection($collections[0]);

    // optional grouping filter: resolve the grouping slug -> ID and keep only
    // books whose book_details_group matches (each item carries 'group_id')
    if ($groupingSlug !== '') {
        $groupings = get_posts([
            'post_type'      => 'grouping',
            'name'           => $groupingSlug,
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);
        if (!$groupings) { return null; }
        $groupingId = (int) $groupings[0];
        $books = array_values(array_filter($books, function ($b) use ($groupingId) {
            return (int) $b['group_id'] === $groupingId;
        }));
    }

    $out = [];
    foreach ($books as $b) {
        $bookId = (int) $b['book_id'];
        $out[] = [
            'id'           => $bookId,
            'book_details' => [ ebo_buildCollectionBookDetail($bookId) ],
        ];
    }

    return $out;

}

/**
 * ----------------------------------------------------------------
 * The featured books of a single grouping within a collection, for
 * /endpoints/grouping-books/?collection=<collection-slug>&grouping=<grouping-slug>.
 *
 * This is /endpoints/collection-books/ scoped to one required grouping, so it
 * delegates to ebo_getCollectionBooks() with the grouping filter always applied
 * and returns the same { id, book_details:[ { ...detail } ] } shape. Both slugs
 * are mandatory; returns null if either slug (or an empty one) fails to resolve.
 * ----------------------------------------------------------------
 */
function ebo_getGroupingBooks($collectionSlug, $groupingSlug) {

    if ($collectionSlug === '' || $groupingSlug === '') { return null; }

    return ebo_getCollectionBooks($collectionSlug, $groupingSlug);

}

/**
 * ----------------------------------------------------------------
 * The groupings of a collection for /endpoints/collection-groupings/
 * ?collection=<collection-slug>. Uses the collection's ordered `groups`
 * field (grouping CPT IDs); `count` is the number of featured books in that
 * collection + grouping. Transient-cached (mirrors ebo_getProfileCollections).
 * ----------------------------------------------------------------
 */
function ebo_getCollectionGroupings($slug) {

    $collections = get_posts([
        'post_type'      => 'collection',
        'name'           => $slug,
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'fields'         => 'ids',
    ]);
    if (!$collections) { return null; }
    $collectionId = (int) $collections[0];

    $cache_key = 'ebo_collection_groupings_' . $slug;
    $cached    = get_transient($cache_key);
    if (!isset($_GET['purge-cache']) && $cached !== false) { return $cached; }

    // tally featured books per grouping for this collection
    $counts = [];
    foreach (ebo_getBooksByCollection($collectionId) as $b) {
        $gid = (int) $b['group_id'];
        if ($gid) { $counts[$gid] = ($counts[$gid] ?? 0) + 1; }
    }

    // the collection's ordered grouping list (post_object, returns IDs/objects)
    $out    = [];
    $groups = get_field('groups', $collectionId);
    if (is_array($groups)) {
        foreach ($groups as $g) {
            $gid = is_object($g) ? $g->ID : (int) $g;
            if (!$gid || get_post_status($gid) !== 'publish') { continue; }
            $out[] = [
                'group_id' => $gid,
                'name'     => html_entity_decode(get_the_title($gid), ENT_QUOTES, 'UTF-8'),
                'slug'     => get_post_field('post_name', $gid),
                'count'    => $counts[$gid] ?? 0,
            ];
        }
    }

    set_transient($cache_key, $out, 24 * HOUR_IN_SECONDS);

    return $out;

}

/**
 * The per-book detail object embedded under a collection-books "book_details"
 * entry. Reuses ebo_getLinkedBooks (format buttons), the download_links
 * repeater (story activities) and ebo_getBookDetails (video_sources).
 */
function ebo_buildCollectionBookDetail($bookId) {

    $bookId  = (int) $bookId;
    $storyId = get_post_meta($bookId, 'native_story', true);
    $title   = html_entity_decode(
        $storyId ? get_the_title($storyId) : get_the_title($bookId),
        ENT_QUOTES,
        'UTF-8'
    );

    // description already carries the "<i>author</i>" markup on EBO; only prepend
    // a separate author field when one is actually set
    $author  = get_post_meta($bookId, 'details_author', true);
    $desc    = get_post_meta($bookId, 'details_description', true);
    $content = $author ? ('<i>' . $author . '</i><br>' . $desc) : $desc;

    // format buttons: every version of this story (flipbook + read_along),
    // including the current book, as _button_* objects. The label + icon are
    // driven by book_type (flipbook -> "View", read_along -> "Read Along"),
    // with the icon served from the theme's assets/img.
    $imgBase   = get_stylesheet_directory_uri() . '/assets/img/';
    $typeMeta  = [
        'flipbook'   => ['label' => 'View',      'icon' => $imgBase . 'icon-book.png'],
        'read_along' => ['label' => 'Read Along', 'icon' => $imgBase . 'icon-play.png'],
    ];
    $buttonDetails = [];
    foreach (ebo_getLinkedBooks($bookId) as $vtype => $v) {
        if (!$v) { continue; }
        $lid = (int) $v['book_id'];
        $la  = get_post_meta($lid, 'details_author', true);
        $ld  = get_post_meta($lid, 'details_description', true);
        $buttonDetails[] = [
            '_button_id'               => $lid,
            '_button_title'            => html_entity_decode(get_the_title($lid), ENT_QUOTES, 'UTF-8'),
            '_button_content'          => $la ? ('<i>' . $la . '</i><br>' . $ld) : $ld,
            '_button_name'             => isset($typeMeta[$vtype]) ? $typeMeta[$vtype]['label'] : $vtype,
            '_button_image'            => isset($typeMeta[$vtype]) ? $typeMeta[$vtype]['icon'] : '',
            '_button_link'             => get_permalink($lid),
            '_button_vimeo_video_link' => null, // EBO has no Vimeo progressive-URL helper
            'is_double_page'           => (bool) get_field('is_double_page', $lid),
        ];
    }

    // story activities: every download_links row, quiz and guide included
    // (Embedded rows link via their page URL, others via the pdf)
    $storyActivities = ebo_getStoryActivities($bookId);

    $details = ebo_getBookDetails($bookId);

    return [
        'id'              => $bookId,
        'title'           => $title,
        'title_language'  => $title,
        'content'         => $content,
        'image'           => get_post_meta($bookId, 'book_image_url', true),
        'button_details'  => $buttonDetails,
        'story_activities' => $storyActivities,
        'video_sources'   => $details ? $details['video_sources'] : null,
    ];

}

/**
 * ----------------------------------------------------------------
 * The playable READ-ALONG book IDs of a playlist (collection+grouping), in
 * RANDOM order — the canonical resolver used by both the collection cards and
 * the single-playlist page. Read-along books aren't filed under the playlist's
 * grouping (that lives on the featured flipbooks), so we resolve them through
 * the shared native_story: featured flipbooks in this combo -> their stories ->
 * the read_along sibling of each story. Deduped one-per-story, restricted to the
 * playlist's own collection, and limited to books with a Vimeo source (playable).
 * ----------------------------------------------------------------
 */

function ebo_getPlaylistReadAlongBookIds($collectionId, $groupingId) {

    $flipIds = get_posts([
        'post_type'      => 'book',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => [
            'relation' => 'AND',
            ['key' => 'book_details_collection', 'value' => $collectionId],
            ['key' => 'book_details_group',      'value' => $groupingId],
            ['key' => 'featured',                'value' => '1'],
        ],
    ]);
    if (!$flipIds) { return []; }

    $stories = [];
    foreach ($flipIds as $fid) {
        $s = get_post_meta($fid, 'native_story', true);
        if ($s) { $stories[$s] = true; }
    }
    if (!$stories) { return []; }

    $readAlongIds = get_posts([
        'post_type'      => 'book',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'rand', // randomised every load (like lote4kids playlists)
        'meta_query'     => [
            'relation' => 'AND',
            ['key' => 'book_type',               'value' => 'read_along'],
            ['key' => 'native_story',            'value' => array_keys($stories), 'compare' => 'IN'],
            ['key' => 'book_details_collection', 'value' => $collectionId],
        ],
    ]);

    /* One read-along per story, STRICTLY within the playlist's own collection.

       A story's read-alongs come as regional twins (an AU cut and a US cut) and
       the collection is the only thing separating them, so matching on
       native_story alone returns both. The collection match is therefore a hard
       filter in the meta_query above: a US playlist plays US videos or it plays
       nothing.

       This was previously a preference that fell back to the other collection's
       video when no same-collection one existed, so a playlist never came up
       short. That traded region correctness for a full playlist — a US playlist
       could serve the AU cut and disagree with the book page it links to.
       Correctness wins now: a combo with no same-collection read-alongs resolves
       empty, and ebo_getPlaylistsByCollection()'s 3-book minimum then hides that
       playlist rather than showing a wrong-region one.

       Collection only, not grouping: the grouping match already happened above via
       the featured flipbook, and read-alongs are not always filed under the same
       grouping as their flipbook (the US Phonics read-alongs sit in
       "Set 20 - 23 - Read-along", not "Set 20 - 23"). */
    $byStory = [];
    foreach ($readAlongIds as $id) {
        $story = get_post_meta($id, 'native_story', true);
        if (!$story) { continue; }
        if (isset($byStory[$story])) { continue; } // first hit wins; the list arrived shuffled
        $v = ebo_parseVimeoUrl(get_field('video_source', $id));
        if (empty($v[0])) { continue; } // playable videos only
        $byStory[$story] = $id;
    }

    // $readAlongIds arrived shuffled, so both the pick within a story and the
    // order of stories here stay random, as the playlist expects
    return array_values($byStory);
}

/**
 * ----------------------------------------------------------------
 * Playlists (playlist CPT) that belong to a collection, ordered to match the
 * collection's configured "Groups" order. Each carries a read-along cover stack
 * for the single-collection playlist row (patterned from lote4kids single-language).
 * ----------------------------------------------------------------
 */

function ebo_getPlaylistsByCollection($collectionId, $stackLimit = 3, $saveToSession = true) {

    $collectionId = (int) $collectionId;
    if (!$collectionId) { return []; }

    $ids = get_posts([
        'post_type'      => 'playlist',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => [['key' => 'collection', 'value' => $collectionId]],
    ]);
    if (!$ids) { return []; }

    $playlists = [];
    foreach ($ids as $id) {
        $gid = (int) get_field('grouping', $id);
        if (!$gid) { continue; }

        // random read-along books for this playlist; only show playlists with 3+ books
        $bookIds = ebo_getPlaylistReadAlongBookIds($collectionId, $gid);
        if (count($bookIds) < 3) { continue; }

        // remember the front cover's book so the playlist page opens on that same
        // book (lote4kids session bridge: card front book => first video played)
        if ($saveToSession) { $_SESSION['ebo_playlist_first_book_' . $id] = $bookIds[0]; }

        $stackImages = [];
        foreach (array_slice($bookIds, 0, $stackLimit) as $bid) {
            $img = get_post_meta($bid, 'book_image_url', true);
            if ($img) { $stackImages[] = $img; }
        }
        if (!$stackImages) { continue; }

        $playlists[] = [
            'playlist_id'   => $id,
            'grouping_id'   => $gid,
            'display_title' => get_field('display_title', $id) ?: get_the_title($gid),
            'permalink'     => get_permalink($id),
            'stack_images'  => $stackImages,
        ];
    }

    // order to match the collection's configured Groups (same order as the book sections)
    $configured = array_map('intval', (array) get_field('groups', $collectionId));
    $orderPos   = array_flip($configured);
    usort($playlists, function ($a, $b) use ($orderPos) {
        return ($orderPos[$a['grouping_id']] ?? 999) <=> ($orderPos[$b['grouping_id']] ?? 999);
    });

    return $playlists;
}

/**
 * ----------------------------------------------------------------
 * The playable (read-along) books of a playlist, in order, for single-playlist.php.
 * A playlist = a collection+grouping; the read-along versions are the video
 * siblings (shared native_story) of the featured flipbooks in that combo. Only
 * books with a Vimeo source are returned (the playlist is a video player).
 * ----------------------------------------------------------------
 */

function ebo_getPlaylistBooks($playlistId) {

    // Memoise per request: this runs once for the localized JS data (enqueue) and
    // again for the server-rendered sidebar. The order is random per resolve, so
    // without caching the two would differ and prev/next wouldn't match the sidebar.
    static $cache = [];
    $playlistId = (int) $playlistId;
    if (isset($cache[$playlistId])) { return $cache[$playlistId]; }

    $cid = (int) get_field('collection', $playlistId);
    $gid = (int) get_field('grouping', $playlistId);
    if (!$cid || !$gid) { return ($cache[$playlistId] = []); }

    $bookIds = ebo_getPlaylistReadAlongBookIds($cid, $gid); // random, deduped, playable
    if (!$bookIds) { return ($cache[$playlistId] = []); }

    // open on the book the collection card showed as its front cover (saved to
    // session when the cards rendered) — that becomes the first video played.
    // Match by STORY, not exact ID: the resolver dedupes one read-along per story
    // at random, so the same story may be represented by a different book id here
    // than on the collection page. Drop that story's representative and pin the
    // session book to the front.
    $first = $_SESSION['ebo_playlist_first_book_' . $playlistId] ?? null;
    if ($first) {
        $first      = (int) $first;
        $firstStory = get_post_meta($first, 'native_story', true);
        $bookIds = array_values(array_filter($bookIds, function ($bid) use ($first, $firstStory) {
            if ((int) $bid === $first) { return false; }
            if ($firstStory) {
                $s = get_post_meta($bid, 'native_story', true);
                if ($s && (string) $s === (string) $firstStory) { return false; }
            }
            return true;
        }));
        array_unshift($bookIds, $first);
    }

    // the number of videos is governed by the playlist's own playlist_size field
    $size = (int) get_field('playlist_size', $playlistId);
    if ($size > 0) { $bookIds = array_slice($bookIds, 0, $size); }

    $books = [];
    foreach ($bookIds as $id) {
        $v     = ebo_parseVimeoUrl(get_field('video_source', $id));
        $story = get_post_meta($id, 'native_story', true);
        $col   = (int) get_post_meta($id, 'book_details_collection', true);
        $books[] = [
            'id'          => $id,
            // decode entities (wptexturize turns "-" into the literal &#8211; etc.)
            // so JS textContent and the server-rendered esc_html() show clean text
            'title'       => html_entity_decode($story ? get_the_title($story) : get_the_title($id), ENT_QUOTES, 'UTF-8'),
            'post_title'  => html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8'),
            // collection name (EBO's equivalent of lote4kids' language) — used to
            // build the "{story} – {collection} Playlist" activity-log title
            'collection'  => $col ? html_entity_decode(get_field('display_title', $col) ?: get_the_title($col), ENT_QUOTES, 'UTF-8') : '',
            'permalink'   => get_permalink($id),
            'image'       => get_post_meta($id, 'book_image_url', true),
            'vimeo_id'    => $v[0],
            'vimeo_hash'  => $v[1] ?? '',
            'author'      => (string) get_post_meta($id, 'details_author', true),
            'description' => (string) get_post_meta($id, 'details_description', true),
            'date'        => get_the_date('M j, Y', $id),
            'copy_url'    => ebo_generateQuickCopyLink($id),
        ];
    }

    return ($cache[$playlistId] = $books);
}

/**
 * ----------------------------------------------------------------
 * The next playlist in the same collection (for the end-of-playlist overlay),
 * or null if this is the last. Uses the same collection order as the cards.
 * ----------------------------------------------------------------
 */

function ebo_getNextPlaylist($playlistId) {

    $cid = (int) get_field('collection', $playlistId);
    if (!$cid) { return null; }

    $all = ebo_getPlaylistsByCollection($cid, 3, false); // don't re-randomise/overwrite session
    foreach ($all as $i => $p) {
        if ((int) $p['playlist_id'] === (int) $playlistId) {
            return $all[$i + 1] ?? null;
        }
    }
    return null;
}

/**
 * ----------------------------------------------------------------
 * Playlists for a collection (used in the mobile app). Mobile projection of
 * ebo_getPlaylistsByCollection() — in EBO a collection stands in for lote4kids'
 * language, so this ports l4k_getPlaylistsForMobile(). Stateless: does NOT
 * randomise-and-save a first book to the session. Transient-cached (6h), bypass
 * with ?purge-cache.
 * ----------------------------------------------------------------
 */
function ebo_getPlaylistsForMobile($collectionId) {

    $collectionId = (int) $collectionId;
    if (!$collectionId) { return []; }

    $cache_key = 'ebo_mobile_playlists_collection_' . $collectionId;
    $cached    = get_transient($cache_key);
    if (!isset($_GET['purge-cache']) && $cached !== false) { return $cached; }

    $playlists = ebo_getPlaylistsByCollection($collectionId, 4, false); // false = don't touch the session

    $result = array_map(function ($p) {
        return [
            'playlist_id'   => $p['playlist_id'],
            'grouping_id'   => $p['grouping_id'],
            'display_title' => $p['display_title'],
            'image'         => $p['stack_images'][0] ?? '',
            'stack_images'  => $p['stack_images'],
        ];
    }, $playlists);

    set_transient($cache_key, $result, 6 * HOUR_IN_SECONDS);
    return $result;
}

/**
 * ----------------------------------------------------------------
 * Books within a specific playlist (used in the mobile app). Mobile projection
 * of ebo_getPlaylistBooks() — the read-along videos of the playlist's
 * collection+grouping, each with progressive (direct MP4) Vimeo URLs so the app
 * plays them straight (ports l4k_getPlaylistBooksForMobile). No session
 * first-book pinning (that's web-only). Shorter TTL (1h) because the read-along
 * order is randomised per resolve and freezes while cached; bypass ?purge-cache.
 * ----------------------------------------------------------------
 */
function ebo_getPlaylistBooksForMobile($playlistId) {

    $playlistId = (int) $playlistId;
    if (!$playlistId || get_post_type($playlistId) !== 'playlist') { return []; }

    $cache_key = 'ebo_mobile_playlist_books_' . $playlistId;
    $cached    = get_transient($cache_key);
    if (!isset($_GET['purge-cache']) && $cached !== false) { return $cached; }

    $cid = (int) get_field('collection', $playlistId);
    $gid = (int) get_field('grouping', $playlistId);
    if (!$cid || !$gid) {
        set_transient($cache_key, [], HOUR_IN_SECONDS);
        return [];
    }

    $bookIds = ebo_getPlaylistReadAlongBookIds($cid, $gid); // random, deduped, playable

    // the playlist's own playlist_size caps the number of videos (matches web)
    $size = (int) get_field('playlist_size', $playlistId);
    if ($size > 0) { $bookIds = array_slice($bookIds, 0, $size); }

    // collection name once — EBO's equivalent of lote4kids' language
    $collectionName = html_entity_decode(get_field('display_title', $cid) ?: get_the_title($cid), ENT_QUOTES, 'UTF-8');

    $books = [];
    foreach ($bookIds as $id) {
        $videoSource = get_field('video_source', $id);
        $v           = ebo_parseVimeoUrl($videoSource);
        if (empty($v[0])) { continue; } // playable videos only

        $story = get_post_meta($id, 'native_story', true);

        $books[] = [
            'id'                   => $id,
            'vimeo_id'             => $v[0],
            'vimeo_hash'           => $v[1] ?? '',
            'title'                => html_entity_decode($story ? get_the_title($story) : get_the_title($id), ENT_QUOTES, 'UTF-8'),
            'post_title'           => html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8'),
            'collection'           => $collectionName,
            'description'          => (string) get_post_meta($id, 'details_description', true),
            'book_type'            => 'read_along',
            'views'                => get_field('additional_details_views', $id),
            'date'                 => get_the_date('M j, Y', $id),
            'image'                => get_post_meta($id, 'book_image_url', true),
            'permalink'            => get_permalink($id),
            'copy_url'             => ebo_generateQuickCopyLink($id),
            'mobile_video_url'     => $videoSource ? (ebo_getVimeoProgressiveUrl($videoSource, '1080p') ?: '') : '',
            'mobile_video_url_360' => $videoSource ? (ebo_getVimeoProgressiveUrl($videoSource, '360p')  ?: '') : '',
        ];
    }

    set_transient($cache_key, $books, HOUR_IN_SECONDS);
    return $books;
}

/**
 * ----------------------------------------------------------------
 * Everything the single-collection template needs, pre-computed so the template
 * stays presentation-only (see single-collection.php).
 *
 * Rendering is strict: only the collection's "Groups" field renders, in CMS
 * order — a group with no configured entry (or no featured books) is skipped.
 * The two filter dropdowns are gated on the collection's filter_category /
 * filter_tags ACF true/false fields.
 * ----------------------------------------------------------------
 */

function ebo_getCollectionPageData($collectionId) {

    // sibling collections to show in the collections-row = the logged-in
    // library's assigned profile's collections
    $libraryId   = !empty($_SESSION['library_id']) ? intval($_SESSION['library_id']) : 0;
    $profileId   = $libraryId ? get_field('profile', $libraryId) : 0;
    $collections = $profileId ? get_field('collections', $profileId) : [];

    // featured books linked to this collection, bucketed by grouping
    $byGroup = [];
    foreach (ebo_getBooksByCollection($collectionId) as $b) {
        $byGroup[$b['group_id']][] = $b;
    }

    // only the collection's configured "Groups" render, in CMS order
    $orderedGroups = [];
    foreach (array_map('intval', (array) get_field('groups', $collectionId)) as $gid) {
        if (isset($byGroup[$gid])) { $orderedGroups[$gid] = $byGroup[$gid]; }
    }

    /* Books within each group:

         - Guided Reading seen by a SCHOOL library: alphabetical by title, so a
           teacher working through a level has a predictable list rather than a
           different shuffle on every load.
         - everything else (public libraries, libraries with no group type set,
           and every other collection): random order per load when the
           collection opts in via filter_randomize_books_order, otherwise the
           base query's slug-alphabetical order.

       Ordered here — after the ebo_getBooksByCollection transient — so neither
       the shuffle nor the per-library ordering is frozen into that 24h cache
       and served to the wrong audience. */
    if (ebo_useAlphabeticalBookOrder($collectionId)) {
        foreach ($orderedGroups as $gid => $groupBooks) {
            usort($orderedGroups[$gid], function ($a, $b) {
                return strnatcasecmp($a['title'], $b['title']);
            });
        }
    } elseif (get_field('filter_randomize_books_order', $collectionId)) {
        foreach ($orderedGroups as $gid => $groupBooks) {
            shuffle($orderedGroups[$gid]);
        }
    }

    // Each group's portrait covers first, then its landscape ones from a fresh
    // row ('break_before' on the first landscape book prints the row break),
    // keeping the order above within each. Each book also carries its cover's
    // size for the <img> width/height. (See ebo_getCoverSizes().)
    $coverSizes = ebo_getCoverSizes(array_merge([], ...array_values($orderedGroups)));
    foreach ($orderedGroups as $gid => $groupBooks) {
        $portrait  = [];
        $landscape = [];
        foreach ($groupBooks as $b) {
            $size = $coverSizes[(int) $b['book_id']] ?? null;
            $b['img_w'] = $size ? $size[0] : 0;
            $b['img_h'] = $size ? $size[1] : 0;
            $b['break_before'] = false;
            if ($size && $size[0] > $size[1]) { $landscape[] = $b; } else { $portrait[] = $b; }
        }
        if ($portrait && $landscape) { $landscape[0]['break_before'] = true; }
        $orderedGroups[$gid] = array_merge($portrait, $landscape);
    }

    // distinct tags across the rendered books (feeds the tags filter)
    $allTags = [];
    foreach ($orderedGroups as $groupBooks) {
        foreach ($groupBooks as $b) {
            foreach (array_filter(array_map('trim', explode(',', (string) $b['tags']))) as $t) { $allTags[$t] = true; }
        }
    }
    $allTags = array_keys($allTags);
    natcasesort($allTags);

    // books-group label pill: darker shade of the collection bg (falls back to CSS yellow)
    $labelBg   = ebo_shadeColor((string) get_field('background_color', $collectionId), -28);
    $labelVars = $labelBg ? "--label-bg: {$labelBg}; --label-text: " . ebo_getContrastColor($labelBg) . ';' : '';

    // per-group overrides of that pill (Guided Reading only — see below)
    $groupLabelVars = [];
    foreach (array_keys($orderedGroups) as $gid) {
        $groupLabelVars[$gid] = ebo_getGroupLabelVars($collectionId, get_the_title($gid));
    }

    return [
        'collections'        => $collections ?: [],
        'playlists'          => ebo_getPlaylistsByCollection($collectionId),
        'orderedGroups'      => $orderedGroups,
        'groupLabelVars'     => $groupLabelVars,
        'allTags'            => $allTags,
        'showCategoryFilter' => (bool) get_field('filter_category', $collectionId),
        'showTagsFilter'     => (bool) get_field('filter_tags', $collectionId),
        'labelVars'          => $labelVars,
        'collectionTitle'    => get_field('display_title', $collectionId) ?: get_the_title($collectionId),
    ];
}

/**
 * ----------------------------------------------------------------
 * Is this collection Guided Reading?
 *
 * Matched on the DISPLAY title rather than the slug, because each collection
 * has a regional twin — 'Guided Reading' (guided-reading) and 'Guided Reading
 * US' (guided-reading-us) — that both display as "Guided Reading" and carry
 * the same level groups. Any future regional variant is covered too.
 * ----------------------------------------------------------------
 */

function ebo_isGuidedReadingCollection($collectionId) {

    $display = get_field('display_title', $collectionId) ?: get_the_title($collectionId);
    return strtolower(trim((string) $display)) === 'guided reading';

}

/**
 * ----------------------------------------------------------------
 * The logged-in library's group type ('school', 'library', or '' when unset).
 * Lowercased so callers can compare it directly.
 * ----------------------------------------------------------------
 */

function ebo_getLibraryGroupType() {

    $libraryId = !empty($_SESSION['library_id']) ? intval($_SESSION['library_id']) : 0;
    if (!$libraryId) { return ''; }

    $type = get_field('library_group_type', $libraryId);
    // raw meta fallback, in case the ACF field isn't registered in this env
    if ($type === null || $type === false || $type === '') {
        $type = get_post_meta($libraryId, 'library_group_type', true);
    }

    return strtolower(trim((string) $type));

}

/**
 * ----------------------------------------------------------------
 * Whether comments are on for the given library. The switch lives on the
 * Library, not on the book — the same book is shared across every library,
 * so a flag on the book itself would turn comments off for everybody at
 * once. A library that has never touched the field (no postmeta row yet)
 * is treated as "on" so existing libraries are unaffected.
 *
 * Backs ebo_commentsEnabled() (session-based, web) and the /endpoints/
 * book-comments/ + mobile-post-comment/ handlers, which get their library
 * id from a request param since single-endpoint.php is stateless.
 * ----------------------------------------------------------------
 */

function ebo_libraryCommentsEnabled($libraryId) {

    $libraryId = (int) $libraryId;
    if (!$libraryId) { return true; }

    $rawValue = get_post_meta($libraryId, 'lib_enable_comments', true);
    if ($rawValue === '') { return true; } // field never set on this library

    return (bool) $rawValue;

}

/**
 * ----------------------------------------------------------------
 * Whether comments are on for the current session's library (web).
 * ----------------------------------------------------------------
 */

function ebo_commentsEnabled() {

    $libraryId = !empty($_SESSION['library_id']) ? intval($_SESSION['library_id']) : 0;
    return ebo_libraryCommentsEnabled($libraryId);

}

/**
 * ----------------------------------------------------------------
 * Should this collection's books be listed A-Z instead of in the collection's
 * default (randomised) order? Guided Reading does, for school libraries only —
 * public libraries and libraries with no group type set keep the default.
 * ----------------------------------------------------------------
 */

function ebo_useAlphabeticalBookOrder($collectionId) {

    if (!ebo_isGuidedReadingCollection($collectionId)) { return false; }

    return ebo_getLibraryGroupType() === 'school';

}

/**
 * ----------------------------------------------------------------
 * Per-group override of the books-group label pill.
 *
 * Guided Reading is the one collection whose groups ARE the point — each
 * reading level gets its own colour so a level is recognisable at a glance,
 * instead of every band sharing the collection's single pill colour. Every
 * other collection (and any Guided Reading group not in the table below, e.g.
 * Learning Guides) returns '' and keeps the collection-wide --label-bg set on
 * .collection-wrap.
 *
 * Keyed by group TITLE rather than grouping post id: the ids differ between
 * LOC / STG / PRD, the titles don't. A retitled group simply falls back to the
 * collection colour.
 * ----------------------------------------------------------------
 */

function ebo_getGroupLabelVars($collectionId, $groupTitle) {

    // scoped to Guided Reading — the group titles alone aren't enough to gate
    // on, since Learning Guides is shared with other collections
    if (!ebo_isGuidedReadingCollection($collectionId)) { return ''; }

    static $levelColors = [
        'level 01'    => '#ffda5d',
        'level 02'    => '#fcba64',
        'level 03'    => '#9297ce',
        'level 04-05' => '#7abde8',
        'level 06-07' => '#74c6a2',
        'level 08-09' => '#68c8c6',
        'level 10-11' => '#a0cf67',
        'level 12-14' => '#02a28a',
        'level 15-17' => '#02a28a',
        'level 18-20' => '#0079ae',
        'level 21-23' => '#8177b6',
        'level 24-26' => '#e40f63',
    ];

    // titles come back HTML-encoded and the CMS is inconsistent about which
    // dash it uses, so normalise both before matching
    $key = html_entity_decode((string) $groupTitle, ENT_QUOTES, 'UTF-8');
    $key = str_replace(["\xE2\x80\x93", "\xE2\x80\x94"], '-', $key); // en / em dash
    $key = strtolower(trim(preg_replace('/\s*-\s*/', '-', preg_replace('/\s+/', ' ', $key))));

    if (!isset($levelColors[$key])) { return ''; }

    $bg = $levelColors[$key];
    return "--label-bg: {$bg}; --label-text: " . ebo_getContrastColor($bg) . ';';

}

/**
 * ----------------------------------------------------------------
 * Retrieve activity log (last 100 rows, for /endpoints/activity-log/)
 * Pattern from lote4kids l4k_getActivityLog()
 * ----------------------------------------------------------------
 */

function ebo_getActivityLog() {

    global $wpdb;
    $table = $wpdb->prefix . 'web_activity';
    $query = "	SELECT *
    			FROM $table
    			ORDER BY id DESC
    			LIMIT 100";

    $webActivity = $wpdb->get_results($query);
	$webActivityArr = array();

    foreach ($webActivity as $key => $value) {
		$webActivityArr[] = array(	'id' 			=> $value->id,
									'alert_code' 	=> $value->alert_code,
									'barcode' 		=> $value->barcode,
									'library_name' 	=> $value->library_name,
									'region_name' 	=> $value->region_name,
									'ip' 			=> $value->ip,
									'time' 			=> $value->time,
									'message' 		=> json_decode($value->data));
    }

    return $webActivityArr;

}

/**
 * ----------------------------------------------------------------
 * Mobile activity log for /endpoints/activity-log-mobile/ — the last 100
 * mobile_activity rows (read counterpart to /endpoints/record-mobile-activity/).
 * Mirrors ebo_getActivityLog() with the mobile-specific device fields; the
 * per-row `data` JSON is decoded into `message`. Pattern from lote4kids
 * l4k_getActivityLogMobile().
 * ----------------------------------------------------------------
 */

function ebo_getActivityLogMobile() {

    global $wpdb;
    $table = $wpdb->prefix . 'mobile_activity';
    $query = "	SELECT *
    			FROM $table
    			ORDER BY id DESC
    			LIMIT 100";

    $mobileActivity = $wpdb->get_results($query);
	$mobileActivityArr = array();

    foreach ($mobileActivity as $key => $value) {
			$mobileActivityArr[] = array(	'id' 			=> $value->id,
											'alert_code' 	=> $value->alert_code,
											'barcode' 		=> $value->barcode,
											'library_name' 	=> $value->library_name,
											'region_name' 	=> $value->region_name,
											'ip' 			=> $value->ip,
											'time' 			=> $value->time,
											'os_type' 		=> $value->os_type,
											'device_type' 	=> $value->device_type,
											'status' 		=> $value->status,
											'message' 		=> json_decode($value->data));
    }

    return $mobileActivityArr;

}

/**
 * ----------------------------------------------------------------
 * Retrieve the Staff Access page ID (pattern from lote4kids
 * l4k_getStaffAccessPageID) — its ACF fields drive the dashboard sidebar
 * ----------------------------------------------------------------
 */

function ebo_getStaffAccessPageID() {

    $page = get_page_by_path('staff-access');
    return $page ? $page->ID : 0;

}

/**
 * ----------------------------------------------------------------
 * Generate the next auto-incremented teacher barcode number (pattern
 * from lote4kids l4k_getNextTeacherBarcodeNumber): the highest
 * barcode_number among is_teacher rows + 1, zero-padded to 4 digits.
 * ----------------------------------------------------------------
 */

function ebo_getNextTeacherBarcodeNumber() {

    global $wpdb;
    $tableName = $wpdb->prefix . 'alternate_barcode';

    // get the highest barcode_number among all teacher rows
    $result = $wpdb->get_var(
        "SELECT barcode_number FROM $tableName WHERE is_teacher = 1 ORDER BY barcode_number DESC LIMIT 1"
    );

    $nextNumber = ($result !== null) ? intval($result) + 1 : 1; // no teacher rows yet — start from 1

    if ($nextNumber < 271) { $nextNumber = 271; } // enforce minimum starting number of 271 (same default as lote4kids)

    return str_pad($nextNumber, 4, '0', STR_PAD_LEFT); // pad with zeros to make it 4 digits

}

/**
 * ----------------------------------------------------------------
 * Get details of the teacher who's currently logged in — the
 * alternate_barcode row merged with the WP account/profile fields
 * (pattern from lote4kids l4k_getTeacherDetails)
 * ----------------------------------------------------------------
 */

function ebo_getTeacherDetails($barcode) {

    global $wpdb;
    $tableName = $wpdb->prefix . 'alternate_barcode';

    // get the row matching the given barcode
    $result = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM $tableName WHERE barcode = %s LIMIT 1",
            $barcode
        ),
        ARRAY_A
    );

    if ($result !== null) {
        $wpDetails = wp_get_current_user();
        $result['user_id']                  = $wpDetails->ID;
        $result['wp_name']                  = $wpDetails->display_name;
        $result['wp_email']                 = $wpDetails->user_email;
        $result['newsletter_subscription']  = get_user_meta($wpDetails->ID, 'newsletter_subscription', true);
        $result['school']                   = get_user_meta($wpDetails->ID, 'school', true);
        $result['country']                  = get_user_meta($wpDetails->ID, 'country', true);
        $result['state']                    = get_user_meta($wpDetails->ID, 'state', true);
        $result['phone']                    = get_user_meta($wpDetails->ID, 'phone', true);
        $result['currency']                 = get_user_meta($wpDetails->ID, 'currency', true);
        $result['member_since_nicename']    = date('F j, Y', strtotime($result['time']));
        $result['expiration_date_nicename'] = date('F j, Y', strtotime($result['expiration_date']));
        $result['last_login_nicename']      = date('F j, Y H:i:s T', strtotime(get_user_meta($wpDetails->ID, 'last_login', true)));
        return $result;
    }

    return;

}

/**
 * ----------------------------------------------------------------
 * Generate the next auto-incremented barcode number for a library's
 * barcode prefix (pattern from lote4kids l4k_getNextBarcodeNumber) —
 * used by the trial signup to mint a new trial barcode.
 * ----------------------------------------------------------------
 */

function ebo_getNextBarcodeNumber($barcodePrefix) {

    global $wpdb;
    $tableName = $wpdb->prefix . 'alternate_barcode';

    // check if the barcodePrefix exists and get the highest barcode_number
    $result = $wpdb->get_var($wpdb->prepare(
        "SELECT barcode_number FROM $tableName WHERE barcode_prefix = %s ORDER BY barcode_number DESC LIMIT 1",
        $barcodePrefix
    ));

    $nextNumber = ($result !== null) ? intval($result) + 1 : 1; // no rows for this prefix yet

    // 850 is the floor, not just the seed: a prefix whose existing numbers all sit
    // below it (legacy/imported rows, e.g. 0019) jumps straight to 0850 rather than
    // continuing from 0020. Above the floor it just increments (0855 -> 0856).
    // Same guard shape as ebo_getNextTeacherBarcodeNumber()'s 271 minimum.
    if ($nextNumber < 850) { $nextNumber = 850; }

    return str_pad($nextNumber, 4, '0', STR_PAD_LEFT); // pad with zeros to make it 4 digits

}

/**
 * ----------------------------------------------------------------
 * Trial checklist (pattern from lote4kids, trimmed to EBO content).
 * The activity keys tracked per trial barcode (alternate_barcode.data,
 * JSON of key => '0'/'1'), and the checklist items driven by the
 * library's onboarding_* ACF fields — only items with a text set
 * render, so each library controls its own checklist in the CMS.
 * ----------------------------------------------------------------
 */

function ebo_trialActivityKeys() {
    return ['phonics_book', 'phonics_guide', 'phonics_learning_journey', 'read_along', 'quiz', 'guided_reading', 'non_fiction', 'mobile', 'overview_video', 'staff_portal'];
}

function ebo_getTrialChecklistItems($libraryId) {

    $defs = [
        'phonics_book'   			=> 'onboarding_phonics_book',
        'phonics_guide'   			=> 'onboarding_phonics_guide',
        'phonics_learning_journey'  => 'onboarding_learning_journey',
        'read_along' 				=> 'onboarding_read_along',
        'quiz'       				=> 'onboarding_quiz',
        'guided_reading'       		=> 'onboarding_guided_reading',
        'non_fiction'       		=> 'onboarding_non_fiction',
        'mobile'     				=> 'onboarding_mobile',
        'overview_video'     		=> 'onboarding_overview_video',
        'staff_portal'     			=> 'onboarding_staff_portal_guide',
    ];

    $items = [];
    foreach ($defs as $action => $prefix) {
        $text = get_field("{$prefix}_text", $libraryId);
        if (!$text) { continue; } // unconfigured items don't render
        $items[$action] = [
            'text'   => $text,
            'link'   => (string) get_field("{$prefix}_link", $libraryId),
            'newtab' => (bool) get_field("{$prefix}_open_in_new_tab", $libraryId),
        ];
    }

    return $items;

}

/**
 * ----------------------------------------------------------------
 * The collection id(s) a book belongs to. Read-alongs don't carry the
 * collection meta themselves (it lives on the featured flipbook), so we
 * fall back to the siblings sharing the book's native_story.
 * ----------------------------------------------------------------
 */

function ebo_getBookCollectionIds($bookId) {

    $bookId = intval($bookId);
    if (!$bookId) { return []; }

    $own = (int) get_post_meta($bookId, 'book_details_collection', true);
    if ($own) { return [$own]; }

    $storyId = get_post_meta($bookId, 'native_story', true);
    if (!$storyId) { return []; }

    $collectionIds = [];
    $siblings = get_posts([
        'post_type'      => 'book',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => [['key' => 'native_story', 'value' => $storyId]],
    ]);
    foreach ($siblings as $sid) {
        $cid = (int) get_post_meta($sid, 'book_details_collection', true);
        if ($cid) { $collectionIds[] = $cid; }
    }

    return array_values(array_unique($collectionIds));

}

/**
 * ----------------------------------------------------------------
 * Ajax: Learning Dashboard content (pattern from lote4kids
 * l4k_getDashboardV2Content, trimmed to EBO — no feathers, streaks or
 * avatar). Everything is derived from web_activity 1062 rows (a story
 * viewed; the `embedded` type is a game/quiz) plus the member profile's
 * collections. The "collections" list excludes the current book's own
 * collection (posted as book_id).
 * ----------------------------------------------------------------
 */

function ebo_getLearningDashboardContent() {

    global $wpdb;
    $table   = $wpdb->prefix . 'web_activity';
    $barcode = isset($_POST['barcode']) ? sanitize_text_field($_POST['barcode']) : '';
    $bookId  = isset($_POST['book_id']) ? intval($_POST['book_id']) : 0;

    if (!$barcode) { wp_send_json(['status' => 0, 'message' => 'No barcode provided']); }

    // ── All-time tiles: books (non-embedded views), quizzes (embedded views —
    //    games/quizzes are `embedded` books), activities (1060 events from the
    //    Related Activities clicks) ──────────────────────────────────────────
    $allTimeBooks = intval($wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE barcode = %s AND alert_code = 1062 AND data NOT LIKE %s",
        $barcode, '%"Type":"embedded"%'
    )));

    $allTimeQuizzes = intval($wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE barcode = %s AND alert_code = 1062 AND data LIKE %s",
        $barcode, '%"Type":"embedded"%'
    )));

    $allTimeActivities = intval($wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE barcode = %s AND alert_code = 1060",
        $barcode
    )));

    // ── Viewed books (newest first) → recent stories + viewed story set ──
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT data FROM {$table} WHERE barcode = %s AND alert_code = 1062 ORDER BY id DESC",
        $barcode
    ));

    $recentStories       = [];
    $seenStoryKeys       = []; // dedupe by STORY (a flipbook + its read-along are one story)
    $viewedStoryIds      = []; // native_story id => true, for the playlist progress

    foreach ($rows as $row) {
        $msg     = json_decode((string) $row->data, true);
        $viewId  = isset($msg['Story ID']) ? intval($msg['Story ID']) : 0;
        if (!$viewId) { continue; }

        $storyId = get_post_meta($viewId, 'native_story', true);
        if ($storyId) { $viewedStoryIds[intval($storyId)] = true; }

        $storyKey = $storyId ? 's' . intval($storyId) : 'b' . $viewId;
        if (isset($seenStoryKeys[$storyKey]) || count($recentStories) >= 5) { continue; }
        $seenStoryKeys[$storyKey] = true;

        if (get_post_status($viewId) !== 'publish') { continue; }

        $collectionIds = ebo_getBookCollectionIds($viewId);
        $collLabel     = $collectionIds
            ? (get_field('display_title', $collectionIds[0]) ?: get_the_title($collectionIds[0]))
            : '';

        $recentStories[] = [
            'title'      => $storyId ? get_the_title($storyId) : get_the_title($viewId),
            'url'        => get_permalink($viewId),
            'image'      => get_post_meta($viewId, 'book_image_url', true),
            'collection' => $collLabel,
        ];
    }

    // ── Profile collections (drive both playlists progress + the explore grid) ──
    $libraryId   = !empty($_SESSION['library_id']) ? intval($_SESSION['library_id']) : 0;
    $profileId   = $libraryId ? get_field('profile', $libraryId) : 0;
    $collections = $profileId ? (array) get_field('collections', $profileId) : [];

    // ── Playlists progress: viewed stories per playlist of the profile's collections ──
    $playlistProgress = [];

    foreach ($collections as $c) {
        $cid = is_object($c) ? $c->ID : intval($c);
        if (!$cid) { continue; }

        $collTitle = get_field('display_title', $cid) ?: get_the_title($cid);

        $playlistIds = get_posts([
            'post_type'      => 'playlist',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => [['key' => 'collection', 'value' => $cid]],
        ]);

        foreach ($playlistIds as $pid) {
            $gid = (int) get_field('grouping', $pid);
            if (!$gid) { continue; }

            // count by STORY, not book id — the resolver picks one read-along
            // per story at random, and AU/US variants share the story
            $plStoryIds = [];
            foreach (ebo_getPlaylistReadAlongBookIds($cid, $gid) as $plBookId) {
                $s = get_post_meta($plBookId, 'native_story', true);
                if ($s) { $plStoryIds[intval($s)] = true; }
            }
            if (!$plStoryIds) { continue; }

            $viewed = 0;
            foreach (array_keys($plStoryIds) as $sid) {
                if (isset($viewedStoryIds[$sid])) { $viewed++; }
            }

            $playlistProgress[] = [
                'label'     => $collTitle . ' – ' . (get_field('display_title', $pid) ?: get_the_title($pid)),
                'permalink' => get_permalink($pid),
                'total'     => count($plStoryIds),
                'viewed'    => $viewed,
            ];
        }
    }

    // started playlists first, then by name, so progress is what greets the eye
    usort($playlistProgress, function ($a, $b) {
        return [$b['viewed'] > 0, $b['viewed']] <=> [$a['viewed'] > 0, $a['viewed']];
    });

    // ── Collections grid: the profile's collections EXCEPT the current book's ──
    $currentCollectionIds = $bookId ? ebo_getBookCollectionIds($bookId) : [];
    $exploreCollections   = [];

    foreach ($collections as $c) {
        $cid = is_object($c) ? $c->ID : intval($c);
        if (!$cid || in_array($cid, $currentCollectionIds, true)) { continue; }

        $exploreCollections[] = [
            'name'  => get_field('display_title', $cid) ?: get_the_title($cid),
            'image' => (string) get_field('main_image', $cid),
            'url'   => get_field('link_out', $cid) ?: get_permalink($cid),
        ];
    }

    // ── Response ───────────────────────────────────────────────────
    wp_send_json([
        'status' => 1,
        'dashboardContentArr' => [
            'countBooks'         => $allTimeBooks,
            'countQuizzes'       => $allTimeQuizzes,
            'countActivities'    => $allTimeActivities,
            'totalTimeEstimate'  => $allTimeBooks * 5, // assuming ~5 minutes per book
            'recentStories'      => $recentStories,
            'playlists'          => $playlistProgress,
            'exploreCollections' => $exploreCollections,
            'memberHomeUrl'      => home_url('/member-home'),
        ],
    ]);

}

/**
 * ----------------------------------------------------------------
 * Ajax: check if the logged-in barcode is a trial (a non-teacher row in
 * alternate_barcode). While here, auto-tick checklist activities implied
 * by the page being viewed (pattern from l4k_checkIfBarcodeIsTrial,
 * mapped to EBO book types). Responds { status, data } where data is
 * the activity map used to check the boxes client-side.
 * ----------------------------------------------------------------
 */

function ebo_checkIfBarcodeIsTrial() {

    global $wpdb;
    $table = $wpdb->prefix . 'alternate_barcode';

    $barcode = isset($_POST['barcode']) ? sanitize_text_field($_POST['barcode']) : '';
    $pageId  = isset($_POST['page_id']) ? intval($_POST['page_id']) : 0;

    $row = $barcode ? $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE barcode = %s AND is_teacher = 0",
        $barcode
    )) : null;

    if (!$row) { wp_send_json(['status' => 0, 'message' => 'Not a trial barcode.']); }

    $activities = json_decode((string) $row->data, true);
    if (!is_array($activities)) { $activities = []; }
    // seed defaults + drop keys that are no longer tracked (renamed checklists)
    $keys       = ebo_trialActivityKeys();
    $activities = array_merge(array_fill_keys($keys, '0'), array_intersect_key($activities, array_flip($keys)));

    $doUpdate = false;
    $tick = function ($key) use (&$activities, &$doUpdate) {
        if ($activities[$key] !== '1') { $activities[$key] = '1'; $doUpdate = true; }
    };

    // viewing a book: read-alongs tick read_along; any book belonging to a
    // "Phonics…" collection ticks phonics_book
    if ($pageId && get_post_type($pageId) === 'book') {

        if (get_field('book_type', $pageId) === 'read_along') { $tick('read_along'); }

        foreach (ebo_getBookCollectionIds($pageId) as $cid) {
            if (stripos((string) get_the_title($cid), 'phonics') !== false) {
                $tick('phonics_book');
                break;
            }
        }

    }

    // a playlist plays read-along videos
    if ($pageId && get_post_type($pageId) === 'playlist') {
        $tick('read_along');
    }

    // the mobile app page — /app-download (or the Mobile App template page)
    if ($pageId && (get_post_field('post_name', $pageId) === 'app-download'
        || get_page_template_slug($pageId) === 'page-templates/page-mobile-app.php')) {
        $tick('mobile');
    }

    // quiz (sidebar quiz popup) and guided_reading (collection Guide button)
    // are ticked client-side via ebo_updateTrialActivityStatus — see main.js

    if ($doUpdate) {
        $wpdb->update($table, ['data' => json_encode($activities)], ['barcode' => $barcode]);
    }

    wp_send_json(['status' => 1, 'data' => $activities]);

}

/**
 * ----------------------------------------------------------------
 * Saved-book lists — favorites / for_later (Want to Read), pattern from
 * lote4kids but keyed by COLLECTION instead of language: each saved entry
 * is { book_id, collection }. Storage is the characters table (one row per
 * session ownerID; see functions-update.php).
 * ----------------------------------------------------------------
 */

function ebo_getCharacterBookList($column) {

    $allowed = ['favorites', 'for_later'];
    if (!in_array($column, $allowed, true)) { return []; }

    $ownerId = isset($_SESSION['ownerID']) ? intval($_SESSION['ownerID']) : 0;
    if (!$ownerId) { return []; }

    return ebo_readCharacterBookColumn($ownerId, $column);

}

function ebo_isBookInCharacterList($bookId, $column) {

    $bookId = intval($bookId);

    foreach (ebo_getCharacterBookList($column) as $item) {
        if (isset($item['book_id']) && intval($item['book_id']) === $bookId) {
            return true;
        }
    }

    return false;

}

/**
 * ----------------------------------------------------------------
 * Marked-books data for a collection page (pattern from
 * l4k_getLanguageMarkedBooksData, with collection replacing language).
 * Bundles everything single-collection.php needs to render the
 * "My Favorites" playlist card and the heart/star icons in their
 * saved state, so the template itself can stay HTML-only.
 *
 *  favCardShow           bool   show the My Favorites card (this collection has favorites)
 *  favKeys               int[]  ids to match a book-item by (its book id OR its native-story group)
 *  favStackImages        str[]  stacked card thumbnails: most recent first, capped at 3 (same as the playlist cards)
 *  markedFavoriteBookIds map    book_id => true for every favorited book (any collection)
 *  markedForLaterBookIds map    book_id => true for every want-to-read book (any collection)
 * ----------------------------------------------------------------
 */
function ebo_getCollectionMarkedBooksData($collectionId) {

    $data = [
        'favCardShow'           => false,
        'favKeys'               => [],
        'favStackImages'        => [],
        'markedFavoriteBookIds' => [],
        'markedForLaterBookIds' => [],
    ];

    // skipped entirely when the heart isn't rendering — an empty list leaves
    // favCardShow false and every favorites key below empty, so the My Favorites
    // card and the marked states drop out with it
    $favorites = ebo_isFeatureEnabled('FAVORITES') ? ebo_getCharacterBookList('favorites') : [];

    // My Favorites card — built from this collection's favorites only.
    // Thumbnail stack is the most recently favorited books for this collection.
    $favCardImages = []; // covers, oldest -> newest
    foreach ($favorites as $f) {
        if (isset($f['collection']) && intval($f['collection']) === intval($collectionId) && !empty($f['book_id'])) {
            $favBookId           = intval($f['book_id']);
            $data['favCardShow'] = true;
            $favCardImages[]     = get_post_meta($favBookId, 'book_image_url', true);
            // match the grid card by the favorited book itself OR its story group
            // (so favoriting a read-along variant still matches its flipbook card)
            $data['favKeys'][]   = $favBookId;
            $favStoryId          = get_post_meta($favBookId, 'native_story', true);
            if ($favStoryId) { $data['favKeys'][] = intval($favStoryId); }
        }
    }
    $data['favKeys']        = array_values(array_unique($data['favKeys']));
    $data['favStackImages'] = array_slice(array_reverse(array_filter($favCardImages)), 0, 3);

    // Books already marked by this member — looked up per book in the grid
    // to render the heart/star icons in their permanent "marked" state on load.
    foreach ($favorites as $mf) {
        if (!empty($mf['book_id'])) { $data['markedFavoriteBookIds'][intval($mf['book_id'])] = true; }
    }
    // skipped entirely when the star isn't rendering
    if (ebo_isFeatureEnabled('MARK_WANT_TO_READ')) {
        foreach (ebo_getCharacterBookList('for_later') as $ml) {
            if (!empty($ml['book_id'])) { $data['markedForLaterBookIds'][intval($ml['book_id'])] = true; }
        }
    }

    return $data;

}

/**
 * ----------------------------------------------------------------
 * URL of the page using the Want to Read / Favorites template
 * (pattern from lote4kids l4k_getWantToReadPageURL)
 * ----------------------------------------------------------------
 */

function ebo_getBookListPageURL($template) {

    static $urls = [];
    if (isset($urls[$template])) { return $urls[$template]; }

    $pages = get_posts([
        'post_type'      => 'page',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_key'       => '_wp_page_template',
        'meta_value'     => "page-templates/{$template}",
        'no_found_rows'  => true,
    ]);

    return ($urls[$template] = $pages ? get_permalink($pages[0]) : '');

}

function ebo_getWantToReadPageURL() { return ebo_getBookListPageURL('page-want-to-read.php'); }
function ebo_getFavoritesPageURL()  { return ebo_getBookListPageURL('page-favorites.php'); }

/**
 * URL of the Member Home page — where the "Books" nav item points, so it's the
 * right destination for any "go and find something to read" call to action.
 * Located by template (slug-independent) by the helper above.
 */
function ebo_getMemberHomePageURL() {

    $url = ebo_getBookListPageURL('page-member-home.php');
    return $url ?: home_url('/');

}

/**
 * ----------------------------------------------------------------
 * Resolve a saved book to its PLAYABLE version: the book itself when it has
 * a Vimeo source, otherwise its read-along sibling (EBO's cards save the
 * featured flipbook, whose video lives on the read_along sharing its
 * native_story). Returns the playable book id, or 0 when the story has no
 * video at all (e.g. a game or PDF-only book).
 * ----------------------------------------------------------------
 */

function ebo_resolvePlayableBook($bookId) {

    $bookId = intval($bookId);
    if (!$bookId || get_post_status($bookId) !== 'publish') { return 0; }

    $v = ebo_parseVimeoUrl(get_field('video_source', $bookId));
    if (!empty($v[0])) { return $bookId; }

    $storyId = get_post_meta($bookId, 'native_story', true);
    if (!$storyId) { return 0; }

    $siblings = get_posts([
        'post_type'      => 'book',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_query'     => [
            'relation' => 'AND',
            ['key' => 'native_story', 'value' => $storyId],
            ['key' => 'book_type',    'value' => 'read_along'],
        ],
    ]);

    if (!$siblings) { return 0; }

    $v = ebo_parseVimeoUrl(get_field('video_source', $siblings[0]));
    return !empty($v[0]) ? intval($siblings[0]) : 0;

}

/**
 * ----------------------------------------------------------------
 * Video rows for the Want to Read / Favorites pages: the member's saved
 * books, resolved to their playable (read-along) versions, in saved order
 * clustered by collection — collections keep their first-saved order, books
 * keep their saved order within each collection (mirrors the toolbox list).
 * Same row shape as ebo_getPlaylistBooks() so playlist.js can be reused,
 * plus a `collection` label (the lists mix collections, so each sidebar
 * row names its own).
 * ----------------------------------------------------------------
 */

function ebo_getVideosFromWantToRead() { return ebo_getVideosFromCharacterList('for_later'); }
function ebo_getVideosFromFavorites()  { return ebo_getVideosFromCharacterList('favorites'); }

function ebo_getVideosFromCharacterList($column) {

    // memoise per request: this runs for the localized JS data (enqueue) and
    // again for the server-rendered template
    static $cache = [];
    if (isset($cache[$column])) { return $cache[$column]; }

    $books = [];
    $seen  = []; // resolved id => true (a flipbook + its read-along resolve to the same video)

    foreach (ebo_getCharacterBookList($column) as $entry) {

        $savedId = isset($entry['book_id']) ? intval($entry['book_id']) : 0;
        $id      = $savedId ? ebo_resolvePlayableBook($savedId) : 0;
        if (!$id || isset($seen[$id])) { continue; } // saved item isn't a video
        $seen[$id] = true;

        $v            = ebo_parseVimeoUrl(get_field('video_source', $id));
        $story        = get_post_meta($id, 'native_story', true);
        $collectionId = isset($entry['collection']) ? intval($entry['collection']) : 0;
        if (!$collectionId) { $collectionId = (int) get_post_meta($savedId, 'book_details_collection', true); }

        $books[] = [
            'id'            => $id,
            // the entry actually stored in wp_characters — usually the flipbook,
            // not the read-along resolved above. Every mutation of the saved list
            // (un-favorite, watched-removal) has to target THIS id, or the
            // remove handler finds nothing to filter out.
            'saved_id'      => $savedId,
            'title'         => $story ? get_the_title($story) : get_the_title($id),
            'post_title'    => get_the_title($id),
            'permalink'     => get_permalink($id),
            'image'         => get_post_meta($id, 'book_image_url', true),
            'vimeo_id'      => $v[0],
            'vimeo_hash'    => $v[1] ?? '',
            'author'        => (string) get_post_meta($id, 'details_author', true),
            'description'   => (string) get_post_meta($id, 'details_description', true),
            'date'          => get_the_date('M j, Y', $id),
            'copy_url'      => ebo_generateQuickCopyLink($id),
            'collection_id' => $collectionId,
            'collection'    => $collectionId ? (get_field('display_title', $collectionId) ?: get_the_title($collectionId)) : '',
        ];

    }

    // cluster same-collection videos together, keeping saved order within each
    $byCollection = [];
    foreach ($books as $row) { $byCollection[$row['collection_id']][] = $row; }
    $books = $byCollection ? array_merge(...array_values($byCollection)) : [];

    return ($cache[$column] = $books);

}

/**
 * ----------------------------------------------------------------
 * The member's favorites keyed by the video they play: [ playable book id =>
 * saved favorite book id ]. The list pages swap videos client-side, so the
 * Mark as Favorite button needs the whole set up front rather than one lookup
 * per book — and it needs both ids: the playable one to recognise what is
 * playing, the saved one to remove the right entry.
 * ----------------------------------------------------------------
 */

function ebo_getFavoritePlayableMap() {

    static $map = null;
    if ($map !== null) { return $map; }

    $map = [];

    foreach (ebo_getCharacterBookList('favorites') as $entry) {

        $savedId = isset($entry['book_id']) ? intval($entry['book_id']) : 0;
        if (!$savedId) { continue; }

        $playableId = ebo_resolvePlayableBook($savedId);
        if (!$playableId || isset($map[$playableId])) { continue; } // not a video, or already mapped

        $map[$playableId] = $savedId;

    }

    return $map;

}

/**
 * ----------------------------------------------------------------
 * Get the comments for a book (or any post) in the mobile app shape.
 * Returns a flat array; empty array when there are none.
 * ----------------------------------------------------------------
 */

function ebo_getComments($postId) {

    $comments = get_comments([
        'post_id' => (int) $postId,
    ]);

    $output = [];

    foreach ($comments as $comment) {

        $library = get_comment_meta($comment->comment_ID, 'comment_library', true);

        $output[] = [
            'comment_ID'      => (int) $comment->comment_ID,
            'author'          => $comment->comment_author,
            'content'         => $comment->comment_content,
            'date'            => $comment->comment_date,
            'parent'          => (int) $comment->comment_parent,
            'comment_library' => $library ?: '',
        ];
    }

    return $output;
}


/**
 * ----------------------------------------------------------------
 * The mobile app's announcement for one device (ported from lote4kids
 * l4k_getMobileAppNotification). The announcement copy itself is a single CMS
 * field — Main Settings > Mobile Settings > Mobile Announcement — so every
 * device gets the same text; the per-device row only carries whether this
 * device has already been shown it.
 *
 * First contact from a device creates its row, then re-selects by the lookup
 * keys rather than trusting insert_id: a concurrent first request for the same
 * library+device turns our INSERT IGNORE into a no-op, and insert_id would be 0.
 *
 * is_latest_notif_shown is only ever written as 0 here, exactly as in lote4kids
 * — nothing on the web side flips it to 1. The app owns that flag.
 * ----------------------------------------------------------------
 */

function ebo_getMobileAppNotification($library_name, $device_id, $os_type, $device_type) {

    global $wpdb;
    $table = ebo_mobileNotificationTable();

    $result = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE library_name = %s AND device_id = %s",
        $library_name,
        $device_id
    ));

    if (is_null($result)) {

        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$table}
                (library_name, device_id, os_type, device_type, is_latest_notif_shown)
             VALUES (%s, %s, %s, %s, 0)",
            $library_name,
            $device_id,
            $os_type,
            $device_type
        ));

        $result = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE library_name = %s AND device_id = %s",
            $library_name,
            $device_id
        ));

    }

    $notification = get_field('mobile_announcement', 'option');

    // the row can still be missing if the insert itself failed (e.g. the table
    // is absent) — answer with the announcement anyway rather than blocking the app
    if (is_null($result)) {
        return [
            'library_name'          => $library_name,
            'device_id'             => $device_id,
            'is_latest_notif_shown' => 0,
            'notification'          => $notification ?: null,
        ];
    }

    return [
        'library_name'          => $result->library_name,
        'device_id'             => $result->device_id,
        'is_latest_notif_shown' => $result->is_latest_notif_shown,
        'notification'          => $notification ?: null,
    ];

}

/**
 * ----------------------------------------------------------------
 * Mobile app store versions (Mobile Settings options page).
 *
 * Shared by /endpoints/mobile-app-version/ and the legacy
 * /wp-json/v2/mobile/versions route (see functions-redirect.php), so the
 * two can never drift apart. Not cached — it's two option reads and the
 * app polls it on launch to decide whether to prompt for an update.
 * ----------------------------------------------------------------
 */

function ebo_getMobileAppVersions() {

    return [
        'android' => [
            'current_play_store_version_code' => get_field('android_version_code', 'option'),
            'current_play_store_version_name' => get_field('android_version_name', 'option'),
        ],
        'ios' => [
            'current_app_store_version' => get_field('ios_store_version', 'option'),
            'current_app_store_build'   => get_field('ios_store_build', 'option'),
        ],
    ];

}

/**
 * ----------------------------------------------------------------
 * Which set of staff collateral does this library get?
 * ----------------------------------------------------------------
 * The Staff Access page carries two versions of the promotion kits and
 * the MARC records -- an AU set and a US one. AU, NZ_EPIC, UK and UK_DL
 * share the AU collateral; every other region takes the US set.
 *
 * Falling to US when there is no region to read is deliberate, not an
 * oversight: an administrator has no library attached at all, and three
 * libraries carry an empty region. "Everything else is US" covers them.
 *
 * Takes whatever ACF returns for a library reference -- an id, a WP_Post
 * or a single-item array -- because the callers differ.
 */

function ebo_usesAUCollateral($libraryID): bool {

    if (is_array($libraryID))          { $libraryID = reset($libraryID); }
    if ($libraryID instanceof WP_Post) { $libraryID = $libraryID->ID; }

    $libraryID = (int) $libraryID;
    if ($libraryID <= 0) { return false; }

    $region = strtoupper(trim((string) get_field('library_group_region', $libraryID)));

    return in_array($region, ['AU', 'NZ_EPIC', 'UK', 'UK_DL'], true);

}

/**
 * ----------------------------------------------------------------
 * Get the ID of the "Staff Portal Popup" WPForms form
 * ----------------------------------------------------------------
 * Ported from LOTE4Kids (l4k_getStaffPortalPopupFormID). The post-login popup's
 * own form -- separate from the dashboard sidebar's "Staff Sidebar Feedback Form"
 * (Staff Access > Feedback Form) so the two can ask different things, and so both
 * can sit on the page at once: WPForms scopes field ids by form id, so one form
 * rendered twice duplicates every id, while two forms never collide.
 *
 * Looked up by title rather than a stored id, so it needs no ACF field and no
 * per-environment constant. get('') returns an ARRAY of posts even for a single
 * match, so the first one is taken.
 * ----------------------------------------------------------------
 */

function ebo_getStaffPortalPopupFormID() {

    if (!function_exists('wpforms')) { return false; }

    $forms = wpforms()->form->get('', ['title' => 'Staff Portal Popup']);

    if (!is_array($forms) || !$forms) { return false; }

    $form = reset($forms);

    return isset($form->ID) ? (int) $form->ID : false;

}

/**
 * ----------------------------------------------------------------
 * The WPForms form id behind the post-login feedback popup
 * ----------------------------------------------------------------
 * Returns 0 when the form is missing or WPForms is inactive, which both the
 * gate below and the template part read as "nothing to show" -- and, because
 * the gate checks this before marking the login log, a missing form costs the
 * reader nothing rather than silently spending their cycle.
 * ----------------------------------------------------------------
 */

function ebo_getLoginFeedbackFormID(): int {

    if (!function_exists('wpforms_display') || !function_exists('wpforms')) { return 0; }

    return intval(ebo_getStaffPortalPopupFormID());

}

/**
 * ----------------------------------------------------------------
 * Should the post-login feedback popup open for this visitor?
 * ----------------------------------------------------------------
 * Ported from LOTE4Kids (l4k_showLoginFeedbackPopup). One static-cached answer per
 * request, so the enqueue in ebo_loadScripts() and the footer part agree no matter
 * which of them asks first.
 *
 * Subscribers only -- the role every teacher/staff account is created as.
 * Administrators are deliberately out.
 *
 * Shown on every EBO_LOGIN_FEEDBACK_EVERY-th login (5th, 10th, 15th ...), counted
 * from the login_log field itself -- there is no separate flag, so the log cannot
 * fall out of step with what the reader was actually shown. Once they submit either
 * feedback form the asking stops for good (ebo_flagLoginLogFeedbackSubmitted).
 *
 * The write inside a retrieval function is deliberate: marking the newest line is
 * what makes this one-shot, so a refresh cannot reopen the popup and the next count
 * starts from this login.
 * ----------------------------------------------------------------
 */

function ebo_showLoginFeedbackPopup(): bool {

    static $show = null;
    if ($show !== null) { return $show; }

    if (!ebo_isFeatureEnabled('STAFF_FEEDBACK')) { return ($show = false); }

    if (is_admin() || !is_user_logged_in()) { return ($show = false); }

    $user = wp_get_current_user();
    if (!in_array('subscriber', (array) $user->roles, true)) { return ($show = false); }

    if (!function_exists('get_field')) { return ($show = false); }

    $lines = preg_split('/\R/', trim((string) get_field('login_log', 'user_' . $user->ID)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

    // one `submitted` line anywhere in the log and this subscriber is done being asked
    foreach ($lines as $line) {
        if (strpos($line, EBO_LOGIN_FEEDBACK_SUBMITTED) !== false) { return ($show = false); }
    }

    /* Count logins since the popup was last shown, stopping at the first marked line,
       rather than testing the total against a multiple of N: EBO_LOGIN_LOG_MAX trims the
       tail, so a saturated log would sit on a multiple of 5 for good, and a log trimmed
       mid-cycle would silently shift which login counts as the fifth. */
    $since = 0;
    foreach ($lines as $line) {
        if (strpos($line, EBO_LOGIN_FEEDBACK_SHOWN) !== false) { break; }
        $since++;
    }

    if ($since < EBO_LOGIN_FEEDBACK_EVERY) { return ($show = false); }

    // no form to draw means no popup -- checked BEFORE the marker goes in
    if (!ebo_getLoginFeedbackFormID()) { return ($show = false); }

    ebo_appendLoginLogMarker($user->ID, EBO_LOGIN_FEEDBACK_SHOWN);

    return ($show = true);

}

/**
 * ----------------------------------------------------------------
 * Staff Announcement (Main Settings CMS)
 * ----------------------------------------------------------------
 * Ported from LOTE4Kids (l4k_getStaffAnnouncement). The `main_text` WYSIWYG under
 * Main Settings, shown as a popup on the front end to anyone signed in to WordPress
 * as a subscriber or an administrator -- library staff and us. It is deliberately
 * NOT tied to the $_SESSION barcode login members use: a member browsing with a
 * barcode is not a WP user and never sees it.
 *
 * Returns '' whenever the popup should not render, so the one call answers both
 * "should I enqueue the script" and "should I output the markup". Resolved once per
 * request. is_admin() guards the CMS itself.
 * ----------------------------------------------------------------
 */

function ebo_getStaffAnnouncement(): string {

    static $announcement = null;
    if ($announcement !== null) { return $announcement; }

    if (is_admin() || !is_user_logged_in()) { return ($announcement = ''); }

    $user = wp_get_current_user();

    if (!array_intersect(['subscriber', 'administrator'], (array) $user->roles)) {
        return ($announcement = '');
    }

    $text = get_field('main_text', 'option');

    /* An empty editor still stores markup -- "<p></p>", or a stray &nbsp; -- and an
       empty popup is worse than none, so test what the reader would actually see.
       Entities are decoded first because wp_strip_all_tags() leaves "&nbsp;" as six
       literal characters that trim() would not remove. */
    $plain = html_entity_decode(wp_strip_all_tags((string) $text, true), ENT_QUOTES, 'UTF-8');

    if (preg_replace('/[\s\x{00A0}]+/u', '', $plain) === '') { return ($announcement = ''); }

    return ($announcement = (string) $text);

}

/**
 * ----------------------------------------------------------------
 * UpdraftPlus's backups of this site, for STP Studio (the
 * /endpoints/updraft-backups/ endpoint): what each backup has in it, how
 * big it is and where it's kept, plus the schedule and how the last run
 * went. Pattern from lote4kids l4k_getUpdraftBackups(): Studio reads both
 * sites the same way, so keep the two shapes identical.
 *
 * Read from UpdraftPlus's own options, through its own history class when
 * it's loaded (that's what its Existing Backups tab shows), so nothing
 * here depends on the plugin's internals beyond the stored shape:
 * each history entry is keyed by its timestamp, and has a filename (or a
 * list of them, when a part is split) per part: db, plugins, themes,
 * uploads, others, wpcore, …, with "{part}-size", "{part}1-size", … for
 * each file's size.
 *
 * Deliberately left out: file names and paths, download links and
 * anything about the remote storage's settings. The endpoint is
 * secret-protected, but none of that is needed to show the list.
 * ----------------------------------------------------------------
 */
function ebo_getUpdraftBackups() {

    global $updraftplus;

    $history = class_exists('UpdraftPlus_Backup_History')
        ? UpdraftPlus_Backup_History::get_history()
        : get_option('updraft_backup_history', []);
    if (!is_array($history)) { $history = []; }
    krsort($history); // newest first

    $backups = [];
    foreach ($history as $timestamp => $entry) {
        if (!is_array($entry)) { continue; }

        $parts = [];
        foreach ($entry as $key => $files) {
            // a part is a key holding backup file names: "backup_…-db.gz", or a list of zips
            $list = is_array($files) ? array_values($files) : [$files];
            if (!$list || array_filter($list, function ($f) { return !is_string($f) || strpos($f, 'backup_') !== 0; })) { continue; }

            $size = 0;
            foreach (array_keys($list) as $i) {
                $size += (int) ($entry[$key . ($i ? $i : '') . '-size'] ?? 0);
            }
            $parts[$key] = ['files' => count($list), 'size' => $size];
        }
        if (!$parts) { continue; }

        // where it was sent: one storage method or a list; "none"/"" means it stayed on the server
        $services = array_values(array_filter((array) ($entry['service'] ?? []), function ($s) {
            return is_string($s) && $s !== '' && $s !== 'none';
        }));

        $backups[] = [
            'id'       => (string) ($entry['nonce'] ?? $timestamp),
            'at'       => gmdate('c', (int) $timestamp),
            'label'    => isset($entry['label']) ? (string) $entry['label'] : null,
            'auto'     => !empty($entry['autobackup']), // taken before an update, not on the schedule
            'parts'    => $parts,
            'size'     => array_sum(array_column($parts, 'size')),
            'storedIn' => $services ?: ['server'],
            'version'  => $entry['created_by_version'] ?? null,
        ];
    }

    // the last run, including one that failed (a failed run isn't in the history)
    $last    = get_option('updraft_last_backup', []);
    $lastRun = null;
    if (is_array($last) && !empty($last['backup_time'])) {
        $errors = [];
        foreach ((array) ($last['errors'] ?? []) as $err) {
            $msg = is_array($err) ? ($err['message'] ?? '') : $err;
            // no server paths in what leaves the site
            if (is_string($msg) && $msg !== '') { $errors[] = str_replace(ABSPATH, '', wp_strip_all_tags($msg)); }
        }
        $lastRun = [
            'at'      => gmdate('c', (int) $last['backup_time']),
            'id'      => $last['backup_nonce'] ?? null,
            'success' => !empty($last['success']),
            'errors'  => $errors,
        ];
    }

    $next = function ($hook) {
        $ts = wp_next_scheduled($hook);
        return $ts ? gmdate('c', $ts) : null;
    };

    return [
        'site'        => home_url('/'),
        'generatedAt' => gmdate('c'),
        'plugin'      => [
            'active'  => isset($updraftplus) && is_object($updraftplus),
            'version' => (isset($updraftplus) && is_object($updraftplus) && isset($updraftplus->version)) ? $updraftplus->version : null,
        ],
        // "manual" means no schedule; the retain numbers are how many backups UpdraftPlus keeps
        'schedule'    => [
            'files'    => ['every' => get_option('updraft_interval', 'manual'), 'keep' => (int) get_option('updraft_retain', 0), 'next' => $next('updraft_backup')],
            'database' => ['every' => get_option('updraft_interval_database', 'manual'), 'keep' => (int) get_option('updraft_retain_db', 0), 'next' => $next('updraft_backup_database')],
        ],
        'lastRun'     => $lastRun,
        'count'       => count($backups),
        'size'        => array_sum(array_column($backups, 'size')),
        'backups'     => $backups,
    ];
}

/**
 * ----------------------------------------------------------------
 * Book picks (member home): one random book from each of the profile's
 * collections, to try something new. Collections that only link elsewhere
 * (link_out -- Learning Journey) are skipped. A pick comes from the books
 * the collection's own page shows (its configured Groups), and never a
 * Coming Soon or outbound-link book, or one without a cover, and never a
 * story already picked from another collection.
 * Portrait and landscape covers mix freely: each card shows its cover at
 * its own shape, the card's full width (member-home.css).
 * Drawn fresh on every load from ebo_getBooksByCollection()'s cached lists,
 * so it costs no queries of its own once those are warm.
 *
 * @return array  [ [ title, image_url, url, collection, collection_bg ], ... ]
 * ----------------------------------------------------------------
 */
function ebo_getBookPicks($collections) {

    $picks = [];
    $taken = [];   // stories already picked: the same story can sit in two collections (Auslan + Picture Books)
    $key   = function ($b) { return !empty($b['story_id']) ? 's' . (int) $b['story_id'] : 't' . strtolower(trim($b['title'])); };
    foreach ((array) $collections as $c) {
        $cid = is_object($c) ? (int) $c->ID : (int) $c;
        if (!$cid || get_field('link_out', $cid)) { continue; }

        $groups = array_map('intval', (array) get_field('groups', $cid));
        $books  = array_values(array_filter(ebo_getBooksByCollection($cid), function ($b) use ($groups, $taken, $key) {
            return !empty($b['image_url'])
                && !in_array($b['book_type'], ['coming_soon', 'link'], true)
                && (!$groups || in_array((int) $b['group_id'], $groups, true))
                && !isset($taken[$key($b)]);
        }));
        if (!$books) { continue; }

        $b = $books[array_rand($books)];
        $taken[$key($b)] = true;
        $picks[] = [
            'title'         => html_entity_decode($b['title'], ENT_QUOTES, 'UTF-8'),
            'image_url'     => ebo_forceHttps($b['image_url']),
            'url'           => $b['permalink'],
            'collection'    => html_entity_decode(get_field('display_title', $cid) ?: get_the_title($cid), ENT_QUOTES, 'UTF-8'),
            'collection_bg' => (string) get_field('background_color', $cid),
        ];
    }
    return $picks;
}

/**
 * ----------------------------------------------------------------
 * Continue Reading (member home): the books this member has already
 * opened, most recent first. Read from the 1062 "book view" events
 * single-book.php / single-playlist.php / book.js log in web_activity,
 * by the session's barcode -- the same "member" Learning Journey
 * progress is kept for (a library barcode is shared by everyone who
 * signs in with it; a teacher's is their own). Web reading only: the
 * app's mobile_activity isn't counted.
 *
 * A story read as a flipbook and as a read-along shows once, as the
 * version read last. Books since unpublished, Coming Soon or
 * outbound-link books, and ones without a cover are left out. Not
 * cached: it changes with every book opened, and it's one indexed
 * query (barcode + time) over the member's latest events.
 *
 * @return array  [ [ title, image_url, url, collection, collection_bg ], ... ]
 *                (the same shape as ebo_getBookPicks(), for the same cards)
 * ----------------------------------------------------------------
 */
function ebo_getContinueReading($barcode, $limit = 6) {

    global $wpdb;
    $barcode = strtoupper(trim((string) $barcode));
    if ($barcode === '') { return []; }

    // the latest 500 events are plenty to find six different books
    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT data FROM {$wpdb->prefix}web_activity
          WHERE barcode = %s AND alert_code = 1062
          ORDER BY time DESC, id DESC LIMIT 500",
        $barcode
    ));

    $out  = [];
    $seen = [];   // story keys (native_story, else the book id) already listed
    foreach ($rows as $json) {
        $data   = json_decode((string) $json, true);
        $bookId = (int) ($data['Story ID'] ?? 0);
        if (!$bookId || isset($seen['b' . $bookId])) { continue; }
        $seen['b' . $bookId] = true;

        if (get_post_type($bookId) !== 'book' || get_post_status($bookId) !== 'publish') { continue; }
        if (in_array(get_post_meta($bookId, 'book_type', true), ['coming_soon', 'link'], true)) { continue; }
        $image = get_post_meta($bookId, 'book_image_url', true);
        if (!$image) { continue; }

        $storyId  = (int) get_post_meta($bookId, 'native_story', true);
        $storyKey = $storyId ? 's' . $storyId : 'b' . $bookId;
        if (isset($seen[$storyKey])) { continue; }
        $seen[$storyKey] = true;

        // "The Band – Read-along (US)" reads as "The Band (US)": the card is the story
        $title = html_entity_decode(get_the_title($bookId), ENT_QUOTES, 'UTF-8');
        $title = trim(preg_replace('/\s*[-–]\s*(Flipbook|Read-along)\b/iu', '', $title));

        $cid = (int) get_post_meta($bookId, 'book_details_collection', true);
        $out[] = [
            'title'         => $title,
            'image_url'     => ebo_forceHttps($image),
            'url'           => get_permalink($bookId),
            'collection'    => $cid ? html_entity_decode(get_field('display_title', $cid) ?: get_the_title($cid), ENT_QUOTES, 'UTF-8') : '',
            'collection_bg' => $cid ? (string) get_field('background_color', $cid) : '',
        ];
        if (count($out) >= $limit) { break; }
    }
    return $out;
}

/**
 * ----------------------------------------------------------------
 * Book cover pixel sizes, for the collection page: each group is ordered
 * portrait-first and every cover gets width/height attributes.
 *
 * That used to be worked out in the browser by downloading EVERY cover the
 * moment the page opened (~9 MB on Guided Reading), defeating the covers'
 * lazy loading. Now each cover is measured once and kept in its book's
 * `_ebo_cover_size` post meta, with the URL it was read from (a replaced
 * cover is measured again).
 *
 * Covers are stored as full production URLs. Where the file is on this
 * server (production) its header is read from disk. Elsewhere (local,
 * staging) the first 64 KB are fetched from the URL -- in one parallel
 * batch of at most 40 per page load, so a cold cache costs about a second
 * per load and fills over a few loads. Until a cover is measured it's
 * treated as portrait and gets no size attributes, as before.
 * ----------------------------------------------------------------
 */

/**
 * The covers' sizes for these books, measuring any not yet cached.
 *
 * @param array $books  rows with 'book_id' and 'image_url'
 * @return array        book_id => [width, height] (absent while unknown)
 */
function ebo_getCoverSizes($books) {

    global $wpdb;

    $books = array_filter($books, function ($b) { return !empty($b['book_id']) && !empty($b['image_url']); });
    if (!$books) { return []; }

    // just this one meta key for all the books, in one query (get_post_meta()
    // per book was a query each, and priming the meta cache loads every field)
    $ids  = array_values(array_unique(array_map('intval', array_column($books, 'book_id'))));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN (" . implode(',', array_fill(0, count($ids), '%d')) . ')',
        array_merge(['_ebo_cover_size'], $ids)
    ));
    $cache = [];
    foreach ($rows as $r) { $cache[(int) $r->post_id] = maybe_unserialize($r->meta_value); }

    $sizes   = [];
    $pending = [];   // book_id => url, to fetch
    foreach ($books as $b) {
        $id  = (int) $b['book_id'];
        $url = (string) $b['image_url'];
        $c   = $cache[$id] ?? null;

        if (is_array($c) && ($c['url'] ?? '') === $url) {
            if (!empty($c['w'])) { $sizes[$id] = [(int) $c['w'], (int) $c['h']]; }
            continue;
        }

        $local = ebo_readLocalImageSize($url);
        if ($local !== null) {
            ebo_saveCoverSize($id, $url, $local);
            if ($local) { $sizes[$id] = [(int) $local[0], (int) $local[1]]; }
            continue;
        }

        if (count($pending) < 40) { $pending[$id] = $url; }
    }

    foreach (ebo_fetchImageSizes($pending) as $id => $size) {
        ebo_saveCoverSize($id, $pending[$id], $size);
        if ($size) { $sizes[$id] = [(int) $size[0], (int) $size[1]]; }
    }

    return $sizes;
}

/**
 * An image's size from the file on this server, by the URL's path
 * (realpath() + the prefix check: only ever a file inside this site).
 *
 * @return array|false|null  getimagesize() result, false if unreadable, null if not on this server
 */
function ebo_readLocalImageSize($url) {
    $path = parse_url((string) $url, PHP_URL_PATH);
    $real = $path ? realpath(ABSPATH . ltrim(rawurldecode($path), '/')) : false;
    if (!$real || strpos($real, realpath(ABSPATH)) !== 0 || !is_file($real)) { return null; }
    return @getimagesize($real);
}

/**
 * Fetch the first 64 KB of each URL in one parallel batch and read the
 * image size from it. A network failure is left out (so not cached, and
 * tried again on a later load).
 *
 * @param array $urls  key => url
 * @return array       key => getimagesize() result, or false if unreadable
 */
function ebo_fetchImageSizes($urls) {

    if (!$urls) { return []; }
    $class = class_exists('\WpOrg\Requests\Requests') ? '\WpOrg\Requests\Requests' : (class_exists('Requests') ? 'Requests' : '');
    if (!$class) { return []; }

    $requests = [];
    foreach ($urls as $key => $url) {
        $requests[$key] = ['url' => $url, 'headers' => ['Range' => 'bytes=0-65535']];
    }

    try {
        $responses = $class::request_multiple($requests, ['timeout' => 4, 'connect_timeout' => 3, 'max_bytes' => 65536]);
    } catch (\Throwable $e) {
        return [];
    }

    $out = [];
    foreach ($responses as $key => $res) {
        if (!is_object($res) || empty($res->status_code) || $res->status_code >= 400) { continue; }
        $out[$key] = @getimagesizefromstring((string) $res->body);
    }
    return $out;
}

/** Cache a measured cover (w = 0 when unreadable, so it isn't re-fetched every load). */
function ebo_saveCoverSize($bookId, $url, $size) {
    update_post_meta((int) $bookId, '_ebo_cover_size', [
        'url' => (string) $url,
        'w'   => $size ? (int) $size[0] : 0,
        'h'   => $size ? (int) $size[1] : 0,
    ]);
}

?>
