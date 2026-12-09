<?php
/**
 * ----------------------------------------------------------------
 * Return all libraries as JSON (lazy-loaded by the home page search)
 * Mirrors the LOTE4Kids ebo_getLibrariesJSON() handler.
 * ----------------------------------------------------------------
 */

add_action('wp_ajax_ebo_getLibrariesJSON', 'ebo_getLibrariesJSON');
add_action('wp_ajax_nopriv_ebo_getLibrariesJSON', 'ebo_getLibrariesJSON');

/**
 * ----------------------------------------------------------------
 * Log web activity via ajax (port of l4k_addWebActivityViaAjax)
 * Reuse the function ebo_addWebActivity
 * Just pass the parameters to it
 * ----------------------------------------------------------------
 */

add_action('wp_ajax_ebo_addWebActivityViaAjax', 'ebo_addWebActivityViaAjax');
add_action('wp_ajax_nopriv_ebo_addWebActivityViaAjax', 'ebo_addWebActivityViaAjax');

function ebo_addWebActivityViaAjax() {

    $alertCode = $_POST['alert_code'] ?? '';
    $dataArr   = [];

    if ($alertCode == '1060') {
        $dataArr = [
            'Activity Name'  => $_POST['activity_name'] ?? '',
            'Activity Title' => $_POST['activity_title'] ?? '',
            'Activity Type'  => $_POST['activity_type'] ?? ''];
    }

    if ($alertCode == '1062') {
        $dataArr = [
            'Story ID'    => $_POST['story_id'] ?? '',
            'Story Title' => $_POST['story_title'] ?? '',
            'Type'        => $_POST['type'] ?? ''];
    }

    if (!$alertCode || !$dataArr) {
        wp_send_json(['status' => 0, 'message' => 'Unknown or missing alert_code!']);
    }

    $insertID = ebo_addWebActivity($alertCode, $dataArr);

    if ($insertID) {
        $resultsArr = [
            'status'    => 1,
            'insert_id' => $insertID,
            'message'   => 'Successfully logged ' . $alertCode . '!'];
    } else {
        $resultsArr = [
            'status'  => 0,
            'message' => 'Unable to save to database!'];
    }

    wp_send_json($resultsArr);

}

function ebo_getLibrariesJSON() {

    $libArr = ebo_getLibraries();
    $list = [];

    if ($libArr) {
        foreach ($libArr as $l) {
            if (empty($l['library_id'])) continue;
            $hasPredefined = !empty($l['predefined_url']);
            $list[] = [
                'library_id'    => $l['library_id'],
                'title'         => $l['title'],
                'url'           => $hasPredefined ? $l['predefined_url'] : $l['lib_permalink'],
                'is_predefined' => $hasPredefined ? 1 : 0,
            ];
        }
    }

    wp_send_json($list);

}

/**
 * ----------------------------------------------------------------
 * Log in to a library by barcode — validates the entered barcode
 * against the library's "library_barcodes" ACF rows (prefix, length,
 * optional start/end date range) and, on a match, creates the session.
 * Mirrors the LOTE4Kids ebo_loginToLibrary() pattern (minus the
 * alternate_barcode table, teacher library, and activity logging).
 * ----------------------------------------------------------------
 */

add_action('wp_ajax_ebo_loginToLibrary', 'ebo_loginToLibrary');
add_action('wp_ajax_nopriv_ebo_loginToLibrary', 'ebo_loginToLibrary');

/**
 * ----------------------------------------------------------------
 * Trial checklist (pattern from lote4kids): check whether the logged-in
 * barcode is a trial (fn in functions-retrieve.php) and persist the
 * checklist state (fn in functions-update.php)
 * ----------------------------------------------------------------
 */

add_action('wp_ajax_ebo_checkIfBarcodeIsTrial', 'ebo_checkIfBarcodeIsTrial');
add_action('wp_ajax_nopriv_ebo_checkIfBarcodeIsTrial', 'ebo_checkIfBarcodeIsTrial');

/**
 * ----------------------------------------------------------------
 * Learning dashboard content (fn in functions-retrieve.php)
 * ----------------------------------------------------------------
 */

add_action('wp_ajax_ebo_getLearningDashboardContent', 'ebo_getLearningDashboardContent');
add_action('wp_ajax_nopriv_ebo_getLearningDashboardContent', 'ebo_getLearningDashboardContent');

add_action('wp_ajax_ebo_updateTrialActivityStatus', 'ebo_updateTrialActivityStatus');
add_action('wp_ajax_nopriv_ebo_updateTrialActivityStatus', 'ebo_updateTrialActivityStatus');

