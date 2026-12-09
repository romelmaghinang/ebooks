<?php
/**
 * ----------------------------------------------------------------
 * DB writes
 * ----------------------------------------------------------------
 */

/**
 * Record user login activity (user_login_logs table). Returns the row id,
 * which is used as the session ownerID. Reuses an existing row for the same
 * barcode + device combination. Mirrors the LOTE4Kids ebo_addUserLoginActivity().
 */
function ebo_addUserLoginActivity($alertCode, $barCode, $libraryGroup, $region, $language, $time, $osType, $deviceType, $status) {

    global $wpdb;
    $table = $wpdb->prefix . 'user_login_logs';

    // reuse the existing row for the same barcode + os + device, if any
    $existingID = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT id FROM $table WHERE barcode = %s AND os_type = %s AND device_type = %s LIMIT 1",
            $barCode,
            $osType,
            $deviceType
        )
    );

    if ($existingID) { return $existingID; } // record exists, return its ID

    $wpdb->insert(
        $table,
        [
            'alert_code'    => $alertCode,
            'barcode'       => $barCode,
            'library_group' => $libraryGroup,
            'region'        => $region,
            'language'      => $language,
            'time'          => $time,
            'os_type'       => $osType,
            'device_type'   => $deviceType,
            'status'        => $status,
        ],
        ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
    );

    return $wpdb->insert_id; // ID of the newly inserted record
}

/**
 * Record a mobile-app activity event (mobile_activity table). Returns the new
 * row id. The mobile counterpart to the web activity log: `alert_code` is the
 * activity type (an integer code on EBO), `data` carries the per-activity detail
 * blob, and `time` is set server-side. Mirrors the LOTE4Kids
 * record-mobile-activity endpoint.
 */
function ebo_addMobileActivity($alertCode, $barCode, $libraryName, $region, $data, $ip, $osType, $deviceType, $status) {

    global $wpdb;

    $wpdb->insert(
        $wpdb->prefix . 'mobile_activity',
        [
            'alert_code'   => (int) $alertCode,   // mediumint column on EBO
            'barcode'      => $barCode,
            'library_name' => $libraryName,
            'region_name'  => $region,
            'data'         => $data,
            'ip'           => $ip,
            'time'         => current_time('mysql'), // EBO's column has no default
            'os_type'      => $osType,
            'device_type'  => $deviceType,
            'status'       => $status,
        ],
        ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
    );

    return $wpdb->insert_id; // ID of the newly inserted record
}

/**
 * ----------------------------------------------------------------
 * Record activity - web (wp_web_activity table)
 * Mirrors LOTE4Kids l4k_addWebActivity(): library context comes from
 * the session, details go into `data` as JSON. Unlike l4k, `time` is
 * set explicitly — the EBO table has no CURRENT_TIMESTAMP default.
 * ----------------------------------------------------------------
 */

function ebo_addWebActivity($alertCode, $dataArr = array()) {

    global $wpdb;

    $wpdb->insert(
        $wpdb->prefix . 'web_activity',
        array(
            'alert_code'   => $alertCode,
            'barcode'      => strtoupper($_SESSION['library_barcode'] ?? ''),
            'library_name' => $_SESSION['library_group'] ?? '', // save the group name instead of the library name
            'region_name'  => $_SESSION['library_region'] ?? '',
            'data'         => json_encode($dataArr),
            'ip'           => ebo_getClientIP(),
            'time'         => current_time('mysql'),
        )
    );

    return $wpdb->insert_id;

}

/**
 * ----------------------------------------------------------------
 * Characters table (pattern from lote4kids functions-avatar.php, trimmed):
 * one row per member (session ownerID), holding the saved-book lists as
 * JSON — `favorites` and `for_later` (Want to Read). Created once via a
 * versioned option so the schema check doesn't run on every request.
 * ----------------------------------------------------------------
 */

function ebo_charactersTable() {
    global $wpdb;
    return $wpdb->prefix . 'characters';
}

add_action('init', 'ebo_ensureCharactersTable', 5);

function ebo_ensureCharactersTable() {

    if (get_option('ebo_characters_db_version') === '1') { return; }

    global $wpdb;
    $table   = ebo_charactersTable();
    $charset = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        ownerId bigint(20) unsigned NOT NULL,
        favorites longtext DEFAULT NULL,
        for_later longtext DEFAULT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY ownerId (ownerId)
    ) {$charset};");

    update_option('ebo_characters_db_version', '1');

}

