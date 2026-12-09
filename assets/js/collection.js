/* Single Collection — featured buttons: a button that ends up alone on its
   flex row (e.g. the 3rd button wrapping under a row of 2) shouldn't stretch
   across it, but should span at least half the wrapper (min-width: 50%).
   CSS can't detect wrapping, so we group each wrapper's buttons by their row
   (offsetTop) and mark the loners with .is-alone. Because min-width CAN
   change wrapping, classes are cleared before measuring — the natural
   layout decides, never the previously-marked one.
   Done in three passes -- clear every mark, measure every card, then mark --
   so the browser lays the page out once. Clearing and measuring card by
   card forced a full layout per card: hundreds per call, long enough to
   swallow the "See all" animation whole. `root` limits it to one group. */
(function () {

    function markAloneButtons(root) {
        var wraps = Array.prototype.slice.call((root || document).querySelectorAll('.books-wrap .book-item .featured-buttons'));

        // 1. clear: measure the natural layout, not one skewed by earlier marks
        wraps.forEach(function (wrap) {
            Array.prototype.forEach.call(wrap.children, function (btn) { btn.classList.remove('is-alone'); });
        });

        // 2. measure (one layout, then cheap reads)
        var marks = [];
        wraps.forEach(function (wrap) {
            var buttons = Array.prototype.slice.call(wrap.children);
            if (!buttons.length || wrap.offsetParent === null) { return; }
            var rows = {};
            buttons.forEach(function (btn) {
                (rows[btn.offsetTop] = rows[btn.offsetTop] || []).push(btn);
            });
            Object.keys(rows).forEach(function (top) {
                if (rows[top].length === 1) { marks.push(rows[top][0]); }
            });
        });

        // 3. mark
        marks.forEach(function (btn) { btn.classList.add('is-alone'); });
    }

    markAloneButtons();
    window.addEventListener('load', function () { markAloneButtons(); });

    var aloneTimer = null;
    window.addEventListener('resize', function () {
        clearTimeout(aloneTimer);
        aloneTimer = setTimeout(function () { markAloneButtons(); }, 150);
    });

})();

/* Single Collection — portrait covers before landscape ones within each group
   is now done on the server (ebo_getCollectionPageData, with sizes from
   ebo_getCoverSizes). This used to probe every cover here, downloading all of
   them on page load and defeating their lazy loading. */

/* Single Collection — filter dropdowns (lote4kids READING_LEVELS look) + search
   (lote4kids single-language behavior). Category shows only that group; Tags and
   Search show, within every group, only the matching books — the group divisions
   stay, and groups left with no matching books hide. All three combine. */
(function () {

    var categorySelect = document.querySelector('.filter .filter-category-select');
    var tagsSelect     = document.querySelector('.filter .filter-tags-select');
    var searchInput    = document.querySelector('.filter .search input');
    var noResults      = document.getElementById('no-results');
    var groups         = document.querySelectorAll('.books-group');
    if ((!categorySelect && !tagsSelect && !searchInput) || !groups.length) { return; }

    function applyFilters() {
        var category = categorySelect ? categorySelect.value : '';                        // '' = All
        var tag      = tagsSelect ? tagsSelect.value : '';                                // '' = All
        var query    = searchInput ? searchInput.value.toLowerCase().trim() : '';         // '' = no search

        var hasMatch = false;

        groups.forEach(function (group) {

            var anyVisible = false;

            group.querySelectorAll('.book-item').forEach(function (item) {
                var tags  = (item.getAttribute('data-tags') || '').split(',').map(function (t) { return t.trim(); });
                var title = (item.getAttribute('data-title') || '').toLowerCase();

                var show = (!tag || tags.indexOf(tag) !== -1) && title.includes(query);
                item.style.display = show ? '' : 'none';
                if (show) { anyVisible = true; }
            });

            var groupShow = (!category || group.id === category) && anyVisible;
            group.style.display = groupShow ? '' : 'none';
            if (groupShow) { hasMatch = true; }
        });

        if (noResults) { noResults.style.display = (hasMatch || (query === '' && !tag)) ? 'none' : 'block'; }
    }

    function scrollToBooks() {
        var firstVisible = document.querySelector('.books-group:not([style*="none"]) .books-wrap');
        if (firstVisible) {
            window.scrollTo({ top: firstVisible.getBoundingClientRect().top + window.pageYOffset - 100, behavior: 'smooth' });
        }
    }

    if (categorySelect) { categorySelect.addEventListener('change', function () { applyFilters(); scrollToBooks(); }); }
    if (tagsSelect)     { tagsSelect.addEventListener('change', function () { applyFilters(); scrollToBooks(); }); }
    // 'input', not keyup: also catches the search box's own clear (x) button and pasting
    if (searchInput)    { searchInput.addEventListener('input', applyFilters); }

    // reset link — clear every filter and show everything again (no scroll)
    var resetLink = document.querySelector('.filter .filter-reset');
    if (resetLink) {
        resetLink.addEventListener('click', function () {
            if (categorySelect) { categorySelect.value = ''; }
            if (tagsSelect)     { tagsSelect.value = ''; }
            if (searchInput)    { searchInput.value = ''; }
            applyFilters();
        });
    }

    // search scroll (like lote4kids: settle 500ms after the last keyup, then scroll to the books)
    if (searchInput) {
        var searchScrollTimer = null;
        searchInput.addEventListener('input', function () {
            clearTimeout(searchScrollTimer);
            searchScrollTimer = setTimeout(scrollToBooks, 500);
        });
    }

})();