function ebo_loginToLibrary() {

    if (!session_id()) { session_start(); }

    // strip stray whitespace (pasted barcodes often carry a leading/trailing space)
    $barcode   = isset($_POST['barcode']) ? trim($_POST['barcode']) : '';
    $libraryId = isset($_POST['library_id']) ? intval($_POST['library_id']) : 0;

    // barcodes are alphanumeric only (the inputs filter as-you-type; this is the
    // server-side backstop for direct requests)
    if ($barcode !== '' && !preg_match('/^[a-zA-Z0-9]+$/', $barcode)) {
        wp_send_json([
            'status'  => 0,
            'message' => 'Invalid library barcode or card number. Please try again.',
        ]);
    }

    $libraryDetails  = $libraryId ? ebo_getLibraryDetails($libraryId) : null;
    $overallMatched  = false;
    $matchedErrorMsg = 'Invalid library barcode or card number. Please try again.';
    $matchedExpiredMsg = '';
    $isTeacherLibrary = ($libraryId && $libraryId === ebo_getTeacherLibraryID());

    // a teacher is trying to log in to the shared Teacher Login library:
    // their personal barcode lives in the alternate_barcode table (is_teacher=1),
    // not in the library's ACF barcode rows (pattern from lote4kids)
    if ($isTeacherLibrary) {

        global $wpdb;

        $teacherFound = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}alternate_barcode WHERE barcode = %s AND is_teacher = 1 LIMIT 1",
            $barcode
        ));

        if ($teacherFound) {

            // subscription expiry check
            $expired = false;
            if (!empty($teacherFound->expiration_date) && $teacherFound->expiration_date !== '0000-00-00 00:00:00') {
                $altExpiry = strtotime($teacherFound->expiration_date);
                $expired   = ($altExpiry === false || time() > $altExpiry);
            }

            if ($expired) {
                $matchedExpiredMsg = 'Barcode expired. Please contact us <a href="/contact-us" target="_blank">here</a>.';
            } else {

                // log them in to the WP CMS as well (their username is the barcode)
                $user = get_user_by('login', $teacherFound->barcode);
                if ($user) {
                    wp_set_current_user($user->ID);
                    wp_set_auth_cookie($user->ID, true);
                    update_user_meta($user->ID, 'last_login', current_time('mysql'));
                    ebo_prependUserLoginLog($user->ID); // wp_login does not fire for cookie-only logins
                }

                // rotate the single-device session token — any other device holding
                // the old token gets logged out by ebo_checkMemberLoggedIn()
                $_SESSION['session_token'] = bin2hex(random_bytes(32));
                $wpdb->update(
                    "{$wpdb->prefix}alternate_barcode",
                    ['session_token' => $_SESSION['session_token']],
                    ['barcode' => $barcode],
                    ['%s'],
                    ['%s']
                );

                $overallMatched = true;
            }
        }

    }

    if (!$overallMatched && $libraryDetails && !empty($libraryDetails['barcodes']) && is_array($libraryDetails['barcodes'])) {

        global $wpdb;

        foreach ($libraryDetails['barcodes'] as $b) {

            $matchedBarcode = true;
            $skipDateCheck  = false;

            // check barcode prefix (must start with it)
            if (!empty($b['barcode_prefix']) && stripos($barcode, $b['barcode_prefix']) !== 0) {
                $matchedBarcode = false;
            }

            // check barcode length
            if (!empty($b['barcode_length']) && strlen($barcode) != intval($b['barcode_length'])) {
                $matchedBarcode = false;
            }

            // check the alternate_barcode table: validate this barcode's own expiry.
            // If it exists there (and isn't expired), skip the ACF date-range check.
            if ($matchedBarcode) {
                $alt = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}alternate_barcode WHERE barcode = %s LIMIT 1",
                    $barcode
                ));
                if ($alt) {
                    if (!empty($alt->expiration_date) && $alt->expiration_date !== '0000-00-00 00:00:00') {
                        $altExpiry = strtotime($alt->expiration_date);
                        if ($altExpiry === false || time() > $altExpiry) {
                            $matchedBarcode = false;
                            $matchedExpiredMsg = 'Barcode expired. Please contact us <a href="/contact-us" target="_blank">here</a>.';
                        }
                    }
                    $skipDateCheck = true; // found in alternate table -> skip the ACF window
                }
            }

            // check validity window only if both dates are set and not already validated above
            if (!$skipDateCheck && $matchedBarcode && !empty($b['barcode_start_date']) && !empty($b['barcode_end_date'])) {
                $start = strtotime($b['barcode_start_date']);
                $end   = strtotime($b['barcode_end_date']);
                $now   = time();
                if ($now < $start || $now > $end) {
                    $matchedBarcode = false;
                    $matchedExpiredMsg = 'Barcode expired. Please contact us <a href="/contact-us" target="_blank">here</a>.';
                }
            }

            if ($matchedBarcode) { $overallMatched = true; break; }
        }
    }

    if ($overallMatched) {

        // record the login in user_login_logs; its row id is the session ownerID
        $_SESSION['ownerID'] = ebo_addUserLoginActivity(
            '900',
            strtoupper($barcode),
            get_field('library_group_name', $libraryId),
            get_field('library_group_region', $libraryId),
            'english',
            current_time('mysql'),
            '', '', 'active'
        );

        $_SESSION['library_id']        = $libraryId;
        $_SESSION['library_barcode']   = strtoupper($barcode);
        $_SESSION['library_name']      = get_the_title($libraryId);
        $_SESSION['library_permalink'] = get_permalink($libraryId);
        $_SESSION['library_group']     = get_field('library_group_name', $libraryId);
        $_SESSION['library_region']    = get_field('library_group_region', $libraryId);
        $_SESSION['library_remember']  = isset($_POST['remember']) ? intval($_POST['remember']) : 0;
        $_SESSION['is_teacher']        = $isTeacherLibrary ? 1 : 0;
        // auto-login token (pattern from lote4kids): stored on the session so the
        // single-book "Copy Link" can append ?auth=TOKEN for a shareable auto-login link
        $_SESSION['auth_token']        = get_field('auto_login_auth_token', $libraryId);
        $_SESSION['auto_login_status'] = get_field('auto_login_status', $libraryId);

        ebo_addWebActivity('900'); // record event 900 for member login (web_activity table)

        // return the member to the page they originally tried to access (saved by
        // ebo_checkMemberLoggedIn), then clear it so a later login doesn't reuse it
        $redirectTo = !empty($_SESSION['redirect_to']) ? $_SESSION['redirect_to'] : home_url('/member-home');
        unset($_SESSION['redirect_to']);

        wp_send_json([
            'status'      => 1,
            'message'     => 'Session started and saved!',
            'redirect_to' => $redirectTo,
        ]);
    }

    wp_send_json([
        'status'  => 0,
        'message' => $matchedExpiredMsg ? $matchedExpiredMsg : $matchedErrorMsg,
    ]);

}

