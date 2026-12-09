    </main><?php // .site-content (opened in header.php) ?>

<?php // Colophon — matches the simple centered footer on erabooksonline.com ?>
<footer class="ebo-colophon" role="contentinfo">
    <div class="_maxwrap ebo-container">
        <div class="ebo-colophon-content">

            <?php // copy comes from Main Settings > Footer Copyright (ACF options, wysiwyg) ?>
            <?php if (get_field('footer_copyright', 'option')) : ?>
                <?php echo apply_filters('the_content', get_field('footer_copyright', 'option')); ?>
            <?php else : ?>
                <p>&copy; <?php echo esc_html(date('Y')); ?> Storytime PODs Pty Ltd, trading as <b>Era Books</b>. All rights reserved.</p>
            <?php endif; ?>

        </div>
    </div>
</footer>

<?php
// Trial checklist (pattern from lote4kids): items come from the library's
// onboarding_* ACF fields (only items with a text render); the widget +
// popup only exist for logged-in members away from the home/library pages,
// and main.js reveals them ONLY when the barcode is a trial
// (ebo_checkIfBarcodeIsTrial) — the shell renders hidden to avoid a flash.
$trialItems = [];
if (!empty($_SESSION['library_id']) && !is_front_page() && !is_singular('library')) {
    $trialItems = ebo_getTrialChecklistItems($_SESSION['library_id']);
}
$checklistLabel = !empty($_SESSION['is_teacher']) ? 'Checklist' : 'Trial Checklist';
?>

<?php if ($trialItems) : ?>
    <div class='embed__overlay trial-popup'>
        <div class='embed__wrap'>
            <div class='embed__wrap__inner'>
                <div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
                <div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
                <a class='embed__close'><i class="lni lni-xmark"></i></a>
                <div class='embed__content trial-popup-content'>
                    <div class='trial-welcome'><?php echo get_field('onboarding_text_welcome', $_SESSION['library_id']) ?: 'Welcome to your Era Books trial!'; ?></div>
                    <?php if (get_field('onboarding_text_text', $_SESSION['library_id'])) : ?>
                        <div class='trial-heading'>
                            <div><?php echo get_field('onboarding_text_text', $_SESSION['library_id']); ?></div>
                        </div>
                    <?php endif; ?>
                    <div class='trial-items'>
                        <ul>
                            <?php $trialNum = 0; foreach ($trialItems as $trialAction => $trialItem) : $trialNum++; ?>
                                <li>
                                    <span><?php echo $trialNum; ?>.</span>
                                    <input	type="checkbox"
                                            data-url='<?php echo esc_url($trialItem['link']); ?>'
                                            data-newtab='<?php echo $trialItem['newtab'] ? '1' : ''; ?>'
                                            data-action='<?php echo esc_attr($trialAction); ?>' />
                                    <a	href='<?php echo esc_url($trialItem['link']); ?>'
                                        target='<?php echo $trialItem['newtab'] ? '_blank' : ''; ?>'>
                                        <?php echo esc_html($trialItem['text']); ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class='trial-cta'>
                        <button class='_btn'>Start Exploring</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php // Toolbox — floating widget (patterned from lote4kids): scroll-top, trial checklist, accessibility, language ?>
