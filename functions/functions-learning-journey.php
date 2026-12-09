<?php
/**
 * ----------------------------------------------------------------
 * Learning Journey — data layer
 * Ported from v2erabooksonline's functions-learning-journey.php against the
 * new schema: a `journey` CPT (profile/journey_level/book/book_order/
 * stage_1/stage_2/stage_3_presentation) instead of `aiovg_videos` + level
 * meta, and a single JSON-blob progress row per (barcode, library, profile)
 * in wp_learning_journey_progress instead of one row per book.
 * ----------------------------------------------------------------
 */

// ─────────────────────────────────────────────────────────────────────────────
// URL ROUTING — pretty URLs like /{learning-journey-page-slug}/{book-slug}/
// (page discovered dynamically by template, so no slug is hardcoded)
// ─────────────────────────────────────────────────────────────────────────────

function ebo_lj_getRoutedPageIds() {
    return get_posts([
        'post_type'      => 'page',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_key'       => '_wp_page_template',
        'meta_value'     => 'page-templates/page-learning-journey.php',
    ]);
}

add_action('init', function () {

    foreach (ebo_lj_getRoutedPageIds() as $pageId) {
        $slug = get_post_field('post_name', $pageId);
        if (!$slug) { continue; }
        add_rewrite_rule(
            '^' . preg_quote($slug, '/') . '/([^/]+)/?$',
            'index.php?page_id=' . $pageId . '&lj_book=$matches[1]',
            'top'
        );
    }

});

add_filter('query_vars', function ($vars) { $vars[] = 'lj_book'; return $vars; });

// re-flush whenever the set of pages using this template changes (page
// created/deleted/renamed/re-templated) — a one-time "flushed already" flag
add_action('wp_loaded', function () {

    $hash = md5(implode(',', ebo_lj_getRoutedPageIds()));
    if (get_option('ebo_lj_rewrite_hash') !== $hash) {
        flush_rewrite_rules(false);
        update_option('ebo_lj_rewrite_hash', $hash, false);
    }

});

// ─────────────────────────────────────────────────────────────────────────────
// LEVEL MAP — matches the `journey_level` ACF select field's choices/order
// ─────────────────────────────────────────────────────────────────────────────

function ebo_lj_getLevelMap() {
    return [
        'level_1'     => 'Level 1',
        'level_2'     => 'Level 2',
        'level_3'     => 'Level 3',
        'level_4_5'   => 'Level 4-5',
        'level_6_7'   => 'Level 6-7',
        'level_8_9'   => 'Level 8-9',
        'level_10_11' => 'Level 10-11',
        'level_12_14' => 'Level 12-14',
        'level_15_17' => 'Level 15-17',
        'level_18_20' => 'Level 18-20',
    ];
}

function ebo_lj_levelLabel($levelKey) {
    $map = ebo_lj_getLevelMap();
    return $map[$levelKey] ?? ucwords(str_replace('_', ' ', $levelKey));
}

function ebo_lj_resolveContentProfileId($profileId) {
    $source   = get_field('lj_content_source_profile', intval($profileId));
    $sourceId = is_object($source) ? $source->ID : intval($source);
    return $sourceId ?: intval($profileId);
}

// ─────────────────────────────────────────────────────────────────────────────
// POST QUERIES
// ─────────────────────────────────────────────────────────────────────────────

/**
 * All Journey entries for a Profile, grouped by journey_level (in level-map
 * order) and sorted within each level by book_order. Levels with no entries
 * are omitted. Mirrors v2's era_lj_get_posts_by_level() but reads the
 * `journey` CPT instead of aiovg_videos + level meta.
 *
 * @return array  [ level_key => [ entry, ... ], ... ]
 */
function ebo_lj_getEntriesByLevel($profileId) {

    $profileId = ebo_lj_resolveContentProfileId($profileId);   // ← may redirect to another profile's catalog

    $cache_key = 'ebo_lj_entries_' . intval($profileId);
    $cached = get_transient($cache_key);
    if (!isset($_GET['purge-cache'])) { if ($cached !== false) { return $cached; } }

    $ids = get_posts([
        'post_type'      => 'journey',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => [
            ['key' => 'profile', 'value' => $profileId, 'compare' => '='],
        ],
    ]);

    $grouped = [];

    foreach ($ids as $journeyId) {

        $bookVariantIds = array_values(array_filter(array_map('intval', (array) get_field('book', $journeyId))));
        if (!$bookVariantIds) { continue; }
        $bookId = $bookVariantIds[0];

        $levelKey = get_field('journey_level', $journeyId);
        if (!$levelKey) { continue; }

        $grouped[$levelKey][] = [
            'journey_id'           => $journeyId,
            'book_id'              => $bookId,
            'book_variant_ids'     => $bookVariantIds,
            'title'                => get_the_title($journeyId), // the Journey entry's own title, not the linked Book's
            'image_url'            => ebo_forceHttps(get_post_meta($bookId, 'book_image_url', true)),
            'book_order'           => (int) get_field('book_order', $journeyId),
            'stage_1'              => get_field('stage_1', $journeyId) ?: [],
            'stage_2'              => get_field('stage_2', $journeyId) ?: [],
            'stage_3_presentation' => get_field('stage_3_presentation', $journeyId), // 'read_along' | 'flipbook' | 'random'
            'stage_4_quiz_url'     => ebo_forceHttps(get_field('stage_4_quiz_url', $journeyId) ?: ''),
        ];
    }

    foreach ($grouped as $levelKey => $entries) {
        usort($entries, fn($a, $b) => $a['book_order'] <=> $b['book_order']);
        $grouped[$levelKey] = $entries;
    }

    // reorder to the canonical level-map order, dropping levels with no entries
    $ordered = [];
    foreach (array_keys(ebo_lj_getLevelMap()) as $levelKey) {
        if (!empty($grouped[$levelKey])) { $ordered[$levelKey] = $grouped[$levelKey]; }
    }

    set_transient($cache_key, $ordered, HOUR_IN_SECONDS);
    return $ordered;
}

/**
 * The single Journey entry for a (profile, book) pair, or null. Matches
 * against ALL of the entry's book_variant_ids, not just the primary
 * book_id — a legacy completion (or any other lookup) can resolve to the
 * Flipbook/Read Along variant instead of whichever one happens to be
 * primary, and it's still genuinely part of this entry.
 */
function ebo_lj_getEntryForBook($profileId, $bookId) {

    $bookId = (int) $bookId;

    foreach (ebo_lj_getEntriesByLevel($profileId) as $entries) {
        foreach ($entries as $entry) {
            if (in_array($bookId, $entry['book_variant_ids'], true)) { return $entry; }
        }
    }

    return null;
}

// ─────────────────────────────────────────────────────────────────────────────
// STAGE CONTENT
// ─────────────────────────────────────────────────────────────────────────────

/**
 * The entry's selected Book Variants, keyed by their own book_type
 * ('flipbook' / 'read_along') so Stage 3 can pick between them. Ignores any
 * variant of another type (e.g. embedded — not a valid Stage 3 presentation).
 */
function ebo_lj_getBookVariantsByType($entry) {

    $byType = [];
    foreach ($entry['book_variant_ids'] as $vid) {
        $type = get_post_meta($vid, 'book_type', true);
        if ($type === 'flipbook' || $type === 'read_along') { $byType[$type] = $vid; }
    }

    return $byType;
}