/**
 * ----------------------------------------------------------------
 * Teacher profile (pattern from lote4kids): avatar upload, name edit,
 * profile info edit, email uniqueness check, newsletter toggle.
 * All require a logged-in WP user (the teacher's subscriber account).
 * ----------------------------------------------------------------
 */

// handle teacher avatar upload
add_action('wp_ajax_ebo_upload_teacher_avatar', 'ebo_upload_teacher_avatar');
function ebo_upload_teacher_avatar() {
    check_ajax_referer('ebo_avatar_nonce', 'nonce');

    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Not logged in']);
    }

    if (empty($_FILES['avatar'])) {
        wp_send_json_error(['message' => 'No file provided']);
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $user_id       = get_current_user_id();
    $attachment_id = media_handle_upload('avatar', 0);

    if (is_wp_error($attachment_id)) {
        wp_send_json_error(['message' => $attachment_id->get_error_message()]);
    }

    // delete old avatar attachment if one exists
    $old_id = get_user_meta($user_id, 'ebo_avatar_attachment_id', true);
    if ($old_id) {
        wp_delete_attachment($old_id, true);
    }

    update_user_meta($user_id, 'ebo_avatar_attachment_id', $attachment_id);

    $url = wp_get_attachment_image_url($attachment_id, 'thumbnail');
    wp_send_json_success(['url' => $url]);
}

// handle teacher name edit
add_action('wp_ajax_ebo_update_teacher_name', 'ebo_update_teacher_name');
function ebo_update_teacher_name() {
    check_ajax_referer('ebo_name_nonce', 'nonce');

    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Not logged in']);
    }

    $name = sanitize_text_field($_POST['name']);

    if (empty($name)) {
        wp_send_json_error(['message' => 'Name cannot be empty']);
    }

    $user_id = get_current_user_id();
    wp_update_user(['ID' => $user_id, 'display_name' => $name]);

    wp_send_json_success(['name' => $name]);
}

// handle teacher information edit
add_action('wp_ajax_ebo_update_teacher_info', 'ebo_update_teacher_info');
function ebo_update_teacher_info() {
    check_ajax_referer('ebo_info_nonce', 'nonce');

    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Not logged in']);
    }

    $user_id = get_current_user_id();

    $fields  = ['email', 'school', 'country', 'state', 'phone', 'currency'];
    $updated = [];

    foreach ($fields as $field) {
        if (isset($_POST[$field])) {
            $value = sanitize_text_field($_POST[$field]);
            if ($field === 'email') {
                if (!is_email($value)) {
                    wp_send_json_error(['message' => 'Invalid email address']);
                }
                wp_update_user(['ID' => $user_id, 'user_email' => $value]);
            } else {
                update_user_meta($user_id, $field, $value);
            }
            $updated[$field] = $value;
        }
    }

    wp_send_json_success($updated);
}