/**
 * Read + decode a saved-book column for an ownerId ([] when absent),
 * and write a list back (creating the member's row on first save).
 */

function ebo_readCharacterBookColumn($ownerId, $column) {

    global $wpdb;

    $current = $wpdb->get_var($wpdb->prepare(
        "SELECT {$column} FROM " . ebo_charactersTable() . " WHERE ownerId = %d",
        $ownerId
    ));

    $list = ($current) ? json_decode($current, true) : [];
    return is_array($list) ? $list : [];

}

function ebo_writeCharacterBookColumn($ownerId, $column, $list) {

    global $wpdb;
    $table = ebo_charactersTable();

    // first save for this member -> create their row
    $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$table} (ownerId) VALUES (%d)", $ownerId));

    return $wpdb->update(
        $table,
        [$column => wp_json_encode(array_values($list))],
        ['ownerId' => $ownerId],
        ['%s'],
        ['%d']
    );

}

/**
 * ----------------------------------------------------------------
 * Update alternate_barcode w/ the barcode's current trial activity
 * (pattern from l4k_updateTrialActivityStatus, EBO activity keys)
 * ----------------------------------------------------------------
 */

function ebo_updateTrialActivityStatus() {

    global $wpdb;
    $table = $wpdb->prefix . 'alternate_barcode';

    $barcode = isset($_POST['barcode']) ? sanitize_text_field($_POST['barcode']) : '';

    // merge with the stored state — ticks are one-way (a posted '0' or a key
    // missing from the payload never downgrades a stored '1', so partial
    // payloads from a library with only some items configured, or ticks the
    // server auto-set on page visits, are never clobbered)
    $current = $wpdb->get_var($wpdb->prepare("SELECT data FROM {$table} WHERE barcode = %s", $barcode));
    $stored  = json_decode((string) $current, true);
    if (!is_array($stored)) { $stored = []; }

    $keys       = ebo_trialActivityKeys();
    $activities = array_merge(array_fill_keys($keys, '0'), array_intersect_key($stored, array_flip($keys)));
    foreach ($keys as $key) {
        if (isset($_POST[$key]) && $_POST[$key] === '1') { $activities[$key] = '1'; }
    }

    $updated = $wpdb->update(
        $table,
        ['data' => json_encode($activities)],
        ['barcode' => $barcode]
    );

    if ($updated !== false) {
        wp_send_json(['status' => 1, 'message' => 'Trial activity updated successfully.', 'data' => $activities]);
    } else {
        wp_send_json(['status' => 0, 'message' => 'Failed to update trial activity.']);
    }

}

/**
 * ----------------------------------------------------------------
 * Trial signup (pattern from lote4kids l4k_saveFormEntriesToDB, trial
 * branch only). The form lives on /{library-slug}/trial (the library's
 * `trial_form` ACF field holds the WPForms ID); a submission mints a
 * trial barcode from the library's FIRST barcode-prefix rule, saves it
 * to alternate_barcode (14-day expiry), and stashes it in the session
 * so the form confirmation's redirect to {library}?trial-login can
 * start the member session (ebo_trialFormAutoLogin).
 *
 * Expected form field IDs (same layout as the lote4kids trial form):
 * 1 name, 2 library/organisation, 3 email, 4 phone, 5 job title.
 * ----------------------------------------------------------------
 */

