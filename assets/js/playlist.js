/* Single Playlist — sequential Vimeo playback of a collection+grouping's
   read-along books, patterned on lote4kids single-language behaviour but
   adapted to EBO: all book data is provided up front (ebo_playlist_data), so
   videos are swapped client-side by rebuilding the iframe (no AIOVG AJAX). */
(function ($) {

	var data     = window.ebo_playlist_data || {};
	var playlist = data.books || [];
	var ajaxUrl  = data.ajaxUrl;
	var themeUrl = data.themeUrl || '';
	if (!playlist.length) { return; }

	/* Saved-list pages only (Want to Read / Favorites). A playlist CPT sends no
	   listType, which leaves every saved-list block below inert. */
	var listType      = data.listType || '';
	var isFavList     = listType === 'favorites';
	var isReadList    = listType === 'for_later';
	var favoriteNonce = data.favoriteNonce || '';
	var listNonce     = data.listNonce || '';

	// playable book id => the id actually saved in wp_characters (usually the
	// flipbook, not the read-along being played). Kept in step as the member
	// marks/unmarks, and the only safe source of the id to send when editing
	// the saved list.
	var favoriteMap = {};
	(function (raw) {
		if (!raw || typeof raw !== 'object') { return; }
		Object.keys(raw).forEach(function (videoId) { favoriteMap[String(videoId)] = raw[videoId]; });
	})(data.favoriteMap);

	// the entry stored in the saved list, falling back to the video itself
	// (playlist CPT rows carry no saved_id)
	function savedIdOf(b) { return (b && b.saved_id) ? b.saved_id : (b ? b.id : 0); }

	var videoIndexMap = {};
	playlist.forEach(function (b, i) { videoIndexMap[b.id] = i; });

	var currentIndex = 0;
	var player       = null;

	var prevBtn = document.getElementById('playlist-prev-btn');
	var nextBtn = document.getElementById('playlist-next-btn');
	var favBtn  = document.getElementById('js-favorite-btn');

	var countdownTimer = null;  // in-flight auto-advance, so it can be cancelled
	var pendingRemoval = null;  // { id, slide } — a video retired on the next move away
	var ROW_EXIT_MS    = 560;   // slide + collapse, matches the CSS durations

	function buildVimeoSrc(id, hash) {
		var src = 'https://player.vimeo.com/video/' + id + '?title=0&byline=0&portrait=0&autoplay=0&app_id=122963';
		if (hash) { src += '&h=' + hash; }
		return src;
	}

	function updateButtons() {
		if (prevBtn) { prevBtn.disabled = currentIndex <= 0; }
		if (nextBtn) { nextBtn.disabled = currentIndex >= playlist.length - 1; }
	}

	function logActivity(b) {
		if (!ajaxUrl) { return; }
		$.ajax({
			url: ajaxUrl, type: 'POST',
			data: {
				action: 'ebo_addWebActivityViaAjax',
				alert_code: '1062',
				story_id: b.id,
				// "{story} – {collection} Playlist" (collection = EBO's language
				// equivalent). The list pages (want-to-read / favorites) pass their
				// own suffix and have no per-book collection, so they fall back.
				story_title: b.title + (b.collection ? ' – ' + b.collection : '') + (data.logSuffix || ' Playlist'),
				type: 'read_along'
			}
		});
	}

	function updateInfo(b) {
		document.getElementById('js-native-title').textContent = b.title;
		document.getElementById('js-post-title').textContent   = b.post_title;
		document.getElementById('js-date').textContent         = b.date;
		// author leads the description as italics, same as single-book.php. Built as
		// a text node rather than markup so the name is never parsed as HTML.
		var descEl = document.getElementById('js-description');
		descEl.innerHTML = (b.description || '').replace(/\n/g, '<br>');
		if (b.author) {
			var authorEl = document.createElement('i');
			authorEl.textContent = b.author;
			descEl.insertBefore(document.createElement('br'), descEl.firstChild);
			descEl.insertBefore(authorEl, descEl.firstChild);
		}
		var copy = document.getElementById('js-copy-link');
		if (copy && b.copy_url) { copy.setAttribute('data-url', b.copy_url); }
	}

	function highlightRow(id) {
		document.querySelectorAll('.playlist-row').forEach(function (r) { r.classList.remove('active-video'); });
		var row = document.querySelector('.playlist-row[data-id="' + id + '"]');
		if (!row) { return; }
		row.classList.add('active-video');
		var container = document.querySelector('.playlist-list');
		if (container) { container.scrollTo({ top: row.offsetTop - 65, behavior: 'smooth' }); }
	}

	// Rebuild the iframe fresh each time so no stale Vimeo player / 'ended'
	// listener lingers from the previous video.
	function setupPlayer(autoplay) {
		if (!window.Vimeo) { setTimeout(function () { setupPlayer(autoplay); }, 50); return; }

		var b = playlist[currentIndex];
		if (!b) { return; }

		var wrap = document.querySelector('.aiovg-player');
		wrap.innerHTML = '<iframe id="vimeo-main-player" title="Video player" frameborder="0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>';

		var frame = document.getElementById('vimeo-main-player');
		frame.src = buildVimeoSrc(b.vimeo_id, b.vimeo_hash);

		player = new Vimeo.Player(frame);
		player.ready().then(function () {
			player.setVolume(1).catch(function () {});
			if (autoplay) { player.play().catch(function () {}); }
		});
		player.on('ended', onEnded);
	}

	function onEnded() {

		var finished = playlist[currentIndex];
		// resolved BEFORE the finished video can be spliced out below
		var nextId   = (currentIndex + 1 < playlist.length) ? playlist[currentIndex + 1].id : null;

		/* Want to Read: watching a video takes it off the saved list for good.
		   The save is rewritten straight away so it can't be lost by navigating
		   away mid-countdown; the sidebar row and the in-memory playlist entry
		   are retired later, on the next move away from this video. */
		if (isReadList && finished) {
			removeFinishedFromWantToRead(finished);
			pendingRemoval = { id: finished.id, slide: true };
		}

		if (nextId !== null) { countdownThenNext(nextId); return; }

		if (isReadList) {
			// last video: nothing left to move on to, so retire the row now and hand
			// the player over to the "you finished it all" message once it's gone
			flushPendingRemoval();
			setTimeout(function () { showListEndState('js-finished-state'); }, ROW_EXIT_MS);
			return;
		}

		var ov = document.querySelector('.embed__overlay.end-playlist');
		if (ov) { ov.style.display = 'block'; }
	}

	function countdownThenNext(nextId) {
		var wrapper = document.querySelector('.video-wrapper');
		var overlay = document.querySelector('.countdown-overlay');
		if (!overlay) {
			overlay = document.createElement('div');
			overlay.className = 'countdown-overlay';
			wrapper.appendChild(overlay);
		}

		var countdown = 5;
		overlay.innerHTML =
			"<div class='countdown-content'>" +
				"<img class='countdown-logo' src='" + themeUrl + "/assets/img/logo-only-avatar.webp' alt='' />" +
				"<div>Next video in <span class='countdown-number'>" + countdown + "</span>...</div>" +
			"</div>";
		overlay.style.display = 'flex';

		var numEl = overlay.querySelector('.countdown-number');
		countdownTimer = setInterval(function () {
			countdown--;
			if (countdown > 0) {
				numEl.textContent = countdown;
			} else {
				clearInterval(countdownTimer);
				countdownTimer = null; // so loadVideo's cancel is a no-op here
				overlay.style.display = 'none';
				// the auto-advance flushes the pending row removal on the way in
				loadVideo(nextId, true);
			}
		}, 1000);
	}

	// Stop an in-flight auto-advance: without this, navigating away during the
	// countdown still yanks the viewer to the next video when it hits zero.
	function cancelCountdown() {
		if (countdownTimer === null) { return; }
		clearInterval(countdownTimer);
		countdownTimer = null;
		var overlay = document.querySelector('.countdown-overlay');
		if (overlay) { overlay.style.display = 'none'; }
	}

	// Embed the current book's comments (single-book.php?comments-only) and keep
	// the iframe's height synced to its content. Ported from lote4kids.
	var commentsMO = null, commentsRO = null;
	function setupCommentsIframe(src) {
		var iframe = document.getElementById('comments-iframe');
		if (!iframe) { return; }
		if (commentsMO) { commentsMO.disconnect(); }
		if (commentsRO) { commentsRO.disconnect(); }
		iframe.src = src;
		iframe.onload = function () {
			var doc = iframe.contentDocument || iframe.contentWindow.document;
			function syncHeight() {
				iframe.style.height = Math.max(doc.body.scrollHeight, doc.body.offsetHeight) + 'px';
			}
			setTimeout(syncHeight, 300); // let wpDiscuz render its JS-driven content
			commentsMO = new MutationObserver(syncHeight);
			commentsMO.observe(doc.body, { childList: true, subtree: true, attributes: true });
			commentsRO = new ResizeObserver(syncHeight);
			commentsRO.observe(doc.body);
		};
	}

	/*
		----------------------------------------------------------------
		Saved-list pages: the favorite button
		----------------------------------------------------------------
		The single-book version lives in book.js, which isn't loaded here, so
		it's reimplemented against the same two endpoints. The player swaps
		videos without a reload, so the button is re-pointed at whatever is
		playing (syncFavoriteButton, called from loadVideo).

		Favorites page: every video is saved already, so the resting state is
		the removal action. Want to Read: it's a plain mark/unmark toggle.
	*/

	var FAV_ADD    = '<i class="lni lni-heart"></i> Mark as Favorite';
	var FAV_MARKED = '<i class="lni lni-check"></i> Marked as Favorite';
	var FAV_UNMARK = '<i class="lni lni-xmark"></i> Unmark as Favorite';
	var FAV_REMOVE = '<i class="lni lni-xmark"></i> Remove from Favorites';

	function isFavorited(b) {
		return !!b && Object.prototype.hasOwnProperty.call(favoriteMap, String(b.id));
	}

	function favLabel(marked, hovering) {
		if (!marked)   { return FAV_ADD; }
		if (isFavList) { return FAV_REMOVE; }
		return hovering ? FAV_UNMARK : FAV_MARKED;
	}

	function syncFavoriteButton() {
		if (!favBtn) { return; }
		var b = playlist[currentIndex];
		if (!b) { return; }

		var marked = isFavorited(b);
		favBtn.classList.toggle('is-favorite', marked);
		favBtn.classList.remove('is-loading');
		favBtn.innerHTML = favLabel(marked, false);
	}

	if (favBtn && (isFavList || isReadList)) {

		// while marked, hovering reveals the "Unmark" action (Want to Read only —
		// on the Favorites page the resting label already says what a tap does)
		favBtn.addEventListener('mouseenter', function () {
			if (isFavList || !favBtn.classList.contains('is-favorite') || favBtn.classList.contains('is-loading')) { return; }
			favBtn.innerHTML = FAV_UNMARK;
		});
		favBtn.addEventListener('mouseleave', function () {
			if (isFavList || !favBtn.classList.contains('is-favorite') || favBtn.classList.contains('is-loading')) { return; }
			favBtn.innerHTML = FAV_MARKED;
		});

		favBtn.addEventListener('click', function () {

			if (favBtn.classList.contains('is-loading')) { return; }

			var b = playlist[currentIndex];
			if (!b) { return; }

			var videoKey = String(b.id);
			var marked   = isFavorited(b);

			// removing targets the entry that was actually saved; marking saves the
			// same book the collection grid's heart would
			var bookId = marked ? favoriteMap[videoKey] : savedIdOf(b);
			if (!bookId) { return; }

			var payload = marked
				? { action: 'ebo_removeBookFromListViaAjax', nonce: listNonce,     column: 'favorites', book_id: bookId }
				: { action: 'ebo_markFavoriteViaAjax',       nonce: favoriteNonce, book_id: bookId, collection: b.collection_id || 0 };

			favBtn.classList.add('is-loading');
			favBtn.innerHTML = marked
				? '<i class="lni lni-spinner-3 lni-is-spinning"></i> Removing...'
				: '<i class="lni lni-spinner-3 lni-is-spinning"></i> Saving...';

			$.ajax({ url: ajaxUrl, type: 'POST', data: payload })
				.done(function (res) {

					if (!res || !res.success) {
						console.warn('Favorite update failed:', res && res.data ? res.data.message : res);
						favBtn.innerHTML = favLabel(marked, false);
						return;
					}

					if (marked) { delete favoriteMap[videoKey]; }
					else        { favoriteMap[videoKey] = bookId; }

					// re-marked before moving on: keep it in the playlist so Prev/Next
					// can still reach it. Its sidebar row has already gone, and only
					// comes back on the next visit.
					if (!marked && pendingRemoval && String(pendingRemoval.id) === videoKey) { pendingRemoval = null; }

					favBtn.classList.toggle('is-favorite', !marked);
					favBtn.innerHTML = favLabel(!marked, false);

					// No toolbox refresh on the Favorites page: footer.php leaves the
					// favorites item out of it (the page IS the list), so there's nothing
					// to replace — calling it would take eboUpdateBookToolbox's "not on
					// the page yet" branch and insert the widget instead.
					if (!isFavList && typeof eboUpdateBookToolbox === 'function') {
						eboUpdateBookToolbox('favorites', res.data.toolbox_html);
					}

					if (marked) {
						$(document).trigger('ebo:book-removed', [{
							column: 'favorites',
							bookId: String(bookId),
							count:  res.data.count
						}]);
					}
				})
				.fail(function (err) {
					console.error('Favorite update error:', err);
					favBtn.innerHTML = favLabel(marked, false);
				})
				.always(function () { favBtn.classList.remove('is-loading'); });
		});

	}

	/* Single exit for every un-favorite: the button above fires this on success,
	   and so does the header toolbox trash (main.js), so both paths land here.
	   Want to Read removals are deliberately not handled — on that page the only
	   thing that un-saves a book is finishing it, which owns its own row exit. */
	if (isFavList || isReadList) {
		$(document).on('ebo:book-removed', function (e, info) {

			if (!info || info.column !== 'favorites') { return; }

			var savedId = String(info.bookId);
			var videoId = null;

			// drop whichever video that saved entry stood for
			Object.keys(favoriteMap).forEach(function (vid) {
				if (String(favoriteMap[vid]) === savedId) { videoId = vid; delete favoriteMap[vid]; }
			});

			syncFavoriteButton();

			// on the Favorites page the list itself just lost an entry
			if (isFavList) { retireFavoriteRow(videoId !== null ? videoId : videoIdForSavedId(savedId)); }
		});
	}

	/*
		----------------------------------------------------------------
		Saved-list pages: retiring a video from the list
		----------------------------------------------------------------
	*/

	function videoIdForSavedId(savedId) {
		for (var i = 0; i < playlist.length; i++) {
			if (String(savedIdOf(playlist[i])) === String(savedId)) { return playlist[i].id; }
		}
		return null;
	}

	// take a video out of the in-memory playlist and re-key the index map
	function spliceFromPlaylist(videoId) {

		var idx = videoIndexMap[videoId];
		if (idx === undefined) { return; }

		playlist.splice(idx, 1);
		Object.keys(videoIndexMap).forEach(function (k) { delete videoIndexMap[k]; });
		playlist.forEach(function (v, i) { videoIndexMap[v.id] = i; });

		// keep the cursor on the same video: everything after the removed slot
		// shifted up by one. If the removed one WAS the cursor, park on whatever
		// took its place.
		if (idx < currentIndex) { currentIndex--; }
		currentIndex = Math.max(0, Math.min(currentIndex, playlist.length - 1));
		updateButtons();

	}

	function flushPendingRemoval() {
		if (!pendingRemoval) { return; }
		var removal = pendingRemoval;
		pendingRemoval = null;
		spliceFromPlaylist(removal.id);
		if (removal.slide) { slidePlaylistRowOut(removal.id); }
	}

	/*
		Slide a row out of the sidebar, then take it out of the DOM. Two phases
		(see .is-removing / .is-collapsing in playlist.css): slide right + fade,
		then collapse the vacated space so the rows underneath glide up rather
		than snapping.
	*/
	function slidePlaylistRowOut(videoId) {

		var row = document.querySelector('.playlist-row[data-id="' + videoId + '"]');

		function finish() {
			if (row) { row.remove(); }

			var sidebar = document.querySelector('.book-sidebar');
			if (sidebar && !document.querySelector('.playlist-row')) { sidebar.remove(); return; }

			// the rows moved — put whatever is now playing back in view
			var listContainer = document.querySelector('.playlist-list');
			var activeRow     = listContainer ? listContainer.querySelector('.playlist-row.active-video') : null;
			if (listContainer && activeRow && listContainer.scrollHeight > listContainer.clientHeight) {
				listContainer.scrollTo({ top: activeRow.offsetTop - 65, behavior: 'smooth' });
			}
		}

		if (!row) { finish(); return; }

		// pin the current height so the collapse phase has a value to animate
		// from, and flush it before the classes land or both phases run at once
		row.style.height   = row.offsetHeight + 'px';
		row.style.overflow = 'hidden';
		void row.offsetHeight;

		row.classList.add('is-removing');
		setTimeout(function () { row.classList.add('is-collapsing'); }, 200);
		setTimeout(finish, ROW_EXIT_MS);

	}

	/*
		Last item gone: tear the player down and drop in the same markup the page
		would have rendered server-side for an empty list, so a removal and a
		fresh visit look identical without needing a reload.
	*/
	function showListEndState(templateId) {

		var tpl  = document.getElementById(templateId);
		var wrap = document.querySelector('.book-wrap');
		if (!tpl || !wrap) { return; }

		// clone before clearing — the <template> itself lives inside .book-wrap
		var endState = tpl.content.cloneNode(true);

		// stop playback before the iframe goes, or the audio can outlive it
		if (player && typeof player.pause === 'function') { player.pause().catch(function () {}); }

		wrap.innerHTML = '';
		wrap.classList.add('is-empty');
		wrap.appendChild(endState);

	}

	/*
		An un-favorited video leaves the sidebar straight away, and if it's the one
		playing we move on to the next (wrapping to the first if it was the last)
		rather than sitting on something the viewer just took off their list.

		Its playlist entry is dropped a beat later, inside loadVideo: the next
		video's id has to be resolved against the intact list first, so the removal
		is deferred and flushed on the way in.
	*/
	function retireFavoriteRow(videoId) {

		if (videoId === null || videoId === undefined) { return; }

		var idx = videoIndexMap[videoId];
		if (idx === undefined) { return; } // not part of this list

		slidePlaylistRowOut(videoId);

		// not the current video — nothing is playing from this slot, so drop it now
		if (idx !== currentIndex) { spliceFromPlaylist(videoId); return; }

		// the row is already on its way out, so the deferred flush only has to
		// drop the data
		pendingRemoval = { id: videoId, slide: false };

		var target = playlist[idx + 1] || (idx > 0 ? playlist[0] : null);

		// nothing to wrap to — that was the only favorite left, so the whole player
		// gives way to the empty state. Held until the row has finished sliding out
		// so the two don't fight each other.
		if (!target) {
			flushPendingRemoval();
			setTimeout(function () { showListEndState('js-empty-state'); }, ROW_EXIT_MS);
			return;
		}

		loadVideo(target.id, true);

	}

	/*
		Finishing a video takes it off the saved Want to Read list for good —
		wp_characters.for_later is rewritten immediately, so the change can't be
		lost if the viewer navigates away mid-countdown. The sidebar row and the
		in-memory entry are retired later, by flushPendingRemoval().

		Only called from the player's 'ended' event — skipping ahead, closing the
		tab or reloading must NOT remove anything.
	*/
	function removeFinishedFromWantToRead(b) {

		var bookId = savedIdOf(b);
		if (!bookId || !ajaxUrl) { return; }

		$.ajax({
			url: ajaxUrl, type: 'POST',
			data: {
				action:  'ebo_removeBookFromListViaAjax',
				nonce:   listNonce,
				column:  'for_later',
				book_id: bookId
			}
		})
		.done(function (res) {
			if (!res || !res.success) {
				console.warn('Want to Read removal failed:', res && res.data ? res.data.message : res);
				return;
			}
			// No toolbox refresh here: footer.php leaves the want-to-read item out of
			// this page (it IS the list), so there is nothing to replace.
			$(document).trigger('ebo:book-removed', [{
				column: 'for_later',
				bookId: String(bookId),
				count:  res.data.count
			}]);
		})
		.fail(function (err) { console.error('Want to Read removal error:', err); });

	}

	function loadVideo(id, autoplay) {

		/* Any move off a retired video is the moment it can leave: the countdown
		   reaching zero, Prev/Next, or picking another video in the sidebar. Runs
		   before the id lookup so an early return can't skip it. Re-picking the
		   retired video itself is a rewatch, so it stays put (still unsaved
		   server-side) and goes on the next move away instead. */
		cancelCountdown();
		if (!pendingRemoval || String(id) !== String(pendingRemoval.id)) { flushPendingRemoval(); }

		var index = videoIndexMap[id];
		if (index === undefined) { return; }
		currentIndex = index;

		var b = playlist[index];
		updateButtons();
		updateInfo(b);
		syncFavoriteButton(); // re-point the favorite button at this video
		highlightRow(id);
		logActivity(b);
		setupPlayer(autoplay !== false);
		setupCommentsIframe(b.permalink + '?comments-only');

		if (history.replaceState) {
			history.replaceState(null, '', location.pathname + location.search + '#book-' + id);
		}
	}

	$(function () {

		// land on a #book-<id> target if valid, otherwise the first item
		var m = window.location.hash.match(/^#book-(\d+)$/);
		var targetId = m ? parseInt(m[1], 10) : null;
		if (targetId === null || videoIndexMap[targetId] === undefined) { targetId = playlist[0].id; }

		currentIndex = videoIndexMap[targetId];
		updateButtons();

		if (currentIndex !== 0) {
			// a deeper item — load + log + autoplay (server logged only the first)
			loadVideo(targetId, true);
		} else {
			// first item is already server-rendered; just wire up + autoplay in place
			// (no extra 1062 — single-playlist.php already logged it)
			updateInfo(playlist[0]);
			syncFavoriteButton();
			highlightRow(playlist[0].id);
			setupPlayer(true);
			setupCommentsIframe(playlist[0].permalink + '?comments-only');
			if (history.replaceState) {
				history.replaceState(null, '', location.pathname + location.search + '#book-' + playlist[0].id);
			}
		}

		if (prevBtn) { prevBtn.addEventListener('click', function () { if (currentIndex > 0) { loadVideo(playlist[currentIndex - 1].id, true); } }); }
		if (nextBtn) { nextBtn.addEventListener('click', function () { if (currentIndex < playlist.length - 1) { loadVideo(playlist[currentIndex + 1].id, true); } }); }

		document.querySelectorAll('.playlist-row').forEach(function (row) {
			row.addEventListener('click', function () { loadVideo(parseInt(row.getAttribute('data-id'), 10), true); });
		});

		// end-of-playlist overlay: close on backdrop / X / ESC
		var $overlay = $('.embed__overlay.end-playlist');
		$overlay.on('click', function () { $(this).fadeOut(); });
		$overlay.find('.embed__wrap').on('click', function (e) { e.stopPropagation(); });
		$overlay.find('.embed__close').on('click', function (e) { e.preventDefault(); $overlay.fadeOut(); });
		$(document).on('keyup', function (e) { if (e.key === 'Escape') { $overlay.fadeOut(); } });

		// copy link + toast (same behaviour as book.js)
		$('.actions-wrapper .copy-link').on('click', function (e) {
			e.preventDefault();
			var url      = $(this).data('url');
			var duration = 6000;
			var toastId  = $(this).data('toast-id');

			navigator.clipboard.writeText(url).then(function () {
				var $toastWrap = $('._toast');
				var $toastItem = $toastWrap.find('._toast-item[data-toast-id="' + toastId + '"]');

				if ($toastItem.length) {
					$toastItem.stop(true, true).removeClass('counting-down').show();
				} else {
					$toastItem = $(
						'<div class="_toast-item" data-toast-id="' + toastId + '">' +
							'<i class="lni lni-check-circle-1"></i>' +
							'<div>Link copied!<span>Paste this link into your LMS, email, or class portal.</span></div>' +
						'</div>'
					).hide();
					$toastWrap.prepend($toastItem);
					$toastItem.fadeIn(250);
				}

				$toastItem.css('--duration', duration + 'ms');
				setTimeout(function () { $toastItem.addClass('counting-down'); }, 20);
				clearTimeout($toastItem.data('removeTimeout'));
				var removeTimeout = setTimeout(function () { $toastItem.fadeOut(250, function () { $(this).remove(); }); }, duration);
				$toastItem.data('removeTimeout', removeTimeout);
			}).catch(function (err) { console.error('Copy failed', err); });
		});
	});

})(jQuery);
