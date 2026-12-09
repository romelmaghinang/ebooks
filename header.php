<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/favicon.png">
    <link rel="shortcut icon" type="image/png" href="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/favicon.png">
    <link rel="apple-touch-icon" href="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/favicon.png">
    <?php wp_head(); ?>
</head>

<body <?php body_class(); ?><?php echo ebo_getBGColor() ? " style='background-color: " . esc_attr(ebo_getBGColor()) . "'" : ''; ?>>

<?php wp_body_open(); ?>

<?php // Announcement bar — ACF-driven (sticky_bar_announcement repeater on the options page) ?>
<?php if (have_rows('sticky_bar_announcement', 'option')) : ?>
    <div class="ebo-notification-bar" role="region" aria-label="Announcement">
        <div class="close"><i class="lni lni-xmark"></i></div>
        <div class="ebo-notification-bar__inner elements">
            <?php while (have_rows('sticky_bar_announcement', 'option')) : the_row(); ?>
                <span>
                    <?php if (get_sub_field('type') == 'text') : ?>
                        <?php if (get_sub_field('link')) : ?>
                            <a href="<?php echo get_sub_field('link'); ?>" aria-label="Announcement Link" tabindex="-1">
                                <?php echo get_sub_field('value'); ?>
                            </a>
                        <?php else : ?>
                            <?php echo get_sub_field('value'); ?>
                        <?php endif; ?>
                    <?php else : ?>
                        <?php if (get_sub_field('link')) : ?>
                            <a href="<?php echo get_sub_field('link'); ?>" aria-label="Announcement Link" tabindex="-1">
                                <img src="<?php echo get_sub_field('value'); ?>" role="presentation" alt="" />
                            </a>
                        <?php else : ?>
                            <img src="<?php echo get_sub_field('value'); ?>" role="presentation" alt="" />
                        <?php endif; ?>
                    <?php endif; ?>
                </span>
            <?php endwhile; ?>
        </div>

        <?php if (get_field('sticky_bar_second_row', 'options') == 'show') : ?>
            <?php if (have_rows('sticky_bar_announcement_row_2', 'option')) : ?>
                <div class="ebo-notification-bar__inner elements row-2">
                    <?php while (have_rows('sticky_bar_announcement_row_2', 'option')) : the_row(); ?>
                        <span>
                            <?php if (get_sub_field('type') == 'text') : ?>
                                <?php if (get_sub_field('link')) : ?>
                                    <a href="<?php echo get_sub_field('link'); ?>" aria-label="Announcement Link" tabindex="-1">
                                        <?php echo get_sub_field('value'); ?>
                                    </a>
                                <?php else : ?>
                                    <?php echo get_sub_field('value'); ?>
                                <?php endif; ?>
                            <?php else : ?>
                                <?php if (get_sub_field('link')) : ?>
                                    <a href="<?php echo get_sub_field('link'); ?>" aria-label="Announcement Link" tabindex="-1">
                                        <img src="<?php echo get_sub_field('value'); ?>" role="presentation" alt="" />
                                    </a>
                                <?php else : ?>
                                    <img src="<?php echo get_sub_field('value'); ?>" role="presentation" alt="" />
                                <?php endif; ?>
                            <?php endif; ?>
                        </span>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php // Masthead — logo left, collapsible nav right (X theme "masthead-inline" layout) ?>