/* Playlist card stacks: on hover, smoothly cycle through the read-along covers
   (front cover tucks to the back, the next comes forward, looping).
   Uses event DELEGATION so slick's cloned slides (infinite loop) cycle too —
   no rebinding needed when slick creates/re-creates clones. */
(function () {
    var INTERVAL = 900; // ms between cover swaps while hovering
    var SEL = '.collection-playlists .playlist-stack';

    function imgsOf(stack) { return Array.prototype.slice.call(stack.querySelectorAll('.playlist-stack__img')); }
    function apply(stack, order) {
        imgsOf(stack).forEach(function (img, idx) {
            img.style.setProperty('--i', order[idx]);
            img.style.zIndex = 10 - order[idx];
        });
    }
    function startCycle(stack) {
        var imgs = imgsOf(stack);
        if (imgs.length < 2 || stack._cyc) { return; }
        var count = imgs.length;
        var order = imgs.map(function (_, i) { return i; });
        function step() {
            order = order.map(function (o) { return o === 0 ? count - 1 : o - 1; });
            apply(stack, order);
        }
        step();
        stack._cyc = setInterval(step, INTERVAL);
    }
    function stopCycle(stack) {
        if (!stack._cyc) { return; }
        clearInterval(stack._cyc);
        stack._cyc = null;
        apply(stack, imgsOf(stack).map(function (_, i) { return i; })); // settle to resting stack
    }

    // mouseover/out bubble; relatedTarget guards internal moves between children
    document.addEventListener('mouseover', function (e) {
        var stack = e.target.closest && e.target.closest(SEL);
        if (!stack || (e.relatedTarget && stack.contains(e.relatedTarget))) { return; }
        startCycle(stack);
    });
    document.addEventListener('mouseout', function (e) {
        var stack = e.target.closest && e.target.closest(SEL);
        if (!stack || (e.relatedTarget && stack.contains(e.relatedTarget))) { return; }
        stopCycle(stack);
    });
})();

/* Playlists row -> single-row slick slider with prev/next arrows (slick + jQuery
   are enqueued on collection pages). slidesToShow drives the column count per
   breakpoint; the row never wraps — extra playlists are reached via the arrows,
   or via autoplay, which advances ONE card at a time (slidesToScroll: 1) and
   loops around continuously. Hovering the row pauses it (slick's pauseOnHover
   default). Looping is enabled per breakpoint ONLY when there are more cards
   than fit — slick renders duplicate clones when infinite is on with fewer
   slides than slidesToShow.
   Exposed as a function so the favorites-card sync can (re)initialize the row
   when it builds the section for a first-ever favorite. */
