<?php
/**
 * ----------------------------------------------------------------
 * Require other functions
 * ----------------------------------------------------------------
 */

require_once('functions/functions-admin.php'); 		// all admin functions
require_once('functions/functions-admin-airtable-sync.php'); // Airtable multi-form sync
require_once('functions/functions-admin-download-report.php'); // Reports > Download Activity Log (web/mobile CSV export)
require_once('functions/functions-admin-export-media-urls.php'); // Media > Export Media URLs (attachment URL CSV export)
require_once('functions/functions-retrieve.php'); 	// all DB reads
require_once('functions/functions-update.php'); 	// all DB writes
require_once('functions/functions-ajax.php'); 		// all wp_ajax_* handlers
require_once('functions/functions-redirect.php'); 	// logins, sessions, logout
require_once('functions/functions-email.php'); 	// transactional email
require_once('functions/functions-learning-journey.php'); // Learning Journey feature
require_once('functions/functions-reporting.php'); 	// staff usage reporting (dashboard)

/**
 * ----------------------------------------------------------------
 * Enqueue styles and scripts
 * ----------------------------------------------------------------
 */

add_action('wp_enqueue_scripts', function () {

	ebo_loadStyles();
	ebo_loadScripts();

});

/**
 * ----------------------------------------------------------------
 * body.ebo-redesign marks the pages already moved to the round 11 design
 * (public home, member home, collections, library logins), for pieces
 * of it that aren't site-wide yet. (The white header with the torn-paper
 * edge was the first; it's on every page now, in style.css.)
 * Add a page here as it's redesigned.
 * ----------------------------------------------------------------
 */
add_filter('body_class', 'ebo_redesignBodyClass');

function ebo_redesignBodyClass($classes) {
	if (ebo_isTpl('home') || ebo_isTpl('member-home') || is_singular('collection') || is_singular('library')) { $classes[] = 'ebo-redesign'; }
	// the public info pages take the home page's sky-to-meadow background (style.css, body.ebo-meadow)
	if (ebo_isTpl('mobile-app') || ebo_isTpl('faqs') || ebo_isTpl('contact-us') || ebo_isTpl('privacy') || ebo_isTpl('terms') || ebo_isTpl('find-your-library') || ebo_isTpl('staff-access') || is_404()) { $classes[] = 'ebo-meadow'; }
	// the Learning Journey trail map: the page background follows the zone in view (learning-journey-map.css)
	if (ebo_isTpl('learning-journey') && ebo_isFeatureEnabled('NEW_LJ')) { $classes[] = 'ljm-zone-bg'; }
	// ...and so does the staff dashboard that Staff Access signs them in to (a library's /dashboard)
	if (is_singular('library') && strpos($_SERVER['REQUEST_URI'], '/dashboard') !== false) { $classes[] = 'ebo-meadow'; }
	// ...and a library's public /trial sign-up page, like the other public info pages
	if (is_singular('library') && ((int) get_query_var('trial') === 1 || strpos($_SERVER['REQUEST_URI'], '/trial') !== false)) { $classes[] = 'ebo-meadow'; }
	return $classes;
}