<div class="fixed-elements-menu-items">

    <div class="toolbox-item scroll-top-wrapper is-hidden">
        <div id="scroll-top-toggle" class="toolbox-link" data-tooltip="Scroll to top" role="button" tabindex="0" aria-label="Scroll to top"><i class="lni lni-arrow-upward"></i></div>
    </div>

    <?php if ($trialItems) : ?>
        <div class="toolbox-item trial-checklist is-hidden">
            <div id="trial-toggle" class='toolbox-link' data-tooltip='<?php echo esc_attr($checklistLabel); ?>' role="button" tabindex="0"><i class="lni lni-menu-cheesburger"></i></div>
            <div id="trial-menu-status" class='toolbox-content'>
                <?php echo $checklistLabel; ?> - <span class='trial-counter'></span> <span class='pulse-shadow'></span>
            </div>
            <div id="trial-menu" class='toolbox-content'>
                <ul aria-label="<?php echo esc_attr($checklistLabel); ?>">
                    <li><a class='heading'><?php echo $checklistLabel; ?> - <span class='trial-counter'></span></a></li>
                    <?php $trialNum = 0; foreach ($trialItems as $trialAction => $trialItem) : $trialNum++; ?>
                        <li>
                            <a	href='<?php echo esc_url($trialItem['link']); ?>'
                                target='<?php echo $trialItem['newtab'] ? '_blank' : ''; ?>'>
                                <span class='num'><?php echo $trialNum; ?>.</span>
                                <input	type="checkbox"
                                        data-url='<?php echo esc_url($trialItem['link']); ?>'
                                        data-newtab='<?php echo $trialItem['newtab'] ? '1' : ''; ?>'
                                        data-action='<?php echo esc_attr($trialAction); ?>' />
                                <span class='desc'><?php echo esc_html($trialItem['text']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <div class="toolbox-item accessibility-wrapper" aria-label="Accessibility">
        <div id="accessibility-toggle" aria-label="Open Tools" class="toolbox-link" data-tooltip="Accessibility Tools" role="button" tabindex="0"><i class="lni lni-layers-1"></i></div>
        <div id="accessibility-menu" class="toolbox-content">
            <ul aria-label="Accessibility Items">
                <li><a class="heading">Accessibility Tools</a></li>
                <li><a id="acce-increase-text"><i class="lni lni-plus"></i>Increase Text</a></li>
                <li><a id="acce-decrease-text"><i class="lni lni-minus"></i>Decrease Text</a></li>
                <li><a id="acce-grayscale"><i class="lni lni-text-paragraph"></i>Grayscale</a></li>
                <li><a id="acce-high-contrast"><i class="lni lni-colour-palette-3"></i>High Contrast</a></li>
                <li><a id="acce-reset"><i class="lni lni-refresh-circle-1-clockwise"></i>Reset</a></li>
            </ul>
        </div>
    </div>

    <div class="toolbox-item flag-wrapper">
        <?php
        /* Ported from lote4kids. The toggle carries the whole control's copy, and
           what it offers depends on where the page already is: in English it opens
           the picker ("Change Language"), in any other language it is the single
           way back ("Back to English") and main.js suppresses the picker entirely.

           Google Translate keeps the current language in the googtrans cookie --
           /<source>/<target>, and no cookie at all is what English means -- which
           PHP can read as well as main.js can. Reading it here means the first
           paint is already right; eboSyncFlagToggle() then only has to keep it that
           way, rather than correct it after the page has drawn.

           Both states are two rows, so the button keeps its height whichever one
           it is showing. "Language" is the widest row of the four and is what
           #flag-toggle is sized around (style.css). */
        $flagMatched   = preg_match('#^/[^/]*/([^/]+)$#', (string) ($_COOKIE['googtrans'] ?? ''), $flagCookie);
        $flagIsEnglish = !$flagMatched || $flagCookie[1] === 'en';
        $flagLabel     = $flagIsEnglish ? 'Change Language' : 'Back to English';
        $flagRows      = $flagIsEnglish ? ['Change', 'Language'] : ['Back to', 'English'];
        ?>
        <div id="flag-toggle" aria-label="<?php echo esc_attr($flagLabel); ?>" class="toolbox-link" data-tooltip="<?php echo esc_attr($flagLabel); ?>" role="button" tabindex="0"><span class="flag-toggle-label"><?php foreach ($flagRows as $flagRow) : ?><span><?php echo esc_html($flagRow); ?></span><?php endforeach; ?></span></div>
        <div id="flag-menu" class="toolbox-content">
            <ul aria-label="Language Items">
                <li><a class="heading">Change Language</a></li>
                <li><a class="gtranslate-btn" data-lang="en"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-en.svg" alt="" width="25" height="17" decoding="async">English</a></li>
                <li><a class="gtranslate-btn" data-lang="ar"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-ar.svg" alt="" width="25" height="17" decoding="async">العربية</a></li>
                <li><a class="gtranslate-btn" data-lang="zh-CN"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-zh.svg" alt="" width="25" height="17" decoding="async">简体中文</a></li>
                <li><a class="gtranslate-btn" data-lang="zh-TW"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-zh.svg" alt="" width="25" height="17" decoding="async">繁體中文</a></li>
                <li><a class="gtranslate-btn" data-lang="de"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-de.svg" alt="" width="25" height="17" decoding="async">Deutsch</a></li>
                <li><a class="gtranslate-btn" data-lang="es"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-es.svg" alt="" width="25" height="17" decoding="async">Español</a></li>
                <li><a class="gtranslate-btn" data-lang="fr"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-fr.svg" alt="" width="25" height="17" decoding="async">Français</a></li>
                <li><a class="gtranslate-btn" data-lang="hi"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-hi.svg" alt="" width="25" height="17" decoding="async">हिन्दी</a></li>
                <li><a class="gtranslate-btn" data-lang="it"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-it.svg" alt="" width="25" height="17" decoding="async">Italiano</a></li>
                <li><a class="gtranslate-btn" data-lang="ja"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-ja.svg" alt="" width="25" height="17" decoding="async">日本語</a></li>
                <li><a class="gtranslate-btn" data-lang="ru"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-ru.svg" alt="" width="25" height="17" decoding="async">Русский</a></li>
                <?php /* TEMPORARILY HIDDEN — Te Reo Maori (mi) and Cymraeg (cy) are
                     pulled from the language switcher for now. To restore, un-comment
                     this <li> and the Cymraeg one below, AND add "mi,cy" back to
                     includedLanguages in googleTranslateElementInit(). Both halves are
                     needed: the <li> draws the button, includedLanguages is what lets
                     Google's widget actually offer the language. */ ?>
                <?php /*
                <li><a class="gtranslate-btn" data-lang="mi"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-mi.svg" alt="" width="25" height="17" decoding="async">Te Reo Māori</a></li>
                */ ?>
                <li><a class="gtranslate-btn" data-lang="uk"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-uk.svg" alt="" width="25" height="17" decoding="async">Українська</a></li>
                <li><a class="gtranslate-btn" data-lang="vi"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-vi.svg" alt="" width="25" height="17" decoding="async">Tiếng Việt</a></li>
                <?php /*
                <li><a class="gtranslate-btn" data-lang="cy"><img data-src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/flag-cy.svg" alt="" width="25" height="17" decoding="async">Cymraeg</a></li>
                */ ?>
            </ul>
            <div id="google_translate_element"></div>
            <script>
            // Defined up-front (no network cost); the element.js script is injected
            // lazily on the first language click in main.js and calls this back.
            function googleTranslateElementInit() {
                new google.translate.TranslateElement({
                    pageLanguage: 'en',
                    // 'mi' and 'cy' temporarily removed alongside their menu entries above
                    includedLanguages: 'en,ar,zh-CN,zh-TW,de,es,fr,hi,it,ja,ru,uk,vi',
                    autoDisplay: false
                }, 'google_translate_element');
            }
            </script>
        </div>
    </div>

    <?php
    // saved-book lists (favorites / want-to-read), lazy shells filled via ajax
    // on first open — each list page IS the list, so no shortcut is shown there
    if (ebo_isFeatureEnabled('FAVORITES') && !ebo_isTpl('favorites')) {
        echo ebo_renderBookListToolboxItem('favorites', true);
    }
    if (ebo_isFeatureEnabled('MARK_WANT_TO_READ') && !ebo_isTpl('want-to-read')) {
        echo ebo_renderBookListToolboxItem('for_later', true);
    }
    ?>

    <?php if (in_array(WP_ENVIRONMENT_TYPE, ['LOC', 'STG'])) : ?>
        <div class="toolbox-item dev-debug-wrapper">
            <div id="dev-debug-toggle" class="toolbox-link" data-tooltip="Debug (LOC/STG only)" role="button" tabindex="0" aria-label="Debug menu"><i class="lni lni-monitor-code"></i></div>
            <div id="dev-debug-menu" class="toolbox-content" tabindex="0" role="region" aria-label="Debug menu">

                <div>
                    <div class="heading">ENVIRONMENT</div>
                    <div class="item">WP_ENVIRONMENT_TYPE - <?php echo esc_html(WP_ENVIRONMENT_TYPE); ?></div>
                </div><br/>

                <div>
                    <div class="heading">LOGIN STATUS</div>
                    <div class="item">WP CMS logged in? - <?php echo is_user_logged_in() ? esc_html(wp_get_current_user()->user_login) : 'false'; ?></div>
                    <div class="item">WP CMS role - <?php echo esc_html(implode(', ', wp_get_current_user()->roles)); ?></div>
                </div><br/>

                <div>
                    <div class="heading">PAGE INFO</div>
                    <div class="item">Post ID - <?php echo esc_html(get_the_ID() ?: '(none)'); ?></div>
                    <div class="item">Post type - <?php echo esc_html(get_post_type() ?: '(none)'); ?></div>
                    <div class="item">Template - <?php echo esc_html(get_page_template_slug() ?: '(default)'); ?></div>
                    <div class="item">Is front page? - <?php echo is_front_page() ? 'true' : 'false'; ?></div>
                </div><br/>

                <?php if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION)) : ?>
                    <div>
                        <div class="heading">SESSION VALUES</div>
                        <?php foreach ($_SESSION as $key => $value): ?>
                            <div class="item"><?php echo htmlspecialchars($key); ?> - <?php echo is_array($value) ? htmlspecialchars(print_r($value, true)) : htmlspecialchars((string) $value); ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- add more debugging code here -->
            </div>
        </div>
    <?php endif; ?>

</div>

<?php // Cookie policy floating footer (patterned from lote4kids) ?>
<div class="cookie-floating-footer" role="region" aria-label="Cookie Terms">
    <?php if (get_field('cookie_policy', 'option')) : ?>
        <?php echo apply_filters('the_content', get_field('cookie_policy', 'option')); ?>
    <?php else : ?>
        <span>We use cookies to improve your experience on our site. By continuing to browse, you agree to our <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>">Privacy Policy</a>.</span>
    <?php endif; ?>
    <a href="javascript: void(0);" id="accept-cookie">Accept &amp; Close</a>
</div>

<?php // Toast notifications (copy link, etc.) — same pattern as lote4kids ?>
<div class='_toast'></div>

<?php // staff-only popups -- each part returns without markup when there is nothing to show ?>
<?php get_template_part('template-parts/popup', 'staff-announcement'); ?>

<?php get_template_part('template-parts/popup', 'login-feedback'); ?>

<?php wp_footer(); ?>
</body>
</html>