function eboInitPlaylistSlider() {
	var $ = jQuery;
	var $wrap = $('.collection-playlists .playlist-wrap');
	if (!$wrap.length || !$wrap.find('.playlist-item').length || typeof $.fn.slick !== 'function') { return; }
	if ($wrap.hasClass('slick-initialized')) { return; }

	var count = $wrap.find('.playlist-item').length;
	function bp(shows) { return { slidesToShow: shows, infinite: count > shows }; }

	$wrap.slick({
		slidesToShow: 8,
		slidesToScroll: 1,
		autoplay: true,
		autoplaySpeed: 5000,   // a new card every 5 seconds
		speed: 600,            // and a gentler slide to it
		infinite: count > 8,
		arrows: true,
		dots: false,
		prevArrow: '<button type="button" class="slick-prev slick-arrow" aria-label="Previous playlists"><i class="lni lni-arrow-left" aria-hidden="true"></i></button>',
		nextArrow: '<button type="button" class="slick-next slick-arrow" aria-label="More playlists"><i class="lni lni-arrow-right" aria-hidden="true"></i></button>',
		responsive: [
			{ breakpoint: 1400, settings: bp(6) },
			{ breakpoint: 1200, settings: bp(5) },
			{ breakpoint: 1000, settings: bp(4) },
			{ breakpoint: 800,  settings: bp(3) },
			// keep at least 3 cards at <=600px, where the prev/next arrows are
			// hidden (CSS) so there's no way to page to more otherwise
			{ breakpoint: 600,  settings: bp(3) },
			{ breakpoint: 400,  settings: bp(3) }
		]
	});
}

jQuery(eboInitPlaylistSlider);

/* The playlist cover stacks are lazy-loaded, and a slide waiting off to the
   side of the slider is clipped, so the browser wouldn't fetch its covers
   until it was already sliding in. Load the ones on show and the next few
   ahead of time instead: on start, and before each move (autoplay, arrows
   or swipe). Slick's looping clones share data-slick-index with their
   originals, so they're covered too. */
jQuery(function ($) {
	var $wrap = $('.collection-playlists .playlist-wrap');
	if (!$wrap.length) { return; }

	function warm(from) {
		var shown = ($wrap.slick('slickGetOption', 'slidesToShow') || 8);
		$wrap.find('.slick-slide').each(function () {
			var i = parseInt(this.getAttribute('data-slick-index'), 10);
			var count = $wrap.find('.slick-slide:not(.slick-cloned)').length || 1;
			var rel = ((i - from) % count + count) % count;   // distance ahead, looping
			if (rel <= shown + 1 || rel >= count - 1) {
				$(this).find('img[loading="lazy"]').attr('loading', 'eager');
			}
		});
	}

	if ($wrap.hasClass('slick-initialized')) { warm($wrap.slick('slickCurrentSlide')); }
	$wrap.on('init reInit', function (e, slick) { warm(slick.currentSlide || 0); });
	$wrap.on('beforeChange', function (e, slick, current, next) { warm(next); });
});

/* Single Collection — mark a book as Favorite / Want to Read from the grid
   icons (the heart / star on each cover). Pattern from lote4kids language.js
   (without the "My Favorites" playlist card), with the current COLLECTION
   standing in for the language. Reuses the same endpoints as the single-book
   buttons; on success the icon gets .is-active so it stays visible. */