function ebo_loadStyles() {

	$assetVersion = (in_array(WP_ENVIRONMENT_TYPE, ['LOC', 'STG'])) ? time() : WP_ASSET_VERSION;
	$cssPath = get_stylesheet_directory_uri() . '/assets/css/';

    // global styles (loaded site-wide)
    // register the child style.css ourselves so it gets the cache-busting
    // $assetVersion — the parent enqueues the same handle with a fixed
    // version, but the child's (earlier) registration wins
    wp_enqueue_style('lote4kids-style', get_stylesheet_uri(), [], $assetVersion);
    wp_enqueue_style('google-fonts', 'https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap', false);
    wp_enqueue_style('line-icons', $cssPath . 'lineicons/lineicons.css', [], $assetVersion);

    // load only styles specific per page

    if (ebo_isTpl('home') || ebo_isTpl('member-home')) { wp_enqueue_style('journey-slider', $cssPath . 'journey-slider.css', [], $assetVersion); }
    // the collections left nav (template-parts/collections-rail.php)
    if (ebo_isTpl('member-home') || is_singular('collection')) { wp_enqueue_style('collections-rail', $cssPath . 'collections-rail.css', [], $assetVersion); }
    if (ebo_isTpl('home')) 					{ wp_enqueue_style('home', $cssPath . 'home.css', [], $assetVersion); }
    if (ebo_isTpl('member-home')) 			{ wp_enqueue_style('member-home', $cssPath . 'member-home.css', [], $assetVersion); }
    if (ebo_isTpl('member-home')) 			{ wp_enqueue_style('lj-lock-modal', $cssPath . 'lj-lock-modal.css', [], $assetVersion); } // the Learning Journey page's lock popup, for the map's locked books
    if (ebo_isTpl('mobile-app')) 			{ wp_enqueue_style('mobile-app', $cssPath . 'mobile-app.css', [], $assetVersion); }
    if (ebo_isTpl('faqs')) 					{ wp_enqueue_style('faq', $cssPath . 'faq.css', [], $assetVersion); }
    if (ebo_isTpl('privacy')) 				{ wp_enqueue_style('privacy-terms', $cssPath . 'privacy-terms.css', [], $assetVersion); }
    if (ebo_isTpl('terms')) 				{ wp_enqueue_style('privacy-terms', $cssPath . 'privacy-terms.css', [], $assetVersion); }
    if (ebo_isTpl('contact-us')) 			{ wp_enqueue_style('contact', $cssPath . 'contact.css', [], $assetVersion); }
    if (ebo_isTpl('find-your-library')) 	{ wp_enqueue_style('find-your-library', $cssPath . 'find-your-library.css', [], $assetVersion); }
    if (ebo_isTpl('teacher-subscription')) 	{ wp_enqueue_style('teacher-subscription', $cssPath . 'teacher-subscription.css', [], $assetVersion); }
    if (ebo_isTpl('staff-video')) 			{ wp_enqueue_style('staff-video', $cssPath . 'staff-video.css', [], $assetVersion); }
    if (is_404()) 							{ wp_enqueue_style('404', $cssPath . '404.css', [], $assetVersion); }
	if (is_singular('library')) 			{ wp_enqueue_style('library', $cssPath . 'library.css', [], $assetVersion); }

    if (ebo_isTpl('staff-access') || (is_singular('library') && strpos($_SERVER['REQUEST_URI'], '/dashboard') !== false)) {
        wp_enqueue_style('staff', $cssPath . 'staff.css', [], $assetVersion);
    }

    if (is_singular('collection')) {
        wp_enqueue_style('slick', 'https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick.css', [], null); // playlists slider
        wp_enqueue_style('collection', $cssPath . 'collection.css', ['slick'], $assetVersion);
    }

    if (is_singular('book')) {
        // 135 KB, so only when single-book.php will actually draw the comments
        // (same test it uses, in both the page and the ?comments-only iframe)
        if (ebo_commentsEnabled() && (comments_open() || get_comments_number())) {
            wp_enqueue_style('wp-discuz', $cssPath . 'wp-discuz.css', [], $assetVersion);
        }
        // book.css also carries the wpDiscuz comment styling, so load it in the
        // ?comments-only iframe too — that's what makes the embedded comments look
        // identical to single-book. (Inert layout rules match nothing there.)
        wp_enqueue_style('book', $cssPath . 'book.css', [], $assetVersion);
        if (!isset($_GET['comments-only'])) {
            wp_enqueue_style('sidebar-book', $cssPath . 'sidebar-book.css', [], $assetVersion);
            // the end-of-video Up Next popup, read-alongs only (the only books with a player)
            if (get_field('book_type') === 'read_along') {
                wp_enqueue_style('up-next', $cssPath . 'up-next.css', ['book'], $assetVersion);
            }
        }
    }

    if (is_singular('playlist')) {
        wp_enqueue_style('book', $cssPath . 'book.css', [], $assetVersion); // reuse player/info layout
        wp_enqueue_style('playlist', $cssPath . 'playlist.css', [], $assetVersion);
    }

    // Want to Read / Favorites list pages reuse the playlist player layout
    if (ebo_isTpl('want-to-read') || ebo_isTpl('favorites')) {
        wp_enqueue_style('book', $cssPath . 'book.css', [], $assetVersion);
        wp_enqueue_style('playlist', $cssPath . 'playlist.css', [], $assetVersion);
    }

    if (ebo_isTpl('learning-journey')) {
        // reuses the .collection-card nav-strip markup/styles from single-collection.php,
        // and book.css's .flipbook-* styles for Stage 3's flipbook viewer
        wp_enqueue_style('collection', $cssPath . 'collection.css', [], $assetVersion);
        wp_enqueue_style('book', $cssPath . 'book.css', [], $assetVersion);
        wp_enqueue_style('learning-journey', $cssPath . 'learning-journey.css', ['collection', 'book'], $assetVersion);
        wp_enqueue_style('lj-lock-modal', $cssPath . 'lj-lock-modal.css', ['learning-journey'], $assetVersion); // the lock popup, shared with member home

        // NEW_LJ trail-map browse view — is_page_template() still resolves to
        // THIS template even when NEW_LJ redirects to page-learning-journey-
        // new.php (get_template_part() doesn't change the page's assigned
        // template meta), so ebo_isTpl('learning-journey') covers both; 
        if (ebo_isFeatureEnabled('NEW_LJ')) {
            wp_enqueue_style('collections-rail', $cssPath . 'collections-rail.css', [], $assetVersion); // the member home's left nav, beside the map
            wp_enqueue_style('learning-journey-map', $cssPath . 'learning-journey-map.css', ['learning-journey'], $assetVersion);
        }
    }

    return;
}