function ebo_saveTrialFormEntry($fields, $entry, $formData, $entry_id) {

    global $wpdb;

    // the embedding page carries the library context (wpforms[post_id])
    $libraryID = isset($entry['post_id']) ? intval($entry['post_id']) : 0;
    if (!$libraryID || get_post_type($libraryID) !== 'library') { return; }
    if ((int) get_field('trial_form', $libraryID) !== (int) $formData['id']) { return; }

    // mint the trial barcode from the library's first barcode-prefix rule
    $barcodeRows = get_field('library_barcodes', $libraryID);
    if (!$barcodeRows || !is_array($barcodeRows) || empty($barcodeRows[0]['barcode_prefix'])) {
        error_log("ebo_saveTrialFormEntry: library {$libraryID} has no barcode prefix rule — trial signup skipped");
        return;
    }

    $barcodePrefix = $barcodeRows[0]['barcode_prefix'];
    $barcodeNumber = ebo_getNextBarcodeNumber($barcodePrefix);
    $barcode       = $barcodePrefix . $barcodeNumber;

    $name     = !empty($fields[1]['value']) ? $fields[1]['value'] : '';
    $library  = !empty($fields[2]['value']) ? $fields[2]['value'] : '';
    $email    = !empty($fields[3]['value']) ? $fields[3]['value'] : '';
    $phone    = !empty($fields[4]['value']) ? $fields[4]['value'] : '';
    $jobTitle = !empty($fields[5]['value']) ? $fields[5]['value'] : '';

    $currentTime    = current_time('mysql');
    $expirationDate = date('Y-m-d H:i:s', strtotime($currentTime . ' +14 days'));

    // save to the session so the ?trial-login redirect can start the member session
    $_SESSION['trial_library'] = $libraryID;
    $_SESSION['trial_barcode'] = $barcode;

    $result = $wpdb->insert(
        $wpdb->prefix . 'alternate_barcode',
        [
            'barcode_prefix'  => $barcodePrefix,
            'barcode_number'  => $barcodeNumber,
            'barcode'         => $barcode,
            'name'            => $name,
            'library'         => $library,
            'email'           => $email,
            'phone'           => $phone,
            'job_title'       => $jobTitle,
            'time'            => $currentTime,
            'expiration_date' => $expirationDate,
            'is_teacher'      => '0',
            'session_token'   => '',
        ],
        ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
    );

    if ($result) {
        // getting-started email now, interim (7d) + summary (14d) reports later
        ebo_send_trial_getting_started_email($email, $name, $barcode, $libraryID);
        ebo_schedule_trial_emails($email, [
            'first_name' => $name,
            'barcode'    => $barcode,
            'library_id' => $libraryID,
        ]);
    } else {
        error_log('Trial signup insert failed: ' . $wpdb->last_error);
    }

}

add_action('wpforms_process_complete', 'ebo_saveTrialFormEntry', 10, 4);

/**
 * ----------------------------------------------------------------
 * Competition signup (pattern from lote4kids). The competition form lives on
 * /{library-slug}/competition (the library's `competition_form` ACF field holds
 * the WPForms ID). Unlike the trial form, a submission does NOT create the
 * barcode/alternate_barcode row or send emails yet — it only mints the barcode
 * number and stashes everything in the session. The account is provisioned
 * lazily in ebo_trialFormAutoLogin() ONLY if the entrant later clicks the
 * confirmation's "proceed to a FREE trial" link (?trial-login), so competition
 * entries that never proceed don't pollute the trial pipeline.
 *
 * Same field layout as the trial form: 1 name, 2 library/organisation,
 * 3 email, 4 phone, 5 job title.
 * ----------------------------------------------------------------
 */