// handle teacher email uniqueness
add_action('wp_ajax_ebo_check_email_unique', 'ebo_check_email_unique');
function ebo_check_email_unique() {

    if (!check_ajax_referer('ebo_info_nonce', 'nonce', false)) {
        wp_send_json_error(['message' => 'Security check failed.']);
    }

    $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';

    if (!is_email($email)) {
        wp_send_json_error(['message' => 'Please enter a valid email address.']);
    }

    $existing_user = get_user_by('email', $email);

    if ($existing_user && $existing_user->ID !== get_current_user_id()) {
        wp_send_json_error(['message' => 'This email address is already associated with another account.']);
    }

    wp_send_json_success();

}

// handle teacher's newsletter status
add_action('wp_ajax_ebo_update_newsletter_subscription', 'ebo_update_newsletter_subscription');
function ebo_update_newsletter_subscription() {
    check_ajax_referer('ebo_info_nonce', 'nonce');

    $value        = intval($_POST['value']); // sanitize to 0 or 1
    $value        = ($value === 1) ? 1 : 0;
    $user_id      = get_current_user_id();
    $user_details = get_userdata($user_id);

    if (!$user_id) {
        wp_send_json_error(['message' => 'Not logged in.']);
    }

    update_user_meta($user_id, 'newsletter_subscription', $value);
    ebo_sendTeacherNewsletterEmail($user_details->user_email, $value);

    wp_send_json_success(['newsletter_subscription' => $value]);
}

/**
 * ----------------------------------------------------------------
 * Favorites / Want to Read toolbox widgets (pattern from lote4kids,
 * with COLLECTION standing in for language): per-column config, the
 * rendered list, a single book row, and the full toolbox item.
 * ----------------------------------------------------------------
 */

function ebo_getBookListToolboxConfig($column) {

    if ($column === 'favorites') {
        return [
            'wrapperClass' => 'favorites-wrapper',
            'toggleId'     => 'favorites-toggle',
            'menuId'       => 'favorites-menu',
            'icon'         => 'lni lni-heart',
            'tooltip'      => 'My Favorites',
            'heading'      => 'My Favorites',
            'openLabel'    => 'Open Favorites',
            'listLabel'    => 'Favorite Books',
            'ariaLabel'    => 'Favorites',
        ];
    }

    return [
        'wrapperClass' => 'for-later-wrapper',
        'toggleId'     => 'for-later-toggle',
        'menuId'       => 'for-later-menu',
        'icon'         => 'lni lni-star-fat',
        'tooltip'      => 'Want to Read',
        'heading'      => 'Want to Read',
        'openLabel'    => 'Open Want to Read',
        'listLabel'    => 'Want to Read Books',
        'ariaLabel'    => 'Want to Read',
    ];

}

/**
 * Render just the <ul> list (heading + book items) for a column. This is the
 * heavy part — one post lookup + a couple of meta reads per saved book — so it
 * is only run when the menu is actually opened (lazy) or after a save.
 */
function ebo_renderBookListMenuInner($column, $books = null) {

    if ($books === null) { $books = ebo_getCharacterBookList($column); }
    $cfg = ebo_getBookListToolboxConfig($column);

    // both lists are flat; each row carries its own collection badge
    $rows = []; // [ ['id' => bookId, 'collection' => collectionId], ... ] in saved order
    foreach ($books as $entry) {
        $bId = isset($entry['book_id']) ? intval($entry['book_id']) : 0;
        if (!$bId) { continue; }
        $cId = isset($entry['collection']) ? intval($entry['collection']) : 0;
        if (!$cId) { $cId = (int) get_post_meta($bId, 'book_details_collection', true); }
        $rows[] = ['id' => $bId, 'collection' => $cId];
    }

    // cluster same-collection books together: collections keep their first-saved
    // order, books keep their saved order within each collection
    $byCollection = [];
    foreach ($rows as $row) { $byCollection[$row['collection']][] = $row; }
    $rows = $byCollection ? array_merge(...array_values($byCollection)) : [];

    ob_start();
    ?>
    <ul aria-label="<?php echo esc_attr($cfg['listLabel']); ?>">
        <li><a class='heading'><?php echo esc_html($cfg['heading']); ?></a></li>
        <?php foreach ($rows as $row) : ?>
            <?php echo ebo_renderBookListRow($row['id'], $column, $row['collection']); ?>
        <?php endforeach; ?>
    </ul>
    <?php
    return ob_get_clean();

}

/**
 * Render a single book row (cover + title + collection badge + remove button)
 * for the toolbox lists. Rows that resolve to a playable video open their list
 * page on that video (referenced by a #book-<id> fragment); the rest (games,
 * PDF-only books) open their own book page.
 */
