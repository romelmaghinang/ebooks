<?php 
/**
 * ----------------------------------------------------------------
 * Check if member is logged in
 * Otherwise, redirect with message
 * ----------------------------------------------------------------
 */

function ebo_checkMemberLoggedIn() {

	// start session if not already started
	if (session_status() === PHP_SESSION_NONE) {
		session_start();
	}

	// teacher sessions are single-device (pattern from lote4kids): the
	// alternate_barcode row stores the token of the LAST login; if ours no
	// longer matches, another device logged in — force this one out
	if (!empty($_SESSION['is_teacher']) && !empty($_SESSION['library_barcode'])) {
		global $wpdb;
		$stored_token = $wpdb->get_var($wpdb->prepare(
			"SELECT session_token FROM {$wpdb->prefix}alternate_barcode WHERE barcode = %s",
			strtoupper($_SESSION['library_barcode'])
		));

		if ($stored_token && $stored_token !== ($_SESSION['session_token'] ?? '')) {
			wp_safe_redirect(home_url('/?member-and-staff-logout&single-device')); // tokens do not match — force logout
			exit;
		}
	}

    // already logged in and viewing a single library page? send them to their
    // member home (scoped to library pages so member-home itself never loops)
    if (!empty($_SESSION['library_barcode']) && is_singular('library')) {
    	wp_safe_redirect(home_url('/member-home'));
    	exit;
    }

    // if not logged in, save the url being accessed (so we can return the member
    // there after login, like lote4kids) and redirect to the home page.
    // do not do this redirect if on home page
    if (empty($_SESSION['library_barcode']) && !is_front_page() && !is_singular('library')) {
    	$_SESSION['redirect_to'] = $_SERVER['REQUEST_URI'];
    	wp_safe_redirect(home_url());
    	exit;
    }

    /*
    // if going back to home page but has a library_barcode session
    // redirect to member-home
    if (!empty($_SESSION['library_barcode']) && is_front_page()) { 
    	wp_safe_redirect(home_url().'/member-home/'); 
    	exit; 
    } 

    // if going back to /schools or /teachers or /libraries but has a library_barcode session
    // redirect to member-home
    if (!empty($_SESSION['library_barcode']) && (
            is_page_template('page-templates/page-home-schools.php') ||
            is_page_template('page-templates/page-home-teachers.php') ||
            is_page_template('page-templates/page-home-libraries.php')
        )) {
    	wp_safe_redirect(home_url().'/member-home/');
    	exit;
    }

	// if on /libraries/au-demo for example and IS logged in
	// the user should be redirected back to /member-home
	if (is_singular('library') && (!$isDashboard) && (!empty($_SESSION['library_barcode']))) { 
		wp_safe_redirect(home_url().'/member-home/'); 
		exit; 
	}

    // if on /libraries/au-demo/dashboard for example and NOT logged in
    // the user should be redirected back to /libraries/au-demo
    if (is_singular('library') && ($isDashboard) && (empty($_SESSION['library_barcode']))) { 
    	wp_safe_redirect(get_permalink(get_the_ID())); 
    	exit; 
    }

	// if on /libraries/au-demo/dashboard for example and IS logged in
    // if there's a WP user logged in, allow this
    // otherwise, redirect to member-home
	if (is_singular('library') && ($isDashboard) && (!is_user_logged_in())) { 
    	wp_safe_redirect(home_url().'/member-home/'); 
    	exit; 
    }

    // if going to home page but currently logged in, redirect back to member-home
    if (is_front_page() && (!empty($_SESSION['library_barcode']))) {
    	wp_safe_redirect(home_url().'/member-home/');
    	exit;
    }
	*/

}

/**
 * ----------------------------------------------------------------
 * Start the PHP session early (before any output) so $_SESSION is
 * available everywhere, including the header nav.
 * ----------------------------------------------------------------
 */

add_action('init', function () {
    if (session_status() === PHP_SESSION_NONE) { session_start(); }
}, 1);

