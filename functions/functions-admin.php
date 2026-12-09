<?php
/**
 * ----------------------------------------------------------------
 * Add "Main Settings" & "Mobile Settings" menu in CMS
 * ----------------------------------------------------------------
 */

if (function_exists('acf_add_options_page')) {

    acf_add_options_page([
        'page_title'  => 'Main Settings',
        'menu_title'  => 'Main Settings',
        'menu_slug'   => 'main-settings',
        'capability'  => 'manage_options',
        'redirect'    => false,
        'position'    => 2,
        'icon_url'    => 'dashicons-admin-settings'

    ]);

    acf_add_options_sub_page([
        'page_title'  => 'Mobile Settings',
        'menu_title'  => 'Mobile Settings',
        'menu_slug'   => 'mobile-settings',
        'capability'  => 'manage_options',
        'parent_slug' => 'main-settings'
    ]);

}

/**
 * ----------------------------------------------------------------
 * Add "Profiles" custom post type and menu in CMS
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    $labels = [
        'name'               => 'Profiles',
        'singular_name'      => 'Profile',
        'add_new_item'       => 'Add New Profile',
        'edit_item'          => 'Edit Profile',
        'new_item'           => 'New Profile',
        'view_item'          => 'View Profile',
        'search_items'       => 'Search Profiles',
        'not_found'          => 'No profiles found',
        'not_found_in_trash' => 'No profiles found in Trash',
    ];

    register_post_type('profile', [
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => true,
        'show_in_menu'       => true,
        'menu_position'      => 7,
        'menu_icon'          => 'dashicons-id',
        'supports'           => ['title', 'editor', 'thumbnail'],
        'rewrite'            => ['slug' => 'profiles', 'with_front' => false],
        'capability_type'    => 'post',
    ]);

});

/**
 * ----------------------------------------------------------------
 * Add "Languages" count to the WP CMS sidebar
 * ----------------------------------------------------------------
 */