function ebo_renderBookListRow($bId, $column, $collectionId = 0) {

    $storyId = get_post_meta($bId, 'native_story', true);
    $bTitle  = $storyId ? get_the_title($storyId) : get_the_title($bId);
    if (!$bTitle) { return ''; }
    // ebo_forceHttps(): covers saved before the https move still hold http://
    // URLs, which the browser blocks as mixed content — the row's thumbnail
    // renders as a broken image
    $bCover = ebo_forceHttps(get_post_meta($bId, 'book_image_url', true));

    $collectionName = $collectionId ? (get_field('display_title', $collectionId) ?: get_the_title($collectionId)) : '';

    $playableId = ebo_resolvePlayableBook($bId);
    $listUrl    = ($column === 'favorites') ? ebo_getFavoritesPageURL() : ebo_getWantToReadPageURL();
    $bHref      = ($playableId && $listUrl) ? ($listUrl . '#book-' . $playableId) : get_permalink($bId);

    ob_start();
    ?>
    <li><a href="<?php echo esc_url($bHref); ?>"><?php if ($bCover) : ?><img class="book-cover" src="<?php echo esc_url($bCover); ?>" alt="" loading="lazy" decoding="async"><?php endif; ?><?php echo esc_html($bTitle); ?><?php if ($collectionName) : ?><span class="book-collection--row" title="<?php echo esc_attr($collectionName); ?>"><?php echo esc_html($collectionName); ?></span><?php endif; ?></a><button type="button" class="ebo-remove-book" data-column="<?php echo esc_attr($column); ?>" data-book-id="<?php echo esc_attr($bId); ?>" data-tooltip="Remove" aria-label="Remove"><i class="lni lni-xmark"></i></button></li>
    <?php
    return ob_get_clean();

}

/**
 * Render the full toolbox item (wrapper + toggle + menu) for a column.
 * Returns '' when there is nothing to show.
 *
 * $lazy = true renders only a lightweight shell (toggle + placeholder menu with
 * data-loaded="0"); the real list is fetched via ajax on first open. This keeps
 * the per-book rendering off every page load. footer.php uses lazy mode; the
 * save handlers use full mode so the inserted item already shows the new entry.
 */
function ebo_renderBookListToolboxItem($column, $lazy = false) {

    $ownerId = isset($_SESSION['ownerID']) ? intval($_SESSION['ownerID']) : 0;
    if (!$ownerId) { return ''; }

    $books = ebo_getCharacterBookList($column);
    if (empty($books)) { return ''; }

    $cfg = ebo_getBookListToolboxConfig($column);

    ob_start();
    ?>
    <div class="toolbox-item <?php echo esc_attr($cfg['wrapperClass']); ?>" aria-label="<?php echo esc_attr($cfg['ariaLabel']); ?>">
        <div id="<?php echo esc_attr($cfg['toggleId']); ?>" aria-label="<?php echo esc_attr($cfg['openLabel']); ?>" class='toolbox-link' data-tooltip='<?php echo esc_attr($cfg['tooltip']); ?>' role="button" tabindex="0"><i class="<?php echo esc_attr($cfg['icon']); ?>"></i></div>
        <div id="<?php echo esc_attr($cfg['menuId']); ?>" class='toolbox-content' data-column="<?php echo esc_attr($column); ?>" data-loaded="<?php echo $lazy ? '0' : '1'; ?>">
            <?php if ($lazy) : ?>
                <ul aria-label="<?php echo esc_attr($cfg['listLabel']); ?>">
                    <li><a class='heading'><?php echo esc_html($cfg['heading']); ?></a></li>
                </ul>
            <?php else : ?>
                <?php echo ebo_renderBookListMenuInner($column, $books); ?>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();

}

/**
 * Ajax: fetch the rendered list for a column (lazy-load on first menu open).
 */
add_action('wp_ajax_ebo_getBookListToolbox', 'ebo_getBookListToolbox');
add_action('wp_ajax_nopriv_ebo_getBookListToolbox', 'ebo_getBookListToolbox');

function ebo_getBookListToolbox() {

    if (!check_ajax_referer('ebo_book_list_nonce', 'nonce', false)) {
        wp_send_json_error(['message' => 'Security check failed.']);
    }

    $column = isset($_POST['column']) ? sanitize_text_field($_POST['column']) : '';
    if (!in_array($column, ['favorites', 'for_later'], true)) {
        wp_send_json_error(['message' => 'Invalid list.']);
    }

    wp_send_json_success(['list_html' => ebo_renderBookListMenuInner($column)]);

}

/**
 * Ajax: remove a book from a saved list (favorites / for_later) for the current
 * member. Reusable from anywhere (toolbox popup, single-book buttons, etc.).
 */