function ebo_saveCompetitionFormEntry($fields, $entry, $formData, $entry_id) {

    // the embedding page carries the library context (wpforms[post_id])
    $libraryID = isset($entry['post_id']) ? intval($entry['post_id']) : 0;
    if (!$libraryID || get_post_type($libraryID) !== 'library') { return; }
    if ((int) get_field('competition_form', $libraryID) !== (int) $formData['id']) { return; }

    // mint the barcode from the library's first barcode-prefix rule (not inserted yet)
    $barcodeRows = get_field('library_barcodes', $libraryID);
    if (!$barcodeRows || !is_array($barcodeRows) || empty($barcodeRows[0]['barcode_prefix'])) {
        error_log("ebo_saveCompetitionFormEntry: library {$libraryID} has no barcode prefix rule — competition signup skipped");
        return;
    }

    $barcodePrefix = $barcodeRows[0]['barcode_prefix'];
    $barcodeNumber = ebo_getNextBarcodeNumber($barcodePrefix);
    $barcode       = $barcodePrefix . $barcodeNumber;

    $name     = !empty($fields[1]['value']) ? $fields[1]['value'] : '';
    $library  = !empty($fields[2]['value']) ? $fields[2]['value'] : '';
    $email    = !empty($fields[3]['value']) ? $fields[3]['value'] : '';
    $phone    = !empty($fields[4]['value']) ? $fields[4]['value'] : '';
    $jobTitle = !empty($fields[5]['value']) ? $fields[5]['value'] : '';

    // stash in the session so the ?trial-login redirect can provision the account
    // and start the member session (ebo_trialFormAutoLogin)
    $_SESSION['trial_library']                  = $libraryID;
    $_SESSION['trial_barcode']                  = $barcode;
    $_SESSION['is_competition']                 = 1;
    $_SESSION['is_competition__provisioned']    = 0;
    $_SESSION['is_competition__email']          = $email;
    $_SESSION['is_competition__name']           = $name;
    $_SESSION['is_competition__library']        = $library;
    $_SESSION['is_competition__barcode_prefix'] = $barcodePrefix;
    $_SESSION['is_competition__barcode_number'] = $barcodeNumber;
    $_SESSION['is_competition__phone']          = $phone;
    $_SESSION['is_competition__job_title']      = $jobTitle;
    // keep the submitted fields + form id so the proceed-to-trial re-push
    // (ebo_trialFormAutoLogin) can append "(proceeded to trial)" and sync to Airtable
    $_SESSION['is_competition__fields']         = $fields;
    $_SESSION['is_competition__form']           = $formData['id'];

}

add_action('wpforms_process_complete', 'ebo_saveCompetitionFormEntry', 10, 4);

/**
 * ----------------------------------------------------------------
 * Teacher subscription signup (pattern from lote4kids).
 * Field IDs in the WPForms form (keep in sync with the form config):
 * 1 name, 2 school, 3 email (+confirm), 4 phone, 5 country,
 * 6 terms checkbox, 10 state, 12 layout, 14 currency, 18 stripe.
 * ----------------------------------------------------------------
 */

// make sure the email address is unique and can only be registered once.
// PRIORITY 9 IS LOAD-BEARING: WPForms' Stripe Process::process_entry hooks
// wpforms_process at 10 (registered before the theme) and only skips the
// charge if an error ALREADY exists — at 10 this check would run after it
// and the card would be charged despite the duplicate-email error.
add_action('wpforms_process', function ($fields, $entry, $form_data) {

    if ((int) $form_data['id'] !== ebo_getTeacherSignupFormID()) { return; }

    $email = isset($fields[3]['value']) ? sanitize_email($fields[3]['value']) : '';

    if ($email && email_exists($email)) {
        wpforms()->process->errors[$form_data['id']][3] =
            'This email address is already in use.';
    }

}, 9, 3);

/**
 * After a successful teacher signup submission (payment already processed by
 * WPForms/Stripe at this point): generate the teacher barcode, save it to the
 * alternate_barcode table, create a WP subscriber account, and send the
 * getting-started email. The form confirmation then redirects to the Teacher
 * Login library with ?teacher-login, which starts the member session
 * (ebo_trialFormAutoLogin) using the barcode/token saved in the session here.
 */

