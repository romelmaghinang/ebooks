/**
 * ERA Books Online — Learning Journey
 * Ported from v2erabooksonline's assets/js/learning-journey.js. Only the
 * ajax action names/localized var name changed (era_lj_* -> ebo_lj_*) and
 * loadStage() gained a raw-embed-HTML branch (stage_3_presentation can be
 * "Embedded", which has no URL to put in an iframe src, just like
 * single-book.php's embed_code rendering).
 *
 * Handles:
 *   - Level tab filtering on the grid (if a .lj-filter-bar is present)
 *   - Search filtering (if #lj-search is present)
 *   - Card click → journey detail view (with lock check)
 *   - Stage navigation (lock/unlock/complete)
 *   - Auto completion detection via iframe DOM polling + postMessage
 *   - Manual "Mark Complete" button (for content with no reliable auto-detect)
 *   - Lock modal + unlock-anyway flow
 *   - Back-to-grid navigation
 */
jQuery(function ($) {

    if (typeof ebo_lj_vars === 'undefined') return;

    var ajaxUrl = ebo_lj_vars.ajaxUrl;
    var nonce   = ebo_lj_vars.nonce;
    var region  = ebo_lj_vars.region;
    // US and AU both use the sitewide yellow congrats buttons now (US used to
    // get a distinct orange — see .lj-congrats__btn-orange in learning-journey.css,
    // kept around in case that split is ever wanted back).
    var congratsPrimaryBtnClass = 'lj-congrats__btn-primary';

    // ── State ──────────────────────────────────────────────────────────────
    var currentPostId   = null;
    var currentLevel    = null;
    var currentTitle    = null;
    var currentStage    = 1;
    var stagesDone      = { 1: false, 2: false, 3: false, 4: false };
    var stageContent    = {};   // { stage1: {...}, stage2: {...}, ... }
    var lockedPostId    = null; // set when lock modal is shown
    var journeyCompleted = false; // every book across every level done — swaps the congrats screen
    var latestProgress  = null; // most recent authoritative progress snapshot (from mark_stage/unlock) — used to re-sync the grid on return

    // Dev/testing convenience: force-enables Next Stage on whatever stage is
    // currently showing, regardless of type, so a tester can click through
    // the whole flow without actually finishing every activity/video/
    // flipbook. run this in the browser console at any point, on any stage:  eboLjTestAutoComplete()
    var testAutoComplete = false;
    window.eboLjTestAutoComplete = function () {
        testAutoComplete = true;
        updatePaginationButtons();
        console.log('[Learning Journey] test-auto-complete enabled — Next Stage is now unlocked on every stage.');
    };

    // Dev/testing convenience: Run in the console on stage 1 or 2:  eboLjRandomizeActivities()
    // (defaults to whichever stage is currently showing), or force one:
    // eboLjRandomizeActivities(2)
    var testCycleIndex = 0;
    window.eboLjRandomizeActivities = function (stageNum) {
        stageNum = stageNum || currentStage;
        if (!currentPostId) { console.log('[Learning Journey] open a book first.'); return; }
        if (stageNum !== 1 && stageNum !== 2) { console.log('[Learning Journey] only stage 1 or 2 have a pool to cycle.'); return; }

        testCycleIndex++;

        $.post(ajaxUrl, {
            action:           'ebo_lj_init_journey',
            nonce:            nonce,
            post_id:          currentPostId,
            level:            currentLevel,
            test_cycle_index: testCycleIndex,
        }, function (res) {
            if (!res.success) { console.log('[Learning Journey] cycle failed:', res); return; }
            stageContent = res.data.content;
            loadStage(stageNum);
            console.log('[Learning Journey] stage ' + stageNum + ' — pool item #' + testCycleIndex + ' (not saved to real progress).');
        });
    };

    // Dev/testing convenience: Stage 3's presentation (flipbook vs read along)
    // This forces it for the next load only, on a throwaway server-side
    // copy that's never saved, so you can flip between both without touching
    // real content. Run in the console on any stage of an open book:
    // eboLjTestStage3('flipbook')  or eboLjTestStage3('read_along')
    window.eboLjTestStage3 = function (presentation) {
        if (!currentPostId) { console.log('[Learning Journey] open a book first.'); return; }
        if (presentation !== 'flipbook' && presentation !== 'read_along') {
            console.log('[Learning Journey] pass \'flipbook\' or \'read_along\'.');
            return;
        }

        $.post(ajaxUrl, {
            action:                   'ebo_lj_init_journey',
            nonce:                    nonce,
            post_id:                  currentPostId,
            level:                    currentLevel,
            test_stage3_presentation: presentation,
        }, function (res) {
            if (!res.success) { console.log('[Learning Journey] failed:', res); return; }
            stageContent = res.data.content;
            loadStage(3);
            console.log('[Learning Journey] stage 3 forced to \'' + presentation + '\' (not saved to real progress).');
        });
    };

    // Dev/testing convenience: asks the server directly whether it thinks
    // the whole Journey (every level) is complete for the CURRENTLY OPEN
    // book, Run in the console while a book (any stage) is open: eboLjCheckCompletion()
    window.eboLjCheckCompletion = function () {
        if (!currentPostId) { console.log('[Learning Journey] open a book first.'); return; }

        $.post(ajaxUrl, {
            action:  'ebo_lj_init_journey',
            nonce:   nonce,
            post_id: currentPostId,
            level:   currentLevel,
        }, function (res) {
            if (!res.success) { console.log('[Learning Journey] failed:', res); return; }
            console.log('[Learning Journey] post_id:', currentPostId,
                '— journey_completed (server):', res.data.journey_completed,
                '— is_completed (this book):', res.data.is_completed);
            console.log('[Learning Journey] full response:', res);
        });
    };

    // ── Completion detection state ─────────────────────────────────────────
    var completionInterval  = null;
    var completionTriggered = false;

    // Auto-detected completion (quiz/activity/flipbook) leaves the result
    // screen up for a few seconds before navigating on its own — per PRD,
    var autoAdvanceTimer = null;

    // ── Vimeo player detection state ───────────────────────────────────────
    var vimeoInterval = null;

    // ── Iframe auto-resize state ───────────────────────────────────────────
    var resizeInterval = null;

    // CSS selectors that indicate activity/quiz completion
    var COMPLETION_SELECTORS = [
        '.endText',
        '.puzzleSquare.complete',
        '.gameOverScreen.show',
        '#memory--end-game-modal.show',
        'html.gameOver'
    ];

    // Text patterns that indicate completion
    var COMPLETION_TEXT_RE = [
        /\d+\s*wins?/i,
        /\d+\s*right/i,
        /\d+\s*correct/i,
        /no chances left/i
    ];

    // ── DOM refs ───────────────────────────────────────────────────────────
    var $gridView     = $('#lj-grid-view');
    var $journeyView  = $('#lj-journey-view');
    var $loading      = $('#lj-loading');
    var $contentPanel = $('#lj-content-panel');
    // (Mark-Complete button removed — the Next Stage button now both completes
    // the current stage and advances; see updatePaginationButtons + $btnNext.)
    var $congrats     = $('#lj-congratulations');
    var $stageContent = $('#lj-stage-content');
    var $lockModal    = $('#lj-lock-modal');
    var $journeyTitle = $('#lj-journey-title');
    var $journeyLevel = $('#lj-journey-level');
    var $pagination   = $('#lj-pagination');
    var $btnPrev      = $('#lj-btn-prev');
    var $btnNext      = $('#lj-btn-next');

    /* ─────────────────────────────────────────────────────────────────────────
       GRID — Level tab filter
    ─────────────────────────────────────────────────────────────────────────── */

    $(document).on('click', '.lj-filter-bar .level-tab', function () {
        $('.lj-filter-bar .level-tab').removeClass('active');
        $(this).addClass('active');

        var filterLevel = $(this).data('level') || '';
        applyGridFilter(filterLevel, $('#lj-search').val().toLowerCase().trim());
    });

    /* ─────────────────────────────────────────────────────────────────────────
       LEVELS OVERVIEW — click a signpost to scroll down to that level's row
    ─────────────────────────────────────────────────────────────────────────── */

    $(document).on('click', '.lj-levels-row__item', function () {
        var level = String($(this).data('level'));

        // if we're inside a journey, return to the levels/grid view first so the
        // signpost's target level group is visible to scroll to
        if ($journeyView.is(':visible')) {
            closeJourney();
        }

        // Trail map (#ljm-root) centers the viewport itself for this click —
        // scrollIntoView() raced it (confirmed live). Classic grid unaffected.
        if (document.getElementById('ljm-root')) { return; }

        var group = document.querySelector('.lj-level-group[data-level="' + level + '"]');
        if (group) group.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    // keyboard: Enter / Space activates the focused signpost
    $(document).on('keydown', '.lj-levels-row__item', function (e) {
        if (e.key === 'Enter' || e.key === ' ' || e.which === 13 || e.which === 32) {
            e.preventDefault();
            $(this).trigger('click');
        }
    });

    /* ─────────────────────────────────────────────────────────────────────────
       GRID — Search filter
    ─────────────────────────────────────────────────────────────────────────── */

    $(document).on('input', '#lj-search', function () {
        var term        = $(this).val().toLowerCase().trim();
        var activeLevel = $('.lj-filter-bar .level-tab.active').data('level') || '';
        applyGridFilter(activeLevel, term);
    });

    function applyGridFilter(filterLevel, searchTerm) {
        $('.lj-level-group').each(function () {
            var $group = $(this);
            var level  = $group.data('level');
            var levelMatch = !filterLevel || level === filterLevel;

            var visibleCards = 0;
            $group.find('.lj-card').each(function () {
                var title = ($(this).data('title') || '').toLowerCase();
                var show  = levelMatch && (!searchTerm || title.indexOf(searchTerm) !== -1);
                $(this).toggle(show);
                if (show) visibleCards++;
            });

            $group.toggle(visibleCards > 0);
        });
    }

    /* ─────────────────────────────────────────────────────────────────────────
       GRID — Card / button click
    ─────────────────────────────────────────────────────────────────────────── */

    $(document).on('click', '.lj-card__btn', function (e) {
        e.stopPropagation();
        openCard($(this).closest('.lj-card'), e);
    });

    $(document).on('click', '.lj-card', function (e) {
        openCard($(this), e);
    });

    /**
     * Real (trusted) clicks on an unlocked card fire a cancelable
     * 'ebo_lj_open' event first — same extension-point pattern as
     * autoAdvanceTo() below — so the trail map can walk the player there
     * before it actually opens.
     */
    function openCard($card, e) {
        // Read the live attribute, not jQuery's .data() cache, which keeps
        // returning a stale value after setCardState() updates it via .attr().
        var locked = $card.attr('data-locked') === 'true';
        if (locked || !(e.originalEvent && e.originalEvent.isTrusted)) {
            handleCardClick($card);
            return;
        }
        var openEvent = new CustomEvent('ebo_lj_open', { detail: { card: $card[0] }, cancelable: true });
        if (!window.dispatchEvent(openEvent)) return; // something took over (the trail map's walk)
        handleCardClick($card);
    }

    function handleCardClick($card) {
        // See openCard()'s comment — read the live attribute, not .data()'s cache.
        var locked = $card.attr('data-locked') === 'true';

        if (locked) {
            lockedPostId = $card.data('post-id');
            showLockModal();
            return;
        }

        openJourney(
            $card.data('post-id'),
            $card.data('level'),
            $card.data('title'),
            $card.data('slug')
        );
    }

    /* ─────────────────────────────────────────────────────────────────────────
       JOURNEY VIEW — Open / close
    ─────────────────────────────────────────────────────────────────────────── */

    // highlight the matching signpost in the levels-overview row (pass null to clear).
    // matches on data-level rather than a built selector to avoid escaping issues.
    function highlightLevel(level) {
        var $items = $('.lj-levels-row__item').removeClass('is-active');
        if (level === null || typeof level === 'undefined' || level === '') return;
        $items.filter(function () {
            return String($(this).data('level')) === String(level);
        }).addClass('is-active');
    }

    function openJourney(postId, level, title, slug, fromHistory) {
        currentPostId = postId;
        currentLevel  = level;
        currentTitle  = title;

        $journeyTitle.text(levelLabel(level) + ': ' + title);
        $journeyLevel.text(levelLabel(level));

        highlightLevel(level); // mark this book's level in the levels-overview row

        $gridView.hide();
        $journeyView.show();
        $('body').addClass('lj-in-stage'); // the trail-map page hides its collections rail inside a stage (learning-journey-map.css)
        $('html, body').scrollTop(0);

        // Update the browser URL to /page-slug/book-slug/
        if (!fromHistory && slug) {
            var basePath = '/' + (ebo_lj_vars.category_slug || '').replace(/^\/|\/$/g, '');
            history.pushState(
                { type: 'journey', postId: postId, level: level, title: title, slug: slug },
                title,
                basePath + '/' + encodeURIComponent(slug) + '/'
            );
        }

        loadJourneyData(postId);
    }

    function closeJourney(fromHistory) {
        $journeyView.hide();
        $gridView.show();
        $('body').removeClass('lj-in-stage');
        highlightLevel(null); // clear the levels-overview highlight on the way back
        applyGridProgress(latestProgress); // reflect any progress made this visit on the cards
        resetJourneyState();

        // Restore the base LJ page URL
        if (!fromHistory) {
            var basePath = '/' + (ebo_lj_vars.category_slug || '').replace(/^\/|\/$/g, '') + '/';
            history.pushState({ type: 'grid' }, document.title, basePath);
        }
    }

    function resetJourneyState() {
        stopCompletionDetector();
        stopVimeoDetector();
        stopResizeObserver();
        completionTriggered = false;

        currentPostId    = null;
        currentLevel     = null;
        currentStage     = 1;
        stagesDone       = { 1: false, 2: false, 3: false, 4: false };
        stageContent     = {};
        journeyCompleted = false;
        $contentPanel.empty();
        $pagination.hide();
        $congrats.hide();
        $stageContent.css('max-width', '').show();
        resetStageBtns();
    }

    /* ─────────────────────────────────────────────────────────────────────────
       AJAX — Load journey data (init record + stage content)
    ─────────────────────────────────────────────────────────────────────────── */

    function loadJourneyData(postId) {
        showLoading(true);

        $.post(ajaxUrl, {
            action:  'ebo_lj_init_journey',
            nonce:   nonce,
            post_id: postId,
            level:   currentLevel,
        }, function (res) {
            showLoading(false);

            if (!res.success) {
                $contentPanel.html('<p class="no-books-msg">Unable to load this journey.</p>');
                return;
            }

            stageContent     = res.data.content;
            stagesDone       = res.data.stages_done || { 1: false, 2: false, 3: false, 4: false };
            journeyCompleted = !!res.data.journey_completed;

            renderStageButtons();

            // Resume at the stage the reader is actually up to — the first stage
            // that isn't done yet (e.g. Stage 1 complete → open on Stage 2). Falls
            // back to Stage 1 for a brand-new book, and for a fully-completed book
            // (all stages done) so it reopens at the start for review.
            var resumeStage = 1;
            for (var s = 1; s <= 4; s++) {
                if (!stagesDone[s]) { resumeStage = s; break; }
            }
            loadStage(resumeStage);
        }).fail(function () {
            showLoading(false);
            $contentPanel.html('<p class="no-books-msg">Failed to connect. Please try again.</p>');
        });
    }

    /* ─────────────────────────────────────────────────────────────────────────
       STAGE — Render nav buttons
    ─────────────────────────────────────────────────────────────────────────── */

    function renderStageButtons() {
        for (var s = 1; s <= 4; s++) {
            var $btn = $('.lj-stage-btn[data-stage="' + s + '"]');
            $btn.removeClass('locked unlocked completed active-stage');

            if (stagesDone[s]) {
                $btn.addClass('completed unlocked');
            } else if (s === 1 || stagesDone[s - 1]) {
                $btn.addClass('unlocked');
            } else {
                $btn.addClass('locked');
            }
        }

        var $completeBtn = $('.lj-complete-stage');
        $completeBtn.removeClass('locked unlocked completed');
        var allDone = !!(stagesDone[1] && stagesDone[2] && stagesDone[3] && stagesDone[4]);
        $completeBtn.toggleClass('completed', allDone).toggleClass('locked', !allDone);

        // Arrow states driven by CSS via .lj-stages data-done-* attribute
        var $stages = $('.lj-stages');
        for (var a = 1; a <= 4; a++) {
            $stages.toggleClass('stage-' + a + '-completed', !!stagesDone[a]);
        }
    }

    /* ─────────────────────────────────────────────────────────────────────────
       CONGRATS — swap heading/buttons depending on whether this was just the
       current book (next Journey unlocked) or the very last book across
       every level (whole thing done — offers Restart instead of Next)
    ─────────────────────────────────────────────────────────────────────────── */

    function showCongrats() {
        $pagination.hide();
        $stageContent.hide();

        // highlight the "Completed" stage button while the congrats card shows
        // (mirrors loadStage()'s active-stage highlight for stages 1–4)
        $('.lj-stage-btn').removeClass('active-stage');
        $('.lj-complete-stage').addClass('active-stage');

        var $actions  = $('.lj-congrats__actions');
        var $backGrid = $('#lj-back-grid');

        if (journeyCompleted) {
            $('#lj-congrats-heading').html('Congratulations!<br>You&rsquo;ve completed<br>all the Journeys!');
            $('#lj-congrats-subtext').show();
            $('#lj-next-journey').hide();
            $('#lj-restart-journey').show();
            // Restart + Close sit side by side as matching primary buttons here
            $actions.addClass('lj-congrats__actions--completed');
            $backGrid.text('Close')
                .removeClass('lj-congrats__btn-secondary lj-congrats__btn-primary lj-congrats__btn-orange')
                .addClass(congratsPrimaryBtnClass);
        } else {
            $('#lj-congrats-heading').html('Congratulations!<br>You&rsquo;ve unlocked<br>the next Journey!');
            $('#lj-congrats-subtext').hide();
            $('#lj-next-journey').show();
            $('#lj-restart-journey').hide();
            $actions.removeClass('lj-congrats__actions--completed');
            $backGrid.text('Back to Learning Journeys')
                .removeClass('lj-congrats__btn-primary lj-congrats__btn-orange')
                .addClass('lj-congrats__btn-secondary');
        }

        $congrats.show();
    }

    /* ─────────────────────────────────────────────────────────────────────────
       STAGE — Load a stage into the content panel
    ─────────────────────────────────────────────────────────────────────────── */

    function loadStage(stageNum) {
        currentStage = stageNum;
        stopCompletionDetector();
        stopVimeoDetector();
        stopFlipbookAutoplay();
        completionTriggered = false;

        // reset any content-fit width from the previous stage; autoResizeIframe()
        $stageContent.css('max-width', '');

        // reset the loading UI — covers navigating away from an iframe stage
        $loading.hide();
        $contentPanel.show();

        // Highlight active stage button
        $('.lj-stage-btn').removeClass('active-stage');
        $('.lj-stage-btn[data-stage="' + stageNum + '"]').addClass('active-stage');

        var key  = 'stage' + stageNum;
        var data = stageContent[key];

        if (!data) {
            $contentPanel.html('<p class="no-books-msg" style="padding:2rem;">Content for this stage is not set up yet.</p>');
            updatePaginationButtons();
            return;
        }

        if (stageNum === 5) {
            showCongrats();
            return;
        }

        // log the same web-activity the rest of the site logs when a reader opens
        // a stage — book/flipbook (1062), quiz (1060) or pre-reading activity
        // (1060) — tagged "Learning Journey"
        ljTrackWebActivity(stageNum, data);

        // Raw embed markup (currently Stage 4's Quiz row only) has no URL to
        // put in an iframe src — 
        if (data.embed) {
            $contentPanel.html(data.embed);
            // Finish/Next stays disabled until the quiz actually reports
            // completion via window.postMessage({action:'formSubmitted'}),
            updatePaginationButtons();
            return;
        }

        // Flipbook — a PDF isn't something you can just stick in an iframe
        //  it needs the SAME viewer single-book.php uses (pdf.js renders pages onto canvases, turn.js
        // wraps them). book.js's convertPDF()/convertToFlipbook() 
        if (data.type === 'flipbook' && data.pdf) {
            var rtlBtns = data.rtl ? (
                '<button id="flipbook-btn-rtl" data-tooltip="Right to Left"><i class="lni lni-direction-rtl"></i></button>' +
                '<button id="flipbook-btn-ltr" class="disabled" data-tooltip="Left to Right"><i class="lni lni-direction-ltr"></i></button>'
            ) : '';

            // book.js's autoplay resolves each page's narration by querying
            // '.flipbook-audio audio[data-page-number="N"]', 
            var fbAudioRows = Array.isArray(data.audio) ? data.audio : [];
            var fbAudioHtml = '';
            if (fbAudioRows.length) {
                fbAudioHtml = '<div class="flipbook-audio">';
                for (var ai = 0; ai < fbAudioRows.length; ai++) {
                    fbAudioHtml +=
                        '<audio controls="" controlslist="nodownload"' +
                            ' data-page-number="' + escHtml(fbAudioRows[ai].page) + '"' +
                            ' src="' + escHtml(fbAudioRows[ai].src) + '"></audio>';
                }
                fbAudioHtml += '</div>';
            }

            // same backdrop single-book.php applies inline to .flipbook-parent
            var fbBg     = ebo_lj_vars.flipbook_bg || '';
            var fbBgAttr = fbBg ? ' style="background-image: url(\'' + escHtml(fbBg) + '\')"' : '';

            var flipbookHtml =
                '<div class="flipbook-parent"' + fbBgAttr + '>' +
                    '<div class="flipbook-wrapper">' +
                        '<div class="flipbook-wrapper__loading"><div class="_loader"></div></div>' +
                        '<div id="flipbook-details"' +
                            ' data-pdf="' + escHtml(data.pdf) + '"' +
                            ' data-rtl="' + escHtml(data.rtl || '') + '"' +
                            ' data-layout="' + escHtml(data.layout || 'square') + '"' +
                            ' data-doublepage="' + (data.doublepage ? 'true' : 'false') + '"></div>' +
                        '<div id="flipbook"></div>' +
                    '</div>' +
                    '<div class="flipbook-controls">' +
                        '<button id="flipbook-btn-refresh" data-tooltip="Reset"><i class="lni lni-refresh-circle-1-clockwise"></i></button>' +
                        '<button id="flipbook-btn-autoplay" data-tooltip="Autoplay"><i class="lni lni-play"></i></button>' +
                        fbAudioHtml +
                        '<button id="flipbook-btn-prev" class="disabled" data-tooltip="Go To Previous Page"><i class="lni lni-arrow-left"></i></button>' +
                        '<button id="flipbook-btn-next" class="active" data-tooltip="Go To Next Page"><i class="lni lni-arrow-right"></i></button>' +
                        rtlBtns +
                        '<button id="flipbook-btn-fullscreen" data-tooltip="Maximize"><i class="lni lni-expand-arrow-1"></i></button>' +
                    '</div>' +
                '</div>';

            $contentPanel.html(flipbookHtml);

            // Next completes this stage, but only once the reader reaches the
            // last page — piggyback on turn.js's "turning" event (via book.js)
            // to enable Next then, instead of enabling it immediately.
            updatePaginationButtons();
            if (!stagesDone[stageNum]) { $btnNext.addClass('disabled'); }

            if (typeof convertPDF === 'function') {
                convertPDF(true).then(function () {
                    var fbDoublepage = !!data.doublepage;
                    var $fb = $('#flipbook');

                    // convertToFlipbook() (called at the end of convertPDF())
                    // sets up turn.js inside its own jQuery(fn) ready-callback
                    var tries = 0;
                    var waitForTurn = setInterval(function () {
                        tries++;
                        var ready = typeof $fb.turn('page') === 'number';
                        if (!ready && tries < 100) { return; } // keep polling, up to ~5s
                        clearInterval(waitForTurn);
                        if (!ready) {
                            // turn.js never reported a page — rather than leave Next
                            // permanently stuck disabled with no way to progress
                            console.warn('[Learning Journey] flipbook never finished initializing — enabling Next anyway.');
                            if (!stagesDone[stageNum]) { $btnNext.removeClass('disabled'); }
                            return;
                        }

                        // Reaching the last page only enabled Next locally before —
                        // nothing told the server, so the star/progress stayed
                        // stale until the reader also clicked Next Stage.
                        function markFlipbookComplete() {
                            if (stagesDone[stageNum]) return;
                            stagesDone[stageNum] = true;
                            persistStageComplete(stageNum);
                        }

                        $fb.on('turning', function (event, page) {
                            if (stagesDone[stageNum]) return; // already complete — Next stays enabled
                            var totalPages = fbDoublepage ? (parseInt($(this).turn('pages'), 10) - 1) : $(this).turn('pages');
                            var reachedEnd = page === totalPages;
                            $btnNext.toggleClass('disabled', !reachedEnd);
                            if (reachedEnd) { markFlipbookComplete(); }
                        });

                        // covers a book that opens already on its only/last page
                        if (!stagesDone[stageNum]) {
                            var totalPages = fbDoublepage ? (parseInt($fb.turn('pages'), 10) - 1) : $fb.turn('pages');
                            var alreadyAtEnd = $fb.turn('page') === totalPages;
                            $btnNext.toggleClass('disabled', !alreadyAtEnd);
                            if (alreadyAtEnd) { markFlipbookComplete(); }
                        }
                    }, 50);
                }).catch(function (err) {
                    // PDF failed to load entirely — same fail-open reasoning as above
                    console.warn('[Learning Journey] flipbook failed to load — enabling Next anyway.', err);
                    if (!stagesDone[stageNum]) { $btnNext.removeClass('disabled'); }
                });
            }

            return;
        }

        // Detect Vimeo by URL — covers data.type='vimeo' AND data.type='activity' with a Vimeo link
        var isVimeo = !!(data.url && /(?:player\.)?vimeo\.com/i.test(data.url));

        var html = '';

        if (data.url) {
            var iframeSrc;
            if (isVimeo) {
                // Normalize to player.vimeo.com so the Vimeo SDK can attach
                iframeSrc = normalizeVimeoUrl(data.url);
            } else {
                // Append ?ebolj=1 to signal the activity it is inside THIS (revamped) site's
                // Learning Journey — deliberately distinct from the legacy site's own "lj=1"
                // flag, so a games-side fix scoped to this flag can't affect the legacy site
                iframeSrc = data.url + (data.url.indexOf('?') !== -1 ? '&' : '?') + 'ebolj=1';
            }
            html = '<iframe id="lj-active-iframe" class="lj-iframe--loading" src="' + escUrl(iframeSrc) + '" allowfullscreen></iframe>';
        } else {
            html = '<p class="no-books-msg" style="padding:2rem;">Content for this stage is not available.</p>';
        }

        $contentPanel.html(html);

        var $iframe = $contentPanel.find('#lj-active-iframe');
        if ($iframe.length) {
            // Show the loading spinner (and hide the not-yet-ready panel) until
            // the iframe fires 'load'. C
            $loading.show();
            $contentPanel.hide();

            $iframe.on('load', function () {
                $loading.hide();
                $contentPanel.show();
                $(this).removeClass('lj-iframe--loading');
                autoResizeIframe(this);
                startResizeObserver(this);
            });
        }

        // Completion is automatic via postMessage or DOM polling — Next stays
        // disabled (updatePaginationButtons) until the completion signal fires.
        updatePaginationButtons();

        if (!stagesDone[stageNum] && stageNum >= 1 && stageNum <= 4) {
            if (isVimeo) {
                // Poll for iframe then attach Vimeo SDK
                startVimeoDetector(stageNum);
            } else {
                startCompletionDetector();
            }
        }
    }

    /* ─────────────────────────────────────────────────────────────────────────
       STAGE — Navigate via stage nav buttons
    ─────────────────────────────────────────────────────────────────────────── */

    $(document).on('click', '.lj-stage-btn', function () {
        var $btn  = $(this);
        var stage = parseInt($btn.data('stage') || 0);

        if (!stage) return;
        if ($btn.hasClass('locked')) return;

        if (stage === 5) {
            showCongrats();
            return;
        }

        $stageContent.show();
        $congrats.hide();
        loadStage(stage);
    });

    /* ─────────────────────────────────────────────────────────────────────────
       STAGE — Prev / Next pagination buttons
    ─────────────────────────────────────────────────────────────────────────── */

    $btnPrev.on('click', function () {
        if (currentStage > 1) {
            $stageContent.show();
            $congrats.hide();
            loadStage(currentStage - 1);
        }
    });

    $btnNext.on('click', function () {
        if ($(this).hasClass('disabled')) return;

        // Manual stages (flipbook / embed) aren't persisted yet, so Next both
        // marks the stage complete and advances. markStageComplete() moves to
        // the next stage — or shows the congrats screen on the last stage
        if (!stagesDone[currentStage]) {
            if (!currentPostId) return;
            var $btn = $(this).addClass('disabled');
            markStageComplete(currentStage, function () {
                $btn.removeClass('disabled'); // restore on failure so the user can retry
            });
            return;
        }

        // Already complete → just navigate (last stage finishes to congrats).
        // Cancel any pending auto-advance timer so it can't fire again later
        // against whatever stage/post is current by then.
        clearTimeout(autoAdvanceTimer);
        autoAdvanceTimer = null;
        if (currentStage < 4) {
            loadStage(currentStage + 1);
        } else {
            showCongrats();
        }
    });

    /* ─────────────────────────────────────────────────────────────────────────
       PAGINATION — show/hide prev & next arrows based on stage + completion
    ─────────────────────────────────────────────────────────────────────────── */

    function updatePaginationButtons() {
        var showPrev    = currentStage > 1;
        var stageDone   = !!stagesDone[currentStage];
        // Next now appears on every content stage (1–4). On the last stage it
        // finishes the journey (→ congrats) instead of advancing.
        var showNext    = currentStage >= 1 && currentStage <= 4;

        $btnPrev.toggle(showPrev);
        $btnNext.toggle(showNext).text(currentStage >= 4 ? 'Finish' : 'Next Stage');
        // Default Next to enabled only when the stage is already complete;
        $btnNext.toggleClass('disabled', !stageDone && !testAutoComplete);
        $pagination.toggle(showPrev || showNext);
    }

    /* ─────────────────────────────────────────────────────────────────────────
       COMPLETION — AJAX mark stage complete, then reveal nav arrows
    ─────────────────────────────────────────────────────────────────────────── */

    function markStageComplete(stageNum, onFail) {
        $.post(ajaxUrl, {
            action:    'ebo_lj_mark_stage',
            nonce:     nonce,
            post_id:   currentPostId,
            stage_num: stageNum,
        }, function (res) {
            if (!res.success) {
                console.error('ebo_lj_mark_stage rejected:', res);
                if (onFail) onFail();
                return;
            }

            stagesDone[stageNum] = true;
            renderStageButtons();
            if (res.data.progress) { latestProgress = res.data.progress; }
            // Whether THIS book is the journey's actual last book, freshly
            // computed server-side — not a sticky "has the last book EVER
         
            journeyCompleted = !!res.data.journey_completed;

            if (stageNum >= 4) {
                showCongrats();
            } else {
                loadStage(stageNum + 1);
            }
        }).fail(function (xhr) {
            console.error('ebo_lj_mark_stage request failed:', xhr.status, xhr.responseText);
            if (onFail) onFail();
        });
    }

    /* ─────────────────────────────────────────────────────────────────────────
       VIMEO — URL normalizer + iframe poller + SDK attachment
    ─────────────────────────────────────────────────────────────────────────── */

    function normalizeVimeoUrl(url) {
        if (!url) return url;
        // Already a player.vimeo.com URL — use as-is
        if (/player\.vimeo\.com/i.test(url)) return url;
        // Single video: vimeo.com/12345678, vimeo.com/video/12345678,
        // or vimeo.com/12345678/{privacy_hash} for unlisted/private videos —
        // the hash MUST be forwarded as ?h= or the player refuses to play
        var videoMatch = url.match(/vimeo\.com\/(?:video\/)?(\d+)(?:\/([a-z0-9]+))?/i);
        if (videoMatch) {
            return 'https://player.vimeo.com/video/' + videoMatch[1] + (videoMatch[2] ? '?h=' + videoMatch[2] : '');
        }
        // Showcase: vimeo.com/showcase/12345678
        var showcaseMatch = url.match(/vimeo\.com\/showcase\/(\d+)/i);
        if (showcaseMatch) return 'https://player.vimeo.com/album/' + showcaseMatch[1];
        return url;
    }

    function startVimeoDetector(stageNum) {
        stopVimeoDetector();
        var capturedStage = stageNum;
        vimeoInterval = setInterval(function () {
            var iframe = document.getElementById('lj-active-iframe');
            if (!iframe) return;
            if (typeof Vimeo === 'undefined') return;
            clearInterval(vimeoInterval);
            vimeoInterval = null;
            try {
                var player = new Vimeo.Player(iframe);
                player.on('ended', function () {
                    if (completionTriggered || stagesDone[capturedStage] || currentStage !== capturedStage) return;
                    completionTriggered = true;
                    stopCompletionDetector();
                    // Immediately enable Next Stage button — before AJAX
                    stagesDone[capturedStage] = true;
                    renderStageButtons();
                    updatePaginationButtons();
                    persistStageComplete(capturedStage);
                });
            } catch (e) {
                // SDK could not attach — no completion signal available
            }
        }, 500);
    }

    function stopVimeoDetector() {
        if (vimeoInterval) {
            clearInterval(vimeoInterval);
            vimeoInterval = null;
        }
    }

    /* ─────────────────────────────────────────────────────────────────────────
       COMPLETION — Persist stage to DB only, no auto-advance (Vimeo flow)
       Used after the Next Stage button has already been enabled client-side.
    ─────────────────────────────────────────────────────────────────────────── */

    function persistStageComplete(stageNum) {
        $.post(ajaxUrl, {
            action:    'ebo_lj_mark_stage',
            nonce:     nonce,
            post_id:   currentPostId,
            stage_num: stageNum,
        }, function (res) {
            if (!res.success) return;
            // Re-render nav buttons now that DB confirms completion
            renderStageButtons();
            if (res.data.progress) { latestProgress = res.data.progress; }
            journeyCompleted = !!res.data.journey_completed;
            // No loadStage()/showCongrats() call — user must click Next
            // Stage/Finish themselves to advance, even on stage 4.
        });
    }

    /* ─────────────────────────────────────────────────────────────────────────
       COMPLETION — DOM polling detector
       Checks iframe DOM every 2s for completion indicators.
       Fires window.postMessage({ action: 'enableButton' }) when detected,
       which the message listener below picks up to trigger markStageComplete.
    ─────────────────────────────────────────────────────────────────────────── */

    function startCompletionDetector() {
        stopCompletionDetector();

        completionInterval = setInterval(function () {
            if (completionTriggered) {
                stopCompletionDetector();
                return;
            }

            var iframe = document.getElementById('lj-active-iframe');
            if (!iframe) return;

            try {
                var doc = iframe.contentDocument || iframe.contentWindow.document;
                if (!doc || !doc.body) return;

                // Check completion CSS selectors
                for (var i = 0; i < COMPLETION_SELECTORS.length; i++) {
                    if (doc.querySelector(COMPLETION_SELECTORS[i])) {
                        window.postMessage({ action: 'enableButton' }, '*');
                        return;
                    }
                }

                // Check completion text patterns in body
                var bodyText = doc.body.innerText || doc.body.textContent || '';
                for (var j = 0; j < COMPLETION_TEXT_RE.length; j++) {
                    if (COMPLETION_TEXT_RE[j].test(bodyText)) {
                        window.postMessage({ action: 'enableButton' }, '*');
                        return;
                    }
                }
            } catch (e) {
                // Cross-origin iframe — rely on postMessage from the activity itself
            }
        }, 2000);
    }

    function stopCompletionDetector() {
        if (completionInterval) {
            clearInterval(completionInterval);
            completionInterval = null;
        }
    }

    /* ─────────────────────────────────────────────────────────────────────────
       IFRAME — Auto-resize to fit content height
       Works for same-origin iframes; silently ignores cross-origin errors.
    ─────────────────────────────────────────────────────────────────────────── */

    function autoResizeIframe(iframe) {
        try {
            var doc = iframe.contentDocument || iframe.contentWindow.document;
            if (!doc || !doc.body) return;
            var h = Math.max(
                doc.body.scrollHeight,
                doc.body.offsetHeight,
                doc.documentElement.scrollHeight,
                doc.documentElement.offsetHeight
            );
            var w = Math.max(doc.body.scrollWidth, doc.documentElement.scrollWidth);
            if (w > 100) {
                iframe.style.width = w + 'px';
                // shrink the white panel to hug the content (+ #lj-content-panel's
                // 1rem horizontal padding on each side). max-width:100% in CSS
                // keeps it from ever exceeding the container.
                var padX = parseFloat($contentPanel.css('padding-left')) + parseFloat($contentPanel.css('padding-right'));
                $stageContent.css('max-width', (w + (padX || 32)) + 'px');
            }
        } catch (e) {
            // Cross-origin — CSS fallback width/height applies
        }
    }

    var resizeIframeEl = null;
    var windowResizeTimer = null;

    function startResizeObserver(iframe) {
        stopResizeObserver();
        resizeIframeEl = iframe;
        resizeInterval = setInterval(function () {
            autoResizeIframe(iframe);
        }, 800);
    }

    function stopResizeObserver() {
        if (resizeInterval) {
            clearInterval(resizeInterval);
            resizeInterval = null;
        }
        resizeIframeEl = null;
    }

    // Browser zoom / window resize: autoResizeIframe() can only ever measure a
    // width >= the iframe's current width, so values from the previous zoom level
    // stick (Safari left the panel shifted right after zooming back to 100%).
    // Clear the stale inline sizes and re-measure from a clean state.
    $(window).on('resize', function () {
        clearTimeout(windowResizeTimer);
        windowResizeTimer = setTimeout(function () {
            if (!resizeIframeEl) return;
            resizeIframeEl.style.width = '';
            $stageContent.css('max-width', '');
            autoResizeIframe(resizeIframeEl);
        }, 150);
    });

    /* ─────────────────────────────────────────────────────────────────────────
       COMPLETION — postMessage listener
    ─────────────────────────────────────────────────────────────────────────── */

    window.addEventListener('message', function (e) {
        if (!e.data || !currentPostId || !currentStage) return;

        // Only trust a completion signal from an iframe actually inside the
        // current stage's content panel
        var trustedSource = false;
        $contentPanel.find('iframe').each(function () {
            if (e.source === this.contentWindow) { trustedSource = true; }
        });
        if (!trustedSource) return;

        var data   = (typeof e.data === 'object') ? e.data : {};
        var action = data.action || e.data;

        // Activity / quiz / flipbook completion signals — enable Next/Finish
        // right away (same optimistic pattern as the Vimeo 'ended' handler
        // just below)
        if (action === 'enableButton' || action === 'formSubmitted' || action === 'flipbookComplete') {
            if (stagesDone[currentStage] || completionTriggered) return;
            completionTriggered = true;
            stopCompletionDetector();
            stopVimeoDetector();
            stagesDone[currentStage] = true;
            renderStageButtons();
            updatePaginationButtons();
            persistStageComplete(currentStage);

            // Per PRD: after a few seconds on the result screen, move on
            // automatically even if the reader never clicks Finish/Next.
           
            var capturedStage  = currentStage;
            var capturedPostId = currentPostId;
            clearTimeout(autoAdvanceTimer);
            autoAdvanceTimer = setTimeout(function () {
                autoAdvanceTimer = null;
                if (currentStage !== capturedStage || currentPostId !== capturedPostId) return;
                if (capturedStage >= 4) {
                    showCongrats();
                } else {
                    loadStage(capturedStage + 1);
                }
            }, 5000);
            return;
        }

        // AIOVG-forwarded Vimeo ended event: {event: "ended"}
        if (data.event === 'ended') {
            if (stagesDone[currentStage] || completionTriggered) return;
            completionTriggered = true;
            stopCompletionDetector();
            stopVimeoDetector();
            // Immediately enable Next Stage button — before AJAX
            stagesDone[currentStage] = true;
            renderStageButtons();
            updatePaginationButtons();
            persistStageComplete(currentStage);
        }
    });

    /* ─────────────────────────────────────────────────────────────────────────
       CONGRATS — action buttons
    ─────────────────────────────────────────────────────────────────────────── */

    $(document).on('click', '#lj-next-journey', function () {
        // Finishing a book always unlocks exactly the next one in (level,
        // book_order) sequence — same level's next book, or the following
        // level's first 
        var $allCards    = $('.lj-card');
        var currentIndex = $allCards.filter('[data-post-id="' + currentPostId + '"]').first().index('.lj-card');
        var $nextCard    = (currentIndex === -1 || currentIndex + 1 >= $allCards.length)
            ? $allCards.first()
            : $allCards.eq(currentIndex + 1);

        closeJourney();
        autoAdvanceTo($nextCard, 200);
    });

    $(document).on('click', '#lj-back-grid', function () { closeJourney(); });

    $(document).on('click', '#lj-restart-journey', function () {
        // just navigates back to the first book of Level 1 — doesn't touch
        // progress/completed_books at all, same pattern as #lj-next-journey
        var $firstCard = $('.lj-level-group').first().find('.lj-card').first();

        closeJourney();
        autoAdvanceTo($firstCard, 200);
    });

    /**
     * Auto-navigate to $card after returning to the grid (used by "Start
     * next Journey now" and "Restart"), as a plain function call rather
     * than a real click — same as the direct calls this replaces.
     *
     * Fires a cancelable 'ebo_lj_advance' event first so something else
     * (the trail map's learning-journey-map.js) can take over the whole
     * transition instead — e.g. to visibly walk the player there before
     * opening it, which needs more than the fixed delay below to actually
     * be seen. Calling preventDefault() on that event is what signals "I've
     * got this"; with no listener (the plain grid view) nothing is
     * prevented and the original immediate-open behaviour is untouched.
     */
    function autoAdvanceTo($card, delay) {
        if (!$card.length) return;

        var advanceEvent = new CustomEvent('ebo_lj_advance', { detail: { card: $card[0] }, cancelable: true });
        var tookOver = !window.dispatchEvent(advanceEvent);
        if (tookOver) return;

        setTimeout(function () { handleCardClick($card); }, delay);
    }

    /* ─────────────────────────────────────────────────────────────────────────
       BACK BUTTON
    ─────────────────────────────────────────────────────────────────────────── */

    $(document).on('click', '#lj-back-btn', function () { closeJourney(); });

    /* ─────────────────────────────────────────────────────────────────────────
       BROWSER HISTORY — popstate (back/forward buttons)
    ─────────────────────────────────────────────────────────────────────────── */

    window.addEventListener('popstate', function (e) {
        var state = e.state || {};
        if (state.type === 'journey') {
            openJourney(state.postId, state.level, state.title, state.slug, true);
        } else {
            if (currentPostId) closeJourney(true);
        }
    });

    /* ─────────────────────────────────────────────────────────────────────────
       AUTO-OPEN FROM URL — restores journey on page refresh
       e.g. /learning-journey/the-bird-feeder/ → opens that book
    ─────────────────────────────────────────────────────────────────────────── */

    (function () {
        var bookSlug = ebo_lj_vars.lj_book_slug || '';
        if (bookSlug) {
            var $card = $('.lj-card[data-slug="' + bookSlug + '"]');
            if ($card.length) {
                // Replace current history entry so the book URL is the starting state
                history.replaceState(
                    { type: 'journey', postId: $card.data('post-id'), level: $card.data('level'), title: $card.data('title'), slug: bookSlug },
                    $card.data('title'),
                    window.location.href
                );
                handleCardClick($card);
            }
        } else {
            // Set initial grid state so popstate can detect navigation back to grid
            history.replaceState({ type: 'grid' }, document.title, window.location.href);
        }
    }());

    /* ─────────────────────────────────────────────────────────────────────────
       LOCK MODAL
    ─────────────────────────────────────────────────────────────────────────── */

    function showLockModal() {
        $lockModal.show();
        $('#lj-captcha-container').empty().hide();
        $('#lj-unlock-btn').show().prop('disabled', false).text('Unlock Anyway');
    }

    function hideLockModal() {
        $lockModal.hide();
        $('#lj-captcha-container').empty().hide();
        lockedPostId = null;
    }

    $(document).on('click', '.lj-modal__close, #lj-modal-overlay', function () {
        hideLockModal();
    });

    // hCaptcha global callbacks (must be on window so hCaptcha can call them)
    window.eboLjHcaptchaSuccess = function (token) {
        doUnlock(lockedPostId, token);
    };

    window.eboLjHcaptchaExpired = function () {
        $('#lj-captcha-container').empty().hide();
        $('#lj-unlock-btn').show().prop('disabled', false).text('Unlock Anyway');
    };

    function doUnlock(postId, token) {
        if (!postId) return;
        var $btn = $('#lj-unlock-btn');
        $btn.prop('disabled', true).text('Unlocking…');

        var data = {
            action:  'ebo_lj_unlock_recaptcha',
            nonce:   nonce,
            post_id: postId,
        };
        if (token) data['h-captcha-response'] = token;

        $.post(ajaxUrl, data, function (res) {
            if (!res.success) {
                $btn.prop('disabled', false).text('Unlock Anyway').show();
                $('#lj-captcha-container').empty().hide();
                return;
            }
            // Lets the trail map walk the player to this book once the
            // reload below re-renders 
            try { sessionStorage.setItem('ebo_lj_justUnlocked', String(postId)); } catch (err) {}
            location.reload();
        }).fail(function () {
            $btn.prop('disabled', false).text('Unlock Anyway').show();
        });
    }

    // Unlock-anyway — shows hCaptcha if available, else unlocks directly
    $(document).on('click', '#lj-unlock-btn', function () {
        if (!lockedPostId) return;

        var hcaptchaKey = ebo_lj_vars.hcaptchaKey || '';

        if (hcaptchaKey && typeof hcaptcha !== 'undefined') {
            $(this).hide();
            var $container = $('#lj-captcha-container').empty().show();
            hcaptcha.render($container[0], {
                sitekey:            hcaptchaKey,
                callback:           'eboLjHcaptchaSuccess',
                'expired-callback': 'eboLjHcaptchaExpired',
            });
            return;
        }

        // hCaptcha not available — unlock directly
        doUnlock(lockedPostId, null);
    });

    /* ─────────────────────────────────────────────────────────────────────────
       HELPERS
    ─────────────────────────────────────────────────────────────────────────── */

    function showLoading(show) {
        if (show) {
            $loading.show();
            $contentPanel.empty();
        } else {
            $loading.hide();
        }
    }

    /* ─────────────────────────────────────────────────────────────────────────
       WEB ACTIVITY — log the same events the rest of the site logs when a reader
       opens a stage: a book/flipbook (1062), the quiz (1060), or a pre-reading
       activity (1060). The title gets " - Learning Journey" appended so these
       are distinguishable in the activity log. Fire-and-forget via the shared
       ebo_addWebActivityViaAjax handler (barcode comes from the session). Logs
       on every stage access.
    ─────────────────────────────────────────────────────────────────────────── */

    function ljTrackWebActivity(stageNum, data) {
        if (!data) { return; }

        var titleLJ = (currentTitle || '') + ' - Learning Journey';
        var payload = null;

        if (data.type === 'quiz') {
            // quiz access → 1060 activity event (matches the single-book quiz log)
            payload = {
                action:         'ebo_addWebActivityViaAjax',
                alert_code:     '1060',
                activity_name:  'Quiz',
                activity_title: titleLJ,
                activity_type:  'Embedded',
            };
        } else if (data.type === 'flipbook' || (data.type === 'vimeo' && stageNum === 3)) {
            // book / flipbook access (incl. the Stage 3 read-along) → 1062 book-view event
            payload = {
                action:      'ebo_addWebActivityViaAjax',
                alert_code:  '1062',
                story_id:    data.book_id || currentPostId || '',
                story_title: titleLJ,
                type:        (data.type === 'flipbook') ? 'flipbook' : 'read_along',
            };
        } else {
            // pre-reading activities (Stages 1 & 2: games, videos, PDFs, …) → 1060
            // activity event (matches the single-book related-activities log)
            payload = {
                action:         'ebo_addWebActivityViaAjax',
                alert_code:     '1060',
                activity_name:  data.title || 'Activity',
                activity_title: titleLJ,
                activity_type:  data.type ? (data.type.charAt(0).toUpperCase() + data.type.slice(1)) : 'Activity',
            };
        }

        $.post(ajaxUrl, payload); // fire-and-forget
    }

    function resetStageBtns() {
        $('.lj-stage-btn').removeClass('unlocked completed active-stage').addClass('locked');
        $('.lj-stage-btn[data-stage="1"]').removeClass('locked').addClass('unlocked');
        $('.lj-stages').removeClass('stage-1-completed stage-2-completed stage-3-completed stage-4-completed');
    }

    function levelLabel(key) {
        var map = {
            'level_1':     'Level 1',
            'level_2':     'Level 2',
            'level_3':     'Level 3',
            'level_4_5':   'Level 4-5',
            'level_6_7':   'Level 6-7',
            'level_8_9':   'Level 8-9',
            'level_10_11': 'Level 10-11',
            'level_12_14': 'Level 12-14',
            'level_15_17': 'Level 15-17',
            'level_18_20': 'Level 18-20',
        };
        return map[key] || (key || '').replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
    }

    /**
     * Stop book.js's flipbook autoplay before a stage swap.
     *
     * Autoplay lives inside book.js's own closure and holds a setTimeout plus a
     * playing <audio>. Replacing the content panel rips #flipbook out of the DOM
     * without telling it, so the pending timer would fire against a dead
     * flipbook and the narration could carry on over the next stage. The button
     * is the only public handle on that state — clicking it while it's active
     * runs book.js's stopAutoplay(), which clears the timer, drops the
     * 'ended.autoplay' listeners and stops all audio.
     */
    function stopFlipbookAutoplay() {
        var $btn = $('#flipbook-btn-autoplay.active');
        if ($btn.length) { $btn.trigger('click'); }
    }

    function escHtml(str) {
        return String(str || '').replace(/[<>&"']/g, function (c) {
            return { '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function escUrl(url) {
        return url.replace(/[<>"']/g, function (c) {
            return { '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /* ─────────────────────────────────────────────────────────────────────────
       GRID — re-sync card states (progress dots, completed badge, locks) from
       an authoritative progress snapshot. Mirrors page-learning-journey.php's
       server-side render (ebo_lj_isBookUnlocked / progress dots), so returning
       to the grid after finishing stages reflects live progress without a full
       page reload. Cards are read in DOM order within each level group — the
       same order the unlock rules depend on.
    ─────────────────────────────────────────────────────────────────────────── */

    function applyGridProgress(pd) {
        if (!pd) return;

        var completed  = (pd.completed_books || []).map(Number);
        var recaptcha  = (pd.recaptcha_unlocked_books || []).map(Number);
        var inProgress = pd.in_progress || {};
        var isDone     = function (id) { return completed.indexOf(id) !== -1; };

        var $groups = $('#lj-grid-view .lj-level-group');

        // a level is unlocked if it's the first, or the previous level group's
        // LAST card (highest book_order — the "boss") is completed — not
        // every card in it (ebo_lj_isLevelUnlocked())
        var levelUnlocked = {};
        $groups.each(function (gi) {
            var lvl = String($(this).data('level'));
            if (gi === 0) { levelUnlocked[lvl] = true; return; }
            var $prevCards = $groups.eq(gi - 1).find('.lj-card');
            var lastId = $prevCards.length ? parseInt($prevCards.last().attr('data-post-id'), 10) : null;
            levelUnlocked[lvl] = (lastId === null) || isDone(lastId);
        });

        $groups.each(function () {
            var lvl    = String($(this).data('level'));
            var $cards = $(this).find('.lj-card');
            $cards.each(function (idx) {
                var $card = $(this);
                var id    = parseInt($card.attr('data-post-id'), 10);

                var unlocked;
                if (isDone(id) || recaptcha.indexOf(id) !== -1) {
                    unlocked = true;                       // completed / recaptcha-unlocked
                } else if (idx === 0) {
                    unlocked = !!levelUnlocked[lvl];       // first book of the level
                } else {
                    unlocked = isDone(parseInt($cards.eq(idx - 1).attr('data-post-id'), 10)); // prev book done
                }

                setCardState($card, unlocked, isDone(id), inProgress[String(id)]);
            });
        });
    }

    function setCardState($card, unlocked, completedBook, bucket) {
        // clear the mutually-exclusive state markers, then re-apply the right one
        $card.removeClass('is-locked is-open is-completed');
        var $cover = $card.find('.lj-card__cover');
        $cover.find('.lj-card__lock, .lj-card__complete-badge').remove();
        $card.find('.lj-card__progress-dots').remove();

        if (completedBook) {
            $card.addClass('is-completed').attr('data-locked', 'false');
            $cover.append('<div class="lj-card__complete-badge">&#10003;</div>');
            // finished book — show all four dots filled (kept alongside the badge)
            var doneDots = '<div class="lj-card__progress-dots" aria-label="Progress">';
            for (var d = 1; d <= 4; d++) { doneDots += '<span class="lj-card__dot done"></span>'; }
            doneDots += '</div>';
            $card.append(doneDots);
            refreshNodeStars($card, 5);
            return;
        }

        if (!unlocked) {
            $card.addClass('is-locked').attr('data-locked', 'true');
            if (ebo_lj_vars.lock_icon) {
                $cover.append('<div class="lj-card__lock"><img src="' + escUrl(ebo_lj_vars.lock_icon) + '" alt="Locked" loading="lazy" decoding="async" /></div>');
            }
            return;
        }

        // unlocked, not completed → open state + progress dots (dot s "done"
        // when s < current_stage, same as the PHP template)
        $card.addClass('is-open').attr('data-locked', 'false');
        var current = (bucket && parseInt(bucket.current_stage, 10)) || 1;
        var dots = '<div class="lj-card__progress-dots" aria-label="Progress">';
        for (var s = 1; s <= 4; s++) {
            dots += '<span class="lj-card__dot' + ((s < current) ? ' done' : '') + '"></span>';
        }
        dots += '</div>';
        $card.append(dots);
        // Same formula as learning-journey-map.js's buildStarsRow(): a stage
        // isn't "finished" until the NEXT one starts, so stage s counts as
        // done once current_stage has moved past it.
        refreshNodeStars($card, Math.max(0, Math.min(4, current - 1)));
    }

    /**
     * Trail map only: re-fills .ljm-node__stars so it updates live instead of
     * only on a page refresh. No-op on the classic grid (no such element).
     */
    function refreshNodeStars($card, filledCount) {
        var $stars = $card.find('.ljm-node__stars');
        if (!$stars.length) return;
        var filledStar   = '<svg viewBox="0 0 24 24"><polygon points="12,2 15,9 22,9.5 16.5,14 18.5,21 12,17 5.5,21 7.5,14 2,9.5 9,9" fill="#ffd166" stroke="#e0a800" stroke-width="1"></polygon></svg>';
        var unfilledStar = '<svg viewBox="0 0 24 24"><polygon points="12,2 15,9 22,9.5 16.5,14 18.5,21 12,17 5.5,21 7.5,14 2,9.5 9,9" fill="none" stroke="rgba(255,255,255,0.7)" stroke-width="1.5"></polygon></svg>';
        var html = '';
        for (var i = 0; i < 5; i++) { html += (i < filledCount) ? filledStar : unfilledStar; }
        $stars.html(html);
    }

});