add_action('wp_ajax_ebo_removeBookFromListViaAjax', 'ebo_removeBookFromListViaAjax');
add_action('wp_ajax_nopriv_ebo_removeBookFromListViaAjax', 'ebo_removeBookFromListViaAjax');

function ebo_removeBookFromListViaAjax() {

    if (!check_ajax_referer('ebo_book_list_nonce', 'nonce', false)) {
        wp_send_json_error(['message' => 'Security check failed.']);
    }

    $ownerId = isset($_SESSION['ownerID']) ? intval($_SESSION['ownerID']) : 0;
    $bookId  = isset($_POST['book_id']) ? intval($_POST['book_id']) : 0;
    $column  = isset($_POST['column']) ? sanitize_text_field($_POST['column']) : '';

    if (!in_array($column, ['favorites', 'for_later'], true)) {
        wp_send_json_error(['message' => 'Invalid list.']);
    }
    if (!$ownerId) {
        wp_send_json_error(['message' => 'No active member session.']);
    }
    if (!$bookId) {
        wp_send_json_error(['message' => 'Missing book.']);
    }

    $list = ebo_readCharacterBookColumn($ownerId, $column);

    $list = array_values(array_filter($list, function ($item) use ($bookId) {
        return !(isset($item['book_id']) && intval($item['book_id']) === $bookId);
    }));

    if (ebo_writeCharacterBookColumn($ownerId, $column, $list) === false) {
        wp_send_json_error(['message' => 'Unable to update list.']);
    }

    wp_send_json_success([
        'list'         => $list,
        'count'        => count($list),
        'toolbox_html' => ebo_renderBookListToolboxItem($column),
    ]);

}

/**
 * Ajax: mark a book as Favorite / Want to Read for the current member.
 * Appends { book_id, collection } to the JSON in wp_characters.{column}.
 * One shared handler dispatched by two actions (each with its own nonce).
 */
add_action('wp_ajax_ebo_markFavoriteViaAjax', 'ebo_markFavoriteViaAjax');
add_action('wp_ajax_nopriv_ebo_markFavoriteViaAjax', 'ebo_markFavoriteViaAjax');
add_action('wp_ajax_ebo_markForLaterViaAjax', 'ebo_markForLaterViaAjax');
add_action('wp_ajax_nopriv_ebo_markForLaterViaAjax', 'ebo_markForLaterViaAjax');

function ebo_markFavoriteViaAjax() { ebo_markBookInList('favorites', 'ebo_favorite_nonce'); }
function ebo_markForLaterViaAjax() { ebo_markBookInList('for_later', 'ebo_for_later_nonce'); }

function ebo_markBookInList($column, $nonceAction) {

    if (!check_ajax_referer($nonceAction, 'nonce', false)) {
        wp_send_json_error(['message' => 'Security check failed.']);
    }

    $ownerId    = isset($_SESSION['ownerID']) ? intval($_SESSION['ownerID']) : 0;
    $bookId     = isset($_POST['book_id']) ? intval($_POST['book_id']) : 0;
    $collection = isset($_POST['collection']) ? intval($_POST['collection']) : 0;

    if (!$ownerId) {
        wp_send_json_error(['message' => 'No active member session.']);
    }
    if (!$bookId) {
        wp_send_json_error(['message' => 'Missing book.']);
    }

    // fall back to the book's own collection when the caller didn't send one
    if (!$collection) { $collection = (int) get_post_meta($bookId, 'book_details_collection', true); }

    $list = ebo_readCharacterBookColumn($ownerId, $column);

    // avoid duplicate entries for the same book
    $alreadyExists = false;
    foreach ($list as $item) {
        if (isset($item['book_id']) && intval($item['book_id']) === $bookId) {
            $alreadyExists = true;
            break;
        }
    }

    if (!$alreadyExists) {
        $list[] = [
            'book_id'    => $bookId,
            'collection' => $collection,
        ];
    }

    if (ebo_writeCharacterBookColumn($ownerId, $column, $list) === false) {
        wp_send_json_error(['message' => 'Unable to save book.']);
    }

    wp_send_json_success([
        'list'           => $list,
        'already_exists' => $alreadyExists,
        'toolbox_html'   => ebo_renderBookListToolboxItem($column),
    ]);

}

/**
 * ----------------------------------------------------------------
 * Learning Journey — init / mark-stage / unlock-recaptcha
 * (data-layer logic lives in functions/functions-learning-journey.php)
 * ----------------------------------------------------------------
 */

add_action('wp_ajax_ebo_lj_init_journey', 'ebo_lj_ajax_init_journey');
add_action('wp_ajax_nopriv_ebo_lj_init_journey', 'ebo_lj_ajax_init_journey');