function ebo_saveTeacherFormEntry($fields, $entry, $formData, $entry_id) {

    global $wpdb;

    if ((int) $formData['id'] !== ebo_getTeacherSignupFormID()) { return; }

    $libraryID = ebo_getTeacherLibraryID();

    $name    = !empty($fields[1]['value'])  ? $fields[1]['value']  : '';
    $school  = !empty($fields[2]['value'])  ? $fields[2]['value']  : '';
    $email   = !empty($fields[3]['value'])  ? $fields[3]['value']  : '';
    $phone   = !empty($fields[4]['value'])  ? $fields[4]['value']  : '';
    $country = !empty($fields[5]['value'])  ? $fields[5]['value']  : '';
    $state   = !empty($fields[10]['value']) ? $fields[10]['value'] : '';
    $currency = !empty($fields[14]['value_choice']) ? $fields[14]['value_choice'] : '';

    $barcodePrefix = ebo_generateTeacherBarcodePrefix($email);
    $barcodeNumber = ebo_getNextTeacherBarcodeNumber();
    $barcode       = $barcodePrefix . $barcodeNumber;

    $currentTime    = current_time('mysql');
    $expirationDate = date('Y-m-d H:i:s', strtotime($currentTime . ' +365 days'));

    // save to the session so the ?teacher-login redirect can start the member session
    $_SESSION['trial_library'] = $libraryID;
    $_SESSION['trial_barcode'] = $barcode;
    $_SESSION['session_token'] = bin2hex(random_bytes(32)); // single-device token

    $result = $wpdb->insert(
        $wpdb->prefix . 'alternate_barcode',
        array(
            'barcode_prefix'  => $barcodePrefix,
            'barcode_number'  => $barcodeNumber,
            'barcode'         => $barcode,
            'name'            => $name,
            'library'         => 'Teacher Login',
            'email'           => $email,
            'phone'           => $phone,
            'job_title'       => 'Teacher',
            'time'            => $currentTime,
            'expiration_date' => $expirationDate,
            'is_teacher'      => '1',
            'session_token'   => $_SESSION['session_token'],
        ),
        array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s')
    );

    // create the teacher's WP account (subscriber) and log them into the CMS
    $wp_account_result = ebo_createTeacherWPAccount($name, $email, $barcode, $school, $country, $state, $phone, $currency);
    if (is_wp_error($wp_account_result)) {
        error_log('ebo_createTeacherWPAccount failed: ' . $wp_account_result->get_error_code() . ' — ' . $wp_account_result->get_error_message());
        error_log('  inputs: name=' . $name . ' email=' . $email . ' barcode=' . $barcode);
    }

    if ($result) {
        ebo_sendTeacherGettingStartedEmail($email, $name, $barcode, $libraryID);
    } else {
        error_log('Teacher signup insert failed: ' . $wpdb->last_error);
    }

}

add_action('wpforms_process_complete', 'ebo_saveTeacherFormEntry', 10, 4);

/**
 * ----------------------------------------------------------------
 * Generate new user - teacher role from the teacher sub form
 * (username = barcode, role = subscriber, mapped to the teacher library
 * via the same `library` user field the staff accounts use)
 * ----------------------------------------------------------------
 */

function ebo_createTeacherWPAccount($name, $email, $barcode, $school = '', $country = '', $state = '', $phone = '', $currency = '') {

    $user_id = wp_create_user($barcode, wp_generate_password(), $email);
    if (is_wp_error($user_id)) {
        return $user_id;
    }

    $parts      = explode(' ', trim($name));
    $first_name = $parts[0];
    $last_name  = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : '';

    wp_update_user(array(
        'ID'           => $user_id,
        'role'         => 'subscriber',
        'display_name' => $name,
        'first_name'   => $first_name,
        'last_name'    => $last_name,
    ));

    // save custom fields
    update_user_meta($user_id, 'library', ebo_getTeacherLibraryID());
    update_user_meta($user_id, 'barcode', $barcode);
    update_user_meta($user_id, 'school', $school);
    update_user_meta($user_id, 'country', $country);
    update_user_meta($user_id, 'state', $state);
    update_user_meta($user_id, 'phone', $phone);
    update_user_meta($user_id, 'currency', $currency);
    update_user_meta($user_id, 'last_login', current_time('mysql'));
    update_user_meta($user_id, 'newsletter_subscription', 1); // subscribed to newsletters by default

    wp_set_current_user($user_id);
    wp_set_auth_cookie($user_id, true);
    ebo_prependUserLoginLog($user_id); // wp_login does not fire for cookie-only logins
    return $user_id;

}

/**
 * ----------------------------------------------------------------
 * Insert a comment posted from the mobile app.
 * Validates the payload, creates a pending (unapproved) comment on the
 * book, and stores the originating library in `comment_library` meta.
 * Returns a result array on success or a WP_Error (with a `status`
 * error-data key) on failure.
 * ----------------------------------------------------------------
 */