/**
 * ----------------------------------------------------------------
 * ?auth= auto-login (pattern from lote4kids l4k_checkAuthAutoLogin):
 * links carrying a library's auto_login_auth_token (e.g. the trial
 * email checklist links: ?auth=TOKEN&barcode=BARCODE) start a member
 * session on the spot, so the recipient lands straight on the content
 * instead of the login redirect. Requires the library to have
 * auto_login_status on and an active subscription.
 * ----------------------------------------------------------------
 */

add_action('init', function () {
    if (isset($_GET['auth']) && empty($_SESSION['library_barcode'])) { ebo_checkAuthAutoLogin(); }
}, 2);

function ebo_checkAuthAutoLogin() {

    $token = sanitize_text_field($_GET['auth'] ?? '');
    if (!$token) { return false; }

    $libraries = get_posts([
        'post_type'      => 'library',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'meta_query'     => [
            'relation' => 'AND',
            ['key' => 'library_subscription_status', 'value' => 1, 'compare' => '='],
            ['key' => 'auto_login_auth_token', 'value' => $token, 'compare' => '='],
        ],
    ]);

    // a library must hold this token AND have auto-login switched on
    if (empty($libraries) || !get_field('auto_login_status', $libraries[0]->ID)) { return false; }

    $library = $libraries[0];
    $barcode = !empty($_GET['barcode'])
        ? strtoupper(sanitize_text_field($_GET['barcode']))
        : strtoupper(get_the_title($library->ID) . ' Auto Login');

    // record event 900 for user login (user_login_logs table) - if row is not existing yet
    $_SESSION['ownerID'] = ebo_addUserLoginActivity(
        '900',
        $barcode,
        get_field('library_group_name', $library->ID),
        get_field('library_group_region', $library->ID),
        'english', current_time('mysql'), '', '', 'active'
    );

    $_SESSION['library_id']        = $library->ID;
    $_SESSION['library_barcode']   = $barcode;
    $_SESSION['library_name']      = get_the_title($library->ID);
    $_SESSION['library_permalink'] = get_permalink($library->ID);
    $_SESSION['library_group']     = get_field('library_group_name', $library->ID);
    $_SESSION['library_region']    = get_field('library_group_region', $library->ID);
    $_SESSION['library_remember']  = 1;
    $_SESSION['is_teacher']        = 0;
    $_SESSION['auth_token']        = $token;
    $_SESSION['auto_login_status'] = get_field('auto_login_status', $library->ID);

    ebo_addWebActivity('900'); // record event 900 for member login (web_activity table)

    return true;

}

/**
 * ----------------------------------------------------------------
 * IP-whitelist auto-login (pattern from lote4kids l4k_checkIpAutoLogin):
 * if the visitor's IP falls inside a library's Whitelisted IP Ranges, start a
 * member session automatically (barcode "{LIBRARY} IP LOGIN"). Called from the
 * library landing page. Only active libraries (subscription status = 1) are
 * considered, so decommissioned/inactive libraries never auto-login by IP.
 * Library IDs and each library's ranges are transient-cached (24h); ?purge-cache
 * bypasses the cache.
 * ----------------------------------------------------------------
 */