function ebo_lj_ajax_init_journey() {

    if (!session_id()) { session_start(); }
    check_ajax_referer('ebo_lj_nonce', 'nonce');

    $bookId    = intval($_POST['post_id'] ?? 0);
    $libraryId = intval($_SESSION['library_id'] ?? 0);
    $barcode   = strtoupper($_SESSION['library_barcode'] ?? '');
    $profileId = $libraryId ? (int) get_field('profile', $libraryId) : 0;

    if (!$bookId || !$barcode || !$libraryId || !$profileId) {
        wp_send_json_error(['message' => 'Missing post_id or session.']);
    }

    $entry = ebo_lj_getEntryForBook($profileId, $bookId);
    if (!$entry) {
        wp_send_json_error(['message' => 'Book is not part of this Learning Journey.']);
    }

    // A Journey entry can have both a Flipbook and a Read Along variant, so
    // $bookId here could be either one depending on which slug the reader
    // actually opened — normalize to the entry's primary variant so
    // completed_books/in_progress/current_book are always keyed the same
    // way regardless of which variant was used to get here.
    $bookId = $entry['book_id'];

    $progress = ebo_lj_initProgress($barcode, $libraryId, $profileId);
    if (!$progress) {
        wp_send_json_error(['message' => 'Could not create or load your Journey progress row — check the PHP error log.']);
    }

    $data       = $progress['data'];
    $isComplete = in_array($bookId, $data['completed_books'] ?? [], true);

    // every unlocked book gets its own in_progress bucket now (not just a
    // single "current" one) — recaptcha can leave an earlier book unfinished
    // while the user plays a later one, and both stay independently resumable
    if (!$isComplete) {
        $data['current_book'] = $bookId; // "last opened" bookkeeping only
        foreach (ebo_lj_getEntriesByLevel($profileId) as $levelKey => $entries) {
            foreach ($entries as $e) {
                if ($e['book_id'] === $bookId) { $data['current_level'] = $levelKey; break 2; }
            }
        }
        ebo_lj_ensureStageIndexes($data, $entry);
        if (ebo_lj_saveProgress($barcode, $libraryId, $profileId, $data) === false) {
            wp_send_json_error(['message' => 'Could not save progress — check the PHP error log.']);
        }
    }

    // Dev/testing convenience: stage_1/stage_2's pool pick is normally rolled
    // once and persisted (ebo_lj_ensureStageIndexes()) so a real reader
    // always sees the same item 
    $renderData = $data;
    if (isset($_POST['test_cycle_index'])) {
        $cycleIndex = max(0, intval($_POST['test_cycle_index']));
        $key = (string) $bookId;
        if (!isset($renderData['in_progress'][$key])) {
            $renderData['in_progress'][$key] = ['current_stage' => 1];
        }
        if (!empty($entry['stage_1'])) {
            $renderData['in_progress'][$key]['stage_1_index'] = $cycleIndex % count($entry['stage_1']);
        }
        if (!empty($entry['stage_2'])) {
            $renderData['in_progress'][$key]['stage_2_index'] = $cycleIndex % count($entry['stage_2']);
        }
    }

    // Dev/testing convenience: Stage 3 normally branches on the entry's own
    // stage_3_presentation field (flipbook/read_along/random), which only
    // changes by editing the Journey post itself. 
    $renderEntry = $entry;
    if (isset($_POST['test_stage3_presentation'])) {
        $forcedPresentation = sanitize_text_field($_POST['test_stage3_presentation']);
        if (in_array($forcedPresentation, ['flipbook', 'read_along'], true)) {
            $renderEntry['stage_3_presentation'] = $forcedPresentation;
        }
    }

    $content = ebo_lj_getStageContent($renderEntry, $renderData);

    if ($isComplete) {
        $stagesDone = [1 => 1, 2 => 1, 3 => 1, 4 => 1];
    } else {
        $current    = (int) ($data['in_progress'][(string) $bookId]['current_stage'] ?? 1);
        $stagesDone = [];
        for ($s = 1; $s <= 4; $s++) { $stagesDone[$s] = ($s < $current) ? 1 : 0; }
    }

    wp_send_json_success([
        'content'          => $content,
        'stages_done'      => $stagesDone,
        'is_completed'     => $isComplete,      
        'journey_completed'=> ebo_lj_isLastBookOfJourney($profileId, $bookId),
    ]);
}

add_action('wp_ajax_ebo_lj_mark_stage', 'ebo_lj_ajax_mark_stage');
add_action('wp_ajax_nopriv_ebo_lj_mark_stage', 'ebo_lj_ajax_mark_stage');