/**
 * Roll (and persist into $data) a random stage_1/stage_2 pick for the given
 * entry's own progress bucket if one hasn't been chosen yet, and — when
 * stage_3_presentation is "random" — 
 */
function ebo_lj_ensureStageIndexes(&$data, $entry) {

    $key = (string) $entry['book_id'];
    if (!isset($data['in_progress'][$key])) {
        $data['in_progress'][$key] = ['current_stage' => 1];
    }

    $changed = false;
    $bucket  = &$data['in_progress'][$key];

    if (!isset($bucket['stage_1_index']) && !empty($entry['stage_1'])) {
        $bucket['stage_1_index'] = array_rand($entry['stage_1']);
        $changed = true;
    }

    if (!isset($bucket['stage_2_index']) && !empty($entry['stage_2'])) {
        $bucket['stage_2_index'] = array_rand($entry['stage_2']);
        $changed = true;
    }

    if ($entry['stage_3_presentation'] === 'random') {
        $variantsByType = ebo_lj_getBookVariantsByType($entry);
        $pick = $bucket['stage_3_book_id'] ?? null;
        if (!$pick || !in_array($pick, $variantsByType, true)) {
            $available = array_values($variantsByType);
            if ($available) {
                $bucket['stage_3_book_id'] = $available[array_rand($available)];
                $changed = true;
            }
        }
    }

    return $changed;
}

/**
 * Build the stage1-4 content payload for a Journey entry.
 *
 * stage1/stage2 — the repeater row at the persisted stage_1_index/stage_2_index.
 *                  A "Flipbook" item_type reuses the same pdf.js/turn.js
 *                  viewer as Stage 3 (its Url field is a direct PDF file URL,
 *                  not a Book reference, so layout/doublepage/rtl aren't
 *                  available and default to a plain single-page layout).
 * stage3        — resolved from the entry's Book Variants (Flipbook/Read Along),
 *                  branching on stage_3_presentation ('flipbook'/'read_along'/
 *                  'random'):
 *                    - 'random'   -> the persisted stage_3_book_id pick (see
 *                      ebo_lj_ensureStageIndexes())
 *                    - otherwise  -> the variant of that type if the entry
 *                      actually has one selected, else whichever variant IS
 *                      selected (defensive fallback for an admin mis-pick —
 *                      e.g. "Flipbook" chosen but only a Read Along variant
 *                      is on the entry)
 *                  Flipbook payload carries pdf/rtl/layout/doublepage (not
 *                  just a url) — learning-journey.js needs all of them to
 *                  replicate single-book.php's pdf.js/turn.js viewer, since a
 *                  page-turning flipbook isn't something you can just iframe.
 * stage4        — the (primary) Book's existing "Quiz" row from its
 *                  download_links repeater (ebo_getDownloadLinkRow()), not a
 *                  Journey field.
 *
 * @param array $entry  From ebo_lj_getEntriesByLevel()/ebo_lj_getEntryForBook()
 * @param array $data   The progress row's decoded `data` blob
 */

/**
 * The book's narration rows, shaped so learning-journey.js can rebuild the
 * same `.flipbook-audio` markup single-book.php renders server-side.
 *
 * book.js's autoplay walks `.flipbook-audio audio[data-page-number]`, so the
 * page numbering has to match single-book.php exactly — including its quirk of
 * emitting an EXTRA copy of the first row so the opening page has narration
 * too (page 2 on a double-page book, page 1 otherwise). Get that wrong and
 * autoplay silently falls back to its no-audio 3-second-per-page timer.
 *
 * @param int $bookId  The flipbook Book variant
 * @return array       List of ['page' => string, 'src' => string]
 */
function ebo_lj_getFlipbookAudio($bookId) {

    $rows = [];
    if (!have_rows('audio', $bookId)) { return $rows; }

    $isDoublePage = (bool) get_field('is_double_page', $bookId);

    while (have_rows('audio', $bookId)) {

        the_row();

        $audioFile  = ebo_forceHttps(get_sub_field('audio_file'));
        $pageNumber = get_sub_field('page_number');

        if (!$audioFile) { continue; }

        if (get_row_index() === 1) {
            if ($isDoublePage && (string) $pageNumber !== '2') { $rows[] = ['page' => '2', 'src' => $audioFile]; }
            elseif (!$isDoublePage)                            { $rows[] = ['page' => '1', 'src' => $audioFile]; }
        }

        $rows[] = ['page' => (string) $pageNumber, 'src' => $audioFile];
    }

    return $rows;
}

function ebo_lj_getStageContent($entry, $data) {

    $bookId = $entry['book_id']; // primary variant — used for stage 4 (quiz) only

    $normalizeItem = function ($row) {
        if (!$row) { return null; }
        $type = strtolower($row['item_type'] ?? '');

        if ($type === 'flipbook') {
            $flipbookBookId = $row['flipbook_book'] ?? null;
            if ($flipbookBookId) {
                return [
                    'type'       => 'flipbook',
                    'title'      => $row['name'] ?: 'Flipbook',
                    'pdf'        => ebo_forceHttps(get_field('pdf_file', $flipbookBookId)),
                    'rtl'        => ebo_forceHttps(get_field('pdf_rtl_file', $flipbookBookId)),
                    'layout'     => get_field('layout', $flipbookBookId),
                    'doublepage' => (bool) get_field('is_double_page', $flipbookBookId),
                    'audio'      => ebo_lj_getFlipbookAudio($flipbookBookId),
                    'book_id'    => (int) $flipbookBookId,
                ];
            }

            return [
                'type'       => 'flipbook',
                'title'      => $row['name'] ?: 'Flipbook',
                'pdf'        => ebo_forceHttps($row['url'] ?? ''),
                'rtl'        => '',
                'layout'     => 'square',
                'doublepage' => false,
            ];
        }

        // stage 1/2 activities all load into loadStage()'s iframe, so an http://
        // row is blocked outright — upgrade it like every other asset here
        return [
            'type'  => $type,
            'title' => $row['name'] ?? '',
            'url'   => ebo_forceHttps($row['url'] ?? ''),
        ];
    };

    $bucket = $data['in_progress'][(string) $bookId] ?? [];
    $s1idx  = $bucket['stage_1_index'] ?? (!empty($entry['stage_1']) ? 0 : null);
    $s2idx  = $bucket['stage_2_index'] ?? (!empty($entry['stage_2']) ? 0 : null);

    $stage1 = ($s1idx !== null && isset($entry['stage_1'][$s1idx])) ? $normalizeItem($entry['stage_1'][$s1idx]) : null;
    $stage2 = ($s2idx !== null && isset($entry['stage_2'][$s2idx])) ? $normalizeItem($entry['stage_2'][$s2idx]) : null;

    $variantsByType = ebo_lj_getBookVariantsByType($entry);
    $preferred      = $entry['stage_3_presentation']; // 'flipbook' | 'read_along' | 'random'

    if ($preferred === 'random') {
        $stage3BookId = $bucket['stage_3_book_id'] ?? null;
        if (!$stage3BookId || !in_array($stage3BookId, $variantsByType, true)) {
            $stage3BookId = $variantsByType ? reset($variantsByType) : null;
        }
    } else {
        $stage3BookId = $variantsByType[$preferred] ?? ($variantsByType ? reset($variantsByType) : null);
    }

    $stage3 = null;
    if ($stage3BookId) {
        $variantType = get_post_meta($stage3BookId, 'book_type', true);
        if ($variantType === 'read_along') {
            $videoSource = ebo_forceHttps(get_field('video_source', $stage3BookId));
            $stage3 = $videoSource ? ['type' => 'vimeo', 'title' => 'Read Along', 'url' => $videoSource, 'book_id' => (int) $stage3BookId] : null;
        } elseif ($variantType === 'flipbook') {
            $pdfFile = ebo_forceHttps(get_field('pdf_file', $stage3BookId));
            $stage3 = $pdfFile ? [
                'type'       => 'flipbook',
                'title'      => 'Flipbook',
                'pdf'        => $pdfFile,
                'rtl'        => ebo_forceHttps(get_field('pdf_rtl_file', $stage3BookId)),
                'layout'     => get_field('layout', $stage3BookId),
                'doublepage' => (bool) get_field('is_double_page', $stage3BookId),
                // narration for autoplay - see ebo_lj_getFlipbookAudio()
                'audio'      => ebo_lj_getFlipbookAudio($stage3BookId),
                'book_id'    => (int) $stage3BookId,
            ] : null;
        }
    }

    $stage4 = $entry['stage_4_quiz_url'] ? ['type' => 'quiz', 'title' => 'Quiz', 'url' => $entry['stage_4_quiz_url'], 'book_id' => (int) $bookId] : null;

    return [
        'stage1' => $stage1,
        'stage2' => $stage2,
        'stage3' => $stage3,
        'stage4' => $stage4,
    ];
}

