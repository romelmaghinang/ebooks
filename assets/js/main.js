/**
 * ----------------------------------------------------------------
 * Refresh a toolbox item (favorites / want-to-read) live, using the
 * server-rendered HTML returned by the ajax handlers. Replaces the
 * existing wrapper, inserts it in the right order if not present yet, or
 * removes it when the list becomes empty. Global (declared here, not inside
 * the ready block) so book.js, collection.js, etc. can all call it.
 * (Pattern from lote4kids l4kUpdateBookToolbox.)
 * ----------------------------------------------------------------
 */
function eboUpdateBookToolbox(column, html) {

    // a non-string payload means "no info" — leave the toolbox untouched
    if (typeof html !== 'string') return;

    var selector  = (column === 'favorites') ? '.favorites-wrapper' : '.for-later-wrapper';
    var $existing = jQuery(selector);

    // empty html means the list is now empty -> remove the toolbox item if present
    if (!html.trim()) {
        if ($existing.length) $existing.remove();
        return;
    }

    var $new = jQuery(html.trim());

    if ($existing.length) {
        $existing.replaceWith($new);
        return;
    }

    // not on the page yet — keep order: favorites after the flag selector,
    // want-to-read after favorites (falling back to the flag selector)
    if (column === 'favorites') {
        if (jQuery('.flag-wrapper').length)           jQuery('.flag-wrapper').after($new);
        else if (jQuery('.for-later-wrapper').length) jQuery('.for-later-wrapper').before($new);
    } else {
        if (jQuery('.favorites-wrapper').length)      jQuery('.favorites-wrapper').after($new);
        else if (jQuery('.flag-wrapper').length)      jQuery('.flag-wrapper').after($new);
    }
}

