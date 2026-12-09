jQuery(function ($) {


    /*
        ----------------------------------------------------------------
        Library / school search filter
        (mirrors the LOTE4Kids homepage library search)
        ----------------------------------------------------------------
    */

    const SEARCH_PLACEHOLDER = 'Start typing your school or library';

    let activeSugIndex = -1;

    /* ----------------------------------------------------------------
        Lazy-load the full library list via AJAX after the page has
        loaded (or on the first real interaction), instead of rendering
        every library inline — keeps the initial page load light. The
        input shows a readonly "Loading..." state until the list arrives.
       ---------------------------------------------------------------- */
    let libListLoaded = false;
    let libListLoading = false;

    function clearLibLoadingState() {
        $('#lib-search')
            .prop('readonly', false)
            .attr('placeholder', SEARCH_PLACEHOLDER)
            .closest('.home-content__search-field')
            .removeClass('is-loading');
    }

    function ensureLibListLoaded(opts) {
        if (libListLoaded || libListLoading) return;
        libListLoading = true;

        // autoLoad = fired automatically on page load (opts.auto), as opposed
        // to a real user gesture (where opts is the jQuery event object).
        var autoLoad = !!(opts && opts.auto === true);

        let ajaxUrl = (window.ebo_ajax && ebo_ajax.url) ? ebo_ajax.url : '/wp-admin/admin-ajax.php';

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: { action: 'ebo_getLibrariesJSON' },
            success: function (response) {
                let list = Array.isArray(response) ? response : [];
                let $libList = $('#lib-list').empty();
                list.forEach(function (l) {
                    if (!l.title) return;
                    $('<li>').attr('data-url', l.url).text(l.title).appendTo($libList);
                });
                libListLoaded = true;
            },
            complete: function () {
                libListLoading = false;
                // unlock the field whether the request succeeded or errored
                clearLibLoadingState();
                let $input = $('#lib-search');
                // only steal focus on a real gesture, or on desktop — never on
                // mobile auto-load (would pop the keyboard unprompted)
                if (!autoLoad || window.innerWidth > 1000) { $input.trigger('focus'); }
                $input.trigger('keyup');
            }
        });
    }

    // trigger on a real user gesture (NOT focus, to avoid double-loading)
    $('#lib-search').on('mousedown touchstart keydown', ensureLibListLoaded);

    // block typing/paste while the request is in flight (field is also readonly)
    $('#lib-search').on('keydown keypress paste', function (e) {
        if (libListLoading) { e.preventDefault(); e.stopImmediatePropagation(); }
    });

    // auto-load once the page has fully loaded
    function autoLoadLibList() { ensureLibListLoaded({ auto: true }); }
    if (document.readyState === 'complete') {
        autoLoadLibList();
    } else {
        $(window).on('load', autoLoadLibList);
    }

    /* ----------------------------------------------------------------
        Filtering + selection
       ---------------------------------------------------------------- */

    // keep the combobox's aria-expanded in sync with the dropdown's real state
    function setSugExpanded(isOpen) {
        $('#lib-search').attr('aria-expanded', isOpen ? 'true' : 'false');
    }

    function updateActiveSug(items) {
        items.removeClass('is-active');
        if (activeSugIndex >= 0 && activeSugIndex < items.length) {
            items.eq(activeSugIndex).addClass('is-active');
        }
    }

    function selectSuggestion($item) {
        $('#lib-search').val($item.text());
        $('.search-btn').attr('href', $item.attr('data-url'));
        $('#suggestions').empty();
        setSugExpanded(false);
        activeSugIndex = -1;
    }

    // filter the loaded #lib-list into the #suggestions dropdown as the user types
    $('#lib-search').on('keyup', function (e) {
        // let TAB / ENTER / arrow keys be handled by keydown only
        if ([9, 13, 38, 40].includes(e.keyCode)) return;

        $('.search-txt').removeClass('not-found');
        $('.search-btn').attr('href', '');
        activeSugIndex = -1;

        let q = $(this).val().toLowerCase().trim();
        let $sug = $('#suggestions');
        $sug.empty();
        setSugExpanded(false);

        if (q.length < 3) return;

        $('#lib-list li').each(function () {
            let text = $(this).text();
            let url = $(this).attr('data-url');
            if (text.toLowerCase().indexOf(q) > -1) {
                $sug.append('<li role="option" data-url="' + url + '">' + text + '</li>');
            }
        });

        setSugExpanded($sug.children().length > 0);
    });

    // keyboard navigation of the suggestions + enter to go
    $('#lib-search').on('keydown', function (e) {
        if (libListLoading) return; // ignore nav while the list is still loading
        let $items = $('#suggestions li');

        // handle Enter regardless of whether suggestions are open
        if (e.keyCode === 13) {
            e.preventDefault();
            if (activeSugIndex >= 0 && $items.length) {
                selectSuggestion($items.eq(activeSugIndex));
            } else {
                let href = $('.search-btn').attr('href');
                if (href) {
                    window.location.href = href;
                } else {
                    $('.search-txt').addClass('not-found');
                }
            }
            return;
        }

        if (!$items.length) return;

        // TAB or Arrow Down — move forward
        if (e.keyCode === 9 || e.keyCode === 40) {
            e.preventDefault();
            activeSugIndex = (activeSugIndex + 1) % $items.length;
            updateActiveSug($items);

        // Arrow Up — move backward
        } else if (e.keyCode === 38) {
            e.preventDefault();
            activeSugIndex = (activeSugIndex - 1 + $items.length) % $items.length;
            updateActiveSug($items);
        }
    });

    // click a suggestion to fill the input + set the button target
    $(document).on('click', '#suggestions li', function () {
        selectSuggestion($(this));
    });

    // the Login button acts as "Go" — navigate to the selected library
    $('.search-btn').on('click', function (e) {
        e.preventDefault();
        if ($('.search-btn').attr('href') == '') {
            $('.search-txt').addClass('not-found');
            $('#lib-search').focus();
        } else {
            window.location.href = $('.search-btn').attr('href');
        }
    });

});