// ─────────────────────────────────────────────────────────────────────────────
// USER PROGRESS — one JSON row per (barcode, library_id, profile_id)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Fetch the progress row, with `data` already json_decode()'d. Null if none.
 */
function ebo_lj_getProgress($barcode, $libraryId, $profileId) {

    global $wpdb;
    $table = $wpdb->prefix . 'learning_journey_progress';

    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM `{$table}` WHERE barcode = %s AND library_id = %d AND profile_id = %d LIMIT 1",
        $barcode, $libraryId, $profileId
    ), ARRAY_A);

    if (!$row) { return null; }

    $row['data'] = json_decode($row['progress'], true) ?: [];
    return $row;
}

/**
 * Delete a barcode's progress row outright — dev/testing convenience (mirrors
 * the ?purge-cache pattern used elsewhere, e.g. ebo_getLibraries()) so a
 * stale current_book/completed_books pointer left over from re-pointing a
 * Journey entry's `book` field can be cleared without touching the DB by hand.
 */
function ebo_lj_resetProgress($barcode, $libraryId, $profileId) {

    global $wpdb;
    $table = $wpdb->prefix . 'learning_journey_progress';

    $wpdb->delete($table, [
        'barcode'    => $barcode,
        'library_id' => $libraryId,
        'profile_id' => $profileId,
    ], ['%s', '%d', '%d']);
}

/**
 * Legacy completed-book lookup — bridges the pre-revamp wp_learning_journey
 * table (barcode/post_id/is_completed, where post_id is the OLD aiovg_videos
 * post) into the new schema. New Book posts preserve the old post ID via
 * `_aiovg_source_id` meta (set during the content migration), so a legacy
 * post_id resolves to a new book_id through that meta lookup.
 *
 */
function ebo_lj_getLegacyCompletedBookIds($barcode, $profileId) {

    global $wpdb;
    $legacyTable = $wpdb->prefix . 'learning_journey';

    // bail quietly if this install never had the legacy table
    if ($wpdb->get_var("SHOW TABLES LIKE '{$legacyTable}'") !== $legacyTable) {
        return [];
    }

    // the legacy system appended a literal "$&" to the stored barcode when
    // the member had ticked "remember me" at login — not part of the real
    $barcodeUpper = strtoupper($barcode);
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT DISTINCT post_id FROM `{$legacyTable}` WHERE UPPER(barcode) IN (%s, %s) AND is_completed = 1",
        $barcodeUpper,
        $barcodeUpper . '$&'
    ), ARRAY_A);
    if (!$rows) { return []; }

    $completed = [];
    foreach ($rows as $row) {
        $legacyPostId = (int) $row['post_id'];
        if (!$legacyPostId) { continue; }

        $matches = get_posts([
            'post_type'      => 'book',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_query'     => [
                ['key' => '_aiovg_source_id', 'value' => $legacyPostId, 'compare' => '='],
            ],
        ]);
        if (!$matches) { continue; }

        $bookId = (int) $matches[0];
        $entry  = ebo_lj_getEntryForBook($profileId, $bookId);
        if ($entry) {
            $completed[] = $entry['book_id']; // record the entry's primary variant, not whichever one matched
        }
    }

    return array_values(array_unique($completed));
}

/**
 * Whether every book across every level for this profile is in
 * $completedBooks — used only by ebo_lj_initProgress() to seed a freshly
 * migrated legacy reader's initial 'completed' flag against their whole
 * migrated completion history. False for an empty catalog — "complete" is
 * meaningless with 0 books.
 */
function ebo_lj_isJourneyFullyComplete($profileId, $completedBooks) {

    $allBookIds = [];
    foreach (ebo_lj_getEntriesByLevel($profileId) as $entries) {
        foreach ($entries as $e) { $allBookIds[] = $e['book_id']; }
    }

    return $allBookIds && !array_diff($allBookIds, $completedBooks);
}

/**
 * Whether $bookId is the last book (by book_order) of the last level (by
 * canonical level-map order) that has any entries for this profile — the
 * "completed all journeys" screen's actual trigger. Deliberately NOT the
 * same check as ebo_lj_isJourneyFullyComplete(): a reader who recaptcha-
 * skipped past an earlier book without finishing it should still see the
 * completion screen once they finish the journey's real last book, rather
 * than being stuck short of it over an unrelated skipped book elsewhere.
 */
function ebo_lj_isLastBookOfJourney($profileId, $bookId) {

    $entriesByLevel = ebo_lj_getEntriesByLevel($profileId);
    if (!$entriesByLevel) { return false; }

    $lastLevelEntries = end($entriesByLevel);
    if (!$lastLevelEntries) { return false; }

    $lastEntry = end($lastLevelEntries);

    // Match against every Book Variant on the entry, not just the primary
    // one — $bookId here is whichever variant the reader actually opened
    return $lastEntry && in_array((int) $bookId, $lastEntry['book_variant_ids'], true);
}

/**
 * Return the existing progress row, or create+return a fresh one seeded at
 * the first book of the first level that has entries for this profile.
 */
