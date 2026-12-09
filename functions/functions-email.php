<?php
// local dev: route all wp_mail through MailHog's SMTP (pattern from lote4kids)
if (WP_ENVIRONMENT_TYPE == 'LOC') {
	add_action( 'phpmailer_init', function( $phpmailer ) {
	    $phpmailer->isSMTP();
	    $phpmailer->Host       = '127.0.0.1'; // not 'localhost' — Windows tries ::1 first and stalls ~4s per send
	    $phpmailer->Port       = 1025;
	    $phpmailer->SMTPAuth   = false;
	    $phpmailer->SMTPSecure = '';
	});

	// WordPress' default sender is wordpress@localhost here, which PHPMailer
	// rejects as an invalid address ("Could not instantiate mail function") —
	// substitute the admin email for any @localhost sender. Local-only issue:
	// on staging/prod the default is wordpress@{domain}, which is valid.
	add_filter( 'wp_mail_from', function( $from ) {
	    return str_ends_with( $from, '@localhost' ) ? get_option( 'admin_email' ) : $from;
	});
}

/**
 * ----------------------------------------------------------------
 * Transactional email (pattern from lote4kids functions-email.php)
 * ----------------------------------------------------------------
 */

/**
 * Send the teacher getting-started email after a successful subscription
 * signup. Sender name/address and BCC are read from ACF fields on the
 * Teacher Login library when present (`lib_from_email_name`,
 * `lib_email_sent_from`, `lib_bcc_recipients`) and default to the site
 * name / WP default sender otherwise.
 */

function ebo_sendTeacherGettingStartedEmail($email, $name, $barcode, $libraryID) {

    if (empty($email) || empty($barcode)) {
        error_log('Teacher getting-started email skipped: missing email or barcode');
        return;
    }

    $first_name = explode(' ', trim($name))[0];

    $lib_login_url        = get_permalink($libraryID); // the Teacher Login barcode page
    $lib_from_name        = get_field('lib_from_email_name', $libraryID);
    $lib_email_sent_from  = get_field('lib_email_sent_from', $libraryID);
    $lib_bcc              = get_field('lib_bcc_recipients', $libraryID);
    $email_signature      = get_field('lib_email_signature', $libraryID);

    // mobile app store links come from the Mobile App page's ACF groups
    $apple_link  = '';
    $google_link = '';
    $mobileAppPage = get_page_by_path('mobile-app');
    if ($mobileAppPage) {
        $apple  = get_field('apple', $mobileAppPage->ID) ?: [];
        $google = get_field('android', $mobileAppPage->ID) ?: [];
        $apple_link  = $apple['download_link'] ?? '';
        $google_link = $google['download_link'] ?? '';
    }

    $subject = 'Welcome to Era Books Online - your access details inside';

    ob_start();
    $template_path = get_stylesheet_directory() . '/email-templates/getting-started-teacher.php';
    if (file_exists($template_path)) { include($template_path); }
    $message = ob_get_clean();

    if (!$message) {
        error_log('Teacher getting-started email skipped: template missing or empty');
        return;
    }

    $headers = ["Content-Type: text/html; charset=UTF-8"];
    if ($lib_from_name && $lib_email_sent_from) {
        $headers[] = "From: {$lib_from_name} <{$lib_email_sent_from}>";
    }
    if ($lib_bcc) {
        $headers[] = 'Bcc: ' . $lib_bcc;
    }

    if (wp_mail($email, $subject, $message, $headers)) {
        // mark the getting-started email as sent on the barcode row
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'alternate_barcode',
            ['is_getting_started' => 1],
            ['barcode' => $barcode],
            ['%d'],
            ['%s']
        );
    } else {
        error_log('Teacher getting-started email failed for barcode: ' . $barcode);
    }

}

/**
 * ----------------------------------------------------------------
 * Newsletter subscribe/unsubscribe emails (pattern from lote4kids
 * l4k_sendTeacherSubscriptionEmail): one notification to the admins,
 * one confirmation to the teacher. Triggered by the newsletter toggle
 * on the teacher profile.
 * ----------------------------------------------------------------
 */