add_filter('admin_menu', function() {

    global $menu;

    $cpt_slug = 'profile';
    $count = wp_count_posts($cpt_slug)->publish;

    foreach ($menu as $key => $value) {
        if ($menu[$key][2] === "edit.php?post_type=$cpt_slug") {
            $menu[$key][0] .= " ($count)";
            break;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Add "Libraries" custom post type and menu in CMS
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    $labels = [
        'name'               => 'Libraries',
        'singular_name'      => 'Library',
        'add_new_item'       => 'Add New Library',
        'edit_item'          => 'Edit Library',
        'new_item'           => 'New Library',
        'view_item'          => 'View Library',
        'search_items'       => 'Search Libraries',
        'not_found'          => 'No libraries found',
        'not_found_in_trash' => 'No libraries found in Trash',
    ];

    register_post_type('library', [
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => false,
        'show_in_menu'       => true,
        'menu_position'      => 8,
        'menu_icon'          => 'dashicons-index-card',
        'supports'           => ['title', 'editor', 'thumbnail'],
        'rewrite'            => false, // root-level URLs handled by custom rules in functions-redirect.php (like lote4kids)
        'capability_type'    => 'post',
    ]);

});

/**
 * ----------------------------------------------------------------
 * Add "Libraries" count to the WP CMS sidebar
 * ----------------------------------------------------------------
 */

add_filter('admin_menu', function() {

    global $menu;

    $cpt_slug = 'library';
    $count = wp_count_posts($cpt_slug)->publish;

    foreach ($menu as $key => $value) {
        if ($menu[$key][2] === "edit.php?post_type=$cpt_slug") {
            $menu[$key][0] .= " ($count)";
            break;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Add "Collections" custom post type and menu in CMS
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    $labels = [
        'name'               => 'Collections',
        'singular_name'      => 'Collection',
        'add_new_item'       => 'Add New Collection',
        'edit_item'          => 'Edit Collection',
        'new_item'           => 'New Collection',
        'view_item'          => 'View Collection',
        'search_items'       => 'Search Collections',
        'not_found'          => 'No collections found',
        'not_found_in_trash' => 'No collections found in Trash',
    ];

    register_post_type('collection', [
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => true,
        'show_in_menu'       => true,
        'menu_position'      => 6,
        'menu_icon'          => 'dashicons-book-alt',
        'supports'           => ['title', 'editor', 'thumbnail'],
        'rewrite'            => ['slug' => 'collections', 'with_front' => false],
        'capability_type'    => 'post',
    ]);

});

/**
 * ----------------------------------------------------------------
 * Add "Collections" count to the WP CMS sidebar
 * ----------------------------------------------------------------
 */

add_filter('admin_menu', function() {

    global $menu;

    $cpt_slug = 'collection';
    $count = wp_count_posts($cpt_slug)->publish;

    foreach ($menu as $key => $value) {
        if ($menu[$key][2] === "edit.php?post_type=$cpt_slug") {
            $menu[$key][0] .= " ($count)";
            break;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Add "Groupings" custom post type and menu in CMS
 * (one post per book category value, e.g. "Level 01")
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    $labels = [
        'name'               => 'Groupings',
        'singular_name'      => 'Grouping',
        'add_new_item'       => 'Add New Grouping',
        'edit_item'          => 'Edit Grouping',
        'new_item'           => 'New Grouping',
        'view_item'          => 'View Grouping',
        'search_items'       => 'Search Groupings',
        'not_found'          => 'No groupings found',
        'not_found_in_trash' => 'No groupings found in Trash',
    ];

    register_post_type('grouping', [
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => true,
        'show_in_menu'       => true,
        'menu_position'      => 7,
        'menu_icon'          => 'dashicons-screenoptions',
        'supports'           => ['title', 'editor', 'thumbnail'],
        'rewrite'            => ['slug' => 'groupings', 'with_front' => false],
        'capability_type'    => 'post',
    ]);

});

/**
 * ----------------------------------------------------------------
 * Add "Groupings" count to the WP CMS sidebar
 * ----------------------------------------------------------------
 */

add_filter('admin_menu', function() {

    global $menu;

    $cpt_slug = 'grouping';
    $count = wp_count_posts($cpt_slug)->publish;

    foreach ($menu as $key => $value) {
        if ($menu[$key][2] === "edit.php?post_type=$cpt_slug") {
            $menu[$key][0] .= " ($count)";
            break;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Place Groupings right after Collections in the CMS sidebar
 * (integer menu positions 6-10 are taken; splicing the menu order
 * avoids bumping the other CPTs below the core Media item)
 * ----------------------------------------------------------------
 */

add_filter('custom_menu_order', '__return_true');
add_filter('menu_order', function ($order) {

    $grouping   = 'edit.php?post_type=grouping';
    $collection = 'edit.php?post_type=collection';

    $from = array_search($grouping, $order, true);
    $to   = array_search($collection, $order, true);
    if ($from === false || $to === false) { return $order; }

    array_splice($order, $from, 1);                                        // take Groupings out
    array_splice($order, array_search($collection, $order, true) + 1, 0, $grouping); // drop it in after Collections

    return $order;
});

/**
 * ----------------------------------------------------------------
 * Add "Playlists" custom post type and menu in CMS
 * (pattern from lote4kids: a curated, orderable set of books)
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    $labels = [
        'name'               => 'Playlists',
        'singular_name'      => 'Playlist',
        'add_new_item'       => 'Add New Playlist',
        'edit_item'          => 'Edit Playlist',
        'new_item'           => 'New Playlist',
        'view_item'          => 'View Playlist',
        'search_items'       => 'Search Playlists',
        'not_found'          => 'No playlists found',
        'not_found_in_trash' => 'No playlists found in Trash',
    ];

    register_post_type('playlist', [
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => false,
        'show_in_menu'       => true,
        'menu_position'      => 11,
        'menu_icon'          => 'dashicons-playlist-audio',
        'supports'           => ['title', 'editor', 'thumbnail'],
        'rewrite'            => ['slug' => 'playlists', 'with_front' => false],
        'capability_type'    => 'post',
    ]);

});

/**
 * ----------------------------------------------------------------
 * Add "Playlists" count to the WP CMS sidebar
 * ----------------------------------------------------------------
 */

add_filter('admin_menu', function() {

    global $menu;

    $cpt_slug = 'playlist';
    $count = wp_count_posts($cpt_slug)->publish;

    foreach ($menu as $key => $value) {
        if ($menu[$key][2] === "edit.php?post_type=$cpt_slug") {
            $menu[$key][0] .= " ($count)";
            break;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Add "Books" custom post type and menu in CMS
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    $labels = [
        'name'               => 'Books',
        'singular_name'      => 'Book',
        'add_new_item'       => 'Add New Book',
        'edit_item'          => 'Edit Book',
        'new_item'           => 'New Book',
        'view_item'          => 'View Book',
        'search_items'       => 'Search Books',
        'not_found'          => 'No books found',
        'not_found_in_trash' => 'No books found in Trash',
    ];

    register_post_type('book', [
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => true,
        'show_in_menu'       => true,
        'menu_position'      => 9,
        'menu_icon'          => 'dashicons-book',
        'supports'           => ['title', 'editor', 'thumbnail', 'comments'],
        'rewrite'            => ['slug' => 'books', 'with_front' => false],
        'capability_type'    => 'post',
    ]);

});

/**
 * ----------------------------------------------------------------
 * Add "Books" count to the WP CMS sidebar
 * ----------------------------------------------------------------
 */

add_filter('admin_menu', function() {

    global $menu;

    $cpt_slug = 'book';
    $count = wp_count_posts($cpt_slug)->publish;

    foreach ($menu as $key => $value) {
        if ($menu[$key][2] === "edit.php?post_type=$cpt_slug") {
            $menu[$key][0] .= " ($count)";
            break;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Add "Stories" custom post type and menu in CMS
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    $labels = [
        'name'               => 'Stories',
        'singular_name'      => 'Story',
        'add_new_item'       => 'Add New Story',
        'edit_item'          => 'Edit Story',
        'new_item'           => 'New Story',
        'view_item'          => 'View Story',
        'search_items'       => 'Search Stories',
        'not_found'          => 'No stories found',
        'not_found_in_trash' => 'No stories found in Trash',
    ];

    register_post_type('story', [
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => false,
        'show_in_menu'       => true,
        'menu_position'      => 10,
        'menu_icon'          => 'dashicons-excerpt-view',
        'supports'           => ['title', 'editor', 'thumbnail'],
        'rewrite'            => ['slug' => 'stories', 'with_front' => false],
        'capability_type'    => 'post',
    ]);

});

/**
 * ----------------------------------------------------------------
 * Add "Stories" count to the WP CMS sidebar
 * ----------------------------------------------------------------
 */

add_filter('admin_menu', function() {

    global $menu;

    $cpt_slug = 'story';
    $count = wp_count_posts($cpt_slug)->publish;

    foreach ($menu as $key => $value) {
        if ($menu[$key][2] === "edit.php?post_type=$cpt_slug") {
            $menu[$key][0] .= " ($count)";
            break;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Force "Playlists" then "Stories" to sit right after "Books" in the
 * admin menu (final order: Books -> Playlists -> Stories).
 * (Core reserves position 10 for Media, so these can't take integer
 * slots right after Books=9 — reorder explicitly.)
 * ----------------------------------------------------------------
 */

add_filter('custom_menu_order', '__return_true');

add_filter('menu_order', function ($items) {

    $book     = 'edit.php?post_type=book';
    $playlist = 'edit.php?post_type=playlist';
    $story    = 'edit.php?post_type=story';

    if (!in_array($book, $items, true)) {
        return $items;
    }

    // pull Playlists + Stories out, then re-insert them immediately after Books
    $items = array_values(array_diff($items, [$playlist, $story]));

    $out = [];
    foreach ($items as $item) {
        $out[] = $item;
        if ($item === $book) {
            $out[] = $playlist;
            $out[] = $story;
        }
    }

    return $out;

});

/**
 * ----------------------------------------------------------------
 * Add "Endpoints" custom post type and menu in CMS
 * (pattern from lote4kids: each Endpoint post is a live URL at
 * /endpoints/{post-slug}/, dispatched in single-endpoint.php —
 * pick slugs that don't shadow existing paths/query params)
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    $labels = [
        'name'               => 'Endpoints',
        'singular_name'      => 'Endpoint',
        'add_new_item'       => 'Add New Endpoint',
        'edit_item'          => 'Edit Endpoint',
        'new_item'           => 'New Endpoint',
        'view_item'          => 'View Endpoint',
        'search_items'       => 'Search Endpoints',
        'not_found'          => 'No endpoints found',
        'not_found_in_trash' => 'No endpoints found in Trash',
    ];

    register_post_type('endpoint', [
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => false,
        'show_in_menu'       => true,
        'menu_position'      => 12,
        'menu_icon'          => 'dashicons-rest-api',
        'supports'           => ['title', 'editor', 'thumbnail'],
        'rewrite'            => ['slug' => 'endpoints', 'with_front' => false],
        'capability_type'    => 'post',
    ]);

});

/**
 * ----------------------------------------------------------------
 * Add "Endpoints" count to the WP CMS sidebar
 * ----------------------------------------------------------------
 */

add_filter('admin_menu', function() {

    global $menu;

    $cpt_slug = 'endpoint';
    $count = wp_count_posts($cpt_slug)->publish;

    foreach ($menu as $key => $value) {
        if ($menu[$key][2] === "edit.php?post_type=$cpt_slug") {
            $menu[$key][0] .= " ($count)";
            break;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Add "Journeys" custom post type and menu in CMS
 * (one entry per book's appearance in a specific regional Learning
 * Journey — links to the actual Book via a relationship field)
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    $labels = [
        'name'               => 'Journeys',
        'singular_name'      => 'Journey',
        'add_new_item'       => 'Add New Journey',
        'edit_item'          => 'Edit Journey',
        'new_item'           => 'New Journey',
        'view_item'          => 'View Journey',
        'search_items'       => 'Search Journeys',
        'not_found'          => 'No journeys found',
        'not_found_in_trash' => 'No journeys found in Trash',
    ];

    register_post_type('journey', [
        'labels'             => $labels,
        'public'             => true,
        'has_archive'        => true,
        'show_in_menu'       => true,
        'menu_position'      => 13,
        'menu_icon'          => 'dashicons-location-alt',
        'supports'           => ['title', 'editor', 'thumbnail'],
        'rewrite'            => ['slug' => 'journeys', 'with_front' => false],
        'capability_type'    => 'post',
    ]);

});

/**
 * ----------------------------------------------------------------
 * Add "Journeys" count to the WP CMS sidebar
 * ----------------------------------------------------------------
 */

add_filter('admin_menu', function() {

    global $menu;

    $cpt_slug = 'journey';
    $count = wp_count_posts($cpt_slug)->publish;

    foreach ($menu as $key => $value) {
        if ($menu[$key][2] === "edit.php?post_type=$cpt_slug") {
            $menu[$key][0] .= " ($count)";
            break;
        }
    }

});

/**
 * ----------------------------------------------------------------
 * Order the CMS sidebar: Endpoints → Journeys → Reports (before Media)
 * (integer menu_position can be bumped by core/plugin items — splice
 * these explicitly, matching Groupings/Playlists above)
 * ----------------------------------------------------------------
 */

add_filter('custom_menu_order', '__return_true');
add_filter('menu_order', function ($order) {

    $journey  = 'edit.php?post_type=journey';
    $endpoint = 'edit.php?post_type=endpoint';
    $reports  = 'reports';

    $from = array_search($journey, $order, true);
    $to   = array_search($endpoint, $order, true);
    if ($from === false || $to === false) { return $order; }

    array_splice($order, $from, 1);                                        // take Journeys out
    array_splice($order, array_search($endpoint, $order, true) + 1, 0, $journey); // drop it in after Endpoints

    // drop Reports in right after Journeys (if the menu is registered)
    $rp = array_search($reports, $order, true);
    if ($rp !== false) {
        array_splice($order, $rp, 1);                                          // take Reports out
        array_splice($order, array_search($journey, $order, true) + 1, 0, $reports); // drop it in after Journeys
    }

    return $order;
});

/**
 * ----------------------------------------------------------------
 * Rename the built-in "Posts" to "Blog"
 * ----------------------------------------------------------------
 */

add_action('init', function () {

    global $wp_post_types;

    if (!isset($wp_post_types['post'])) { return; }

    $labels = $wp_post_types['post']->labels;
    $labels->name          = 'Blog';
    $labels->singular_name = 'Blog Post';
    $labels->menu_name     = 'Blog';
    $labels->all_items     = 'All Blog Posts';
    $labels->add_new_item  = 'Add New Blog Post';
    $labels->edit_item     = 'Edit Blog Post';
    $labels->new_item      = 'New Blog Post';
    $labels->view_item     = 'View Blog Post';
    $labels->search_items  = 'Search Blog';

});

add_action('admin_menu', function () {

    global $menu, $submenu;

    // Top-level "Posts" menu item (default position 5)
    if (isset($menu[5])) { $menu[5][0] = 'Blog'; }

    // Submenu: "All Posts" -> "All Blog Posts"
    if (isset($submenu['edit.php'][5])) { $submenu['edit.php'][5][0] = 'All Blog Posts'; }

}, 999);

/**
 * ----------------------------------------------------------------
 * Custom admin favicon
 * ----------------------------------------------------------------
 */

function ebo_customAdminFavicon() {
    echo '<link rel="shortcut icon" href="' . get_stylesheet_directory_uri() . '/assets/img/favicon.png" type="image/x-icon">';
}

add_action('admin_head', 'ebo_customAdminFavicon');

/**
 * ----------------------------------------------------------------
 * Color code ACF for flipbook vs. video type
 * ----------------------------------------------------------------
 */

add_action('acf/input/admin_head', function() {

    ?>
    <style>
        .bg-flipbook { background: #f2faff !important; }
        .bg-video { background: #f3fef6 !important; }
        .bg-trial { background: #FEF3F3 !important; }
    </style>
    <?php

});

/**
 * ----------------------------------------------------------------
 * Add "Reports" tab in WP CMS (placed right before Media)
 * Submenus (e.g. Download Activity Log) hook onto the 'reports' slug.
 * ----------------------------------------------------------------
 */

add_action('admin_menu', function () {

    add_menu_page(
        'Reports',                 // page title
        'Reports',                 // menu title
        'manage_options',          // capability
        'reports',                 // menu slug
        '__return_null',           // page callback (parent is non-clickable; submenus handle output)
        'dashicons-chart-bar',     // icon
        14                         // position (after Journeys at 13, before Media at 15)
    );

}, 9); // priority 9 so the parent registers before any submenu pages hook in at the default priority

/**
 * ----------------------------------------------------------------
 * Make the "Reports" parent menu non-clickable (label only)
 * ----------------------------------------------------------------
 */

add_action('admin_menu', function () {
    // Drop the auto-generated duplicate first submenu so the dropdown only shows real children.
    remove_submenu_page('reports', 'reports');
}, 999);

add_action('admin_footer', function () {
    ?>
    <script>
    (function () {
        var parent = document.querySelector('#toplevel_page_reports > a');
        if (!parent) return;
        parent.addEventListener('click', function (e) { e.preventDefault(); });
        parent.style.cursor = 'default';
    })();
    </script>
    <?php
});

/**
 * ----------------------------------------------------------------
 * Move "Media" from position 10 to 15
 * ----------------------------------------------------------------
 */

add_action('admin_menu', function () {

    global $menu;
    $menu[15] = $menu[10]; // Move Media from position 10 to 15
    unset($menu[10]);

}, 999);

/**
 * ----------------------------------------------------------------
 * Clear all transients when any CPT is published or updated
 * (pattern from lote4kids l4k_clearAllTransients)
 * ----------------------------------------------------------------
 */

function ebo_clearAllTransients($post_id, $post, $update) {

    if (defined( 'DOING_AUTOSAVE') && DOING_AUTOSAVE ) { return; } // avoid running on autosave
    if ($post->post_type === 'post' || $post->post_type === 'page') { return; } // check if it's a CPT (not a standard post or page)
    if ($post->post_status !== 'publish') { return; } // only run on publish status

    global $wpdb;

    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%'" ); // delete regular transients
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_%'" ); // delete transient timeouts

    wp_cache_flush(); // clear object cache if enabled
}

add_action('save_post', 'ebo_clearAllTransients', 10, 3);

/**
 * ----------------------------------------------------------------
 * Change login logo and link in WP CMS
 * ----------------------------------------------------------------
 */

function l4k_customLoginLogo() {
    ?>
    <style type="text/css">
        #login h1 a {
            background-image: url('<?php echo get_stylesheet_directory_uri(); ?>/assets/img/era-books-online.svg');
            background-size: contain;
            width: 100%;
            height: 80px;
        }
    </style>
    <?php
}
add_action('login_enqueue_scripts', 'l4k_customLoginLogo');

function l4k_customLoginLogoURL() { return home_url(); }
add_filter('login_headerurl', 'l4k_customLoginLogoURL');

function l4k_customLoginLogoTitle() { return get_bloginfo('name'); }
add_filter('login_headertext', 'l4k_customLoginLogoTitle');

/**
 * ----------------------------------------------------------------
 * Disable WP admin bar on top of the page for "subscriber"
 * (teachers and library staff — pattern from lote4kids)
 * ----------------------------------------------------------------
 */

function ebo_hideAdminBarForSubscribers() {

    if (is_user_logged_in()) {
        $user = wp_get_current_user();
        if (in_array('subscriber', (array) $user->roles)) {
            show_admin_bar(false);
        }
    }

}
add_action('after_setup_theme', 'ebo_hideAdminBarForSubscribers');
?>