function ebo_lj_initProgress($barcode, $libraryId, $profileId) {

    $existing = ebo_lj_getProgress($barcode, $libraryId, $profileId);
    if ($existing) { return $existing; }

    $firstLevel = null;
    $firstBook  = null;
    foreach (ebo_lj_getEntriesByLevel($profileId) as $levelKey => $entries) {
        $firstLevel = $levelKey;
        $firstBook  = $entries[0]['book_id'];
        break;
    }

    $completedBooks = ebo_lj_getLegacyCompletedBookIds($barcode, $profileId);

    $data = [
        'version'                 => 3,
        'current_level'           => $firstLevel, // "last opened" bookkeeping, not a progression gate
        'current_book'            => $firstBook,
        // per-book stage state, keyed by book ID — lets a book stay
        // half-finished while the user recaptcha-skips ahead to another one
        'in_progress'             => $firstBook ? [(string) $firstBook => ['current_stage' => 1]] : [],
        // book IDs directly recaptcha-unlocked, regardless of their normal
        // gate (level-start or previous-book-completed) — see ebo_lj_isBookUnlocked()
        'recaptcha_unlocked_books'=> [],
        'completed'               => ebo_lj_isJourneyFullyComplete($profileId, $completedBooks),
        'completed_books'         => $completedBooks,
        'started_at'              => current_time('mysql'),
        'completed_at'            => null,
    ];
    if ($data['completed']) { $data['completed_at'] = current_time('mysql'); }

    global $wpdb;
    $table = $wpdb->prefix . 'learning_journey_progress';
    $inserted = $wpdb->insert($table, [
        'barcode'    => $barcode,
        'library_id' => $libraryId,
        'profile_id' => $profileId,
        'progress'   => wp_json_encode($data),
    ], ['%s', '%d', '%d', '%s']);

    if ($inserted === false) {
        error_log('ebo_lj_initProgress: insert into ' . $table . ' failed — ' . $wpdb->last_error);
        return null;
    }

    return ebo_lj_getProgress($barcode, $libraryId, $profileId);
}

/**
 * Overwrite the `data` JSON blob for a progress row.
 */
function ebo_lj_saveProgress($barcode, $libraryId, $profileId, $data) {

    global $wpdb;
    $table = $wpdb->prefix . 'learning_journey_progress';

    $updated = $wpdb->update(
        $table,
        ['progress' => wp_json_encode($data)],
        ['barcode' => $barcode, 'library_id' => $libraryId, 'profile_id' => $profileId],
        ['%s'],
        ['%s', '%d', '%d']
    );

    if ($updated === false) {
        error_log('ebo_lj_saveProgress: update on ' . $table . ' failed — ' . $wpdb->last_error);
    }

    return $updated;
}

/**
 * Advance the given book's own current_stage (1-4). On stage 4, complete
 * that book — move it into completed_books and drop its in_progress bucket
 * (nothing left to resume). Any OTHER book's in_progress bucket is untouched,
 * so a book left unfinished after a recaptcha-skip keeps its own place.
 * Marks the whole journey completed once every entry across every level is
 * in completed_books (order-independent — recaptcha means books can finish
 * out of sequence, so this can't assume "last book of the last level").
 */
function ebo_lj_markStageComplete($barcode, $libraryId, $profileId, $bookId, $stageNum) {

    $progress = ebo_lj_initProgress($barcode, $libraryId, $profileId);
    if (!$progress) { return null; }
    $data = $progress['data'];
    $key  = (string) $bookId;

    if (!isset($data['in_progress'][$key])) { $data['in_progress'][$key] = ['current_stage' => 1]; }

    if ($stageNum < 4) {
        $data['in_progress'][$key]['current_stage'] = max((int) $data['in_progress'][$key]['current_stage'], $stageNum + 1);
        if (ebo_lj_saveProgress($barcode, $libraryId, $profileId, $data) === false) { return null; }
        return $data;
    }

    if (!in_array($bookId, $data['completed_books'], true)) {
        $data['completed_books'][] = $bookId;
    }
    unset($data['in_progress'][$key]);

    if (ebo_lj_isLastBookOfJourney($profileId, $bookId)) {
        $data['completed']    = true;
        $data['completed_at'] = current_time('mysql');
    }

    if (ebo_lj_saveProgress($barcode, $libraryId, $profileId, $data) === false) { return null; }
    return $data;
}

/**
 * Recaptcha bypass for one specific book — unlocks exactly that book
 * regardless of its normal gate (level-start or previous-book-completed),
 * see ebo_lj_isBookUnlocked(). Deliberately per-book, not per-level: if a
 * level has multiple books, recaptcha-unlocking its first book must NOT
 * also unlock the second/third one — each still needs its own gate (or its
 * own recaptcha unlock) satisfied.
 */
function ebo_lj_unlockRecaptcha($barcode, $libraryId, $profileId, $bookId) {

    $progress = ebo_lj_initProgress($barcode, $libraryId, $profileId);
    if (!$progress) { return null; }
    $data = $progress['data'];

    if (!in_array($bookId, $data['recaptcha_unlocked_books'] ?? [], true)) {
        $data['recaptcha_unlocked_books'][] = $bookId;
    }

    if (ebo_lj_saveProgress($barcode, $libraryId, $profileId, $data) === false) { return null; }
    return $data;
}

// ─────────────────────────────────────────────────────────────────────────────
// LOCK LOGIC
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Unlocks a level when the previous level's last (boss) book is completed.
 * Normal book-by-book progression already requires earlier books to be completed;
 * this also allows recaptcha-skipped boss completion to advance to the next level.
 */
function ebo_lj_isLevelUnlocked($levelKey, $entriesByLevel, $data) {

    $levelKeys = array_keys($entriesByLevel);
    $idx       = array_search($levelKey, $levelKeys, true);

    if ($idx === false || $idx === 0) { return true; } // first level is always open

    $prevLevelBooks = $entriesByLevel[$levelKeys[$idx - 1]] ?? [];
    if (!$prevLevelBooks) { return true; } // no books in previous level — nothing to gate on

    $lastBook = end($prevLevelBooks); // already usort()'d by book_order ascending
    return in_array($lastBook['book_id'], $data['completed_books'] ?? [], true);
}

/**
 * A book is unlocked if it's already completed (revisit), if it's been
 * directly recaptcha-unlocked, or — under the normal progression rules —
 * it's the first book of an unlocked level, or the previous book in the
 * same level is done. The recaptcha check is deliberately per-book (not
 * per-level): unlocking one book this way must never also unlock a
 * DIFFERENT book in the same level that hasn't earned its own unlock.
 */
function ebo_lj_isBookUnlocked($bookId, $levelKey, $entriesByLevel, $data) {

    if (in_array($bookId, $data['completed_books'] ?? [], true)) { return true; }
    if (in_array($bookId, $data['recaptcha_unlocked_books'] ?? [], true)) { return true; }

    $booksInLevel = $entriesByLevel[$levelKey] ?? [];
    $idx = null;
    foreach ($booksInLevel as $i => $b) { if ($b['book_id'] === (int) $bookId) { $idx = $i; break; } }
    if ($idx === null) { return false; }

    if ($idx === 0) { return ebo_lj_isLevelUnlocked($levelKey, $entriesByLevel, $data); }

    $prevBookId = $booksInLevel[$idx - 1]['book_id'];
    return in_array($prevBookId, $data['completed_books'] ?? [], true);
}