function ebo_sendTeacherNewsletterEmail($email, $value) {

    // shared library + sender details

    $libraryID           = ebo_getTeacherLibraryID();
    $lib_bcc             = get_field('lib_bcc_recipients', $libraryID);
    $lib_from_name       = get_field('lib_from_email_name', $libraryID);
    $lib_email_sent_from = get_field('lib_email_sent_from', $libraryID);
    $action              = ($value == 1) ? 'subscribe' : 'unsubscribe';

    $headers = ["Content-Type: text/html; charset=UTF-8"];
    if ($lib_from_name && $lib_email_sent_from) {
        $headers[] = "From: {$lib_from_name} <{$lib_email_sent_from}>";
    }

    // email to admins notifying them of the subscribe/unsubscribe

    $admin_email   = 'jeri@storytimepods.com.au';
    $admin_subject = ($value == 1 ? 'Subscribed to' : 'Unsubscribed from') . ' Newsletter - Teacher';
    $admin_headers = $headers;
    if ($lib_bcc) { $admin_headers[] = 'Bcc: ' . $lib_bcc; }

    ob_start();
    $admin_template_path = get_stylesheet_directory() . '/email-templates/' . $action . '-newsletter-teacher-for-admin.php';
    if (file_exists($admin_template_path)) { include($admin_template_path); }
    $admin_message = ob_get_clean();

    if (!wp_mail($admin_email, $admin_subject, $admin_message, $admin_headers)) {
        error_log('Newsletter subscription admin notification failed for email: ' . $email);
    }

    // email to user confirming that they have subscribed/unsubscribed

    $user         = get_user_by('email', $email);
    $first_name   = $user ? ($user->first_name ?: $user->display_name) : '';
    $user_subject = ($value == 1 ? "You're subscribed to the Era Books Online newsletter" : "You've unsubscribed from the Era Books Online newsletter");

    ob_start();
    $user_template_path = get_stylesheet_directory() . '/email-templates/' . $action . '-newsletter-teacher-for-user.php';
    if (file_exists($user_template_path)) { include($user_template_path); }
    $user_message = ob_get_clean();

    if (!wp_mail($email, $user_subject, $user_message, $headers)) {
        error_log('Newsletter subscription confirmation email failed for email: ' . $email);
    }

}

/**
 * ----------------------------------------------------------------
 * Trial emails ecosystem (pattern from lote4kids): a getting-started
 * email at signup, an interim report at 7 days, and a summary at 14
 * days (template picked by how engaged the trial was). Sender fields
 * are the same per-library lib_* ACF conventions the teacher email
 * uses; the checklist table reuses ebo_getTrialChecklistItems().
 * ----------------------------------------------------------------
 */

/**
 * Make a checklist link absolute for email use: relative paths get the
 * canonical site base (www.erabooksonline.com on PRD, home_url elsewhere);
 * external URLs pass through untouched.
 */
function ebo_normalizeChecklistLink($url) {

    if (!$url) { return ''; }

    $path = preg_replace('#^https?://(www\.)?erabooksonline\.com#', '', $url);
    if (preg_match('#^https?://#', $path)) { return $url; } // external link — leave as-is

    $base = (defined('WP_ENVIRONMENT_TYPE') && WP_ENVIRONMENT_TYPE === 'PRD')
        ? 'https://www.erabooksonline.com'
        : home_url();

    return rtrim($base, '/') . (str_starts_with($path, '/') ? $path : '/' . $path);

}

/**
 * Everything the trial emails need for a library + barcode, resolved fresh
 * at send time: sender fields, login/app links, signature, and the
 * checklist items with absolute (auth-auto-login when enabled) links.
 */