function ebo_updatePostComment(array $data) {

    $required = ['post_id', 'author_name', 'comment_author_email', 'content'];

    foreach ($required as $field) {
        if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
            return new WP_Error(
                'missing_param',
                "Missing required parameter: {$field}",
                ['status' => 400]
            );
        }
    }

    if (!is_email($data['comment_author_email'])) {
        return new WP_Error(
            'invalid_email',
            'Invalid email address',
            ['status' => 400]
        );
    }

    if (!get_post((int) $data['post_id'])) {
        return new WP_Error(
            'invalid_post',
            'Post does not exist',
            ['status' => 404]
        );
    }

    $comment_data = [
        'comment_post_ID'      => (int) $data['post_id'],
        'comment_author'       => sanitize_text_field($data['author_name']),
        'comment_author_email' => sanitize_email($data['comment_author_email']),
        'comment_content'      => sanitize_textarea_field($data['content']),
        'comment_approved'     => 0,
        'comment_type'         => 'comment',
        'comment_parent'       => 0,
        'user_id'              => 0,
    ];

    $comment_data = apply_filters('preprocess_comment', $comment_data);

    $comment_id = wp_new_comment($comment_data);

    if (is_wp_error($comment_id)) {
        return new WP_Error(
            'comment_failed',
            'Failed to insert comment',
            ['status' => 500]
        );
    }

    if (isset($data['library']) && $data['library'] !== '') {
        add_comment_meta(
            $comment_id,
            'comment_library',
            sanitize_text_field($data['library']),
            true
        );
    }

    return [
        'success'    => true,
        'comment_id' => $comment_id,
        'status'     => 'pending',
    ];
}

/**
 * ----------------------------------------------------------------
 * Handle a "Contact Us" submission from the mobile app.
 * Validates the payload and emails it to the admins as plain text,
 * with the submitter set as Reply-To so admins can answer directly.
 * Returns a result array on success or a WP_Error (with a `status`
 * error-data key) on failure. (Pattern from lote4kids.)
 * ----------------------------------------------------------------
 */

function ebo_submitForm(array $data) {

    $required = ['name', 'email', 'message', 'library_name'];

    foreach ($required as $field) {
        if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
            return new WP_Error(
                'missing_param',
                "Missing required field: {$field}",
                ['status' => 400]
            );
        }
    }

    $user_name    = sanitize_text_field($data['name']);
    $user_email   = sanitize_email($data['email']);
    $library_name = sanitize_text_field($data['library_name']);
    $user_message = sanitize_textarea_field($data['message']);

    if (!is_email($user_email)) {
        return new WP_Error(
            'invalid_email',
            'Invalid email address',
            ['status' => 400]
        );
    }

    // sender comes from the teacher library's ACF fields like the other EBO
    // emails, with a fallback so the endpoint still works if they're unset
    $libraryID  = ebo_getTeacherLibraryID();
    $from_name  = get_field('lib_from_email_name', $libraryID) ?: 'Era Books Online App';
    $from_email = get_field('lib_email_sent_from', $libraryID) ?: 'admin@storytimepods.com.au';

    $to_emails = [
        'jeri@storytimepods.com.au',
    ];

    $subject = 'Era Books Online App - Contact Us';

    $body  = "User's Name: {$user_name}\n";
    $body .= "Library Name: {$library_name}\n";
    $body .= "User's Email: {$user_email}\n\n";
    $body .= "User's Message:\n{$user_message}";

    $headers = [
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . $from_name . ' <' . $from_email . '>',
        'Reply-To: ' . $user_email,
    ];

    if (!wp_mail($to_emails, $subject, $body, $headers)) {
        error_log('Mobile contact-us email failed for: ' . $user_email);
        return new WP_Error(
            'mail_failed',
            'Failed to send email',
            ['status' => 500]
        );
    }

    return [
        'success' => true,
        'message' => 'Form submitted successfully'
    ];
}

/**
 * ----------------------------------------------------------------
 * Mobile notification table (pattern from lote4kids, which carries no creation
 * code of its own — that table was made by hand). One row per library+device,
 * recording the device's OS/type and whether it has been shown the current
 * announcement. Created once via a versioned option so the schema check doesn't
 * run on every request.
 *
 * The UNIQUE KEY on (library_name, device_id) is deliberate and is NOT present
 * on the lote4kids table: ebo_getMobileAppNotification() inserts a row the
 * first time a device asks, so without the key two concurrent first requests
 * from the same device both insert and leave duplicates that the lookup then
 * reads arbitrarily. With it, the second insert is a harmless no-op.
 * ----------------------------------------------------------------
 */

function ebo_mobileNotificationTable() {
    global $wpdb;
    return $wpdb->prefix . 'mobile_notification';
}

add_action('init', 'ebo_ensureMobileNotificationTable', 5);

