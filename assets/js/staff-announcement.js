/*
	----------------------------------------------------------------
	Staff announcement popup (ported from LOTE4Kids)
	----------------------------------------------------------------
	Opens the Main Settings > Staff Announcement notice for signed-in staff.
	Enqueued only when there is something to show (see ebo_getStaffAnnouncement),
	so this file does no gating of its own beyond finding the markup.

	Dismissal is remembered in localStorage, and only when the reader actually
	closes it: navigating away without closing brings it back on the next page,
	which is the point -- it has not been read yet.

	The stored value is a hash of the announcement itself rather than a plain
	"dismissed" flag, so rewording Main Text in the CMS makes every stored value
	stale at once and the new notice opens for everyone, including the people who
	dismissed the previous one.

	Closing is recorded in dismiss(), which every close path goes through. The
	page scripts that bind their own handlers to .embed__overlay (book.js,
	library.js) answer the same three gestures this does, so on those pages both
	handlers fire -- theirs hides it, ours records it. Nothing else in the theme
	closes an overlay programmatically.
*/

jQuery(function ($) {

	var $popup = $('#staff-announcement-popup');
	if (!$popup.length) { return; }

	var STORE_KEY = 'eboStaffAnnouncement';

	// djb2 — short, stable, and enough to tell one announcement from another
	function hash(str) {
		var h = 5381;
		for (var i = 0; i < str.length; i++) { h = ((h << 5) + h + str.charCodeAt(i)) | 0; }
		return String(h >>> 0);
	}

	var version = hash($.trim($popup.find('.staff-announcement__body').html() || ''));

	/* Private windows and blocked site data make localStorage throw on access,
	   not just return null. Failing closed there would hide the announcement
	   outright, so both helpers swallow it: read fails -> treat as undismissed
	   and show it, write fails -> it opens again next page, which is the old
	   behaviour rather than a broken one. */
	function dismissed() {
		try { return window.localStorage.getItem(STORE_KEY) === version; }
		catch (e) { return false; }
	}

	function dismiss() {
		try { window.localStorage.setItem(STORE_KEY, version); } catch (e) {}
		$popup.fadeOut();
	}

	if (dismissed()) { return; }

	$popup.fadeIn();

	// the X, the backdrop and Escape -- the same three the other popups answer
	// to (see book.js), bound here because those handlers live in page-specific
	// scripts that are not loaded everywhere this popup is
	$popup.find('.embed__close').on('click', function (e) {
		e.preventDefault();
		dismiss();
	});

	$popup.on('click', function (e) {
		if (e.target === this) { dismiss(); }
	});

	$(document).on('keyup.staffAnnouncement', function (e) {
		if (e.key === 'Escape') { dismiss(); }
	});

});