function ebo_getTrialEmailData($libraryID, $barcode) {

    // auto-login append for checklist links, only when the library has it enabled
    $authAppend = '';
    if (get_field('auto_login_status', $libraryID) && get_field('auto_login_auth_token', $libraryID)) {
        $authAppend = 'auth=' . get_field('auto_login_auth_token', $libraryID) . '&barcode=' . rawurlencode($barcode);
    }

    $items = [];
    foreach (ebo_getTrialChecklistItems($libraryID) as $action => $item) {
        $link = ebo_normalizeChecklistLink($item['link']);
        if ($link && $authAppend) {
            $link .= (strpos($link, '?') === false ? '?' : '&') . $authAppend;
        }
        $items[$action] = ['text' => $item['text'], 'link' => $link];
    }

    // mobile app store links come from the Mobile App page's ACF groups
    $apple_link  = '';
    $google_link = '';
    $mobileAppPage = get_page_by_path('mobile-app');
    if ($mobileAppPage) {
        $apple  = get_field('apple', $mobileAppPage->ID) ?: [];
        $google = get_field('android', $mobileAppPage->ID) ?: [];
        $apple_link  = $apple['download_link'] ?? '';
        $google_link = $google['download_link'] ?? '';
    }

    return [
        'items'          => $items,
        'login_url'      => get_field('lib_login_url', $libraryID) ?: get_permalink($libraryID),
        'trial_page_url' => trailingslashit(get_permalink($libraryID)) . 'trial/',
        'from_name'      => get_field('lib_from_email_name', $libraryID),
        'from_email'     => get_field('lib_email_sent_from', $libraryID),
        'bcc'            => get_field('lib_bcc_recipients', $libraryID),
        'signature'      => get_field('lib_email_signature', $libraryID) ?: 'Kind regards,<br>The Era Books Team',
        'calendly'       => get_field('lib_calendly_link', $libraryID),
        'mobile_text'    => get_field('lib_name_for_mobile_text', $libraryID) ?: get_the_title($libraryID),
        'apple_link'     => $apple_link,
        'google_link'    => $google_link,
    ];

}

/**
 * Render the "Trial Progression" table for the emails. $checklistArr, when
 * given (interim/summary), marks each row done/not-done; the getting-started
 * email passes null and gets plain numbered links.
 *
 * The "Trial Progression" header cell is the same orange (#ff9d02) in all
 * three emails.
 */
function ebo_renderTrialChecklistEmailTable($items, $checklistArr = null) {

    if (!$items) { return ''; }

    $checked   = '<span style="color:#2e7d32; font-weight:bold;">&#10003;</span>';
    $unchecked = '<span style="color:#999999;">&#9744;</span>';

    $rows  = '';
    $num   = 0;
    $total = count($items);
    foreach ($items as $action => $item) {
        $num++;
        $isDone  = is_array($checklistArr) && !empty($checklistArr[$action]) && $checklistArr[$action] === '1';
        $bg      = (is_array($checklistArr) && $isDone) ? '#e9f6f4' : '#ffffff';
        $mark    = is_array($checklistArr) ? (($isDone ? $checked : $unchecked) . '&nbsp; ') : '';
        $border  = ($num < $total) ? ' border-bottom: 1px solid #cccccc;' : '';
        $label   = $item['link']
            ? '<a href="' . esc_url($item['link']) . '" style="color: #1a73e8; text-decoration: underline;">' . esc_html($item['text']) . '</a>'
            : esc_html($item['text']);
        $rows   .= '<tr style="background-color: ' . $bg . ';"><td style="padding: 6px 14px;' . $border . '">' . $mark . $num . '. ' . $label . '</td></tr>';
    }

    return '<table width="400" cellpadding="0" cellspacing="0" border="0" style="font-family: Arial, sans-serif; font-size: 14px; border-collapse: collapse; border: 1px solid #cccccc;">'
        . '<thead><tr><td style="background-color: #ff9d02; border-bottom: 1px solid #cccccc; color: #222222; text-align: center; padding: 6px 14px; font-size: 14px; font-weight: bold;">Trial Progression</td></tr></thead>'
        . '<tbody>' . $rows . '</tbody></table>';

}

/**
 * Trial engagement from web_activity, broken down for the trial emails:
 *   - books read        : distinct non-embedded 1062 book views (deduped by
 *                         Story ID, which also drops the extra 1062 a quiz open
 *                         fires for the same book)
 *   - quizzes started   : 1060 events for the Quiz popup (Activity Name = "Quiz")
 *   - activities        : every other 1060 event (Related Activities, Learning
 *                         Tool, Learning Guide)
 *   - categories viewed : distinct collection (book_details_collection ->
 *                         collection CPT title) of the books read
 * $sinceDate limits to the trial window.
 */