function ebo_lj_ajax_mark_stage() {

    if (!session_id()) { session_start(); }
    check_ajax_referer('ebo_lj_nonce', 'nonce');

    $bookId    = intval($_POST['post_id'] ?? 0);
    $stageNum  = intval($_POST['stage_num'] ?? 0);
    $libraryId = intval($_SESSION['library_id'] ?? 0);
    $barcode   = strtoupper($_SESSION['library_barcode'] ?? '');
    $profileId = $libraryId ? (int) get_field('profile', $libraryId) : 0;

    if (!$bookId || !$stageNum || !$barcode || !$libraryId || !$profileId) {
        wp_send_json_error(['message' => 'Missing parameters.']);
    }

    $progress = ebo_lj_getProgress($barcode, $libraryId, $profileId);
    if (!$progress) {
        wp_send_json_error(['message' => 'No progress row exists yet for this barcode — open a book first to create one. If this keeps happening, check the PHP error log for an ebo_lj_initProgress insert failure.']);
    }

    // A Journey entry can have both a Flipbook and a Read Along variant, so
    // $bookId here could be either one depending on which slug the reader
    // actually opened 
    $entry = ebo_lj_getEntryForBook($profileId, $bookId);
    if (!$entry) {
        wp_send_json_error(['message' => 'Book is not part of this Learning Journey.']);
    }
    $bookId = $entry['book_id'];

    // any unlocked book can be advanced now — not just a single "current"
    // one — since recaptcha lets the user skip ahead while an earlier book
    // sits unfinished;
    $entriesByLevel = ebo_lj_getEntriesByLevel($profileId);
    $levelKey = null;
    foreach ($entriesByLevel as $lk => $entries) {
        foreach ($entries as $e) { if ($e['book_id'] === $bookId) { $levelKey = $lk; break 2; } }
    }

    if (!$levelKey || !ebo_lj_isBookUnlocked($bookId, $levelKey, $entriesByLevel, $progress['data'])) {
        wp_send_json_error(['message' => 'This book is locked.']);
    }

    $data = ebo_lj_markStageComplete($barcode, $libraryId, $profileId, $bookId, $stageNum);
    if (!$data) {
        wp_send_json_error(['message' => 'Could not save progress — check the PHP error log for an ebo_lj_saveProgress update failure.']);
    }

    ebo_addWebActivity('1060', [
        'Activity Name'  => 'Learning Journey',
        'Activity Title' => get_the_title($bookId),
        'Activity Type'  => 'Stage ' . $stageNum,
    ]);

    wp_send_json_success([
        'stage'   => $stageNum,
        'marked'  => true,
        'progress'=> $data,       
        'journey_completed' => ebo_lj_isLastBookOfJourney($profileId, $bookId),
    ]);
}

// Web-only: reads barcode/library from $_SESSION. Mobile (no PHP session) uses
// the param-based `learning-journey-recaptcha-unlock` endpoint (single-endpoint.php),
// which writes `mobile_progress` instead of this function's `progress`.
add_action('wp_ajax_ebo_lj_unlock_recaptcha', 'ebo_lj_ajax_unlock_recaptcha');
add_action('wp_ajax_nopriv_ebo_lj_unlock_recaptcha', 'ebo_lj_ajax_unlock_recaptcha');

function ebo_lj_ajax_unlock_recaptcha() {

    if (!session_id()) { session_start(); }
    check_ajax_referer('ebo_lj_nonce', 'nonce');

    $bookId    = intval($_POST['post_id'] ?? 0); // the locked book the user clicked
    $libraryId = intval($_SESSION['library_id'] ?? 0);
    $barcode   = strtoupper($_SESSION['library_barcode'] ?? '');
    $profileId = $libraryId ? (int) get_field('profile', $libraryId) : 0;

    if (!$bookId || !$barcode || !$libraryId || !$profileId) {
        wp_send_json_error(['message' => 'Missing session.']);
    }

   
    if (!ebo_lj_getEntryForBook($profileId, $bookId)) {
        wp_send_json_error(['message' => 'Book is not part of this Learning Journey.']);
    }

    
    if (function_exists('hcaptcha')) {
        $hcaptchaToken = sanitize_text_field($_POST['h-captcha-response'] ?? '');
        if (!$hcaptchaToken) {
            wp_send_json_error(['message' => 'Please complete the captcha.']);
        }

        $verify = wp_remote_post('https://hcaptcha.com/siteverify', [
            'body' => [
                'secret'   => hcaptcha()->settings()->get_secret_key(),
                'response' => $hcaptchaToken,
            ],
        ]);
        if (is_wp_error($verify)) {
            wp_send_json_error(['message' => 'Captcha verification error.']);
        }
        $result = json_decode(wp_remote_retrieve_body($verify), true);
        if (empty($result['success'])) {
            wp_send_json_error(['message' => 'Captcha verification failed.']);
        }
    }

    $data = ebo_lj_unlockRecaptcha($barcode, $libraryId, $profileId, $bookId);
    if (!$data) {
        wp_send_json_error(['message' => 'Could not save progress — check the PHP error log.']);
    }

    wp_send_json_success(['unlocked' => true, 'progress' => $data]);
}
?>