function ebo_loadScripts() {

	$assetVersion = (in_array(WP_ENVIRONMENT_TYPE, ['LOC', 'STG'])) ? time() : WP_ASSET_VERSION;
	$jsPath = get_stylesheet_directory_uri() . '/assets/js/';

    // load only scripts specific per page
    if (ebo_isTpl('home')) {
        wp_enqueue_script('home', $jsPath . 'home.js', ['jquery'], $assetVersion, true);
        wp_localize_script('home', 'ebo_ajax', ['url' => admin_url('admin-ajax.php')]); // so you can use 'ebo_ajax.url'

        // Learning Journey slider below the hero: the member trail map's own
        // zone art, with the preview profile's books placed on it
        wp_enqueue_script('journey-slider', $jsPath . 'journey-slider.js', [], $assetVersion, true);
        wp_localize_script('journey-slider', 'ebo_journey_slider', [
            'nodes'      => ebo_lj_getPreviewNodes(),
            'zoneImages' => ebo_lj_getZoneImages(),
        ]);
        wp_enqueue_script('journey-background', $jsPath . 'journey-background.js', ['journey-slider'], $assetVersion, true); // the page background follows the zone shown
    }

    // Member home: the same slider with the member's own progress on it,
    // starting at their current book, a page of half a zone so the books
    // read larger, and the map stands about as tall as the collections nav
    if (ebo_isTpl('member-home')) {
        $mhMap = ebo_lj_getMemberMapData($_SESSION['library_barcode'] ?? '', $_SESSION['library_id'] ?? 0);
        if ($mhMap) {
            $mhRegion = strtolower($_SESSION['library_region'] ?? 'au'); // same player art choice as the LJ map
            wp_enqueue_script('journey-slider', $jsPath . 'journey-slider.js', [], $assetVersion, true);
            wp_localize_script('journey-slider', 'ebo_journey_slider', [
                'nodes'      => $mhMap['nodes'],
                'current'    => $mhMap['current'],
                'zoneImages' => ebo_lj_getZoneImages(),
                'pageZones'  => 0.5,
                'playerImg'  => get_stylesheet_directory_uri() . '/assets/learning-journey-map/uploads/' . ($mhRegion === 'us' ? 'player-us.png' : 'player.png'),
                // a locked book opens the Learning Journey page's lock prompt
                // (Unlock Anyway -> hCaptcha -> ebo_lj_unlock_recaptcha), same
                // settings as ebo_lj_vars there; hCaptcha's script is loaded
                // only once someone asks to unlock (journey-slider.js)
                'unlock'     => [
                    'ajaxUrl'     => admin_url('admin-ajax.php'),
                    'nonce'       => wp_create_nonce('ebo_lj_nonce'),
                    'hcaptchaKey' => function_exists('hcaptcha') ? hcaptcha()->settings()->get_site_key() : '',
                ],
            ]);
            wp_enqueue_script('journey-background', $jsPath . 'journey-background.js', ['journey-slider'], $assetVersion, true); // the page background follows the zone shown
        }
    }

    // member-home.js also plays the collection tiles' hover gifs (the Learning Journey page's rail too)
    if (ebo_isTpl('member-home') || is_singular('collection') || (ebo_isTpl('learning-journey') && ebo_isFeatureEnabled('NEW_LJ'))) {
        wp_enqueue_script('member-home', $jsPath . 'member-home.js', [], $assetVersion, true);
    }

    if (is_singular('collection')) {
        wp_enqueue_script('slick', 'https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick.min.js', ['jquery'], null, true); // playlists slider
        wp_enqueue_script('collection', $jsPath . 'collection.js', ['jquery', 'slick'], $assetVersion, true);
        wp_localize_script('collection', 'collection_ajax', [
            'url'             => admin_url('admin-ajax.php'),
            'page_id'         => get_queried_object_id(), // the collection saved with each marked book
            'favorite_nonce'  => wp_create_nonce('ebo_favorite_nonce'),
            'for_later_nonce' => wp_create_nonce('ebo_for_later_nonce'),
            'book_list_nonce' => wp_create_nonce('ebo_book_list_nonce'),
        ]);
    }

    if (ebo_isTpl('faqs')) {
        wp_enqueue_script('faq', $jsPath . 'faq.js', ['jquery'], $assetVersion, true);
    }

    if (ebo_isTpl('teacher-subscription')) {
        wp_enqueue_script('teacher-subscription', $jsPath . 'teacher-subscription.js', ['jquery'], $assetVersion, true);
    }

    if (is_singular('library')) {
        wp_enqueue_script('library', $jsPath . 'library.js', ['jquery'], $assetVersion, true);
        wp_localize_script('library', 'library_ajax', [
            'url'       => admin_url('admin-ajax.php'),   // so you can use 'library_ajax.url'
            'theme_url' => get_stylesheet_directory_uri(), // base for theme assets (e.g. competition success image)
        ]);
    }

    if (is_singular('book') && !isset($_GET['comments-only'])) { // skip heavy scripts for the comments-only iframe
        // Only the player the book actually renders (mirrors single-book.php's
        // branches): a flipbook needs pdf.js + turn.js and never shows the Vimeo
        // iframe; an embedded game with embed_code needs neither; everything
        // else falls through to the Vimeo iframe. book.js guards on
        // window.pdfjsLib / window.Vimeo, so a missing library is a no-op there.
        $bookType    = get_field('book_type');
        $isFlipbook  = $bookType === 'flipbook';
        $isEmbedGame = $bookType === 'embedded' && get_field('embed_code');
        $bookDeps    = ['jquery'];
        if (!$isFlipbook && !$isEmbedGame) {
            wp_enqueue_script('vimeo-player', 'https://player.vimeo.com/api/player.js', [], null, true);
            $bookDeps[] = 'vimeo-player';
        }
        if ($isFlipbook) {
            wp_enqueue_script('pdf', 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js', ['jquery'], '', true);
            wp_enqueue_script('turn', $jsPath . 'turn.js', ['jquery'], $assetVersion, true);
            array_push($bookDeps, 'pdf', 'turn');
        }
        wp_enqueue_script('book', $jsPath . 'book.js', $bookDeps, $assetVersion, true);
        wp_localize_script('book', 'book_ajax', [
            'url'             => admin_url('admin-ajax.php'),
            'favorite_nonce'  => wp_create_nonce('ebo_favorite_nonce'),
            'for_later_nonce' => wp_create_nonce('ebo_for_later_nonce'),
            'book_list_nonce' => wp_create_nonce('ebo_book_list_nonce'),
        ]); // so you can use 'book_ajax.url'
        // after book.js: it makes the Vimeo player (window.eboBookPlayer) up-next.js listens to
        if (get_field('book_type') === 'read_along') {
            wp_enqueue_script('up-next', $jsPath . 'up-next.js', ['jquery', 'vimeo-player', 'book'], $assetVersion, true);
        }
    }

    if (is_singular('playlist')) {
        wp_enqueue_script('vimeo-player', 'https://player.vimeo.com/api/player.js', [], null, true);
        wp_enqueue_script('playlist', $jsPath . 'playlist.js', ['jquery'], $assetVersion, true);
        wp_localize_script('playlist', 'ebo_playlist_data', [
            'ajaxUrl'  => admin_url('admin-ajax.php'),
            'books'    => ebo_getPlaylistBooks(get_queried_object_id()),
            'themeUrl' => get_stylesheet_directory_uri(), // base for the countdown logo image
        ]);
    }

    // Want to Read / Favorites list pages reuse the playlist player, fed by the
    // member's saved list instead of a playlist CPT
    if (ebo_isTpl('want-to-read') || ebo_isTpl('favorites')) {
        $isFavorites = ebo_isTpl('favorites');
        wp_enqueue_script('vimeo-player', 'https://player.vimeo.com/api/player.js', [], null, true);
        wp_enqueue_script('playlist', $jsPath . 'playlist.js', ['jquery'], $assetVersion, true);
        wp_localize_script('playlist', 'ebo_playlist_data', [
            'ajaxUrl'   => admin_url('admin-ajax.php'),
            'books'     => $isFavorites ? ebo_getVideosFromFavorites() : ebo_getVideosFromWantToRead(),
            'logSuffix' => $isFavorites ? ' Favorites' : ' Want to Read', // 1062 story_title suffix
            'themeUrl'  => get_stylesheet_directory_uri(), // base for the countdown logo image
            // list-page only (absent on a playlist CPT, which is what playlist.js
            // gates the saved-list behaviour on): which list this page IS, plus
            // what it needs to edit it — the favorite button and, on Want to
            // Read, taking a video off the list once it has been watched
            'listType'      => $isFavorites ? 'favorites' : 'for_later',
            'favoriteMap'   => ebo_getFavoritePlayableMap(), // playable book id => saved favorite id
            'favoriteNonce' => wp_create_nonce('ebo_favorite_nonce'),
            'listNonce'     => wp_create_nonce('ebo_book_list_nonce'),
        ]);
    }

    if (ebo_isTpl('learning-journey')) {
        wp_enqueue_script('vimeo-player', 'https://player.vimeo.com/api/player.js', [], null, true);
        // Stage 3's Flipbook presentation reuses single-book.php's own flipbook
        // viewer (pdf.js -> turn.js -> book.js's convertPDF()/convertToFlipbook()),
        // called manually from learning-journey.js once the markup is injected
        wp_enqueue_script('pdf', 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js', ['jquery'], '', true);
        wp_enqueue_script('turn', $jsPath . 'turn.js', ['jquery'], $assetVersion, true);
        wp_enqueue_script('book', $jsPath . 'book.js', ['jquery'], $assetVersion, true);
        wp_localize_script('book', 'book_ajax', ['url' => admin_url('admin-ajax.php')]);
        // the lock modal's "Unlock Anyway" needs the actual hCaptcha widget
        // library, so it has to be enqueued explicitly (same as v2erabooksonline does)
        wp_enqueue_script('hcaptcha-api', 'https://hcaptcha.com/1/api.js', [], null, true);
        wp_enqueue_script('learning-journey', $jsPath . 'learning-journey.js', ['jquery', 'book', 'hcaptcha-api'], $assetVersion, true);
        wp_localize_script('learning-journey', 'ebo_lj_vars', [
            'ajaxUrl'       => admin_url('admin-ajax.php'),
            'nonce'         => wp_create_nonce('ebo_lj_nonce'),
            'barcode'       => strtoupper($_SESSION['library_barcode'] ?? ''),
            'region'        => strtolower($_SESSION['library_region'] ?? 'au'),
            'category_slug' => get_post_field('post_name', get_the_ID()),
            'hcaptchaKey'   => function_exists('hcaptcha') ? hcaptcha()->settings()->get_site_key() : '',
            'lj_book_slug'  => get_query_var('lj_book', ''),
            // same flipbook backdrop single-book.php puts on .flipbook-parent
            'flipbook_bg'   => (string) get_field('flipbook_background_image', 'option'),
            // lock overlay icon, so learning-journey.js can re-render a card's
            // locked state when it re-syncs the grid from live progress
            'lock_icon'     => 'https://www.erabooksonline.com/wp-content/uploads/2025/11/lockedv1.png',
        ]);

        // NEW_LJ trail-map browse view — renders on top of the SAME markup/
        // AJAX learning-journey.js already drives, so this only adds what's specific to
        // drawing the trail: the mobile JSON endpoint URL and the zone/
        // player art. ebo_isTpl('learning-journey') fires for this template
        if (ebo_isFeatureEnabled('NEW_LJ')) {
            $ljmLibraryId = intval($_SESSION['library_id'] ?? 0);
            $ljmBarcode   = strtoupper($_SESSION['library_barcode'] ?? '');
            $ljmProfileId = $ljmLibraryId ? (int) get_field('profile', $ljmLibraryId) : 0;
            $ljmUploads   = get_stylesheet_directory_uri() . '/assets/learning-journey-map/uploads/';
            $ljmRegion    = strtolower($_SESSION['library_region'] ?? 'au'); // same session var/default as ebo_lj_vars.region above
            $ljmPlayerImg = ($ljmRegion === 'us') ? $ljmUploads . 'player-us.png' : $ljmUploads . 'player.png';

            wp_enqueue_script('learning-journey-map', $jsPath . 'learning-journey-map.js', ['jquery', 'learning-journey'], $assetVersion, true);
            wp_enqueue_script('journey-background', $jsPath . 'journey-background.js', ['learning-journey-map'], $assetVersion, true); // the page background follows the zone in view, as on the home pages
            wp_localize_script('learning-journey-map', 'ebo_ljm_vars', [
                'endpointUrl' => home_url('/endpoints/learning-journey-mobile/?barcode=' . rawurlencode($ljmBarcode) . '&libraryId=' . $ljmLibraryId . '&profileId=' . $ljmProfileId),
                'playerImg'   => $ljmPlayerImg,
                // TODO: prototype placeholder art — swap once real backgrounds exist
                'zoneImages'  => [
                    $ljmUploads . 'zone-1-8ce8284e.png',
                    $ljmUploads . 'zone-2-d70d3700.png',
                    $ljmUploads . 'zone-3-0791a9a0.png',
                    $ljmUploads . 'zone-4-73a28e99.png',
                    $ljmUploads . 'zone-5-af423dbb.png',
                    $ljmUploads . 'zone-6-15558c4a.png',
                ],
                // same lock overlay learning-journey.js uses (ebo_lj_vars.lock_icon above)
                'lockIcon'    => 'https://www.erabooksonline.com/wp-content/uploads/2025/11/lockedv1.png',
            ]);
        }
    }

    // global scripts (loaded site-wide)
    wp_enqueue_script('jquery');
    wp_enqueue_script('erabooksonline', $jsPath . 'main.js', ['jquery'], $assetVersion, true);
    wp_localize_script('erabooksonline', 'ebo_main_ajax', [
        'url'             => admin_url('admin-ajax.php'), // header login popup
        'book_list_nonce' => wp_create_nonce('ebo_book_list_nonce'), // favorites / want-to-read toolbox
        'page_id'         => get_the_ID(), // trial checklist auto-ticking
        'library_barcode' => isset($_SESSION['library_barcode']) ? $_SESSION['library_barcode'] : '', // trial checklist gating
    ]);

	/* Staff popups (ported from LOTE4Kids). Both template parts render from footer.php
	   into an .embed__overlay that style.css keeps at display:none -- only these scripts
	   fade them in, so each enqueue asks the SAME memoised gate the markup does
	   (ebo_showLoginFeedbackPopup / ebo_getStaffAnnouncement). Shipping one without the
	   other leaves the popup invisible, or visible with no way to close it. */
	if (ebo_showLoginFeedbackPopup()) {
		wp_enqueue_script('login-feedback-popup', $jsPath . 'login-feedback-popup.js', ['jquery'], $assetVersion, true);
	}

	if (ebo_getStaffAnnouncement() !== '') {
		wp_enqueue_script('staff-announcement', $jsPath . 'staff-announcement.js', ['jquery'], $assetVersion, true);
	}

	/* Prefill the dashboard sidebar feedback form's email (staff-feedback-email.js), for
	   the field carrying the `staff-email` CSS class in WPForms. Subscribers on their
	   library dashboard only -- an administrator still gets the form, just not filled
	   in. The `dashboard` endpoint's query var isn't populated by wp_enqueue_scripts,
	   so this matches on the URI the way single-library.php does. */
	if (ebo_isFeatureEnabled('STAFF_FEEDBACK')) {

		$onDashboard = (is_singular('library') && strpos($_SERVER['REQUEST_URI'], '/dashboard') !== false);
		$staffUser   = wp_get_current_user();

		if ($onDashboard && $staffUser->exists() && in_array('subscriber', (array) $staffUser->roles, true)) {
			wp_enqueue_script('staff-feedback-email', $jsPath . 'staff-feedback-email.js', ['jquery'], $assetVersion, true);
			wp_localize_script('staff-feedback-email', 'eboStaffFeedback', ['email' => $staffUser->user_email]);
		}
	}

    return;
}

/**
 * ----------------------------------------------------------------
 * Open the Google Fonts connections early (fonts CSS is render-blocking)
 * ----------------------------------------------------------------
 */

add_action('wp_head', function () {
	echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
	echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
	// The Lineicons subset is a separate 4 KB file (lineicons.css used to inline
	// the whole font). Without the preload the icons draw in a fallback size
	// first and nudge the layout when the font swaps in. The URL must match the
	// @font-face src in lineicons.css exactly (no ?ver), or it downloads twice.
	echo '<link rel="preload" href="' . esc_url(get_stylesheet_directory_uri() . '/assets/css/lineicons/lineicons-subset.woff2') . '" as="font" type="font/woff2" crossorigin>' . "\n";
}, 1);

/**
 * ----------------------------------------------------------------
 * Feature flags (pattern from lote4kids l4k_isFeatureEnabled).
 *
 * A feature is on only when its constant is defined AND exactly true, so an
 * environment whose wp-config.php doesn't carry the constant has the feature
 * OFF. Constants live in wp-config.php between the "custom values" markers —
 * adding a flag here means adding it to every environment's wp-config too.
 * ----------------------------------------------------------------
 */

function ebo_isFeatureEnabled($constantName) {

	return defined($constantName) && constant($constantName) === true;

}

/**
 * ----------------------------------------------------------------
 * Shorthand for is_page_template() on the theme's page templates
 * (all live in page-templates/ and are named page-{name}.php)
 * ----------------------------------------------------------------
 */

function ebo_isTpl($name) {
	return is_page_template("page-templates/page-{$name}.php");
}

/**
 * ----------------------------------------------------------------
 * Per-page body background color (patterned from l4k_getBGColor):
 * single collection pages use the collection's background_color field;
 * single book pages inherit it from the book's collection
 * ----------------------------------------------------------------
 */

function ebo_getBGColor() {

	if (is_singular('collection')) {
		return (string) get_field('background_color', get_the_ID());
	}

	if (is_singular('book')) {
		$collectionId = (int) get_post_meta(get_the_ID(), 'book_details_collection', true);
		return $collectionId ? (string) get_field('background_color', $collectionId) : '';
	}

	if (is_singular('playlist')) {
		$collectionId = (int) get_field('collection', get_the_ID());
		return $collectionId ? (string) get_field('background_color', $collectionId) : '';
	}

	return '';
}

/**
 * ----------------------------------------------------------------
 * Shade a hex color: $percent -100 (black) .. 0 .. 100 (white).
 * Used to derive the books-group label pill from the collection's
 * background_color so it stays in the same palette but stands out.
 * ----------------------------------------------------------------
 */

function ebo_shadeColor($hex, $percent) {

	$hex = ltrim(trim($hex), '#');
	if (strlen($hex) === 3) { $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2]; }
	if (strlen($hex) !== 6 || !ctype_xdigit($hex)) { return ''; }

	$out = '#';
	foreach (str_split($hex, 2) as $channel) {
		$c    = hexdec($channel);
		$c    = ($percent < 0) ? $c * (100 + $percent) / 100 : $c + (255 - $c) * $percent / 100;
		$out .= str_pad(dechex((int) round($c)), 2, '0', STR_PAD_LEFT);
	}

	return $out;
}

/**
 * ----------------------------------------------------------------
 * Black or white text, whichever contrasts better with a hex color
 * ----------------------------------------------------------------
 */

function ebo_getContrastColor($hex) {

	$hex = ltrim(trim($hex), '#');
	if (strlen($hex) === 3) { $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2]; }
	if (strlen($hex) !== 6 || !ctype_xdigit($hex)) { return '#272827'; }

	[$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
	$luminance   = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255; // perceived brightness

	return ($luminance > 0.55) ? '#272827' : '#ffffff';
}

/**
 * ----------------------------------------------------------------
 * Main menu (the hamburger nav): drop the "Demo Account" link for a
 * logged-in member. (Their collections used to be listed here too;
 * they're in the collections nav on member home and the collection
 * pages now, so the menu no longer repeats them.)
 * ----------------------------------------------------------------
 */

add_filter('wp_nav_menu_objects', 'ebo_trimPrimaryMenu', 10, 2);

function ebo_trimPrimaryMenu($items, $args) {

	// only the primary menu
	if (empty($args->theme_location) || $args->theme_location !== 'primary') { return $items; }

	// logged-in members don't need the "Demo Account" link — drop it
	if (!empty($_SESSION['library_barcode'])) {
		$items = array_values(array_filter($items, function ($item) {
			return strcasecmp(trim(wp_strip_all_tags($item->title)), 'Demo Account') !== 0;
		}));
	}

	return $items;
}

/**
 * ----------------------------------------------------------------
 * Quick copy link for a book (patterned from l4k_generateQuickCopyLink):
 * appends the library's auth token when auto-login is active, so the
 * copied link logs the visitor straight in
 * ----------------------------------------------------------------
 */

function ebo_generateQuickCopyLink($bookID) {

	if (!empty($_SESSION['auto_login_status']) && !empty($_SESSION['auth_token'])) {
		return get_permalink($bookID) . '?auth=' . $_SESSION['auth_token'];
	}

	return get_permalink($bookID);

}

/**
 * ----------------------------------------------------------------
 * Prepare current page's breadcrumb (patterned from l4k_breadcrumbs)
 * ----------------------------------------------------------------
 */

function ebo_breadcrumbs() {

    // logged-in members go "home" to member home
    if (!empty($_SESSION['library_barcode'])) {
        $linksArr = array(array('label' => '<i class="lni lni-home-2"></i> <strong>Home</strong>',
                                'permalink' => home_url('/member-home')));
    } else {
        $linksArr = array(array('label' => '<i class="lni lni-home-2"></i> <strong>Home</strong>',
                                'permalink' => get_site_url()));
    }

    // do not show breadcrumb on home and 404 pages
    // (member home too: the round 11 design has none there)
    if (is_front_page() || is_404() || ebo_isTpl('home') || ebo_isTpl('member-home'))
    {
        return array();
    }

    // member home
    elseif (ebo_isTpl('member-home'))
    {
        $linksArr[] = array('label' => 'Member Home', 'permalink' => get_permalink());
    }

    // home > [collection title]
    elseif (is_singular('collection'))
    {
        $display = get_field('display_title');
        $linksArr[] = array('label' => $display ?: get_the_title(), 'permalink' => get_permalink());
    }

    // home > [collection title] > [book title]
    elseif (is_singular('book'))
    {
        $collectionId = (int) get_post_meta(get_the_ID(), 'book_details_collection', true);

        if ($collectionId) {
            $display = get_field('display_title', $collectionId);
            $linksArr[] = array('label' => $display ?: get_the_title($collectionId), 'permalink' => get_permalink($collectionId));
        }

        $storyId = get_post_meta(get_the_ID(), 'native_story', true);
        $linksArr[] = array('label' => $storyId ? get_the_title($storyId) : get_the_title(), 'permalink' => get_permalink());
    }

    // home > [collection title] > [playlist title]
    elseif (is_singular('playlist'))
    {
        $collectionId = (int) get_field('collection', get_the_ID());

        if ($collectionId) {
            $display = get_field('display_title', $collectionId);
            $linksArr[] = array('label' => $display ?: get_the_title($collectionId), 'permalink' => get_permalink($collectionId));
        }

        $linksArr[] = array('label' => get_field('display_title') ?: get_the_title(), 'permalink' => get_permalink());
    }

    // home > [library title] > Competition
    elseif (is_singular('library') && ((int) get_query_var('competition') === 1 || strpos($_SERVER['REQUEST_URI'], '/competition') !== false))
    {
        $linksArr[] = array('label' => get_the_title(), 'permalink' => get_permalink());
        $linksArr[] = array('label' => 'Competition', 'permalink' => '');
    }

    // home > [library title]
    elseif (is_singular('library'))
    {
        $linksArr[] = array('label' => get_the_title(), 'permalink' => get_permalink());
    }

    // home > [page title]
    elseif (is_singular('page'))
    {
        $linksArr[] = array('label' => get_the_title(), 'permalink' => get_permalink());
    }

    return $linksArr;
}

/**
 * ----------------------------------------------------------------
 * Whether a URL points off this site — used by the collection-card link_out
 * rendering (nav menu, single-collection.php, member-home, learning-journey)
 * so only genuinely external links open in a new tab; a link_out pointing
 * at one of our own pages (e.g. Learning Journey) navigates in the same tab.
 * ----------------------------------------------------------------
 */

function ebo_isExternalLink($url) {
	if (!$url) { return false; }
	$urlHost  = wp_parse_url($url, PHP_URL_HOST);
	$siteHost = wp_parse_url(home_url(), PHP_URL_HOST);
	return $urlHost && $siteHost && strcasecmp($urlHost, $siteHost) !== 0;
}

/**
 * ----------------------------------------------------------------
 * Force https:// on media the page loads — except on local dev. Older
 * ACF/media rows still carry http:// URLs (they were saved before the site
 * moved to https, and a media re-import keeps whatever scheme the file URL
 * had). On STG/PRD, browsers silently BLOCK those as mixed content 
 * Protocol-relative (//host/…) and https:// URLs pass through untouched.
 * ----------------------------------------------------------------
 */

/**
 * Local dev serves http only: an https://localhost URL fails the certificate
 * and never loads. wp-config.php says 'LOC' (the theme-wide name); 'local' is
 * WordPress's own spelling, kept in case an environment uses it.
 */
function ebo_isLocalEnv() {
	return in_array(strtoupper((string) WP_ENVIRONMENT_TYPE), ['LOC', 'LOCAL'], true);
}

function ebo_forceHttps($url) {
	if (!$url || !is_string($url) || ebo_isLocalEnv()) { return $url; }
	return preg_replace('#^\s*http://#i', 'https://', trim($url));
}

/**
 * Same, for a blob of HTML we don't control (embed_code, quiz/tool embeds):
 * rewrite only the attributes that actually LOAD something, so an xmlns /
 * schema URI inside the markup isn't mangled. Plain <a href> is deliberately
 * left alone
 */

function ebo_forceHttpsInHtml($html) {

	if (!$html || !is_string($html) || ebo_isLocalEnv()) { return $html; }

	// loading attributes — srcset handled by the same pass (it can hold several URLs)
	$html = preg_replace_callback(
		'#\b(src|data-src|data-url|data-source|srcset|poster|action|formaction|background)\s*=\s*([\'"])([^\'"]*)\2#i',
		function ($m) {
			return $m[1] . '=' . $m[2] . str_ireplace('http://', 'https://', $m[3]) . $m[2];
		},
		$html
	);

	// <link href="http://…"> only (stylesheets/preloads are blocked; <a href> is not)
	$html = preg_replace_callback('#<link\b[^>]*>#i', function ($m) {
		return preg_replace('#\bhref\s*=\s*([\'"])\s*http://#i', 'href=$1https://', $m[0]);
	}, $html);

	// inline CSS backgrounds/fonts
	$html = preg_replace('#url\(\s*([\'"]?)\s*http://#i', 'url($1https://', $html);

	return $html;
}

/**
 * ----------------------------------------------------------------
 * Parse a Vimeo URL into [ id, hash ]
 * e.g. https://vimeo.com/883084328/c44de16d7e  ->  ['883084328', 'c44de16d7e']
 * ----------------------------------------------------------------
 */

function ebo_parseVimeoUrl($vimeoURL) {
	if (!$vimeoURL) { return []; }
	$vimeoURL = rtrim($vimeoURL, '/');
	$path     = parse_url($vimeoURL, PHP_URL_PATH);   // "/883084328/c44de16d7e"
	return explode('/', trim((string) $path, '/'));    // ['883084328', 'c44de16d7e']
}

/**
 * ----------------------------------------------------------------
 * Retrieve visitor's IP address even when behind a proxy
 * (pattern from lote4kids l4k_getClientIP)
 * ----------------------------------------------------------------
 */

function ebo_getClientIP() {

    $keys = [
        'HTTP_CLIENT_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_FORWARDED',
        'HTTP_X_CLUSTER_CLIENT_IP',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
        'REMOTE_ADDR'
    ];

    foreach ($keys as $key) {
        if (!empty($_SERVER[$key])) {
            $ipList = explode(',', $_SERVER[$key]); // Could contain multiple IPs
            foreach ($ipList as $ip) {
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
    }

    return $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN'; // fallback to REMOTE_ADDR even if private

}

/**
 * ----------------------------------------------------------------
 * Staff access (pattern from lote4kids): a WP-user login form on /staff-access,
 * a forgot-password form, and a login redirect that sends a staff member
 * (subscriber mapped to a library) to their library dashboard.
 * ----------------------------------------------------------------
 */

// [ebo_staff_login] — username/password form -> wp_signon
function ebo_staffLoginShortCode() {

    if (is_user_logged_in()) { return '<p>You are already logged in.</p>'; }

    $error = '';
    if (isset($_POST['ebo_staff_login'])) {
        add_filter('lostpassword_url', 'ebo_staffLostPasswordUrl');
        $user = wp_signon([
            'user_login'    => sanitize_text_field($_POST['log'] ?? ''),
            'user_password' => $_POST['pwd'] ?? '',
            'remember'      => true,
        ]);
        remove_filter('lostpassword_url', 'ebo_staffLostPasswordUrl');

        if (is_wp_error($user)) { $error = '<p class="error-msg">' . $user->get_error_message() . '</p>'; }
        else { wp_safe_redirect(home_url('/staff-access')); exit; } // ebo_checkStaffLoggedIn then sends them to the dashboard
    }

    ob_start(); ?>
        <?php echo $error; ?>
        <form method="post" id="staff-loginform">
            <p class="login-username"><label>Username<br><input type="text" name="log" value="" required></label></p>
            <p class="login-password"><label>Password<br><input type="password" name="pwd" required></label></p>
            <p class="login-submit"><input type="submit" class="button-primary _btn" name="ebo_staff_login" value="Staff Login"></p>
        </form>
    <?php
    return ob_get_clean();
}
add_shortcode('ebo_staff_login', 'ebo_staffLoginShortCode');

function ebo_staffLostPasswordUrl($url) { return home_url('/staff-access/?forgot'); }

/**
 * Handle a forgot-password submission, once per request.
 *
 * Split out of the shortcode because page-staff-access.php needs the same answer
 * BEFORE the shortcode runs: on success the whole form is replaced by the
 * message, and the "Lost your password? / Please enter your email" reminder
 * above it has to go with it, or it sits there telling a staff member to do
 * something they have just done.
 *
 * The static cache is what makes that safe -- the template asks first and the
 * shortcode reuses the answer, so retrieve_password() still fires exactly once.
 *
 * @return array ['error' => html, 'success' => html] -- both '' when nothing was submitted.
 */

function ebo_staffForgotPasswordResult() {

    static $result = null;
    if ($result !== null) { return $result; }

    $result = array('error' => '', 'success' => '');

    if (!isset($_POST['ebo_staff_forgot_password'])) { return $result; }

    $login = sanitize_text_field($_POST['user_login'] ?? '');

    /* Format check only -- it says nothing about whether an account exists, so it
       can't be used to probe for valid addresses the way a "no such user" message
       could. Worth catching because the reply below is indistinguishable from
       success: a typo like a missing @ would otherwise look like the mail was
       sent. Empty and malformed share one message on purpose, rather than two
       that differ only in how the input was wrong. */
    if ($login === '' || !is_email($login)) {
        $result['error'] = '<p class="error-msg">Invalid email format.</p>';
        return $result;
    }

    /* Resolve the account ourselves and reply the same way either way.
       Two reasons, and they point at the same code:

       1. Not leaking which addresses are registered. Reporting "there is no
          account with that email" turns this form into a directory of valid
          staff logins.

       2. retrieve_password() fires the 'lostpassword_post' action, which
          Wordfence hooks at priority 1. With its "Don't let WordPress reveal
          valid users in login errors" setting on (its default), an address
          matching no user makes it wp_safe_redirect() to wp-login.php and exit --
          this function never resumes, so the message below never renders. On
          SiteGround that redirect then lands on SG Security's hidden-login-URL
          handler, which 404s any wp-login.php hit, and the staff member gets a
          404 instead of a form. (Both plugins are active on staging/production
          and inactive locally, which is why this only showed up there.)

       Calling retrieve_password() only for an address that resolves keeps
       Wordfence's redirect out of the picture entirely. */
    $user_exists = get_user_by('email', $login) || get_user_by('login', $login);

    if ($user_exists) { retrieve_password($login); }

    /* Deliberately identical whether or not the account existed -- which also
       means someone who mistyped their address gets no hint that anything went
       wrong, so point them at a human. home_url(), not a bare '/contact-us', so
       the link survives a subdirectory install (the hardcoded ones in
       functions-ajax.php do not). */
    $contactUrl = esc_url(home_url('/contact-us/'));

    $result['success'] = '<p class="success-msg">If an account exists for that address, a password reset email has been sent. Please check your inbox. '
                       . 'If you need further assistance, contact us <a href="' . $contactUrl . '" target="_blank" rel="noopener">here</a>.</p>';

    return $result;
}

// [ebo_staff_forgot_password] — email -> retrieve_password
function ebo_staffForgotPasswordShortCode() {

    if (is_user_logged_in()) { return '<p>You are already logged in.</p>'; }

    $result = ebo_staffForgotPasswordResult();

    // sent -> the message stands alone; re-offering the form invites a second
    // submission for something that already worked
    if ($result['success'] !== '') { return $result['success']; }

    ob_start(); ?>
        <?php echo $result['error']; ?>
        <form method="post" id="staff-forgot-password-form">
            <p class="forgot-username"><label>Email Address<br><input type="email" name="user_login" value="" required></label></p>
            <p class="login-submit"><input type="submit" class="button-primary _btn" name="ebo_staff_forgot_password" value="Reset Password"></p>
        </form>
    <?php
    return ob_get_clean();
}
add_shortcode('ebo_staff_forgot_password', 'ebo_staffForgotPasswordShortCode');

// after a WP login, send a staff member (subscriber) to their library dashboard
function ebo_staffLoginRedirect($redirect_to, $requested_redirect_to, $user) {
    if (!isset($user->ID)) { return $redirect_to; }
    if (in_array('subscriber', (array) $user->roles, true)) {
        $lib   = get_field('library', 'user_' . $user->ID);
        $libId = is_object($lib) ? (int) $lib->ID : (int) $lib;
        if ($libId) { return esc_url_raw(get_permalink($libId) . 'dashboard'); }
    }
    return $redirect_to;
}
add_filter('login_redirect', 'ebo_staffLoginRedirect', 10, 3);

/**
 * ----------------------------------------------------------------
 * Teacher subscription (pattern from lote4kids)
 * Config lives on the "Teacher Subscription" page (slug
 * teacher-subscription): `form` = WPForms form ID, `library` = the
 * shared "Teacher Login" library every teacher account belongs to.
 * ----------------------------------------------------------------
 */

// retrieve the teacher signup WPForms ID set in Pages > Teacher Subscription
function ebo_getTeacherSignupFormID() {

    $page = get_page_by_path('teacher-subscription');
    if (!$page) { return 0; }
    return (int) get_field('form', $page->ID);

}

// retrieve the teacher library set in Pages > Teacher Subscription
function ebo_getTeacherLibraryID() {

    $page = get_page_by_path('teacher-subscription');
    if (!$page) { return 0; }
    $lib = get_field('library', $page->ID);
    return is_object($lib) ? (int) $lib->ID : (int) $lib;

}

/**
 * ----------------------------------------------------------------
 * Generate barcode prefix for teachers (pattern from lote4kids)
 * if teacher used jeri.ilao@email.com, barcode will be JERI0001
 * if teacher used ben@email.com, barcode will be BENE0002
 * if teacher used pet-email@gmail.com, barcode will be PETE0003
 * ----------------------------------------------------------------
 */

function ebo_generateTeacherBarcodePrefix($email) {

    [$localPart, $domain] = explode('@', strtolower($email), 2);
    $cleaned = preg_replace('/[.\-]/', '', $localPart);

    if (strlen($cleaned) < 4) {
        $cleaned .= preg_replace('/[.\-]/', '', explode('.', $domain)[0]);
    }

    return strtoupper(substr($cleaned, 0, 4));

}

/**
 * ----------------------------------------------------------------
 * Teacher Subscription — per-selection Stripe currency (pattern from
 * lote4kids). WPForms + Stripe charge in a SINGLE global currency
 * resolved through wpforms_get_currency(), which exposes a filter.
 * The form shows a USD / EUR / AUD selector; our JS writes the chosen
 * ISO code into a hidden <input name="ebo_currency_code"> inside the
 * WPForms <form>, posted with the AJAX submission and read here.
 * (Unlike lote4kids there is no MULTI_CURRENCY feature gate — the
 * override is always active on EBO.)
 * ----------------------------------------------------------------
 */

// currencies we explicitly support on the teacher-subscription form
// (keep in sync with the option order in assets/js/teacher-subscription.js)
function ebo_teacherSubAllowedCurrencies() {
    return array('USD', 'EUR', 'AUD');
}

// read + validate the currency code posted by the teacher-subscription form;
// returns a whitelisted ISO code, or '' when this is not our submission
function ebo_teacherSubRequestedCurrency() {

    // must be the WPForms frontend AJAX submission (admin-ajax action=wpforms_submit)
    if (!isset($_POST['action']) || $_POST['action'] !== 'wpforms_submit') { return ''; }

    if (empty($_POST['ebo_currency_code'])) { return ''; }

    $requested = strtoupper(sanitize_text_field(wp_unslash($_POST['ebo_currency_code'])));

    return in_array($requested, ebo_teacherSubAllowedCurrencies(), true) ? $requested : '';

}

// override the WPForms payment currency for this submission only;
// inert (returns the unchanged currency) on every other request
add_filter('wpforms_get_currency', function ($currency) {

    $requested = ebo_teacherSubRequestedCurrency();

    return $requested !== '' ? $requested : $currency;

}, 20);

/**
 * ----------------------------------------------------------------
 * Comment notification recipients (ported from lote4kids)
 * On every new comment, notify the addresses set on
 * Main Settings > Comment Notification Emails (ACF options repeater),
 * replacing WordPress's default recipients.
 *
 * Hooked to BOTH filters because EBO's Discussion settings hold a
 * first-time commenter for moderation (comment_moderation_recipients)
 * but auto-approve a returning commenter (comment_notification_recipients);
 * lote4kids only hooked the moderation one.
 * ----------------------------------------------------------------
 */
function ebo_commentNotificationRecipients($emails, $comment_id) {

    $recipients = [];

    if (have_rows('comment_notification_emails', 'option')) :
        while (have_rows('comment_notification_emails', 'option')) : the_row();
            $addr = trim((string) get_sub_field('email_address'));
            if ($addr) { $recipients[] = $addr; }
        endwhile;
    endif;

    // fall back to WordPress's default recipients if none are configured, so a
    // blank setting never silently disables all comment notifications
    return !empty($recipients) ? $recipients : $emails;
}
add_filter('comment_moderation_recipients', 'ebo_commentNotificationRecipients', 10, 2);
add_filter('comment_notification_recipients', 'ebo_commentNotificationRecipients', 10, 2);
?>