function ebo_get_trial_engagement($barcode, $sinceDate) {

    global $wpdb;

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT alert_code, data FROM {$wpdb->prefix}web_activity
         WHERE barcode = %s AND DATE(time) BETWEEN %s AND %s",
        strtoupper($barcode), $sinceDate, date('Y-m-d')
    ));

    $bookIds    = []; // distinct Story IDs of non-embedded book views
    $quizzes    = 0;
    $activities = 0;

    foreach ($rows as $row) {
        $meta = json_decode((string) $row->data, true);
        if (empty($meta)) { continue; }
        $code = (int) $row->alert_code;

        if ($code === 1062) {
            // embedded = a game, not a "book read"; count DISTINCT books so a quiz
            // open (which logs its own 1062 for the same book) isn't re-counted
            if (($meta['Type'] ?? '') === 'embedded') { continue; }
            $storyId = $meta['Story ID'] ?? '';
            if ($storyId !== '') { $bookIds[$storyId] = true; }
        }
        elseif ($code === 1060) {
            // Quiz popup opens vs every other activity (Related Activities /
            // Learning Tool / Learning Guide)
            if (strcasecmp(trim($meta['Activity Name'] ?? ''), 'Quiz') === 0) { $quizzes++; }
            else { $activities++; }
        }
    }

    // categories = distinct collection name of each book read
    $categories = [];
    foreach (array_keys($bookIds) as $bookId) {
        $collectionId = (int) get_post_meta($bookId, 'book_details_collection', true);
        if (!$collectionId) { continue; }
        $name = get_the_title($collectionId);
        if ($name !== '') { $categories[$name] = true; }
    }

    $books = count($bookIds);

    return [
        'categories_viewed' => array_keys($categories), // collection names
        'books_read'        => $books,
        'quizzes_started'   => $quizzes,
        'activities'        => $activities,
        'total_engagement'  => $books + $quizzes + $activities,
    ];

}

/**
 * Getting-started email, sent right after a trial signup. Marks the
 * barcode row's is_getting_started flag on success.
 */
function ebo_send_trial_getting_started_email($email, $name, $barcode, $libraryID) {

    if (empty($email) || empty($barcode)) {
        error_log('Trial getting-started email skipped: missing email or barcode');
        return;
    }

    $first_name = explode(' ', trim($name))[0];
    $data       = ebo_getTrialEmailData($libraryID, $barcode);

    $checklistTable  = ebo_renderTrialChecklistEmailTable($data['items']);
    $login_url       = $data['login_url'];
    $apple_link      = $data['apple_link'];
    $google_link     = $data['google_link'];
    $mobile_text     = $data['mobile_text'];
    $email_signature = $data['signature'];

    ob_start();
    $template_path = get_stylesheet_directory() . '/email-templates/getting-started-trial.php';
    if (file_exists($template_path)) { include($template_path); }
    $message = ob_get_clean();

    if (!$message) {
        error_log('Trial getting-started email skipped: template missing or empty');
        return;
    }

    $headers = ["Content-Type: text/html; charset=UTF-8"];
    if ($data['from_name'] && $data['from_email']) { $headers[] = "From: {$data['from_name']} <{$data['from_email']}>"; }
    if ($data['bcc']) { $headers[] = 'Bcc: ' . $data['bcc']; }

    if (wp_mail($email, 'Your Era Books Online Trial - Getting Started', $message, $headers)) {
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'alternate_barcode',
            ['is_getting_started' => 1],
            ['barcode' => $barcode],
            ['%d'],
            ['%s']
        );
    } else {
        error_log('Trial getting-started email failed for barcode: ' . $barcode);
    }

}

/**
 * Schedule the interim (7-day) and summary (14-day) trial emails as WP-Cron
 * single events, replacing any previously scheduled ones for the same email.
 */