jQuery(function ($) {

	if (typeof collection_ajax === 'undefined') { return; }

	var currentCollectionId = collection_ajax.page_id || '';

	// Loading state for the "My Favorites" card while a favorite request is in
	// flight: the card's content gives way to a spinner (see
	// .favorites-card.is-loading in collection.css). Existing card only — a
	// first-ever favorite simply makes the card appear on success.
	function eboFavCardLoading(on) {
		$('.collection-playlists .favorites-card').toggleClass('is-loading', !!on);
	}

	// Build / update / remove the "My Favorites" playlist card live, mirroring
	// the server-rendered markup in single-collection.php (pattern from lote4kids
	// language.js, adapted to the slick slider). Reads the currently-favorited
	// book-items from the grid (their data-favorite flag is kept in sync on every
	// toggle) so the card always reflects the true state. frontBookId, when given,
	// floats that cover to the front of the stack (the book just favorited peeks on top).
	function eboSyncFavoritesCard(frontBookId) {

		// covers + match-ids of this collection's favorited books, in grid order
		var ids    = [];
		var covers = [];
		$('.books-group .book-item[data-favorite="1"]').each(function () {
			var $it = $(this);
			var bid = $it.data('book-id');
			var sid = $it.data('story-id');
			var src = $it.find('.book img').first().attr('src');
			if (bid !== undefined && bid !== '') { ids.push(String(bid)); }
			if (sid !== undefined && sid !== '' && sid !== 0 && sid !== '0') { ids.push(String(sid)); }
			if (src) { covers.push({ bookId: String(bid), src: src }); }
		});
		ids = ids.filter(function (v, i, a) { return a.indexOf(v) === i; }); // unique

		// the slider may run in infinite mode, where slick clones slides —
		// target the ORIGINAL card for index-based surgery, all copies for
		// in-place updates, and never count clones
		var $section   = $('.collection-playlists');
		var $wrap      = $section.find('.playlist-wrap').first();
		var $cardAll   = $section.find('.favorites-card');
		var $card      = $cardAll.not('.slick-cloned').first();
		var slicked    = $wrap.hasClass('slick-initialized');

		// no favorites left -> drop the card (and the whole section if nothing else remains)
		if (!covers.length) {
			if (!$card.length) { return; }
			if ($section.find('.playlist-item').not('.slick-cloned').length <= 1) {
				$section.remove(); // the card was the only slide
			} else if (slicked) {
				$wrap.slick('slickRemove', $card.data('slick-index'));
			} else {
				$card.remove();
			}
			return;
		}

		// float the just-favorited cover to the front; cap the visible stack at 3
		// (same as the playlist cards)
		var ordered = covers.slice().sort(function (a, b) {
			if (a.bookId === String(frontBookId)) return -1;
			if (b.bookId === String(frontBookId)) return 1;
			return 0;
		});
		var stack = ordered.slice(0, 3);

		var imgsHtml = stack.map(function (c, i) {
			return "<img class='playlist-stack__img' style='--i: " + i + ";' alt='My Favorites' src='" + c.src + "' loading='lazy' decoding='async' />";
		}).join('');

		// card already showing -> refresh its stack + match-ids in place (the
		// element stays inside its slick slide, so no slider surgery needed).
		// Applied to every copy — in infinite mode slick's clones don't track
		// changes to the original.
		if ($card.length) {
			$cardAll.attr('data-favorite-ids', JSON.stringify(ids));
			$cardAll.find('.playlist-stack')
				.attr('style', '--count: ' + stack.length + ';')
				.html(imgsHtml);
			return;
		}

		var cardHtml =
			"<div class='playlist-item favorites-card' data-favorite-ids='" + JSON.stringify(ids) + "'>" +
				"<div class='title'><h4>My Favorites</h4></div>" +
				"<div class='book'>" +
					"<a href='javascript: void(0);' class='filter-favorites playlist-stack' style='--count: " + stack.length + ";' aria-label='My Favorites'>" +
						imgsHtml +
					"</a>" +
				"</div>" +
				"<div class='featured-buttons'>" +
					"<a href='javascript: void(0);' class='_btn filter-favorites'>See all Favorites <i class=\"lni lni-heart\"></i></a>" +
				"</div>" +
			"</div>";

		if ($wrap.length) {
			// playlists row already present -> ride along as the FIRST slide
			if (slicked) {
				$wrap.slick('slickAdd', cardHtml, 0, true); // addBefore index 0
				$wrap.slick('slickGoTo', 0, true);          // keep the new card in view
			} else {
				$wrap.prepend(cardHtml);
			}
		} else {
			// nothing was here before -> build the whole section above the grid
			$('<div class=\'collection-playlists\'><div class=\'playlist-wrap\'>' + cardHtml + '</div></div>')
				.insertBefore($('.books-group').first());
			if (typeof eboInitPlaylistSlider === 'function') { eboInitPlaylistSlider(); }
		}
	}

	// Toggle a book in a list: marks it if not active, unmarks it if active.
	// markTip / unmarkTip are the tooltip labels for each state.
	function eboGridToggle($btn, column, markAction, markNonce, markTip, unmarkTip) {
		if ($btn.data('loading')) return; // a request is already in flight

		var $item  = $btn.closest('.book-item');
		var bookId = $item.data('book-id');
		if (!bookId) return;

		var $icon        = $btn.find('i');
		var originalIcon = $icon.attr('class');
		var unmark       = $btn.hasClass('is-active'); // active -> we're removing it

		$btn.data('loading', true);
		$icon.attr('class', 'lni lni-spinner-3 lni-is-spinning');
		if (column === 'favorites') { eboFavCardLoading(true); }

		var data = unmark
			? { action: 'ebo_removeBookFromListViaAjax', nonce: collection_ajax.book_list_nonce, book_id: bookId, column: column }
			: { action: markAction, nonce: markNonce, book_id: bookId, collection: currentCollectionId };

		$.ajax({
			type: 'POST',
			url: collection_ajax.url,
			data: data,
			success: function (res) {
				$icon.attr('class', originalIcon); // restore the heart / star icon
				if (res && res.success) {
					if (unmark) {
						$btn.removeClass('is-active');
						// back to unmarked -> offer the "Mark as ..." action
						if (markTip) { $btn.attr({ 'data-tooltip': markTip, 'aria-label': markTip }); }
						if (column === 'favorites') { $item.removeAttr('data-favorite'); }
					} else {
						$btn.addClass('is-active');
						// now marked -> offer the "Unmark as ..." action
						if (unmarkTip) { $btn.attr({ 'data-tooltip': unmarkTip, 'aria-label': unmarkTip }); }
						// favorites get tagged so the "My Favorites" card filter includes them
						if (column === 'favorites') { $item.attr('data-favorite', '1'); }
					}
					// refresh the favorites / want-to-read toolbox widget live
					if (typeof eboUpdateBookToolbox === 'function') {
						eboUpdateBookToolbox(column, res.data && res.data.toolbox_html);
					}
					// mirror the change onto the "My Favorites" playlist card in real time
					if (column === 'favorites') {
						eboSyncFavoritesCard(unmark ? null : bookId);
					}
				} else {
					console.warn('Grid toggle failed:', res && res.data ? res.data.message : res);
				}
			},
			error: function (err) {
				console.error('Grid toggle error:', err);
				$icon.attr('class', originalIcon);
			},
			complete: function () {
				$btn.data('loading', false);
				if (column === 'favorites') { eboFavCardLoading(false); }
			}
		});
	}

	// "See all Favorites" (the card's stack or button): show only the favorited
	// books, keeping the group divisions; groups left with no favorites hide.
	// The standard filters are cleared first so the two systems don't fight —
	// using any of them again (or Reset Filters) restores the full selection.
	$(document).on('click', '.filter-favorites', function (e) {
		e.preventDefault();

		$('.filter .filter-category-select, .filter .filter-tags-select').val('');
		$('.filter .search input').val('');

		var hasMatch = false;
		$('.books-group').each(function () {
			var $group     = $(this);
			var anyVisible = false;
			$group.find('.book-item').each(function () {
				var isFav = $(this).attr('data-favorite') === '1';
				$(this).toggle(isFav);
				if (isFav) { anyVisible = true; }
			});
			$group.toggle(anyVisible);
			if (anyVisible) { hasMatch = true; }
		});

		$('#no-results').toggle(!hasMatch);

		// bring the (filtered) books into view
		var first = document.querySelector('.books-group:not([style*="none"]) .books-wrap');
		if (first) {
			window.scrollTo({ top: first.getBoundingClientRect().top + window.pageYOffset - 100, behavior: 'smooth' });
		}
	});

	$(document).on('click', '.books-wrap .book-action--favorite', function (e) {
		e.preventDefault();
		eboGridToggle($(this), 'favorites', 'ebo_markFavoriteViaAjax', collection_ajax.favorite_nonce, 'Mark as Favorite', 'Unmark as Favorite');
	});

	$(document).on('click', '.books-wrap .book-action--later', function (e) {
		e.preventDefault();
		eboGridToggle($(this), 'for_later', 'ebo_markForLaterViaAjax', collection_ajax.for_later_nonce, 'Mark as Want to Read', 'Unmark as Want to Read');
	});

	// "Guide" button on a book card -> log a 1060 activity event. Same payload
	// shape the single-book sidebar's guide link already sends (book.js), so both
	// surfaces aggregate under the one "Guide" Activity Name in reporting.
	// Fire-and-forget: the link still opens its PDF in a new tab either way.
	$(document).on('click', '.books-wrap .guide-btn', function () {
		$.ajax({
			url: collection_ajax.url,
			type: 'POST',
			data: {
				action: 'ebo_addWebActivityViaAjax',
				alert_code: '1060',
				activity_name: 'Guide',
				activity_title: $(this).closest('.book-item').data('title') || '',
				activity_type: 'Guide',
			}
		});
	});

	// "Assessment" button on a book card -> open the Reading Assessment popup right
	// here (no trip to the book page) and log it like the book sidebar's Quiz:
	// a 1060 activity event plus a 1062 book-view event.
	$(document).on('click', '.books-wrap .assessment-btn', function (e) {
		e.preventDefault();
		var $btn     = $(this);
		var $overlay = $('.embed__overlay.assessment');

		$overlay.find('.assessment-title').text(($btn.data('book-title') || '') + ' - Reading Assessment');
		$overlay.find('.iframe__wrap').html($btn.data('embed'));
		$overlay.fadeIn();
		$('body').addClass('_noscroll');

		$.ajax({
			url: collection_ajax.url,
			type: 'POST',
			data: {
				action: 'ebo_addWebActivityViaAjax',
				alert_code: '1060',
				activity_name: 'Reading Assessment',
				activity_title: $btn.data('book-title') || '',
				activity_type: 'Embedded',
			}
		});

		$.ajax({
			url: collection_ajax.url,
			type: 'POST',
			data: {
				action: 'ebo_addWebActivityViaAjax',
				alert_code: '1062',
				story_id: $btn.data('book-id'),
				story_title: $btn.data('book-title') || '',
				type: $btn.data('book-type') || '',
			}
		});
	});

	// close the popup on the X, the dark backdrop or ESC; emptying the wrap stops
	// the embed (and any audio in it) rather than leaving it running hidden
	function eboCloseAssessment() {
		var $overlay = $('.embed__overlay.assessment');
		if (!$overlay.is(':visible')) { return; }
		$overlay.fadeOut(function () { $overlay.find('.iframe__wrap').empty(); });
		$('body').removeClass('_noscroll');
	}
	$(document).on('click', '.embed__overlay.assessment', eboCloseAssessment);
	$(document).on('click', '.embed__overlay.assessment .embed__close', function (e) {
		e.preventDefault();
		eboCloseAssessment();
	});
	$(document).on('click', '.embed__overlay.assessment .embed__wrap', function (e) {
		if (!$(e.target).closest('.embed__close').length) { e.stopPropagation(); }
	});
	$(document).on('keyup', function (e) {
		if (e.key === 'Escape') { eboCloseAssessment(); }
	});

	// keep the grid icons in sync when a book is removed from a list elsewhere
	// (e.g. the favorites / want-to-read toolbox trash button, which fires
	// 'ebo:book-removed' from main.js). Clear the matching icon's marked state.
	$(document).on('ebo:book-removed', function (e, info) {
		if (!info || !info.bookId) return;
		var selector =
			info.column === 'favorites' ? '.book-action--favorite' :
			info.column === 'for_later' ? '.book-action--later' : null;
		if (!selector) return;
		var resetTip =
			info.column === 'favorites' ? 'Mark as Favorite' : 'Mark as Want to Read';
		var $item = $('.books-wrap .book-item[data-book-id="' + info.bookId + '"]');
		$item.find(selector)
			.removeClass('is-active')
			.attr({ 'data-tooltip': resetTip, 'aria-label': resetTip });
		// drop it from the "My Favorites" card filter, then resync the card live
		if (info.column === 'favorites') {
			$item.removeAttr('data-favorite');
			eboSyncFavoritesCard(null);
		}
	});
});