// ─────────────────────────────────────────────────────────────────────────────
// MOBILE APP — grid data for /endpoints/learning-journey-mobile/
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Everything the mobile app needs to render the Journey grid in one call:
 * every level for this library's Profile, each book's lock/completed state
 * and in-progress stage, mirroring the lock/state logic page-learning-
 * journey.php itself uses for the web grid (ebo_lj_isLevelUnlocked() /
 * ebo_lj_isBookUnlocked()). Creates the barcode's progress row on first call,
 * same as the web page's own first visit (ebo_lj_initProgress()).
 *
 * This is the SAME data the web trail map itself fetches (real caller,
 * despite the "mobile" name) — $isMobile defaults false so that stays
 * byte-for-byte unchanged. When the actual mobile app calls this (isMobile
 * true), the response additionally carries the raw `mobile_progress`/
 * `mobile_updated_at` columns alongside — NOT merged into is_locked/
 * is_completed/current_stage above, which stay driven by web's `progress`
 * either way. Deliberate: the mobile app gets both progress states and
 * reconciles them itself; no deviceId here since this is read-only (no
 * lazy-init of mobile_progress happens on this call).
 *
 * @return array|null  null if libraryId doesn't resolve to a Profile (and no profileId override was given)
 */
function ebo_lj_getMobileJourneyData($barcode, $libraryId, $profileId = 0, $isMobile = false) {

    $libraryId = (int) $libraryId;
    $barcode   = strtoupper(trim((string) $barcode));
    if (!$libraryId || !$barcode) { return null; }

    $profileId = (int) $profileId ?: (int) get_field('profile', $libraryId);
    if (!$profileId) { return null; }

    $entriesByLevel = ebo_lj_getEntriesByLevel($profileId);

    $progress     = ebo_lj_initProgress($barcode, $libraryId, $profileId);
    $progressData = $progress['data'] ?? ['completed_books' => [], 'recaptcha_unlocked_books' => [], 'in_progress' => []];

    $result = [
        'profile_id'   => $profileId,
        'current_book' => isset($progressData['current_book']) ? (int) $progressData['current_book'] : null,
        'levels'       => ebo_lj_buildLevelsView($entriesByLevel, $progressData),
    ];

    if ($isMobile) {
        // Same row $progress already came from (SELECT * in ebo_lj_getProgress())
        // — no extra query needed, just decode the extra column alongside.
        $mobileData = null;
        if (!empty($progress['mobile_progress'])) {
            $mobileData = json_decode($progress['mobile_progress'], true) ?: null;
        }

       // Uses the same response shape and helper as the top level so mobile gets
       // computed lock/complete state without re-implementing the rules. Includes device_id,
       // which exists in mobile_progress but not web progress.
        $result['mobile_progress'] = $mobileData ? [
            'current_book' => isset($mobileData['current_book']) ? (int) $mobileData['current_book'] : null,
            'device_id'    => $mobileData['device_id'] ?? null,
            'levels'       => ebo_lj_buildLevelsView($entriesByLevel, $mobileData),
        ] : null;
        $result['mobile_updated_at'] = $progress['mobile_updated_at'] ?? null;
    }

    return $result;
}

/**
 * Shared by ebo_lj_getMobileJourneyData() for both web's `progress` and
 * (when isMobile) `mobile_progress` — same lock/completed/current_stage
 * rules (ebo_lj_isLevelUnlocked()/ebo_lj_isBookUnlocked()), just fed
 * whichever progress data array the caller wants reflected.
 *
 * @param array $entriesByLevel  From ebo_lj_getEntriesByLevel()
 * @param array $progressData    A progress row's decoded `data` (or `mobile_progress`) blob
 */
function ebo_lj_buildLevelsView($entriesByLevel, $progressData) {

    $levels = [];
    foreach ($entriesByLevel as $levelKey => $books) {

        $levelUnlocked = ebo_lj_isLevelUnlocked($levelKey, $entriesByLevel, $progressData);

        // a level is "done" once every one of its books is completed — same
        // rule the web grid's signpost row uses
        $levelDone = true;
        $bookList  = [];

        foreach ($books as $book) {

            $bookId      = (int) $book['book_id'];
            $isLocked    = !ebo_lj_isBookUnlocked($bookId, $levelKey, $entriesByLevel, $progressData);
            $isCompleted = in_array($bookId, $progressData['completed_books'] ?? [], true);
            if (!$isCompleted) { $levelDone = false; }

            // 1-4 while in progress, 5 once completed (all four stage dots
            // filled) — same stageAt convention the web grid card uses
            $currentStage = $isCompleted ? 5 : (int) ($progressData['in_progress'][(string) $bookId]['current_stage'] ?? 1);

            $bookList[] = [
                'journey_id'    => (int) $book['journey_id'],
                'book_id'       => $bookId,
                'slug'          => get_post_field('post_name', $bookId),
                'title'         => $book['title'],
                'image_url'     => $book['image_url'],
                'is_locked'     => $isLocked,
                'is_completed'  => $isCompleted,
                'current_stage' => $isLocked ? null : $currentStage,
            ];
        }

        $levels[] = [
            'level_key'   => $levelKey,
            'level_label' => ebo_lj_levelLabel($levelKey),
            'is_unlocked' => $levelUnlocked,
            'is_done'     => $levelDone,
            'books'       => $bookList,
        ];
    }

    return $levels;
}

// ─────────────────────────────────────────────────────────────────────────────
// MOBILE APP — write access to `mobile_progress` (its own column, independent
// of web's `progress` — see the schema decision in the trail-map project memory)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Ensures `mobile_progress` exists and is valid, creating a fresh default the
 * first time a barcode's mobile app touches progress at all (mirrors
 * ebo_lj_initProgress()'s own lazy-create, but for the separate column).
 * Always calls ebo_lj_initProgress() first — that guarantees the ROW itself
 * exists (barcode/library/profile), even for a reader who's never opened the
 * web app; `progress` on a mobile-first row is just a normal valid default,
 * inert until/unless the reader ever does visit web.
 *
 * Unlike web's default, `completed_books` starts empty here rather than
 * importing legacy completions — mobile's progress is deliberately its own
 * independent track, not seeded from web's history.
 *
 * @param string $deviceId  Stored/refreshed on every call that provides one —
 *                          this is the one field mobile_progress has that
 *                          web's progress doesn't.
 * @return array|null  The decoded mobile_progress data (never null on success)
 */
function ebo_lj_initMobileProgress($barcode, $libraryId, $profileId, $deviceId = '') {

    $progress = ebo_lj_initProgress($barcode, $libraryId, $profileId);
    if (!$progress) { return null; }

    $data = !empty($progress['mobile_progress']) ? (json_decode($progress['mobile_progress'], true) ?: null) : null;

    if (!$data) {
        $data = [
            'version'                  => 1,
            'current_level'            => null,
            'current_book'             => null,
            'in_progress'              => [],
            'recaptcha_unlocked_books' => [],
            'completed'                => false,
            'completed_books'          => [],
            'started_at'               => current_time('mysql'),
            'completed_at'             => null,
            'device_id'                => $deviceId ?: null,
        ];
    } elseif ($deviceId) {
        $data['device_id'] = $deviceId; // keep it current — "last device that touched this profile's progress"
    }

    if (ebo_lj_saveMobileProgress($barcode, $libraryId, $profileId, $data) === false) { return null; }
    return $data;
}

/**
 * Overwrite the `mobile_progress` JSON blob + bump `mobile_updated_at` —
 * mirrors ebo_lj_saveProgress(), but deliberately its own function (not a
 * shared/parameterized one) so a web save can never accidentally touch
 * mobile's column or vice versa; each is a plain single-column UPDATE, so a
 * web save and a mobile save landing at the same moment can't race each
 * other. NOT `ON UPDATE CURRENT_TIMESTAMP` on the column itself (that would
 * also fire on a web-only save, since it fires on any column changing in a
 * row) — `mobile_updated_at` is set explicitly here instead, only when this
 * function actually runs.
 */