function ebo_checkIpAutoLogin() {

    if (!empty($_SESSION['library_barcode'])) { return false; } // already in a session

    $visitorIP = ebo_getClientIP();
    if (empty($visitorIP) || $visitorIP === 'UNKNOWN') { return false; }
    $visitorIPLong = sprintf('%u', ip2long($visitorIP));
    if (!$visitorIPLong) { return false; } // not IPv4 (ip2long fails on IPv6)

    // on a library page, only test that library; elsewhere, all active libraries
    // that actually have IP ranges (cached)
    if (is_singular('library')) {
        $libraries = [get_queried_object_id()];
    } else {
        $cacheKey  = 'ebo_libraries_with_ip';
        $libraries = isset($_GET['purge-cache']) ? false : get_transient($cacheKey);
        if ($libraries === false) {
            $libraries = get_posts([
                'post_type'      => 'library',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_query'     => [
                    'relation' => 'AND',
                    ['key' => 'library_whitelisted_ips_ranges', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC'],
                    ['key' => 'library_subscription_status', 'value' => 1, 'compare' => '='],
                ],
            ]);
            set_transient($cacheKey, $libraries, 24 * HOUR_IN_SECONDS);
        }
    }

    if (empty($libraries)) { return false; }

    foreach ($libraries as $libraryID) {

        // skip inactive libraries on the singular path too (the query already
        // filters them out in the site-wide path)
        if ((int) get_field('library_subscription_status', $libraryID) !== 1) { continue; }

        $rangesKey = 'ebo_ip_ranges_' . $libraryID;
        $ranges    = isset($_GET['purge-cache']) ? false : get_transient($rangesKey);
        if ($ranges === false) {
            $ranges = [];
            if (have_rows('library_whitelisted_ips_ranges', $libraryID)) {
                while (have_rows('library_whitelisted_ips_ranges', $libraryID)) {
                    the_row();
                    $ipFrom = get_sub_field('ip_address_from');
                    $ipTo   = get_sub_field('ip_address_to');
                    if (!empty($ipFrom) && !empty($ipTo)) {
                        $ranges[] = [
                            'from' => sprintf('%u', ip2long($ipFrom)),
                            'to'   => sprintf('%u', ip2long($ipTo)),
                        ];
                    }
                }
            }
            set_transient($rangesKey, $ranges, 24 * HOUR_IN_SECONDS);
        }

        foreach ($ranges as $range) {
            if ($visitorIPLong >= $range['from'] && $visitorIPLong <= $range['to']) {

                $barcode = strtoupper(get_the_title($libraryID) . ' IP Login');

                $_SESSION['ownerID'] = ebo_addUserLoginActivity(
                    '900',
                    $barcode,
                    get_field('library_group_name', $libraryID),
                    get_field('library_group_region', $libraryID),
                    'english', current_time('mysql'), '', '', 'active'
                );

                $_SESSION['library_id']        = $libraryID;
                $_SESSION['library_barcode']   = $barcode;
                $_SESSION['library_name']      = get_the_title($libraryID);
                $_SESSION['library_permalink'] = get_permalink($libraryID);
                $_SESSION['library_group']     = get_field('library_group_name', $libraryID);
                $_SESSION['library_region']    = get_field('library_group_region', $libraryID);
                $_SESSION['library_remember']  = 1;
                $_SESSION['is_teacher']        = 0;
                $_SESSION['auth_token']        = get_field('auto_login_auth_token', $libraryID);
                $_SESSION['auto_login_status'] = get_field('auto_login_status', $libraryID);

                ebo_addWebActivity('900'); // record event 900 for member login

                return $libraryID;
            }
        }
    }

    return false;
}

/**
 * ----------------------------------------------------------------
 * Make library URLs work at the root, without the /libraries/ prefix —
 * e.g. erabooksonline.com/au-demo == erabooksonline.com/libraries/au-demo
 * (pattern from lote4kids). Also keeps the /libraries/{slug} form and the
 * public /trial sub-path (both root and prefixed).
 *
 * The greedy root-level rule ^([^/]+)/?$ would otherwise swallow EVERY
 * top-level URL, so the 'request' filter below re-routes each slug to the
 * right thing (page / library / other CPT) or a 404. (Flush permalinks after
 * changing.)
 * ----------------------------------------------------------------
 */