function ebo_ensureMobileNotificationTable() {

    if (get_option('ebo_mobile_notification_db_version') === '1') { return; }

    global $wpdb;
    $table   = ebo_mobileNotificationTable();
    $charset = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE {$table} (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        library_name varchar(50) DEFAULT NULL,
        device_id varchar(50) DEFAULT NULL,
        os_type varchar(10) DEFAULT NULL,
        device_type varchar(10) DEFAULT NULL,
        is_latest_notif_shown tinyint(1) DEFAULT NULL,
        time datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY library_device (library_name, device_id)
    ) {$charset};");

    update_option('ebo_mobile_notification_db_version', '1');

}

/**
 * ----------------------------------------------------------------
 * Mobile progress columns on learning_journey_progress (adds mobile_progress /
 * mobile_updated_at so the mobile app's own progress track lives alongside
 * web's, per row — see functions-learning-journey.php's mobile-facing functions)
 * ----------------------------------------------------------------
 */

add_action('init', 'ebo_ensureLearningJourneyMobileColumns', 5);

function ebo_ensureLearningJourneyMobileColumns() {

    if (get_option('ebo_lj_mobile_columns_db_version') === '1') { return; }

    global $wpdb;
    $table   = $wpdb->prefix . 'learning_journey_progress';
    $charset = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE {$table} (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        barcode varchar(100) NOT NULL,
        library_id bigint unsigned NOT NULL,
        profile_id bigint unsigned NOT NULL,
        progress longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
        mobile_progress longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        mobile_updated_at datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY barcode_library_profile (barcode,library_id,profile_id),
        KEY idx_barcode (barcode),
        KEY idx_library (library_id),
        KEY idx_profile (profile_id)
    ) {$charset};");

    $constraintExists = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND CONSTRAINT_NAME = %s",
        $table,
        'chk_mobile_progress_valid_json'
    ));

    if (!$constraintExists) {
        $wpdb->query("ALTER TABLE {$table}
            ADD CONSTRAINT chk_mobile_progress_valid_json
            CHECK (mobile_progress IS NULL OR json_valid(mobile_progress))");
    }

    update_option('ebo_lj_mobile_columns_db_version', '1');

}

/**
 * ----------------------------------------------------------------
 * Prepend a timestamp to the user's ACF `login_log` on every login
 * ----------------------------------------------------------------
 * Ported from LOTE4Kids (l4k_prependUserLoginLog). `login_log` is a plain textarea
 * on the "User Fields" group (all roles), so the history is stored as one
 * `Y-m-d H:i:s` line per login, newest first.
 *
 * This runs alongside the existing `last_login` usermeta rather than replacing it:
 * `last_login` answers "when were they last here", this answers "how often".
 *
 * Scope is subscribers and admins only. Teachers and self-service signups are
 * created as `subscriber` (see ebo_createTeacherWPAccount), so those are the accounts
 * that actually sign in; editor/author/wpseo_* are CMS-only and out of scope.
 *
 * NOTE: `wp_login` does NOT fire for the two programmatic logins in this theme
 * (the teacher-barcode AJAX login and the self-service signup auto-login), which
 * call wp_set_auth_cookie() directly. Both call this helper explicitly, next to
 * their existing `last_login` write -- if another auto-login path is added, it has
 * to do the same or its logins go unrecorded.
 */

define('EBO_LOGIN_LOG_MAX', 500);                          // keep the field from growing without bound; the oldest lines fall off the bottom
define('EBO_LOGIN_FEEDBACK_EVERY', 5);                     // show the feedback popup on every Nth login
define('EBO_LOGIN_FEEDBACK_SHOWN', ' -- feedback-shown');  // appended to the login line the popup was shown for
define('EBO_LOGIN_FEEDBACK_SUBMITTED', ' -- submitted');   // appended when they actually sent the form; stops the popup for good