function ebo_lj_saveMobileProgress($barcode, $libraryId, $profileId, $data) {

    global $wpdb;
    $table = $wpdb->prefix . 'learning_journey_progress';

    $updated = $wpdb->update(
        $table,
        ['mobile_progress' => wp_json_encode($data), 'mobile_updated_at' => current_time('mysql')],
        ['barcode' => $barcode, 'library_id' => $libraryId, 'profile_id' => $profileId],
        ['%s', '%s'],
        ['%s', '%d', '%d']
    );

    if ($updated === false) {
        error_log('ebo_lj_saveMobileProgress: update on ' . $table . ' failed — ' . $wpdb->last_error);
    }

    return $updated;
}

/**
 * Mobile's counterpart to ebo_lj_markStageComplete() — identical stage-
 * advance/completion logic, just against `mobile_progress` instead of
 * `progress`. Finishing stage 4 completes the book (moves it into
 * completed_books, drops its in_progress bucket); anything earlier just
 * advances current_stage. Marks the whole mobile journey completed once
 * every entry is in mobile's own completed_books (shares
 * ebo_lj_isLastBookOfJourney() with web since that only depends on the
 * profile's book catalogue, not which progress column is being checked).
 *
 * @return array|null  The updated mobile_progress data, or null on failure
 */
function ebo_lj_markMobileStageComplete($barcode, $libraryId, $profileId, $bookId, $stageNum, $deviceId = '') {

    $data = ebo_lj_initMobileProgress($barcode, $libraryId, $profileId, $deviceId);
    if (!$data) { return null; }

    $key = (string) $bookId;
    if (!isset($data['in_progress'][$key])) { $data['in_progress'][$key] = ['current_stage' => 1]; }

    if ($stageNum < 4) {
        $data['in_progress'][$key]['current_stage'] = max((int) $data['in_progress'][$key]['current_stage'], $stageNum + 1);
        if (ebo_lj_saveMobileProgress($barcode, $libraryId, $profileId, $data) === false) { return null; }
        return $data;
    }

    if (!in_array($bookId, $data['completed_books'], true)) {
        $data['completed_books'][] = $bookId;
    }
    unset($data['in_progress'][$key]);

    if (ebo_lj_isLastBookOfJourney($profileId, $bookId)) {
        $data['completed']    = true;
        $data['completed_at'] = current_time('mysql');
    }

    if (ebo_lj_saveMobileProgress($barcode, $libraryId, $profileId, $data) === false) { return null; }
    return $data;
}

/**
 * Mobile's counterpart to ebo_lj_unlockRecaptcha() — same per-book bypass
 * (exactly that book, never its neighbours; see ebo_lj_isBookUnlocked()),
 * just recorded in `mobile_progress.recaptcha_unlocked_books` instead of
 * web's `progress`. Captcha verification is the CALLER's job (the endpoint),
 * same split as web, where the AJAX handler verifies and this only writes.
 *
 * @return array|null  The updated mobile_progress data, or null on failure
 */
function ebo_lj_unlockMobileRecaptcha($barcode, $libraryId, $profileId, $bookId, $deviceId = '') {

    $data = ebo_lj_initMobileProgress($barcode, $libraryId, $profileId, $deviceId);
    if (!$data) { return null; }

    if (!in_array($bookId, $data['recaptcha_unlocked_books'] ?? [], true)) {
        $data['recaptcha_unlocked_books'][] = $bookId;
    }

    if (ebo_lj_saveMobileProgress($barcode, $libraryId, $profileId, $data) === false) { return null; }
    return $data;
}

/**
 * Server-side hCaptcha check for the mobile unlock endpoint — same siteverify
 * call and same "skip if the hCaptcha plugin isn't active" behaviour as web's
 * ebo_lj_ajax_unlock_recaptcha() (functions-ajax.php), which this deliberately
 * doesn't touch.
 *
 * @return true|string  true when verified (or plugin inactive), else an error message
 */
function ebo_lj_verifyHcaptchaToken($token) {

    if (!function_exists('hcaptcha')) { return true; }

    $token = sanitize_text_field((string) $token);
    if (!$token) { return 'Please complete the captcha.'; }

    $verify = wp_remote_post('https://hcaptcha.com/siteverify', [
        'body' => [
            'secret'   => hcaptcha()->settings()->get_secret_key(),
            'response' => $token,
        ],
    ]);
    if (is_wp_error($verify)) { return 'Captcha verification error.'; }

    $result = json_decode(wp_remote_retrieve_body($verify), true);
    return !empty($result['success']) ? true : 'Captcha verification failed.';
}


/**
 * Everything the mobile app needs to render ONE selected Learning Journey
 * book's stage screens — the GET-endpoint counterpart of the web AJAX
 * handler ebo_lj_ajax_init_journey() (functions-ajax.php), and deliberately
 * kept behaviourally identical to it: opening a book here also marks it
 * "current" and rolls its stage_1/stage_2 pool picks (ebo_lj_ensureStageIndexes())
 * if this is the first time it's been opened, exactly like the web flow —
 * so current_book/level tracking and a reader's persisted stage_1/2 content
 * stay consistent regardless of which client (web or mobile) opened it.
 *
 * @param string $barcode
 * @param int    $libraryId
 * @param int    $profileId  0 resolves from $libraryId's own ACF 'profile' field
 * @param int    $bookId     Either book variant (Flipbook/Read Along) is accepted —
 *                           normalized to the entry's primary book_id below
 * @param bool   $isMobile   false (default) returns exactly what this function has
 *                           always returned, untouched. true appends this same
 *                           book's `mobile_progress` (device_id/is_locked/
 *                           is_completed/current_stage, computed from
 *                           `mobile_progress` via the same ebo_lj_isBookUnlocked()
 *                           rules) + `mobile_updated_at` — same pattern as
 *                           ebo_lj_getMobileJourneyData()'s isMobile flag. Purely a
 *                           read of the column already on hand; never lazily
 *                           creates/saves mobile_progress, so mobile_progress is
 *                           null until the mobile app's own save endpoint
 *                           (ebo_lj_markMobileStageComplete()) has touched this
 *                           barcode at least once.
 * @return array|null        null on missing session/profile OR if $bookId isn't
 *                           part of this profile's Learning Journey at all.
 *                           If the book itself exists but isn't unlocked yet,
 *                           returns `['locked' => true, ...]` instead of null —
 *                           see the lock-gate comment below. Note: that lock gate
 *                           is (and remains) web-only — mobile_progress is
 *                           reported alongside regardless of web's lock state.
 */