function ebo_schedule_trial_emails($email, $trial) {

    // remove any previously scheduled events for this email
    foreach (['ebo_interim_report_event', 'ebo_summary_report_event'] as $hook) {
        $crons = _get_cron_array();
        if (!is_array($crons)) { continue; }
        foreach ($crons as $timestamp => $cronhooks) {
            if (!isset($cronhooks[$hook])) { continue; }
            foreach ($cronhooks[$hook] as $args) {
                if (!empty($args['args'][0]) && $args['args'][0] === $email) {
                    wp_unschedule_event($timestamp, $hook, $args['args']);
                }
            }
        }
    }

    wp_schedule_single_event(time() + 7 * DAY_IN_SECONDS,  'ebo_interim_report_event', [$email, $trial]);
    wp_schedule_single_event(time() + 14 * DAY_IN_SECONDS, 'ebo_summary_report_event', [$email, $trial]);

}

/**
 * Pull this email's un-notified trial rows within a window and merge their
 * checklist JSONs — a key is "1" if any of the email's barcodes has it done.
 * Returns null when there's nothing to report (all rows already notified).
 */
function ebo_getTrialRowsForEmail($email, $sinceDate, $flagColumn) {

    global $wpdb;

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT barcode, name, data FROM {$wpdb->prefix}alternate_barcode
         WHERE email = %s AND time >= %s AND is_teacher = 0 AND {$flagColumn} = 0
         ORDER BY time ASC",
        $email, $sinceDate
    ));

    if (empty($rows)) { return null; }

    $checklistArr = [];
    foreach ($rows as $row) {
        $decoded = json_decode((string) $row->data, true);
        if (!is_array($decoded)) { continue; }
        foreach ($decoded as $key => $value) {
            if (!isset($checklistArr[$key]) || $checklistArr[$key] !== '1') { $checklistArr[$key] = $value; }
        }
    }

    return [
        'barcodes'     => wp_list_pluck($rows, 'barcode'),
        'first_name'   => explode(' ', trim($rows[0]->name ?: 'Trial User'))[0],
        'checklistArr' => $checklistArr,
    ];

}

/**
 * Interim (7-day) trial email.
 */
function ebo_send_email_after_7_days($email, $trial = []) {

    global $wpdb;
    if (is_array($email)) { $email = reset($email); }

    $window = date('Y-m-d H:i:s', strtotime('-8 days'));
    $report = ebo_getTrialRowsForEmail($email, $window, 'is_interim');
    if (!$report) { return; }

    $libraryID = intval($trial['library_id'] ?? 0);
    $barcode   = $report['barcodes'][0];
    $data      = ebo_getTrialEmailData($libraryID, $barcode);

    // engagement across every barcode registered under this email
    $stats = ['categories_viewed' => [], 'books_read' => 0, 'quizzes_started' => 0, 'activities' => 0, 'total_engagement' => 0];
    foreach ($report['barcodes'] as $bcode) {
        $eng = ebo_get_trial_engagement($bcode, date('Y-m-d', strtotime('-8 days')));
        $stats['categories_viewed'] = array_merge($stats['categories_viewed'], $eng['categories_viewed']);
        $stats['books_read']       += $eng['books_read'];
        $stats['quizzes_started']  += $eng['quizzes_started'];
        $stats['activities']       += $eng['activities'];
        $stats['total_engagement'] += $eng['total_engagement'];
    }
    $stats['categories_viewed'] = array_values(array_unique($stats['categories_viewed']));
    sort($stats['categories_viewed'], SORT_NATURAL | SORT_FLAG_CASE);

    $first_name      = $report['first_name'];
    $checklistTable  = ebo_renderTrialChecklistEmailTable($data['items'], $report['checklistArr']);
    $login_url       = $data['login_url'];
    $apple_link      = $data['apple_link'];
    $google_link     = $data['google_link'];
    $mobile_text     = $data['mobile_text'];
    $email_signature = $data['signature'];
    $clickHereLink   = $data['calendly'];
    $barcodes_str    = implode(', ', $report['barcodes']);

    ob_start();
    $template_path = get_stylesheet_directory() . '/email-templates/interim-email-7days.php';
    if (file_exists($template_path)) { include($template_path); }
    $message = ob_get_clean();
    if (!$message) { return; }

    $headers = ["Content-Type: text/html; charset=UTF-8"];
    if ($data['from_name'] && $data['from_email']) { $headers[] = "From: {$data['from_name']} <{$data['from_email']}>"; }
    if ($data['bcc']) { $headers[] = 'Bcc: ' . $data['bcc']; }

    if (wp_mail($email, "Your Era Books Online Trial - How's It Going?", $message, $headers)) {
        foreach ($report['barcodes'] as $bcode) {
            $wpdb->update($wpdb->prefix . 'alternate_barcode', ['is_interim' => 1], ['barcode' => $bcode], ['%d'], ['%s']);
        }
    }

}