/**
 * ----------------------------------------------------------------
 * Collections nav toggle (round 11). The button sits before the breadcrumbs
 * (single-collection.php hooks it into header.php) and stays put whether
 * the nav is open or closed, so keyboard focus never gets lost. Closing it
 * lets the books fill the page. The choice is kept in a cookie, which the
 * template reads, so the next collection page arrives the same way.
 * ----------------------------------------------------------------
 */
(function () {

    var toggle = document.querySelector('.cl-nav-toggle');
    var split  = document.querySelector('.cl-split');
    var rail   = document.getElementById('collections-rail');
    if (!toggle || !split || !rail) { return; }

    // the content column has a new width once the nav's slide ends: the
    // playlist slider only re-measures on a WINDOW width change, so tell it
    // directly; the rest (row folding, lone buttons) listen for resize
    function remeasure() {
        if (window.jQuery) {
            var $pl = jQuery('.collection-playlists .playlist-wrap.slick-initialized');
            if ($pl.length) { $pl.slick('setPosition'); }
        }
        window.dispatchEvent(new Event('resize'));
    }

    // The nav slides rather than snapping: the CSS fades it out and closes its
    // column (or folds it up, when it sits above the books on narrower
    // screens), and the reverse to open. It stays in the page throughout --
    // visibility:hidden takes it out of the tab order and screen readers
    // once it's closed.
    var settle = null;
    toggle.addEventListener('click', function () {
        var open = toggle.getAttribute('aria-expanded') !== 'true';
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        split.classList.toggle('is-nav-closed', !open);
        document.cookie = 'ebo_collections_nav=' + (open ? 'open' : 'closed') + '; path=/; max-age=31536000; SameSite=Lax';

        // a timer rather than transitionend: it fires whether or not anything
        // animated (reduced motion), and once rather than per property
        clearTimeout(settle);
        settle = setTimeout(remeasure, 480);
    });

})();