function ebo_lj_getMobileJourneyProgress($barcode, $libraryId, $profileId = 0, $bookId = 0, $isMobile = false) {

    $libraryId = (int) $libraryId;
    $barcode   = strtoupper(trim((string) $barcode));
    if (!$libraryId || !$barcode) { return null; }

    $profileId = (int) $profileId ?: (int) get_field('profile', $libraryId);
    if (!$profileId) { return null; }

    $bookId = (int) $bookId;
    $entry  = ebo_lj_getEntryForBook($profileId, $bookId);
    if (!$entry) { return null; }

    // A Journey entry can have both a Flipbook and a Read Along variant, so
    // $bookId here could be either one — normalize to the entry's primary
    // variant so completed_books/in_progress/current_book are always keyed
    // the same way regardless of which variant was requested.
    $bookId = $entry['book_id'];

    $entriesByLevel = ebo_lj_getEntriesByLevel($profileId);
    $levelKey = null;
    foreach ($entriesByLevel as $lk => $entries) {
        foreach ($entries as $e) {
            if ($e['book_id'] === $bookId) { $levelKey = $lk; break 2; }
        }
    }

    $progress = ebo_lj_initProgress($barcode, $libraryId, $profileId);
    if (!$progress) { return null; }

    $data = $progress['data'];

    // Same shape/decode as ebo_lj_getMobileJourneyData()'s isMobile branch —
    // reads the SAME row $progress already came from (SELECT * in
    // ebo_lj_getProgress())
    $mobileProgressView = null;
    $mobileUpdatedAt    = null;
    if ($isMobile) {
        $mobileData = !empty($progress['mobile_progress']) ? (json_decode($progress['mobile_progress'], true) ?: null) : null;
        if ($mobileData) {
            $mobileIsLocked    = !ebo_lj_isBookUnlocked($bookId, $levelKey, $entriesByLevel, $mobileData);
            $mobileIsCompleted = in_array($bookId, $mobileData['completed_books'] ?? [], true);
            $mobileProgressView = [
                'device_id'     => $mobileData['device_id'] ?? null,
                'is_locked'     => $mobileIsLocked,
                'is_completed'  => $mobileIsCompleted,
                'current_stage' => $mobileIsLocked ? null : ($mobileIsCompleted ? 5 : (int) ($mobileData['in_progress'][(string) $bookId]['current_stage'] ?? 1)),
            ];
        }
        $mobileUpdatedAt = $progress['mobile_updated_at'] ?? null;
    }

    // Matches the web grid's client-side lock gate. Web behavior remains unchanged;
    // mobile_progress and mobile_updated_at are appended independently.
    if (!ebo_lj_isBookUnlocked($bookId, $levelKey, $entriesByLevel, $data)) {
        $locked = [
            'locked'      => true,
            'book_id'     => $bookId,
            'level_key'   => $levelKey,
            'level_label' => ebo_lj_levelLabel($levelKey),
        ];
        if ($isMobile) {
            $locked['mobile_progress']   = $mobileProgressView;
            $locked['mobile_updated_at'] = $mobileUpdatedAt;
        }
        return $locked;
    }

    $isComplete = in_array($bookId, $data['completed_books'] ?? [], true);

    // every unlocked book gets its own in_progress bucket (not just a single
    // "current" one) — recaptcha can leave an earlier book unfinished while
    // the reader plays a later one, and both stay independently resumable
    if (!$isComplete) {
        $data['current_book']  = $bookId; // "last opened" bookkeeping only
        $data['current_level'] = $levelKey;
        ebo_lj_ensureStageIndexes($data, $entry);
        if (ebo_lj_saveProgress($barcode, $libraryId, $profileId, $data) === false) {
            return null;
        }
    }

    $content = ebo_lj_getStageContent($entry, $data);

    if ($isComplete) {
        $stagesDone = [1 => 1, 2 => 1, 3 => 1, 4 => 1];
    } else {
        $current    = (int) ($data['in_progress'][(string) $bookId]['current_stage'] ?? 1);
        $stagesDone = [];
        for ($s = 1; $s <= 4; $s++) { $stagesDone[$s] = ($s < $current) ? 1 : 0; }
    }

    $result = [
        'locked'            => false,
        'profile_id'        => $profileId,
        'journey_id'        => (int) $entry['journey_id'],
        'book_id'           => $bookId,
        'slug'              => get_post_field('post_name', $bookId),
        'title'             => $entry['title'],
        'image_url'         => $entry['image_url'],
        'level_key'         => $levelKey,
        'level_label'       => ebo_lj_levelLabel($levelKey),
        'is_completed'      => $isComplete,
        'stages_done'       => $stagesDone,
        'content'           => $content,
        'journey_completed' => ebo_lj_isLastBookOfJourney($profileId, $bookId),
    ];

    if ($isMobile) {
        $result['mobile_progress']   = $mobileProgressView;
        $result['mobile_updated_at'] = $mobileUpdatedAt;
    }

    return $result;
}

/**
 * Stage content + progress for ONE book, driven entirely by `mobile_progress`.
 *
 * Why this exists next to ebo_lj_getMobileJourneyProgress(): that one gates on
 * web's `progress`, so a book mobile has unlocked (previous book finished, or
 * recaptcha) but web still has locked came back with no content — and when web
 * did have it unlocked, the read wrote current_book/stage picks into web's
 * `progress`. Here the lock gate, the persisted random stage picks and the
 * "last opened" bookkeeping all live in `mobile_progress`; web's column is
 * never read or written.
 *
 * Writes only when something actually changed (first open of a book rolls its
 * stage picks), so repeat reads don't bump `mobile_updated_at`.
 *
 * @return array|false|null  null = no profile / book not in this journey;
 *                           false = save failed; otherwise the payload, or
 *                           ['locked' => true, ...] if mobile hasn't unlocked it.
 */
function ebo_lj_getMobileBookContent($barcode, $libraryId, $profileId = 0, $bookId = 0) {

    $libraryId = (int) $libraryId;
    $barcode   = strtoupper(trim((string) $barcode));
    if (!$libraryId || !$barcode) { return null; }

    $profileId = (int) $profileId ?: (int) get_field('profile', $libraryId);
    if (!$profileId) { return null; }

    $entry = ebo_lj_getEntryForBook($profileId, (int) $bookId);
    if (!$entry) { return null; }
    $bookId = $entry['book_id']; // either variant is accepted — normalize to the primary

    $entriesByLevel = ebo_lj_getEntriesByLevel($profileId);
    $levelKey = null;
    foreach ($entriesByLevel as $lk => $entries) {
        foreach ($entries as $e) {
            if ($e['book_id'] === $bookId) { $levelKey = $lk; break 2; }
        }
    }

    // Creates the row + a default mobile_progress only the first time this
    // barcode touches mobile at all; otherwise just decodes what's there.
    $progress = ebo_lj_initProgress($barcode, $libraryId, $profileId);
    if (!$progress) { return null; }
    $data = !empty($progress['mobile_progress']) ? (json_decode($progress['mobile_progress'], true) ?: null) : null;
    if (!$data) {
        $data = ebo_lj_initMobileProgress($barcode, $libraryId, $profileId);
        if (!$data) { return false; }
    }

    if (!ebo_lj_isBookUnlocked($bookId, $levelKey, $entriesByLevel, $data)) {
        return [
            'locked'      => true,
            'book_id'     => $bookId,
            'level_key'   => $levelKey,
            'level_label' => ebo_lj_levelLabel($levelKey),
        ];
    }

    $isComplete = in_array($bookId, $data['completed_books'] ?? [], true);

    if (!$isComplete) {
        $before = wp_json_encode($data);
        $data['current_book']  = $bookId; // "last opened" bookkeeping only
        $data['current_level'] = $levelKey;
        ebo_lj_ensureStageIndexes($data, $entry);
        if (wp_json_encode($data) !== $before && ebo_lj_saveMobileProgress($barcode, $libraryId, $profileId, $data) === false) {
            return false;
        }
    }

    $current = $isComplete ? 5 : (int) ($data['in_progress'][(string) $bookId]['current_stage'] ?? 1);
    $stagesDone = [];
    for ($s = 1; $s <= 4; $s++) { $stagesDone[$s] = ($isComplete || $s < $current) ? 1 : 0; }

    return [
        'locked'            => false,
        'profile_id'        => $profileId,
        'journey_id'        => (int) $entry['journey_id'],
        'book_id'           => $bookId,
        'slug'              => get_post_field('post_name', $bookId),
        'title'             => $entry['title'],
        'image_url'         => $entry['image_url'],
        'level_key'         => $levelKey,
        'level_label'       => ebo_lj_levelLabel($levelKey),
        'is_completed'      => $isComplete,
        'current_stage'     => $current,
        'stages_done'       => $stagesDone,
        'content'           => ebo_lj_getStageContent($entry, $data),
        'journey_completed' => !empty($data['completed']),
    ];
}