add_action('ebo_interim_report_event', 'ebo_send_email_after_7_days', 10, 2);

/**
 * Summary (14-day) trial email. Low-engagement trials get the extension
 * offer template; engaged ones get the next-steps template. Either way the
 * barcode's expiry is extended by 7 days so follow-up links still work.
 */
function ebo_send_email_after_15_days($email, $trial = []) {

    global $wpdb;
    if (is_array($email)) { $email = reset($email); }

    $window = date('Y-m-d H:i:s', strtotime('-15 days'));
    $report = ebo_getTrialRowsForEmail($email, $window, 'is_summary');
    if (!$report) { return; }

    $libraryID = intval($trial['library_id'] ?? 0);
    $barcode   = $report['barcodes'][0];
    $data      = ebo_getTrialEmailData($libraryID, $barcode);

    $stats = ['categories_viewed' => [], 'books_read' => 0, 'quizzes_started' => 0, 'activities' => 0, 'total_engagement' => 0];
    foreach ($report['barcodes'] as $bcode) {
        $eng = ebo_get_trial_engagement($bcode, date('Y-m-d', strtotime('-15 days')));
        $stats['categories_viewed'] = array_merge($stats['categories_viewed'], $eng['categories_viewed']);
        $stats['books_read']       += $eng['books_read'];
        $stats['quizzes_started']  += $eng['quizzes_started'];
        $stats['activities']       += $eng['activities'];
        $stats['total_engagement'] += $eng['total_engagement'];
    }
    $stats['categories_viewed'] = array_values(array_unique($stats['categories_viewed']));
    sort($stats['categories_viewed'], SORT_NATURAL | SORT_FLAG_CASE);

    $first_name      = $report['first_name'];
    $checklistTable  = ebo_renderTrialChecklistEmailTable($data['items'], $report['checklistArr']);
    $login_url       = $data['login_url'];
    $email_signature = $data['signature'];
    $clickHereLink   = $data['calendly'];
    $trial_page_url  = $data['trial_page_url'];
    $barcodes_str    = implode(', ', $report['barcodes']);

    $engaged = $stats['total_engagement'] >= 5;
    $subject = $engaged ? 'Your Era Books Online Trial - Summary and Next Steps' : 'Your Era Books Online Trial - Summary';

    ob_start();
    $template_path = get_stylesheet_directory() . '/email-templates/'
        . ($engaged ? 'summary-next-step-15days.php' : 'summary-email-15days.php');
    if (file_exists($template_path)) { include($template_path); }
    $message = ob_get_clean();
    if (!$message) { return; }

    $headers = ["Content-Type: text/html; charset=UTF-8"];
    if ($data['from_name'] && $data['from_email']) { $headers[] = "From: {$data['from_name']} <{$data['from_email']}>"; }
    if ($data['bcc']) { $headers[] = 'Bcc: ' . $data['bcc']; }

    if (wp_mail($email, $subject, $message, $headers)) {
        foreach ($report['barcodes'] as $bcode) {
            // flag as notified + extend the trial by 7 days so follow-up links still work
            $current_expiry = $wpdb->get_var($wpdb->prepare(
                "SELECT expiration_date FROM {$wpdb->prefix}alternate_barcode WHERE barcode = %s",
                $bcode
            ));
            $new_expiry = date('Y-m-d H:i:s', strtotime($current_expiry . ' +7 days'));
            $wpdb->update(
                $wpdb->prefix . 'alternate_barcode',
                ['is_summary' => 1, 'expiration_date' => $new_expiry],
                ['barcode' => $bcode],
                ['%d', '%s'],
                ['%s']
            );
        }
    }

}

add_action('ebo_summary_report_event', 'ebo_send_email_after_15_days', 10, 2);
?>