add_action('init', function () {
    $patterns = [
        ['^libraries/([^/]+)/trial/?$',          'library=$matches[1]&trial=1'],            // /libraries/slug/trial
        ['^libraries/([^/]+)/competition/?$',    'library=$matches[1]&competition=1'],      // /libraries/slug/competition
        ['^libraries/([^/]+)/webinar/?$',        'library=$matches[1]&webinar=1'],          // /libraries/slug/webinar
        ['^libraries/([^/]+)/staff-training/?$', 'library=$matches[1]&staff-training=1'],   // /libraries/slug/staff-training
        ['^libraries/([^/]+)/dashboard/?$',      'library=$matches[1]&dashboard=1'],        // /libraries/slug/dashboard
        ['^libraries/([^/]+)/?$',                'library=$matches[1]'],                    // /libraries/slug
        ['^([^/]+)/trial/?$',                    'library=$matches[1]&trial=1'],            // /slug/trial (root)
        ['^([^/]+)/competition/?$',              'library=$matches[1]&competition=1'],      // /slug/competition (root)
        ['^([^/]+)/webinar/?$',                  'library=$matches[1]&webinar=1'],          // /slug/webinar (root)
        ['^([^/]+)/staff-training/?$',           'library=$matches[1]&staff-training=1'],   // /slug/staff-training (root)
        ['^([^/]+)/dashboard/?$',                'library=$matches[1]&dashboard=1'],        // /slug/dashboard (root)
        ['^([^/]+)/?$',                          'library=$matches[1]'],                    // /slug (root)
    ];
    foreach ($patterns as [$regex, $query]) {
        add_rewrite_rule($regex, "index.php?$query", 'top');
    }
}, 20);

add_filter('query_vars', function ($vars) {
    return array_merge($vars, ['library', 'trial', 'competition', 'webinar', 'staff-training', 'dashboard']);
});

/**
 * ----------------------------------------------------------------
 * On /staff-access, if a WP user (staff) is already logged in, send them to
 * their mapped library's dashboard (pattern from lote4kids). Called from
 * page-staff-access.php.
 * ----------------------------------------------------------------
 */

function ebo_checkStaffLoggedIn() {
    if (!is_user_logged_in()) { return; }
    $lib   = get_field('library', 'user_' . get_current_user_id());
    $libId = is_object($lib) ? (int) $lib->ID : (int) $lib;
    if ($libId) {
        wp_safe_redirect(get_permalink($libId) . 'dashboard');
        exit;
    }
}

// library permalinks resolve at the root (/{slug}/) instead of /libraries/{slug}/
add_filter('post_type_link', function ($url, $post) {
    if ($post->post_type !== 'library') { return $url; }
    return home_url("{$post->post_name}/");
}, 10, 2);