// ─────────────────────────────────────────────────────────────────────────────
// PUBLIC HOME PREVIEW — the logged-out home page's journey slider
// ─────────────────────────────────────────────────────────────────────────────

/**
 * The profile whose Journey entries the public home slider shows. A visitor
 * has no library yet, so there's no profile of their own: use the AU
 * Learning Journey profile by title (both the AU and US profiles carry the
 * same 30 books), falling back to any profile that has entries. Filterable
 * so a site can point it elsewhere without touching this.
 */
function ebo_lj_getPreviewProfileId() {

    $found = get_posts([
        'post_type'      => 'profile',
        'post_status'    => 'publish',
        'title'          => 'Learning Journey AU',
        'posts_per_page' => 1,
        'fields'         => 'ids',
    ]);
    $profileId = $found ? (int) $found[0] : 0;

    if (!$profileId) {
        $any = get_posts(['post_type' => 'journey', 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids']);
        $profileId = $any ? (int) get_field('profile', $any[0]) : 0;
    }

    return (int) apply_filters('ebo_lj_preview_profile_id', $profileId);
}

/**
 * Journey entries for the public slider, flattened into map order (level,
 * then book_order) — the same order the member trail map walks. Only what
 * the slider draws: title, cover and the level label on each level's first
 * book. No progress: a visitor sees every book in colour, nothing locked.
 *
 * @return array  [ [ 'title' =>, 'image_url' =>, 'level_label' => string|null ], ... ]
 */
function ebo_lj_getPreviewNodes() {

    $profileId = ebo_lj_getPreviewProfileId();
    if (!$profileId) { return []; }

    $nodes = [];
    foreach (ebo_lj_getEntriesByLevel($profileId) as $levelKey => $entries) {
        foreach ($entries as $pos => $entry) {
            $nodes[] = [
                'title'       => html_entity_decode($entry['title'], ENT_QUOTES, 'UTF-8'),
                'image_url'   => $entry['image_url'],
                'level_label' => $pos === 0 ? ebo_lj_levelLabel($levelKey) : null,
            ];
        }
    }

    return $nodes;
}

// ─────────────────────────────────────────────────────────────────────────────
// MEMBER HOME MAP — the logged-in member's journey, with their own progress
// ─────────────────────────────────────────────────────────────────────────────

/**
 * The trail map's six zone images, in map order (the same art
 * learning-journey-map.js draws; one 1120x392 band per 5 books).
 */
function ebo_lj_getZoneImages() {
    $uploads = get_stylesheet_directory_uri() . '/assets/learning-journey-map/uploads/';
    return [
        $uploads . 'zone-1-8ce8284e.png',
        $uploads . 'zone-2-d70d3700.png',
        $uploads . 'zone-3-0791a9a0.png',
        $uploads . 'zone-4-73a28e99.png',
        $uploads . 'zone-5-af423dbb.png',
        $uploads . 'zone-6-15558c4a.png',
    ];
}

/**
 * The Learning Journey page books link into (/{lj-page-slug}/{book-slug}/
 * opens that book — see the rewrite rule above), or '' if there is none.
 */
function ebo_lj_getPageUrl() {
    $ids = ebo_lj_getRoutedPageIds();
    return $ids ? get_permalink($ids[0]) : '';
}

/**
 * Everything the member home map draws: each book in map order with the
 * member's state (completed / open / locked), stars and its link, plus which
 * book they're on. Same lock and progress rules as the Learning Journey page
 * (ebo_lj_getMobileJourneyData() over the web `progress`), so the two agree.
 *
 * @return array|null  null when the library has no profile / no journey
 */
function ebo_lj_getMemberMapData($barcode, $libraryId) {

    // asked for twice per page view (the template, and the script data in
    // ebo_loadScripts()), so build it once
    static $memo = [];
    $key = $barcode . '|' . $libraryId;
    if (array_key_exists($key, $memo)) { return $memo[$key]; }
    $memo[$key] = null;

    $journey = ebo_lj_getMobileJourneyData($barcode, $libraryId);
    if (!$journey || empty($journey['levels'])) { return null; }

    $ljUrl   = ebo_lj_getPageUrl();
    $nodes   = [];
    $current = null;

    foreach ($journey['levels'] as $level) {
        foreach ($level['books'] as $pos => $book) {

            if ($book['book_id'] === $journey['current_book']) { $current = count($nodes); }

            // stars: one per finished stage, the 5th for finishing the book
            // (learning-journey-map.js's buildStarsRow() rule)
            $stars = $book['is_completed'] ? 5 : ($book['is_locked'] ? 0 : max(0, min(4, (int) $book['current_stage'] - 1)));

            $nodes[] = [
                'book_id'     => (int) $book['book_id'],   // the member home's lock prompt unlocks by it
                'title'       => html_entity_decode($book['title'], ENT_QUOTES, 'UTF-8'),
                'image_url'   => $book['image_url'],
                'level_label' => $pos === 0 ? $level['level_label'] : null,
                'state'       => $book['is_completed'] ? 'completed' : ($book['is_locked'] ? 'locked' : 'open'),
                'stars'       => $stars,
                'url'         => $ljUrl ? trailingslashit($ljUrl) . $book['slug'] . '/' : '',
            ];
        }
    }

    // no current book yet (a new member): they start at the first open one
    if ($current === null) {
        foreach ($nodes as $i => $n) { if ($n['state'] === 'open') { $current = $i; break; } }
    }

    return $memo[$key] = ['nodes' => $nodes, 'current' => $current ?? 0, 'lj_url' => $ljUrl];
}

/**
 * The member home background follows where the member is on the journey.
 * Journeys 1-3 (The Bird Feeder, The Band, Fruit Salad) are blue and green;
 * after that it follows the map zone they're in. The later bands' colours
 * aren't signed off yet -- they're placeholders matched to each zone's art.
 */
function ebo_lj_memberBackgroundBand($currentIndex) {
    $currentIndex = (int) $currentIndex;
    if ($currentIndex < 3) { return 'start'; }
    return 'zone-' . (intdiv($currentIndex, 5) + 1);   // 5 books per map zone
}