function ebo_prependUserLoginLog($userID) {

    if (!ebo_isFeatureEnabled('STAFF_FEEDBACK')) { return; }

    if (!function_exists('update_field')) { return; } // ACF inactive -- nothing to write to

    $user = get_userdata($userID);
    if (!$user) { return; }

    // match on the roles array, not a single role string: several admins here also
    // carry wpie_* capabilities, so their stored capability blob isn't just "administrator"
    if (!array_intersect(['subscriber', 'administrator'], (array) $user->roles)) { return; }

    $existing = (string) get_field('login_log', 'user_' . $userID);
    $lines    = preg_split('/\R/', trim($existing), -1, PREG_SPLIT_NO_EMPTY) ?: [];

    array_unshift($lines, current_time('mysql')); // site-local time, matching the `last_login` writes

    if (count($lines) > EBO_LOGIN_LOG_MAX) {

        $kept = array_slice($lines, 0, EBO_LOGIN_LOG_MAX);

        /* A `submitted` line is what tells ebo_showLoginFeedbackPopup() to stop asking
           forever, so it has to outlive the trim -- drop it and the popup quietly comes
           back after EBO_LOGIN_LOG_MAX logins. There is at most a handful of these, so
           carrying them past the cap costs nothing. */
        foreach (array_slice($lines, EBO_LOGIN_LOG_MAX) as $dropped) {
            if (strpos($dropped, EBO_LOGIN_FEEDBACK_SUBMITTED) !== false) { $kept[] = $dropped; }
        }

        $lines = $kept;
    }

    update_field('login_log', implode("\n", $lines), 'user_' . $userID);

}

/**
 * Append a marker to the newest login_log line.
 *
 * The newest line is the current login, so markers accumulate on it in the order they
 * happened: "2026-09-16 17:25:10 -- feedback-shown -- submitted". Keeping this in the
 * log rather than in a side flag means the record and the behaviour cannot disagree.
 */

function ebo_appendLoginLogMarker($userID, $marker) {

    if (!function_exists('update_field')) { return; }

    $existing = (string) get_field('login_log', 'user_' . $userID);
    $lines    = preg_split('/\R/', trim($existing), -1, PREG_SPLIT_NO_EMPTY) ?: [];

    if (!$lines) { return; }

    if (strpos($lines[0], $marker) !== false) { return; } // already marked -- nothing to do

    $lines[0] .= $marker;

    update_field('login_log', implode("\n", $lines), 'user_' . $userID);

}

/**
 * ----------------------------------------------------------------
 * Flag the login_log line when a staff feedback form is submitted
 * ----------------------------------------------------------------
 * wpforms_process_complete fires for EVERY form on the site, so the first thing this
 * does is compare the submitted form against the two feedback forms: the dashboard
 * sidebar's (Staff Access > feedback_form) and the post-login popup's own "Staff
 * Portal Popup" (ebo_getStaffPortalPopupFormID). Anything else returns untouched.
 *
 * EITHER form counts: the marker means "this person has given us feedback, stop
 * asking", which is true whichever one they sent.
 *
 * Only a signed-in subscriber gets a marker: the same audience the popup serves, and
 * the only case where there is a login_log line to mark. A logged-out visitor or an
 * administrator submitting the same form just writes a normal WPForms entry.
 */

function ebo_flagLoginLogFeedbackSubmitted($fields, $entry, $form_data, $entry_id) {

    if (!ebo_isFeatureEnabled('STAFF_FEEDBACK')) { return; }

    $sidebarID = get_field('feedback_form', ebo_getStaffAccessPageID());
    $sidebarID = is_object($sidebarID) ? ($sidebarID->ID ?? 0) : $sidebarID;

    // a form that cannot be resolved contributes 0, which array_filter drops
    $accepted = array_filter([ (int) $sidebarID, (int) ebo_getStaffPortalPopupFormID() ]);

    if (!$accepted || !in_array((int) ($form_data['id'] ?? 0), $accepted, true)) { return; } // not our form

    if (!is_user_logged_in()) { return; }

    $user = wp_get_current_user();
    if (!in_array('subscriber', (array) $user->roles, true)) { return; }

    ebo_appendLoginLogMarker($user->ID, EBO_LOGIN_FEEDBACK_SUBMITTED);

}

add_action('wpforms_process_complete', 'ebo_flagLoginLogFeedbackSubmitted', 10, 4);

// covers wp-login.php and the wp_signon() [ebo_staff_login] form
add_action('wp_login', function ($userLogin, $user) {
    ebo_prependUserLoginLog($user->ID);
}, 10, 2);

?>