/**
 * ----------------------------------------------------------------
 * One row per level (round 11): each group shows only its first row of
 * cards until its "See all" opens it. Rows are measured, not counted, so
 * this holds whatever the column count -- nav open or closed, any screen
 * -- and works on whatever the filters left showing. "See all" stays
 * hidden while a group's books already fit on that one row.
 *
 * Folding clips rather than removes: the box is held to the first row's
 * height (max-height) and the rows below it are made invisible
 * (.is-folded = visibility:hidden, so out of the tab order and away from
 * screen readers) but stay laid out, covers loaded. "See all" then only
 * has to grow the box -- switching ~30 cards back on from display:none
 * cost a visible pause before the slide could start.
 *
 * Re-runs when the filters hide/show cards, when the landscape reorder
 * moves them, and on resize.
 * ----------------------------------------------------------------
 */
(function () {

    var groups = Array.prototype.slice.call(document.querySelectorAll('.books-group'));
    if (!groups.length) { return; }

    var SLIDE_MS     = 450;
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function parts(group) {
        return { group: group, wrap: group.querySelector('.books-wrap'), more: group.querySelector('.books-group__more'), head: group.querySelector('.books-group__head') };
    }

    // Measure every group first, then write, so the page is laid out once.
    // `only`: just these groups.
    function fold(only) {
        var list = (only || groups).map(parts).filter(function (g) { return g.wrap && g.more && !g.wrap.classList.contains('is-sliding'); });

        // 0. back to the full-width grid, so the columns measure true
        list.forEach(function (g) {
            g.wrap.style.gridTemplateColumns = '';
            if (g.head) { g.head.style.maxWidth = g.head.style.marginLeft = g.head.style.marginRight = ''; }
        });

        // 1. measure
        list.forEach(function (g) {
            g.items = Array.prototype.slice.call(g.wrap.querySelectorAll('.book-item'));
            g.extra = null;
            if (g.group.offsetParent === null) { return; }   // filtered out: nothing to measure
            // the filters hide cards with an inline display:none
            var shown = g.items.filter(function (item) { return item.style.display !== 'none'; });
            if (!shown.length) { g.extra = []; return; }
            // the grid's columns (computed as px tracks, empty ones included)
            var tracks = getComputedStyle(g.wrap).gridTemplateColumns.split(' ');
            g.cols     = tracks.length;
            g.colWidth = parseFloat(tracks[0]) || 0;
            g.colGap   = parseFloat(getComputedStyle(g.wrap).columnGap) || 0;
            g.shownCount = shown.length;
            var top    = shown[0].offsetTop;
            var bottom = 0;
            g.extra = [];
            shown.forEach(function (item) {
                if (item.offsetTop > top + 2) { g.extra.push(item); }
                else { bottom = Math.max(bottom, item.offsetTop + item.offsetHeight); }
            });
            // the first row's height inside the box, plus room for the cards'
            // shadows (less than the row gap, so the next row stays out of sight)
            // (+ the box's 8px top padding: it's border-box, see collection.css)
            g.rowHeight = bottom - top + 16;
        });

        // 2. write
        list.forEach(function (g) {
            g.items.forEach(function (item) { item.classList.remove('is-folded'); });
            if (!g.extra) { return; }
            g.more.hidden = !g.extra.length;
            var closed = g.extra.length && g.more.getAttribute('aria-expanded') !== 'true';
            g.wrap.style.maxHeight = closed ? g.rowHeight + 'px' : '';
            g.wrap.dataset.rowHeight = g.rowHeight || '';
            if (closed) { g.extra.forEach(function (item) { item.classList.add('is-folded'); }); }

            // fewer books than columns (Phonics' four, or what a search left):
            // just that many columns at the usual card width, centred, rather
            // than the books bunched on the left of a mostly empty row
            if (!g.extra.length && g.shownCount < g.cols && g.colWidth) {
                g.wrap.style.gridTemplateColumns = 'repeat(' + g.shownCount + ', ' + g.colWidth + 'px)';
                // the heading moves over with them: the same width as the
                // books, centred, so it starts where the first book does
                // (its text still left-aligned within that)
                if (g.head) {
                    g.head.style.maxWidth = (g.shownCount * g.colWidth + (g.shownCount - 1) * g.colGap) + 'px';
                    g.head.style.marginLeft = g.head.style.marginRight = 'auto';
                }
            }
        });
    }

    // grow / shrink a box's max-height, then run `done`
    function slide(wrap, from, to, done) {
        wrap.classList.add('is-sliding');   // fold() leaves a sliding box alone
        wrap.style.maxHeight = from + 'px';
        wrap.offsetHeight;                  // commit the start before transitioning
        wrap.style.transition = 'max-height ' + SLIDE_MS + 'ms ease';
        wrap.style.maxHeight = to + 'px';
        var finished = false;
        function end(e) {
            if (finished || (e && (e.target !== wrap || e.propertyName !== 'max-height'))) { return; }
            finished = true;
            wrap.removeEventListener('transitionend', end);
            wrap.style.transition = '';
            wrap.classList.remove('is-sliding');
            done();
        }
        wrap.addEventListener('transitionend', end);
        setTimeout(end, SLIDE_MS + 150);    // in case transitionend never comes
    }

    groups.forEach(function (group) {
        var g = parts(group);
        if (!g.more || !g.wrap) { return; }

        g.more.addEventListener('click', function () {
            var open = g.more.getAttribute('aria-expanded') !== 'true';
            g.more.setAttribute('aria-expanded', open ? 'true' : 'false');
            g.more.querySelector('.books-group__more-text').textContent = open ? 'See less' : 'See all';

            if (reduceMotion || g.wrap.classList.contains('is-sliding')) { fold([group]); return; }

            if (open) {
                // show the rows below, fading up, while the box opens over them
                var revealing = Array.prototype.slice.call(g.wrap.querySelectorAll('.book-item.is-folded'));
                revealing.forEach(function (item) { item.classList.remove('is-folded'); item.classList.add('is-revealing'); });
                slide(g.wrap, g.wrap.offsetHeight, g.wrap.scrollHeight, function () {
                    revealing.forEach(function (item) { item.classList.remove('is-revealing'); });
                    fold([group]);   // settles max-height back to none
                });
            } else {
                // close the box over the rows below, then make them invisible
                var to = parseFloat(g.wrap.dataset.rowHeight) || 0;
                slide(g.wrap, g.wrap.offsetHeight, to, function () { fold([group]); });
            }
        });
    });

    // batch whatever triggered it into one pass on the next frame
    var queued = false;
    function queue() {
        if (queued) { return; }
        queued = true;
        requestAnimationFrame(function () { queued = false; fold(null); });
    }

    if (window.MutationObserver) {
        // only the cards' and groups' own styles and the cards' order: fold()
        // and the slide write inline styles on .books-wrap, which must not
        // retrigger it
        var watcher = new MutationObserver(function (records) {
            for (var i = 0; i < records.length; i++) {
                var t = records[i].target;
                if (records[i].type === 'childList' || t.classList.contains('book-item') || t.classList.contains('books-group')) { queue(); return; }
            }
        });
        groups.forEach(function (group) {
            watcher.observe(group, { attributes: true, attributeFilter: ['style'], childList: true, subtree: true });
        });
    }

    // covers loading change the first row's height
    groups.forEach(function (group) {
        Array.prototype.forEach.call(group.querySelectorAll('.book-item img'), function (img) {
            if (!img.complete) { img.addEventListener('load', queue); }
        });
    });

    window.addEventListener('resize', queue);
    window.addEventListener('load', queue);
    fold(null);

})();