// The greedy ^([^/]+)/?$ rule maps every top-level slug to library=slug; re-route
// it to the correct object (page / library / other CPT), else 404.
// Only the slug -> post-type RESOLUTION is cached (24h) — never the query vars
// themselves: those carry per-request flags (trial=1, dashboard=1) that would
// otherwise leak into every later visit of the same slug (e.g. landing on
// /slug/?trial-login being routed as the /slug/trial page).
add_filter('request', function ($query_vars) {
    if (empty($query_vars['library'])) { return $query_vars; }

    $slug     = $query_vars['library'];
    $cacheKey = 'ebo_slug_lookup_v2_' . $slug;
    $type     = get_transient($cacheKey);

    if ($type === false) {
        $ids = get_posts([
            'name'           => $slug,
            'post_type'      => 'any',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);
        $type = !empty($ids) ? get_post($ids[0])->post_type : '404';
        set_transient($cacheKey, $type, 24 * HOUR_IN_SECONDS);
    }

    if ($type === 'library') { return $query_vars; }                 // keep library (+ trial/dashboard) vars
    if ($type === 'page')    { return ['page' => '', 'pagename' => $slug]; }
    if ($type === '404')     { return ['error' => '404']; }
    return ['post_type' => $type, 'name' => $slug];                  // other CPTs
}, 10);

/**
 * ----------------------------------------------------------------
 * Log out — destroy the library session on ?member-logout
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    if (!isset($_GET['member-logout'])) { return; }

    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    $_SESSION = [];
    if (session_id()) { session_destroy(); }

    wp_safe_redirect(home_url());
    exit;

});

/**
 * ----------------------------------------------------------------
 * Log out BOTH the member session AND the WP user (staff) on
 * ?member-and-staff-logout (pattern from lote4kids). Used when a WP
 * user is logged in — see the nav Logout link above.
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    if (!isset($_GET['member-and-staff-logout'])) { return; }

    if (session_status() === PHP_SESSION_NONE) { session_start(); }
    $_SESSION = [];
    if (session_id()) { session_destroy(); }

    wp_clear_auth_cookie(); // drop the WP auth cookies
    wp_logout();            // log the WP user (staff) out

    // keep the single-device flag on the redirect so main.js can show the
    // "logged in on another device" toast (pattern from lote4kids)
    wp_safe_redirect(isset($_GET['single-device']) ? home_url('/?single-device') : home_url());
    exit;

});

/**
 * ----------------------------------------------------------------
 * On WP user login, also start a MEMBER session (pattern from lote4kids):
 * map the WP user to their library (User Fields "library"), then log them in
 * as a member using the default "{Library} Staff Login" barcode.
 * ----------------------------------------------------------------
 */

function ebo_loginMemberAfterWPUserLogin($user_login, $user) {

    if (session_status() === PHP_SESSION_NONE) { session_start(); }

    // WP user -> mapped library (returns an ID or a post object depending on ACF return format)
    $lib       = get_field('library', 'user_' . $user->ID);
    $libraryID = is_object($lib) ? (int) $lib->ID : (int) $lib;
    if (!$libraryID) { return; }

    // teachers (accounts created by the subscription signup) carry their own
    // personal barcode in user meta — log them in with it, not the staff one,
    // and rotate their single-device session token
    $teacherBarcode = get_user_meta($user->ID, 'barcode', true);
    if ($teacherBarcode && $libraryID === ebo_getTeacherLibraryID()) {
        global $wpdb;
        $_SESSION['session_token'] = bin2hex(random_bytes(32));
        $wpdb->update(
            "{$wpdb->prefix}alternate_barcode",
            ['session_token' => $_SESSION['session_token']],
            ['barcode' => $teacherBarcode],
            ['%s'],
            ['%s']
        );
        $_SESSION['is_teacher'] = 1;
    }

    $barcode = $teacherBarcode
        ? strtoupper($teacherBarcode)
        : strtoupper(get_the_title($libraryID) . ' Staff Login'); // default staff barcode

    // record event 900 in user_login_logs; its row id is the session ownerID
    $_SESSION['ownerID'] = ebo_addUserLoginActivity(
        '900',
        $barcode,
        get_field('library_group_name', $libraryID),
        get_field('library_group_region', $libraryID),
        'english',
        current_time('mysql'),
        '', '', 'active'
    );

    $_SESSION['library_id']        = $libraryID;
    $_SESSION['library_barcode']   = $barcode;
    $_SESSION['library_name']      = get_the_title($libraryID);
    $_SESSION['library_permalink'] = get_permalink($libraryID);
    $_SESSION['library_group']     = get_field('library_group_name', $libraryID);
    $_SESSION['library_region']    = get_field('library_group_region', $libraryID);
    $_SESSION['library_remember']  = 1;
    // auto-login token (pattern from lote4kids) — powers the single-book Copy Link
    $_SESSION['auth_token']        = get_field('auto_login_auth_token', $libraryID);
    $_SESSION['auto_login_status'] = get_field('auto_login_status', $libraryID);

    ebo_addWebActivity('900'); // record event 900 for member login (web_activity table)
}
add_action('wp_login', 'ebo_loginMemberAfterWPUserLogin', 10, 2);

/**
 * ----------------------------------------------------------------
 * Block subscribers (teachers and library staff) from the WP CMS —
 * any wp-admin URL bounces them back where they came from (pattern
 * from lote4kids). admin-ajax is exempt: the teacher profile and
 * login flows rely on it.
 * ----------------------------------------------------------------
 */

function ebo_blockSubscriberAdminAccess() {

    if (wp_doing_ajax()) { return; } // allow admin-ajax requests

    if (is_admin() && is_user_logged_in()) {
        $user = wp_get_current_user();
        if (in_array('subscriber', (array) $user->roles)) {
            $redirect = wp_get_referer(); // get previous page
            if (!$redirect) { $redirect = home_url(); } // fallback to home if referrer is empty
            wp_safe_redirect($redirect);
            exit;
        }
    }

}
add_action('init', 'ebo_blockSubscriberAdminAccess');

/**
 * ----------------------------------------------------------------
 * Trial / teacher signup auto-login (pattern from lote4kids
 * l4k_trialFormAutoLogin): the signup form's confirmation redirects to
 * the library with ?trial-login (trials) or ?teacher-login (teacher
 * subscriptions), and the barcode saved in the session by
 * ebo_saveTrialFormEntry() / ebo_saveTeacherFormEntry() (plus the
 * teacher's single-device token) becomes a live member session here.
 * Called from single-library.php.
 * ----------------------------------------------------------------
 */

function ebo_trialFormAutoLogin($isTeacher = false) {

    if (session_status() === PHP_SESSION_NONE) { session_start(); }

    // only honor the redirect from this site's own signup form
    $refererHost = parse_url((string) wp_get_referer(), PHP_URL_HOST);
    $siteHost    = parse_url(home_url(), PHP_URL_HOST);
    if (!$refererHost || $refererHost !== $siteHost) { return; }

    if (empty($_SESSION['trial_barcode'])) { return; } // nothing to log in with

    $libraryID = get_the_ID();

    // competition entrants: the barcode row and trial emails are DEFERRED from the
    // form submit (ebo_saveCompetitionFormEntry only stashed the session) until they
    // actually proceed to the trial via the confirmation link (?trial-login). Create
    // the alternate_barcode row and fire the emails now, exactly once.
    if (!$isTeacher && !empty($_SESSION['is_competition']) && empty($_SESSION['is_competition__provisioned'])) {

        global $wpdb;

        $result = $wpdb->insert(
            $wpdb->prefix . 'alternate_barcode',
            [
                'barcode_prefix'  => $_SESSION['is_competition__barcode_prefix'],
                'barcode_number'  => $_SESSION['is_competition__barcode_number'],
                'barcode'         => $_SESSION['trial_barcode'],
                'name'            => $_SESSION['is_competition__name'],
                'library'         => $_SESSION['is_competition__library'],
                'email'           => $_SESSION['is_competition__email'],
                'phone'           => $_SESSION['is_competition__phone'],
                'job_title'       => $_SESSION['is_competition__job_title'],
                'time'            => current_time('mysql'),
                'expiration_date' => date('Y-m-d H:i:s', strtotime(current_time('mysql') . ' +14 days')),
                'is_teacher'      => '0',
                'session_token'   => '',
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        if ($result) {
            $_SESSION['is_competition__provisioned'] = 1; // guard against a page refresh re-inserting

            // re-sync to Airtable, appending "(proceeded to trial)" to the "Signup Form"
            // field so the second record is distinguishable from the original submission
            if (!empty($_SESSION['is_competition__fields']) && !empty($_SESSION['is_competition__form'])) {
                $fields = $_SESSION['is_competition__fields'];
                foreach ($fields as $key => $field) {
                    if (isset($field['name']) && $field['name'] === 'Signup Form') {
                        $fields[$key]['value'] .= ' (proceeded to trial)';
                        break;
                    }
                }
                ebo_push_mapped_form_data($_SESSION['is_competition__form'], $fields);
            }

            ebo_send_trial_getting_started_email(
                $_SESSION['is_competition__email'],
                $_SESSION['is_competition__name'],
                $_SESSION['trial_barcode'],
                $libraryID
            );
            ebo_schedule_trial_emails($_SESSION['is_competition__email'], [
                'first_name' => $_SESSION['is_competition__name'],
                'barcode'    => $_SESSION['trial_barcode'],
                'library_id' => $libraryID,
            ]);
        } else {
            error_log('Competition proceed-to-trial insert failed: ' . $wpdb->last_error);
        }
    }

    // record event 900 for user login (user_login_logs table) - if row is not existing yet
    $_SESSION['ownerID'] = ebo_addUserLoginActivity(
        '900',
        strtoupper($_SESSION['trial_barcode']),
        get_field('library_group_name', $libraryID),
        get_field('library_group_region', $libraryID),
        'english', current_time('mysql'), '', '', 'active'
    );

    $_SESSION['library_id']        = $libraryID;
    $_SESSION['library_barcode']   = strtoupper($_SESSION['trial_barcode']);
    $_SESSION['library_name']      = get_the_title($libraryID);
    $_SESSION['library_permalink'] = get_permalink($libraryID);
    $_SESSION['library_group']     = get_field('library_group_name', $libraryID);
    $_SESSION['library_region']    = get_field('library_group_region', $libraryID);
    $_SESSION['library_remember']  = 1;
    $_SESSION['is_teacher']        = $isTeacher ? 1 : 0;
    // auto-login token (pattern from lote4kids) — powers the single-book Copy Link
    $_SESSION['auth_token']        = get_field('auto_login_auth_token', $libraryID);
    $_SESSION['auto_login_status'] = get_field('auto_login_status', $libraryID);

    ebo_addWebActivity('900'); // record event 900 for member login (web_activity table)

}

/**
 * ----------------------------------------------------------------
 * Auto-redirect all books like the below (pattern from lote4kids)
 * OLD /aiovg_videos/the-fish-and-the-cat-japanese-romaji-flipbook/
 * NEW /books/the-fish-and-the-cat-japanese-romaji-flipbook/
 * ----------------------------------------------------------------
 */

add_action('template_redirect', function() {

    $request_uri = $_SERVER['REQUEST_URI'];

    if (strpos($request_uri, 'aiovg_videos') !== false) { // check if the URL contains 'aiovg_videos'

        $pattern = '/aiovg_videos\/(.+?)(\/|$)/'; // extract the slug (the part after aiovg_videos/)
        if (preg_match($pattern, $request_uri, $matches))
        {
            $slug = $matches[1];
            $new_url = home_url('/books/' . $slug . '/'); // build the new URL
            wp_redirect($new_url, 301); // perform 301 permanent redirect
            exit;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Legacy mobile compat: /wp-json/v2/mobile/versions
 *
 * The old platform served the app store versions from this URL and builds
 * already installed keep calling it. It SERVES the same payload rather than
 * redirecting to /endpoints/mobile-app-version/, for two reasons:
 *
 *   1. /wp-json/ is dispatched by the REST server on parse_request and never
 *      reaches template_redirect, so the legacy redirect above can't see it.
 *   2. These are app builds we can no longer change — whether an old HTTP
 *      client follows a 301 is not something we get to decide, so a redirect
 *      would be a gamble where returning the body outright is not.
 *
 * The payload comes from ebo_getMobileAppVersions() (functions-retrieve.php),
 * the same helper /endpoints/mobile-app-version/ uses, so the two responses
 * cannot drift.
 *
 * NOTE: this is the only REST route in the theme — mobile otherwise goes
 * through the endpoint CPT. It is a compatibility shim for a URL we don't
 * control, NOT a pattern to follow for new work. Retire it once store
 * analytics show no traffic from builds that call it.
 * ----------------------------------------------------------------
 */

add_action('rest_api_init', function () {

    register_rest_route('v2', '/mobile/versions', [
        'methods'             => 'GET',
        'permission_callback' => '__return_true',   // public, same as the endpoint post
        'callback'            => function () {
            return rest_ensure_response(ebo_getMobileAppVersions());
        },
    ]);

});

/**
 * ----------------------------------------------------------------
 * Anti-framing for the library and staff login pages (pen-test finding)
 *
 * Stops other sites from showing a library's login (/<library-slug>/ and
 * its sub-pages) or /staff-access/ inside an iframe, to prevent
 * clickjacking of the logins. Our own pages may still frame them ('self').
 * Same as lote4kids (functions-security.php there).
 *
 * Hooked on template_redirect, not send_headers: send_headers runs before
 * WordPress has worked out which page it is, so is_singular() is always
 * false there.
 * ----------------------------------------------------------------
 */

add_action('template_redirect', function () {
    if (!(is_singular('library') || is_page('staff-access')) || headers_sent()) { return; }
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
});

?>