jQuery(function ($) {


    /*
        ----------------------------------------------------------------
        Mobile menu (hamburger) toggle
        ----------------------------------------------------------------
    */

    var $toggle = $('.ebo-navbar-toggle');
    var $navWrap = $('#ebo-nav');

    function openMenu() {
        $toggle.attr('aria-expanded', 'true');
        $navWrap.addClass('is-open');
    }

    function closeMenu() {
        $toggle.attr('aria-expanded', 'false');
        $navWrap.removeClass('is-open');
    }

    // Hamburger opens the drawer
    $toggle.on('click', openMenu);

    // The X button (upper-right of the drawer) closes it
    $navWrap.on('click', '.ebo-nav-close', closeMenu);

    // Close the menu when a nav link is clicked
    $navWrap.on('click', '.ebo-nav a', closeMenu);

    // Close the drawer when clicking anywhere outside it (ignore the toggle, which
    // has its own open handler — otherwise opening would immediately re-close)
    $(document).on('click', function (e) {
        if (!$navWrap.hasClass('is-open')) return;
        if ($(e.target).closest('#ebo-nav, .ebo-navbar-toggle').length) return;
        closeMenu();
    });

    /*
        ----------------------------------------------------------------
        Toolbox — pop-up menu toggles (accessibility + language)
        ----------------------------------------------------------------
    */

    // #flag-toggle has its own handler (language switch section) -- in a
    // non-English page it doesn't open a menu at all, it goes back to English
    $('#accessibility-toggle, #dev-debug-toggle').on('click', function (e) {
        e.stopPropagation();
        var $link = $(this);
        var $menu = $link.siblings('.toolbox-content');
        var isActive = $menu.hasClass('active');

        $('.toolbox-link').removeClass('active');
        $('.toolbox-content').removeClass('active');

        if (!isActive) {
            $link.addClass('active');
            $menu.addClass('active');
        }
    });

    // Close any open menu when clicking outside the toolbox
    $(document).on('click', function (e) {
        if ($(e.target).closest('.toolbox-content, .toolbox-link').length === 0) {
            $('.toolbox-link').removeClass('active');
            $('.toolbox-content').removeClass('active');
        }
    });

    /*
        ----------------------------------------------------------------
        Toolbox — favorites / want-to-read lists (pattern from lote4kids):
        lazy shells rendered by footer.php are filled via ajax (preloaded
        on window load), toggled like the other menus, and each row's
        trash button removes the book from the saved list.
        ----------------------------------------------------------------
    */

    // open a toolbox menu (and close the others)
    function eboOpenBookMenu($toggle, $menu) {
        $('.toolbox-link').not($toggle).removeClass('active');
        $('.toolbox-content').not($menu).removeClass('active');
        $toggle.addClass('active');
        $menu.addClass('active');
    }

    // fetch a toolbox list (favorites / want-to-read) in the background. The
    // toggle shows a spinner while it loads. If the user clicks it mid-load,
    // it opens as soon as the fetch finishes.
    function eboFetchBookList($toggle, $menu) {
        if (!$toggle.length || !$menu.length) return;
        if ($menu.attr('data-loaded') === '1' || $menu.data('loading')) return;

        $menu.data('loading', true);
        $toggle.addClass('loading');

        $.ajax({
            type: 'POST',
            url: ebo_main_ajax.url,
            data: {
                action: 'ebo_getBookListToolbox',
                nonce:  ebo_main_ajax.book_list_nonce,
                column: $menu.attr('data-column')
            },
            success: function (res) {
                if (res && res.success && res.data && res.data.list_html) {
                    $menu.html(res.data.list_html);
                    $menu.attr('data-loaded', '1');
                }
            },
            complete: function () {
                $menu.data('loading', false);
                $toggle.removeClass('loading');
                if ($menu.data('pendingOpen')) {
                    $menu.data('pendingOpen', false);
                    eboOpenBookMenu($toggle, $menu);
                }
            }
        });
    }

    // preload both lists as soon as the page loads, so the data is ready
    // before the user clicks
    $(window).on('load', function () {
        eboFetchBookList($('#favorites-toggle'), $('#favorites-menu'));
        eboFetchBookList($('#for-later-toggle'), $('#for-later-menu'));
    });

    // open/close a toolbox list on click. Data is normally preloaded, so this
    // just toggles; if it's still loading, it opens once the fetch finishes.
    function eboOpenBookList(toggleSel, menuSel) {
        var $toggle = $(toggleSel);
        var $menu   = $(menuSel);
        if (!$toggle.length || !$menu.length) return;

        // already open → close it
        if ($menu.hasClass('active')) {
            $toggle.removeClass('active');
            $menu.removeClass('active');
            return;
        }

        // loaded → open immediately
        if ($menu.attr('data-loaded') === '1') { eboOpenBookMenu($toggle, $menu); return; }

        // still loading (or not started) → open as soon as it's ready
        $menu.data('pendingOpen', true);
        eboFetchBookList($toggle, $menu);
    }

    // favorites / want-to-read toggles (delegated so they also work when the
    // toolbox item is injected/refreshed live after a save)
    $(document).on('click', '#favorites-toggle', function (e) {
        e.stopPropagation();
        eboOpenBookList('#favorites-toggle', '#favorites-menu');
    });

    $(document).on('click', '#for-later-toggle', function (e) {
        e.stopPropagation();
        eboOpenBookList('#for-later-toggle', '#for-later-menu');
    });

    // Remove a book from a saved list (favorites / want-to-read).
    // Reusable: ANY element with class .ebo-remove-book + data-column +
    // data-book-id triggers it (toolbox rows, or buttons elsewhere). On
    // success it fires a document event 'ebo:book-removed' so other UIs can
    // react, and cleans up the toolbox row if the trash lives in a popup.
    $(document).on('click', '.ebo-remove-book', function (e) {
        e.preventDefault();
        e.stopPropagation();

        var $btn   = $(this);
        var column = $btn.attr('data-column');
        var bookId = $btn.attr('data-book-id');
        if (!column || !bookId || $btn.data('removing')) return;

        $btn.data('removing', true);
        var originalHtml = $btn.html();
        $btn.addClass('is-removing').html('<i class="lni lni-spinner-3 lni-is-spinning"></i> Removing...');

        $.ajax({
            type: 'POST',
            url: ebo_main_ajax.url,
            data: {
                action:  'ebo_removeBookFromListViaAjax',
                nonce:   ebo_main_ajax.book_list_nonce,
                column:  column,
                book_id: bookId
            },
            success: function (res) {
                if (res && res.success) {
                    $(document).trigger('ebo:book-removed', [{
                        column: column,
                        bookId: String(bookId),
                        count:  res.data.count
                    }]);
                    $btn.html(originalHtml).removeClass('is-removing');
                    eboCleanupRemovedRow($btn, res.data.count);
                } else {
                    console.warn('Remove failed:', res && res.data ? res.data.message : res);
                    $btn.html(originalHtml).removeClass('is-removing');
                }
            },
            error: function (err) {
                console.error('Remove error:', err);
                $btn.html(originalHtml).removeClass('is-removing');
            },
            complete: function () {
                $btn.data('removing', false);
            }
        });
    });

    // when the trash button sits inside a toolbox popup, tidy up the DOM:
    // drop the row, and the whole widget when the list becomes empty
    function eboCleanupRemovedRow($btn, count) {
        var $menu = $btn.closest('.toolbox-content');
        $btn.closest('li').remove();
        if (!$menu.length) return;
        if (count === 0) { $menu.closest('.toolbox-item').remove(); }
    }

    /*
        ----------------------------------------------------------------
        Toolbox — trial checklist (pattern from lote4kids): the widget +
        welcome popup render hidden in footer.php; if the barcode is a
        trial (ebo_checkIfBarcodeIsTrial) they're revealed, boxes restore
        from alternate_barcode.data, and every tick is saved back.
        ----------------------------------------------------------------
    */

    // remember (per barcode) that the welcome popup has been shown
    function eboAddToTrialPopupShown(value) {
        var current = JSON.parse(localStorage.getItem('trialPopupShown')) || [];
        if (!current.includes(value)) {
            current.push(value);
            localStorage.setItem('trialPopupShown', JSON.stringify(current));
        }
    }

    // fill in the trial counter like 2/5, and pulse the badge while incomplete
    function eboPopulateTrialCounter() {
        var total   = $('.trial-popup-content li input[type="checkbox"][data-action]').length;
        var checked = $('.trial-popup-content li input[type="checkbox"][data-action]:checked').length;
        if (checked === total) {
            $('.trial-counter').html('All steps completed <i class="lni lni-check"></i>');
            $('#trial-menu-status').removeClass('active'); // hide the status badge
        } else {
            $('.trial-counter').html(checked + '/' + total + ' completed');
            $('#trial-menu-status').addClass('active'); // ensure it's visible while incomplete
        }
    }

    // Reveal the toolbox only when BOTH the page has loaded AND the trial-
    // checklist check has settled (item revealed for trials / removed for
    // everyone else), so every toolbox item appears at once. Same idea as
    // lote4kids' .is-ready, hardened: L4K reveals on load and lets a slow
    // trial check pop the item in afterwards.
    var eboToolboxReady = { load: false, trial: false };
    function eboToolboxSettled(which) {
        eboToolboxReady[which] = true;
        if (eboToolboxReady.load && eboToolboxReady.trial) {
            $('.fixed-elements-menu-items').addClass('is-ready');
        }
    }
    $(window).on('load', function () { eboToolboxSettled('load'); });
    // failsafe: never keep the toolbox hidden longer than 5s (e.g. a hung request)
    setTimeout(function () { eboToolboxSettled('load'); eboToolboxSettled('trial'); }, 5000);

    // show or hide the trial checklist menu
    $('#trial-toggle, #trial-menu ul li a.heading').on('click', function (e) {
        e.stopPropagation();

        $('.toolbox-link').not('#trial-toggle').removeClass('active');
        $('#trial-toggle').addClass('active');

        $('.toolbox-content').not('#trial-menu').removeClass('active');
        $('#trial-menu').toggleClass('active');

        // opening the list hides the floating badge; closing re-shows it while incomplete
        if ($('#trial-menu').hasClass('active')) {
            $('#trial-menu-status').removeClass('active');
        } else {
            var total   = $('.trial-popup-content li input[type="checkbox"][data-action]').length;
            var checked = $('.trial-popup-content li input[type="checkbox"][data-action]:checked').length;
            if (checked < total) { $('#trial-menu-status').addClass('active'); }
        }
    });

    // the floating status badge opens the checklist
    $('#trial-menu-status').on('click', function (e) {
        e.stopPropagation();
        $('#trial-toggle').trigger('click');
    });

    if (ebo_main_ajax.library_barcode && !window.location.search.includes('comments-only') && $('.toolbox-item.trial-checklist').length) {

        // determine if the barcode is a trial; if yes reveal the widget,
        // restore the ticked boxes, and maybe show the welcome popup
        $.ajax({
            url: ebo_main_ajax.url,
            type: 'POST',
            data: {
                action: 'ebo_checkIfBarcodeIsTrial',
                page_id: ebo_main_ajax.page_id,
                barcode: ebo_main_ajax.library_barcode
            },
            success: function (response) {
                if (response.status === 1) {
                    $('.toolbox-item.trial-checklist').removeClass('is-hidden');

                    var shown = JSON.parse(localStorage.getItem('trialPopupShown') || '[]');
                    if (!shown.includes(ebo_main_ajax.library_barcode)) {
                        $('.embed__overlay.trial-popup').fadeIn();
                        $('body').addClass('_noscroll');
                        eboAddToTrialPopupShown(ebo_main_ajax.library_barcode);
                    }

                    // check the boxes marked '1' (both popup + toolbox copies)
                    if (response.data) {
                        $.each(response.data, function (action, value) {
                            if (value === '1') { $('input[data-action="' + action + '"]').prop('checked', true); }
                        });
                    }

                    eboPopulateTrialCounter();
                    $('#trial-menu-status, #trial-toggle').addClass('active');
                } else {
                    $('.toolbox-item.trial-checklist, .embed__overlay.trial-popup').remove();
                }
            },
            complete: function () {
                eboToolboxSettled('trial'); // shown or removed — the toolbox can reveal
            }
        });

        // build activity data from all checkboxes with a data-action and persist
        // it. `extra` lets callers force additional ticks (e.g. the quiz popup /
        // Guide button hooks below) even when that item has no visible checkbox
        // on this library's checklist — the server merges, never downgrades.
        function eboSendTrialActivityData(extra) {

            eboPopulateTrialCounter();

            var activityData = {};
            $('.trial-popup-content li input[type="checkbox"][data-action]').each(function () {
                activityData[$(this).data('action')] = $(this).prop('checked') ? '1' : '0';
            });

            $.ajax({
                url: ebo_main_ajax.url,
                type: 'POST',
                data: $.extend({
                    action: 'ebo_updateTrialActivityStatus',
                    barcode: ebo_main_ajax.library_barcode
                }, activityData, extra || {})
            });
        }

        // ticking a checkbox (popup or toolbox) marks the step and follows its link
        $('.trial-popup-content li input[type="checkbox"], #trial-menu ul li a input[type="checkbox"]').on('click', function () {
            $(this).prop('checked', true); // prevent unchecking
            var url = $(this).data('url');
            if (url) {
                if ($(this).data('newtab')) { window.open(url, '_blank'); }
                else { window.location.href = url; }
            }

            // check both the popup and toolbox checkboxes with the same data-action
            var action = $(this).closest('li').find('input[type="checkbox"]').data('action');
            $('input[data-action="' + action + '"]').prop('checked', true);
            eboSendTrialActivityData();
        });

        // clicking a step's link also marks it (popup or toolbox)
        $('.trial-popup-content li a, #trial-menu ul li a').on('click', function () {
            var $checkbox = $(this).closest('li').find('input[type="checkbox"]');
            if (!$checkbox.length) { return; } // e.g. the heading row
            var action = $checkbox.data('action');
            $('input[data-action="' + action + '"]').prop('checked', true);
            eboSendTrialActivityData();
        });

        // opening the sidebar quiz popup on a book page ticks 'quiz'
        $(document).on('click', '.sidebar__item.learning .quiz__btn', function () {
            $('input[data-action="quiz"]').prop('checked', true);
            eboSendTrialActivityData({ quiz: '1' });
        });

        // the "Guide" button on a collection's book cards ticks 'guided_reading'
        $(document).on('click', '.books-wrap .guide-btn', function () {
            $('input[data-action="guided_reading"]').prop('checked', true);
            eboSendTrialActivityData({ guided_reading: '1' });
        });

    } else {

        // no member session / no trial widget on this page — nothing to wait for
        $('.toolbox-item.trial-checklist, .embed__overlay.trial-popup').remove();
        eboToolboxSettled('trial');

    }

    // --- trial welcome popup close behaviors ---

    // close when the backdrop is clicked
    $('.embed__overlay.trial-popup').on('click', function () {
        eboAddToTrialPopupShown(ebo_main_ajax.library_barcode);
        $('#trial-toggle').addClass('active');
        $(this).fadeOut();
        $('body').removeClass('_noscroll');
    });

    // close on the X or the "Start Exploring" button
    $('.embed__overlay.trial-popup .embed__close, .embed__overlay.trial-popup .trial-cta ._btn').on('click', function (e) {
        e.preventDefault();
        eboAddToTrialPopupShown(ebo_main_ajax.library_barcode);
        $(this).closest('.embed__overlay').fadeOut();
        $('body').removeClass('_noscroll');
    });

    // close on ESC
    $(document).on('keyup', function (e) {
        if (e.key === 'Escape') {
            var $visible = $('.embed__overlay.trial-popup:visible');
            if ($visible.length) {
                eboAddToTrialPopupShown(ebo_main_ajax.library_barcode);
                $visible.fadeOut();
                $('body').removeClass('_noscroll');
            }
        }
    });

    // do NOT close when the box inside the overlay is clicked
    $('.embed__overlay.trial-popup .embed__wrap').on('click', function (e) {
        e.stopPropagation();
    });

    /*
        ----------------------------------------------------------------
        Toolbox — scroll to top
        ----------------------------------------------------------------
    */

    var $scrollTopWrapper = $('.scroll-top-wrapper');

    $(window).on('scroll', function () {
        $scrollTopWrapper.toggleClass('is-hidden', $(window).scrollTop() < 300);
    });

    $('#scroll-top-toggle').on('click', function () {
        $('html, body').animate({ scrollTop: 0 }, 400);
    });

    /*
        ----------------------------------------------------------------
        Fixed popups must live at <body> level
        ----------------------------------------------------------------
        The grayscale / high-contrast options apply a CSS `filter` to
        `.site-content`, and text-scaling applies `zoom` to it. Either one turns
        `.site-content` into the containing block for its `position: fixed`
        descendants, which shifted the full-screen `.embed__overlay` popups down
        (they anchored to `.site-content` instead of the viewport). Move them out
        to <body> so they always cover the viewport. Their open/close handlers are
        bound by class / data-index (not DOM position), so this is safe.
    */
    $('.embed__overlay').each(function () {
        if (this.parentNode !== document.body) { document.body.appendChild(this); }
    });

    /*
        ----------------------------------------------------------------
        Toolbox — accessibility (text scaling, grayscale, contrast, reset)
        ----------------------------------------------------------------
    */

    var textScaleStep = 0;

    function applyTextScale() {
        $('.site-content').css('zoom', 1 + (textScaleStep * 0.1));
    }

    // Persist accessibility choices to localStorage. The language isn't stored
    // here -- the googtrans cookie is its single source of truth.
    function saveToolboxState() {
        localStorage.setItem('ebo_textScaleStep', textScaleStep);
        localStorage.setItem('ebo_grayscale', $('body').hasClass('ebo-grayscale') ? '1' : '0');
        localStorage.setItem('ebo_highContrast', $('body').hasClass('ebo-high-contrast') ? '1' : '0');
    }

    $('#acce-increase-text').on('click', function () {
        if (textScaleStep < 4) { textScaleStep++; applyTextScale(); saveToolboxState(); }
    });

    $('#acce-decrease-text').on('click', function () {
        if (textScaleStep > -2) { textScaleStep--; applyTextScale(); saveToolboxState(); }
    });

    $('#acce-grayscale').on('click', function () {
        $('body').removeClass('ebo-high-contrast').toggleClass('ebo-grayscale');
        saveToolboxState();
    });

    $('#acce-high-contrast').on('click', function () {
        $('body').removeClass('ebo-grayscale').toggleClass('ebo-high-contrast');
        saveToolboxState();
    });

    $('#acce-reset').on('click', function () {
        textScaleStep = 0;
        $('.site-content').css('zoom', '');
        $('body').removeClass('ebo-grayscale ebo-high-contrast');
        saveToolboxState();
    });

    /*
        ----------------------------------------------------------------
        Toolbox — language switch (Google Translate, lazy-loaded on click)
        ----------------------------------------------------------------
    */

    // Ported from lote4kids (main.js "Google translate" + the #flag-toggle
    // handler), so the two sites' language switchers behave identically.

    // --- googtrans cookie handling --------------------------------------
    // Google Translate reads a `googtrans` cookie, but a browser can hold
    // several at once: host-only, explicit-domain and dot-domain are three
    // distinct cookies, and www vs apex adds more. They all go up in one
    // header and Google takes the first match, so a stale value can win and
    // the language you just picked silently doesn't apply until you click a
    // second time. Every write therefore deletes all variants first.
    function eboGoogtransDomains() {
        var host = location.hostname;
        var domains = [null, host, '.' + host]; // null = host-only cookie
        var parts = host.split('.');
        if (parts.length > 2) { domains.push('.' + parts.slice(-2).join('.')); } // www.x.com -> .x.com
        return domains;
    }

    function eboClearTranslateCookie() {
        eboGoogtransDomains().forEach(function (domain) {
            document.cookie = 'googtrans=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/' +
                (domain ? ';domain=' + domain : '');
        });
    }

    function eboSetTranslateCookie(lang) {
        eboClearTranslateCookie(); // drop stale values before writing the new one
        eboGoogtransDomains().forEach(function (domain) {
            document.cookie = 'googtrans=/en/' + lang + ';path=/' +
                (domain ? ';domain=' + domain : '');
        });
    }

    // Absence of the cookie is what "English" means to Google Translate.
    function eboGetTranslateCookieLang() {
        var match = document.cookie.match(/(?:^|;\s*)googtrans=\/[^\/]+\/([^;]+)/);
        return (match && match[1]) ? match[1] : 'en';
    }

    // --- widget readiness ------------------------------------------------
    // The <select> lands in the DOM before Google has populated it or bound
    // its listener, so firing a change at it as soon as it exists drops the
    // event -- the "I had to click Spanish twice" bug. Populated options are
    // the first point the widget will act on a change.
    function eboTranslateCombo() {
        var el = document.querySelector('.goog-te-combo');
        return (el && el.options && el.options.length > 1) ? el : null;
    }

    // Lazy-loader for Google Translate. Injects translate_a/element.js the
    // first time it's called, resolves with the combo once the widget is
    // actually usable, and caches the promise so concurrent callers share one
    // request. googleTranslateElementInit() is defined inline in footer.php and
    // gets called automatically by the script via the ?cb= query parameter.
    var __eboGTranslatePromise = null;

    function eboEnsureGTranslate() {
        var ready = eboTranslateCombo();
        if (window.google && window.google.translate && ready) {
            return Promise.resolve(ready);
        }
        if (__eboGTranslatePromise) { return __eboGTranslatePromise; }

        __eboGTranslatePromise = new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = '//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit';
            s.async = true;
            s.onload = function () {
                // The widget builds asynchronously. Poll; 10s safety cap.
                var elapsed = 0, step = 100, max = 10000;
                (function poll() {
                    var el = eboTranslateCombo();
                    if (el) { return resolve(el); }
                    if (elapsed >= max) {
                        __eboGTranslatePromise = null; // let the next click retry
                        return reject(new Error('Google Translate did not initialise'));
                    }
                    elapsed += step;
                    setTimeout(poll, step);
                })();
            };
            s.onerror = function () {
                __eboGTranslatePromise = null; // allow retry on next click
                reject(new Error('Failed to load Google Translate'));
            };
            document.head.appendChild(s);
        });
        return __eboGTranslatePromise;
    }

    /* The toggle's copy is also its behaviour, so the two are decided together
       here rather than in two places that could disagree:

         English       -- "Change Language", and the click opens the picker
         anything else -- "Back to English", and the click IS the way back:
                          the picker never opens (see the #flag-toggle handler)

       The current language is read from the cookie and shown by marking its
       menu row. It used to be a flag image on the toggle, sourced from
       localStorage (ebo_langImg), which could drift from the real language and
       couldn't tell zh-CN from zh-TW since they share an image. footer.php
       renders these same two shapes from the same cookie, so on first paint
       this only confirms what is already on screen. */
    var EBO_FLAG_COPY = {
        en:    { label: 'Change Language', rows: ['Change', 'Language'] },
        other: { label: 'Back to English', rows: ['Back to', 'English'] }
    };

    function eboSyncFlagToggle() {
        var lang = eboGetTranslateCookieLang();
        var $btn = $(".gtranslate-btn[data-lang='" + lang + "']");
        if (!$btn.length) { $btn = $(".gtranslate-btn[data-lang='en']"); }

        $('.gtranslate-btn').removeClass('active').removeAttr('aria-current');
        $btn.addClass('active').attr('aria-current', 'true');

        var copy  = (lang === 'en') ? EBO_FLAG_COPY.en : EBO_FLAG_COPY.other;
        var $rows = $();
        copy.rows.forEach(function (row) { $rows = $rows.add($('<span>').text(row)); });

        $('#flag-toggle')
            .attr({ 'aria-label': copy.label, 'data-tooltip': copy.label })
            .find('.flag-toggle-label')
            .empty()
            .append($rows);
    }

    // --- applying a language ---------------------------------------------
    // `new Event('change')` does NOT bubble by default, so it only reaches a
    // listener bound directly on the select. Explicit bubbling keeps this
    // working across Google's widget revisions.
    function eboFireComboChange(el, lang) {
        el.value = lang;
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // Google sets translated-ltr / translated-rtl on <html> while a
    // translation is applied, and removes it on restore.
    function eboPageIsTranslated() {
        return /(^|\s)translated-(ltr|rtl)(\s|$)/.test(document.documentElement.className);
    }

    // Monotonic token: a newer click invalidates any switch still in flight,
    // so clicking Spanish then French always ends on French.
    var __eboApplyToken = 0;

    // Both directions are handled in place -- nothing here reloads the page.
    function eboApplyLanguage(lang) {
        var token = ++__eboApplyToken;
        localStorage.removeItem('ebo_langImg'); // superseded by the cookie

        if (lang === 'en') {
            eboClearTranslateCookie(); // absence of the cookie is what "English" means
        } else {
            eboSetTranslateCookie(lang);
        }

        $('#flag-toggle').addClass('loading');

        // The goal state, phrased so both directions verify the same way:
        // English means the page must end up NOT translated, any other
        // language means it must end up translated.
        function reached() {
            return (lang === 'en') ? !eboPageIsTranslated() : eboPageIsTranslated();
        }

        function settle() {
            if (token !== __eboApplyToken) { return; } // a newer click owns the UI
            // Google rewrites googtrans itself during a restore; clear it again
            // so the next page load starts from an unambiguous English state.
            if (lang === 'en') { eboClearTranslateCookie(); }
            $('#flag-toggle').removeClass('loading active');
            $('#flag-menu').removeClass('active');
            eboSyncFlagToggle();
        }

        eboEnsureGTranslate().then(function (el) {
            if (token !== __eboApplyToken) { return; }
            eboFireComboChange(el, lang);
            if (reached()) { return settle(); }

            // Poll for the target state, re-firing the change at 1s and 2s if
            // the widget swallowed it, then stop at 3s rather than spin.
            var waited = 0, nextRetryAt = 1000;
            (function verify() {
                if (token !== __eboApplyToken) { return; }
                if (reached()) { return settle(); }
                if (waited >= 3000) { return settle(); }
                if (waited >= nextRetryAt) {
                    eboFireComboChange(el, lang);
                    nextRetryAt += 1000;
                }
                waited += 150;
                setTimeout(verify, 150);
            })();
        }, function () {
            settle(); // widget unavailable; the cookie still carries the choice
        });
    }

    // The flag <img>s in #flag-menu ship with data-src instead of src. The menu
    // is hidden with opacity (so it can fade in), and browsers count an opacity-0
    // image as visible, so loading="lazy" still fetched all 12 flags on every
    // page. They load the first time the toggle is hovered, focused or tapped,
    // which is before the menu has finished opening.
    $('#flag-toggle').on('mouseenter focus touchstart click', function () {
        $('#flag-menu img[data-src]').each(function () {
            this.src = this.getAttribute('data-src');
            this.removeAttribute('data-src');
        });
    });

    // show or hide the picker -- eboSyncFlagToggle() sets which of the two this is
    $('#flag-toggle').on('click', function (e) {
        e.stopPropagation();

        $('.toolbox-link').not('#flag-toggle').removeClass('active'); // close the other toolbox menus
        $('.toolbox-content').not('#flag-menu').removeClass('active');

        /* Not in English: the toggle reads "Back to English", and going back is
           all it does -- the picker stays shut. Choosing a different language is
           a second, deliberate click made on the English page, so every switch
           is English -> target, never one translation on top of another. Google
           translates from the page's source text, so going Italian -> Spanish
           without passing back through English asks it to work from words it
           has already replaced, which is where half-translated pages came from. */
        if (eboGetTranslateCookieLang() !== 'en') {
            $(this).removeClass('active');
            $('#flag-menu').removeClass('active');
            eboApplyLanguage('en');
            return;
        }

        $(this).toggleClass('active');
        $('#flag-menu').toggleClass('active');

        // Already English: just warm the widget so the coming pick is instant.
        // Deliberately silent -- no spinner.
        if ($('#flag-menu').hasClass('active')) {
            eboEnsureGTranslate().catch(function () {}); // retried on pick
        }
    });

    // Keyboard: Enter/Space opens it (making the menu rows focusable), and the
    // arrow keys move focus into the open menu -- as on lote4kids
    $('#flag-toggle').on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $(this).trigger('click');
            $('#flag-menu').find('a').not('.heading').each(function () {
                if (!$(this).attr('tabindex')) { $(this).attr('tabindex', '0'); }
            });
            return;
        }
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') { return; }
        e.preventDefault();
        var $items = $('#flag-menu.active').find('a').filter(':visible').not('.heading');
        if (!$items.length) { return; }
        if (e.key === 'ArrowDown') { $items.first().focus(); } else { $items.last().focus(); }
    });

    $('.gtranslate-btn').on('click', function (e) {
        e.preventDefault();
        eboApplyLanguage(String($(this).data('lang')));
    });

    // Inside the open menu (as on lote4kids): arrows move between rows
    // (wrapping), Enter picks the focused row, Escape closes the menu and
    // hands focus back to the toggle
    $('#flag-menu').on('keydown', 'a', function (e) {
        var $items = $('#flag-menu').find('a').filter(':visible').not('.heading');

        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            var i    = $items.index(this);
            var next = (e.key === 'ArrowDown')
                ? (i < $items.length - 1 ? i + 1 : 0)
                : (i > 0 ? i - 1 : $items.length - 1);
            $items.eq(next).focus();
        } else if (e.key === 'Enter') {
            e.preventDefault();
            $(this).trigger('click');
        } else if (e.key === 'Escape') {
            $('#flag-menu').removeClass('active');
            $('#flag-toggle').removeClass('active').focus();
        }
    });

    /*
        ----------------------------------------------------------------
        Toolbox — restore saved state on load
        ----------------------------------------------------------------
    */

    (function loadToolboxState() {
        var savedScale = parseInt(localStorage.getItem('ebo_textScaleStep'), 10);
        if (!isNaN(savedScale) && savedScale !== 0) {
            textScaleStep = savedScale;
            applyTextScale();
        }

        if (localStorage.getItem('ebo_grayscale') === '1') { $('body').addClass('ebo-grayscale'); }
        if (localStorage.getItem('ebo_highContrast') === '1') { $('body').addClass('ebo-high-contrast'); }

        // the old flag-image state is superseded by the cookie
        localStorage.removeItem('ebo_langImg');

        // Point the toggle (and the marked menu row) at whatever the googtrans
        // cookie actually says.
        eboSyncFlagToggle();

        // Returning visitor already on a non-English language? Eagerly load
        // Google Translate so the page re-translates via the googtrans cookie.
        // Anonymous / English visitors stay deferred (no script loaded).
        if (eboGetTranslateCookieLang() !== 'en') {
            eboEnsureGTranslate().catch(function () {}); // offline/blocked: stay in source language
        }
    })();

    /*
        ----------------------------------------------------------------
        Cookie policy floating footer
        Shown until "Accept & Close" is clicked; the choice is remembered
        in localStorage so it stays hidden on future visits.
        ----------------------------------------------------------------
    */

    var $cookieBar = $('.cookie-floating-footer');

    if ($cookieBar.length) {

        // keep the toolbox clear of the cookie bar so its button stays clickable
        function eboUpdateToolboxBottom() {
            if ($cookieBar.is(':visible')) {
                $('.fixed-elements-menu-items').css('bottom', ($cookieBar.outerHeight(true) + 20) + 'px');
            } else {
                $('.fixed-elements-menu-items').css('bottom', ''); // back to the CSS default
            }
        }

        if (localStorage.getItem('cookiePolicy')) {
            $cookieBar.hide();
        } else {
            $cookieBar.css('display', $(window).width() <= 600 ? 'block' : 'flex');
        }
        eboUpdateToolboxBottom();

        $('#accept-cookie').on('click', function () {
            localStorage.setItem('cookiePolicy', '1');
            $cookieBar.fadeOut(400, eboUpdateToolboxBottom);
        });

        $(window).on('resize', function () {
            if ($cookieBar.is(':visible')) {
                $cookieBar.css('display', $(window).width() <= 600 ? 'block' : 'flex');
            }
            eboUpdateToolboxBottom();
        });
    }

    /*
        ----------------------------------------------------------------
        Announcement bar
        Dismissed with its X (.close); the choice is remembered in
        localStorage so it stays hidden on future visits (like the cookie bar).
        ----------------------------------------------------------------
    */

    var $announceBar = $('.ebo-notification-bar');

    if ($announceBar.length) {

        if (localStorage.getItem('announcementDismissed')) {
            $announceBar.hide();
        }

        $announceBar.find('.close').on('click', function () {
            localStorage.setItem('announcementDismissed', '1');
            $announceBar.slideUp(300);
        });
    }

    /*
        ----------------------------------------------------------------
        Login via header button (pattern from lote4kids main.js):
        popup with a library search; predefined libraries link out,
        the rest log in by barcode via ebo_loginToLibrary
        ----------------------------------------------------------------
    */

    var libArrCache = [];

    $(document).on('click', '#header-login-btn', function (e) {
        if ($(e.target).closest('.login-popup').length) return;
        e.preventDefault();

        var $popup = $('.login-popup');
        var willShow = !$popup.is(':visible');

        if (willShow) {
            $popup.find('.header-search__form').hide();
            $popup.find('.login-popup__loading').show();
        }

        $popup.fadeToggle(200, function () {
            if (!$(this).is(':visible')) return;

            $.ajax({
                url: ebo_main_ajax.url,
                type: 'POST',
                data: { action: 'ebo_getLibrariesJSON' },
                success: function (response) {
                    libArrCache = Array.isArray(response) ? response : [];
                },
                complete: function () {
                    $popup.find('.login-popup__loading').hide();
                    $popup.find('.header-search__form').show();
                    $('#lib-search-header').trigger('focus');
                }
            });
        });
    });

    $(document).on('click', '.login-popup', function (e) {
        e.stopPropagation();
    });

    // --- library search filter (header) ---

    var activeSugIndexHeader = -1;

    function updateActiveSugHeader(items) {
        items.removeClass('is-active');
        if (activeSugIndexHeader >= 0 && activeSugIndexHeader < items.length) {
            items.eq(activeSugIndexHeader).addClass('is-active');
        }
    }

    function selectSuggestionHeader($item) {
        var isPredefined = $item.attr('data-is-predefined') === '1';

        $('#lib-search-header')
            .val($item.text())
            .attr('data-library-id', $item.attr('data-library-id') || '');
        $('.login-popup .login-btn')
            .attr('href', $item.attr('data-url'))
            .attr('data-is-predefined', isPredefined ? '1' : '0');
        $('#suggestions-header').empty();
        $('#lib-search-error').hide();
        $('#lib-search-header').removeClass('not-found');
        activeSugIndexHeader = -1;

        // predefined libraries log in on their own site — no barcode needed here
        if (isPredefined) {
            $('.login-popup .header-barcode__wrap').hide();
            $('#lib-barcode-error').hide();
            $('#lib-barcode-header').removeClass('not-found');
        } else {
            $('.login-popup .header-barcode__wrap').show();
        }
    }

    $(document).on('keyup', '#lib-search-header', function (e) {
        if ([9, 13, 38, 40].includes(e.keyCode)) return;

        $('#lib-search-header').removeClass('not-found').removeAttr('data-library-id');
        $('#lib-search-error').hide();
        $('.login-popup .login-btn').attr('href', '').attr('data-is-predefined', '0');
        $('.login-popup .header-barcode__wrap').show();
        activeSugIndexHeader = -1;

        var q = $(this).val().toLowerCase().trim();
        var $sug = $('#suggestions-header');
        $sug.empty();

        if (q.length < 3) return;

        libArrCache.forEach(function (l) {
            if ((l.title || '').toLowerCase().indexOf(q) > -1) {
                $sug.append('<li data-url="' + l.url + '" data-library-id="' + l.library_id + '" data-is-predefined="' + (l.is_predefined ? '1' : '0') + '">' + l.title + '</li>');
            }
        });
    });

    $(document).on('keydown', '#lib-search-header', function (e) {
        var $items = $('#suggestions-header li');

        if (e.keyCode === 13) {
            e.preventDefault();
            if (activeSugIndexHeader >= 0 && $items.length) {
                selectSuggestionHeader($items.eq(activeSugIndexHeader));
            } else {
                $('.login-popup .login-btn').trigger('click');
            }
            return;
        }

        if (!$items.length) return;

        if (e.keyCode === 9 || e.keyCode === 40) {
            e.preventDefault();
            activeSugIndexHeader = (activeSugIndexHeader + 1) % $items.length;
            updateActiveSugHeader($items);
        } else if (e.keyCode === 38) {
            e.preventDefault();
            activeSugIndexHeader = (activeSugIndexHeader - 1 + $items.length) % $items.length;
            updateActiveSugHeader($items);
        }
    });

    $(document).on('click', '#suggestions-header li', function () {
        selectSuggestionHeader($(this));
    });

    $(document).on('input', '#lib-barcode-header', function () {
        // barcodes are alphanumeric only — strip anything else as it's typed or
        // pasted. Spaces are tolerated (pastes often carry padding) and trimmed
        // off behind the scenes on submit.
        var cleaned = $(this).val().replace(/[^a-zA-Z0-9 ]/g, '');
        if (cleaned !== $(this).val()) { $(this).val(cleaned); }

        if ($(this).val().trim().length > 0) {
            $('#lib-barcode-header').removeClass('not-found');
            $('#lib-barcode-error').hide();
        }
    });

    $(document).on('keydown', '#lib-barcode-header', function (e) {
        if (e.keyCode === 13) {
            e.preventDefault();
            $('.login-popup .login-btn').trigger('click');
        }
    });

    $(document).on('click', '.login-popup .login-btn', function (e) {
        e.preventDefault();
        var href = $(this).attr('href');
        var isPredefined = $(this).attr('data-is-predefined') === '1';
        var barcode = $('#lib-barcode-header').val().trim();
        var invalid = false;

        if (!href) {
            $('#lib-search-header').addClass('not-found');
            $('#lib-search-error').show();
            invalid = true;
        }

        if (isPredefined) {
            if (invalid) {
                $('#lib-search-header').focus();
                return;
            }
            window.location.href = href;
            return;
        }

        if (!barcode) {
            $('#lib-barcode-header').addClass('not-found');
            $('#lib-barcode-error').show();
            invalid = true;
        }

        if (invalid) {
            if (!href) {
                $('#lib-search-header').focus();
            } else {
                $('#lib-barcode-header').focus();
            }
            return;
        }

        // attempt to log in via ajax now
        $('#lib-search-error').html('').hide();
        $('#lib-barcode-error').html('').hide();
        $('#lib-general-error').html('').hide();

        $('.login-popup .login-btn').addClass('disabled');
        $('.login-popup .login-btn').html('<i class="loading lni lni-spinner-2-sacle"></i> Validating...');

        var library_id = $('#lib-search-header').attr('data-library-id');

        $.ajax({
            url: ebo_main_ajax.url,
            type: 'POST',
            data: {
                action:     'ebo_loginToLibrary',
                barcode:    barcode,
                library_id: library_id,
                remember:   0
            },
            success: function (response) {
                setTimeout(function () {

                    if (response.status == 0) {
                        $('.login-popup .login-btn').removeClass('disabled');
                        $('.login-popup .login-btn').html('<i class="lni lni-locked-2"></i> Secure Login');
                        $('#lib-general-error').html(response.message).fadeIn();
                    }

                    if (response.status == 1) {
                        $('.login-popup .login-btn').html('<i class="lni lni-check-circle-1"></i> Redirecting...');
                        window.location.href = response.redirect_to || (window.location.origin + '/member-home');
                    }

                }, 1000);
            },
            error: function () {
                $('.login-popup .login-btn').removeClass('disabled');
                $('.login-popup .login-btn').html('<i class="lni lni-locked-2"></i> Secure Login');
                $('#lib-general-error').html('Something went wrong. Please try again.').fadeIn();
            }
        });
    });

    /*
        ----------------------------------------------------------------
        Single-device URL parameter toast (pattern from lote4kids):
        shown after a teacher session is force-logged-out because the
        same barcode logged in on another device (?single-device)
        ----------------------------------------------------------------
    */

    (function () {
        var urlParams = new URLSearchParams(window.location.search);
        if (!urlParams.has('single-device')) return;

        var duration = 5000;
        var toastId = 'single-device-toast';
        var $toastWrap = $('._toast');
        var $toastItem = $toastWrap.find('._toast-item[data-toast-id="' + toastId + '"]');

        if ($toastItem.length) {
            $toastItem.stop(true, true).removeClass('counting-down').show();
        } else {
            $toastItem = $(
                '<div class="_toast-item error" data-toast-id="' + toastId + '">' +
                    '<i class="lni lni-ban-2"></i>' +
                    '<div>You\'ve been logged out!<span>Your account has been logged in on another device.</span></div>' +
                '</div>'
            ).hide();
            $toastWrap.prepend($toastItem);
            $toastItem.fadeIn(250);
        }

        $toastItem.css('--duration', duration + 'ms');
        setTimeout(function () { $toastItem.addClass('counting-down'); }, 20);

        setTimeout(function () {
            $toastItem.fadeOut(250, function () { $(this).remove(); });
        }, duration);
    })();

    /*
        ----------------------------------------------------------------
        Prevent right click (pattern from lote4kids): block the context
        menu and show a red "content protected" toast
        ----------------------------------------------------------------
    */

    $(document).on('contextmenu', function (e) {
        e.preventDefault();

        var duration = 5000;
        var toastId = 'global-context-toast';
        var $toastWrap = $('._toast');
        var $toastItem = $toastWrap.find('._toast-item[data-toast-id="' + toastId + '"]');

        if ($toastItem.length) {
            $toastItem.stop(true, true).removeClass('counting-down').show();
        } else {
            $toastItem = $(
                '<div class="_toast-item error" data-toast-id="' + toastId + '">' +
                    '<i class="lni lni-xmark-circle"></i>' +
                    '<div>Content protected!<span>You are not allowed to copy content or view source.</span></div>' +
                '</div>'
            ).hide();
            $toastWrap.prepend($toastItem);
            $toastItem.fadeIn(250);
        }

        $toastItem.css('--duration', duration + 'ms');
        setTimeout(function () { $toastItem.addClass('counting-down'); }, 20);
        clearTimeout($toastItem.data('removeTimeout'));
        var removeTimeout = setTimeout(function () {
            $toastItem.fadeOut(250, function () { $(this).remove(); });
        }, duration);
        $toastItem.data('removeTimeout', removeTimeout);
    });

});