<header class="ebo-masthead" role="banner">
    <div class="ebo-navbar">
        <div class="ebo-navbar__inner _maxwrap">

        	<div class="ebo-container">

                <a href="<?php echo esc_url(home_url('/')); ?>" class="ebo-brand" aria-label="Era Books Online - Home">
                    <img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/era-books-online.svg" alt="Era Books Online" width="202" height="42" fetchpriority="high">
                </a>

                <?php // Logged-in library logo, centered between the brand and the menu toggle ?>
                <?php if (!empty($_SESSION['library_id'])) :
                    // ebo_forceHttps(): library logos uploaded before the site moved
                    // to https still carry http:// URLs, which the browser blocks as
                    // mixed content — the logo just renders as a broken image
                    $ebo_lib_logo = ebo_forceHttps(get_field('logo_dashboard', $_SESSION['library_id']));
                    if (!$ebo_lib_logo) { $ebo_lib_logo = ebo_forceHttps(get_field('logo', $_SESSION['library_id'])); }
                    if ($ebo_lib_logo) : ?>
                        <div class="ebo-navbar__library-logo">
                            <img src="<?php echo esc_url($ebo_lib_logo); ?>" alt="<?php echo esc_attr(isset($_SESSION['library_name']) ? $_SESSION['library_name'] : ''); ?>" />
                        </div>
                <?php endif; endif; ?>

                <?php // Top-right buttons (pattern from lote4kids): Staff Access — relabelled
                      // "Your Account" for teacher sessions — plus Logout when logged in ?>
                <div class="top-right-btns">
                    <?php if (!empty($_SESSION['library_barcode'])) : ?>
                        <div class="logout-btn__wrap">
                            <a class="find-lib-btn desktop" href="<?php echo esc_url(home_url('/staff-access')); ?>">
                                <?php echo !empty($_SESSION['is_teacher']) ? 'Your Account' : 'Staff Access'; ?>
                                <i class="lni lni-user-4"></i>
                            </a>
                            <a class="find-lib-btn mobile" href="<?php echo esc_url(home_url('/staff-access')); ?>" aria-label="Staff Access">
                                <i class="lni lni-user-4"></i>
                            </a>

                            <?php
                            // teachers and logged-in WP users (staff) also end their WP session on logout
                            $logoutLink = (!empty($_SESSION['is_teacher']) || is_user_logged_in())
                                ? home_url('/?member-and-staff-logout')
                                : home_url('/?member-logout');
                            ?>
                            <a class="logout-btn" title="Logout '<?php echo esc_attr($_SESSION['library_barcode']); ?>'" href="<?php echo esc_url($logoutLink); ?>">
                                <span class="logout-btn__label">Logout</span> <i class="lni lni-power-button"></i>
                            </a>
                        </div>
                    <?php else : ?>
                        <div class="login-btn__wrap">
                            <a class="find-lib-btn desktop" href="<?php echo esc_url(home_url('/staff-access')); ?>">
                                Staff Access
                                <i class="lni lni-user-4"></i>
                            </a>
                            <a class="find-lib-btn mobile" href="<?php echo esc_url(home_url('/staff-access')); ?>" aria-label="Staff Access">
                                <i class="lni lni-user-4"></i>
                            </a>
                            <?php // Login popup (pattern from lote4kids): find your library, then
                                  // log in by barcode right from the header ?>
                            <div role="button" tabindex="0" id="header-login-btn">
                                <span class="header-login-btn__label">Login</span>
                                <i class="lni lni-exit"></i>
                                <div class="login-popup">
                                    <div class="login-popup__loading">
                                        <i class="loading lni lni-spinner-2-sacle"></i>
                                    </div>
                                    <form role="search" action="" class="header-search__form">
                                        <div class="header-search__wrap">
                                            <label for="lib-search-header" class="_hidden">Search</label>
                                            <input  autocomplete="off"
                                                    id="lib-search-header"
                                                    class="search-txt"
                                                    type="search"
                                                    placeholder="Find your library or school"
                                                    aria-label="Search"
                                                    aria-autocomplete="list"
                                                    aria-controls="suggestions-header"
                                                    aria-expanded="false"
                                                    aria-haspopup="listbox"
                                                    role="combobox" />
                                            <ul id="suggestions-header" translate="no" class="notranslate" role="listbox" aria-label="Suggestions"></ul>
                                            <div class="login-popup__error" id="lib-search-error">Please select a valid library</div>
                                        </div>
                                        <div class="header-barcode__wrap">
                                            <label for="lib-barcode-header" class="_hidden">Barcode</label>
                                            <input  autocomplete="off"
                                                    id="lib-barcode-header"
                                                    class="barcode-txt"
                                                    type="text"
                                                    placeholder="Type your barcode here"
                                                    aria-label="Barcode" />
                                            <div class="login-popup__error" id="lib-barcode-error">Please enter your barcode</div>
                                            <div class="login-popup__error" id="lib-general-error"></div>
                                        </div>
                                        <span class="login-btn _btn" href="" role="button" aria-label="Log in">
                                            <i class="lni lni-locked-2"></i> Secure Login
                                        </span>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <button type="button" class="ebo-navbar-toggle" aria-expanded="false" aria-controls="ebo-nav" aria-label="Open menu">
                    <i class="lni lni-menu-hamburger-1" aria-hidden="true"></i>
                </button>

                <nav id="ebo-nav" class="ebo-nav-wrap" role="navigation" aria-label="Primary navigation">

                    <div class="ebo-nav-header">
                        <img class="ebo-nav-logo" src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only.webp" alt="Era Books Online" width="1772" height="457">
                        <button type="button" class="ebo-nav-close" aria-label="Close menu">
                            <i class="lni lni-xmark" aria-hidden="true"></i>
                        </button>
                    </div>

                    <?php
                    wp_nav_menu([
                        'theme_location' => 'primary',
                        'menu'           => 'Main Menu',
                        'container'      => false,
                        'menu_class'     => 'ebo-nav',
                        'fallback_cb'    => false,
                    ]);
                    ?>
                </nav>

            </div>

        </div>
    </div>
</header>

<?php // Breadcrumbs — its own band below the masthead, wearing the same header
      // graphic so it reads as one more header section (pattern from lote4kids) ?>
<?php $eboCrumbs = ebo_breadcrumbs(); ?>
<?php if ($eboCrumbs) : ?>
    <div class='ebo-breadcrumb-bar'>
        <div class='_maxwrap'>
            <?php // a page can put a control before the crumbs (single-collection.php: the collections nav toggle) ?>
            <?php do_action('ebo_breadcrumb_before'); ?>
            <ul class='breadcrumb'>
                <?php foreach ($eboCrumbs as $l) : ?>
                    <li>
                        <a href='<?php echo $l['permalink']; ?>'><?php echo $l['label']; ?></a>
                        <?php if ($l !== end($eboCrumbs)) : ?> <span>></span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<main class="site-content">
