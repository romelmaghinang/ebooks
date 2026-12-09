/*
	----------------------------------------------------------------
	Up Next: end-of-video popup on read-along books (pattern from
	lote4kids up-next.js, book mode only)

	When the video ends, popup-end-video.php's markup opens over the player
	with the next book and an 8-second countdown; at 0 the next book's page
	opens with ?ebo_autoplay=1 and plays straight away. The countdown holds
	while the viewer is busy with the popup (mouse over it, a tap inside it,
	focus on a button, a Learning overlay open) and carries on by itself
	after 30 seconds without any activity, so an unattended screen keeps
	reading.

	jQuery ready, not straight away: book.js makes window.eboBookPlayer in
	its own ready handler, which runs first because book.js is enqueued
	first.
	----------------------------------------------------------------
*/
jQuery(function () {
	'use strict';

	const popup = document.getElementById('ebo-end-video-popup');
	if (!popup) return;

	const host = document.querySelector('.video-wrapper');
	const player = window.eboBookPlayer;
	if (!host || !player) {
		popup.remove();
		return;
	}
	host.appendChild(popup);

	const IDLE_MS = 30000;
	const countdownSeconds = Number(popup.dataset.countdown) || 8;
	const nextURL = popup.dataset.nextUrl || '';
	const closeBtn = popup.querySelector('.ebo-end-video-popup__close');
	const dialog = popup.querySelector('.ebo-end-video-popup__dialog');
	const countdownNumber = popup.querySelector('[data-countdown-number]');
	const countdownLabel = popup.querySelector('[data-countdown-label]');
	const canHover = window.matchMedia('(hover: hover) and (pointer: fine)');

	let isOpen = false;
	let remaining = countdownSeconds * 1000;
	let deadline = 0;
	let tickTimer = null;
	let idleTimer = null;
	let idleDeadline = 0;
	let paused = false;
	let forcedRun = false;    // the idle timeout restarted the countdown: nothing holds it now
	let overlayPause = false; // a Learning overlay is open
	let touchPaused = false;
	let lastFocus = null;
	let openingFocus = false;

	const hasNext = () => isOpen && !!nextURL;
	const isPopupHovered = () => canHover.matches && popup.matches(':hover');

	function setCountdownText() {
		const seconds = Math.max(0, Math.ceil(remaining / 1000));
		popup.style.setProperty('--ebo-countdown-progress', String(Math.min(1, remaining / (countdownSeconds * 1000))));
		if (countdownNumber) countdownNumber.textContent = String(seconds);
		// the live region only speaks whole seconds, not every 100ms tick
		if (countdownLabel && countdownLabel.dataset.seconds !== String(seconds)) {
			countdownLabel.dataset.seconds = String(seconds);
			countdownLabel.textContent = `Up Next plays in ${seconds}s`;
		}
	}

	function clearTimers() {
		window.clearInterval(tickTimer);
		window.clearTimeout(idleTimer);
		tickTimer = null;
		idleTimer = null;
		idleDeadline = 0;
	}

	// Over the video when it fits; on a small player (phones, narrow tablets) it
	// would have to scroll, hiding the countdown and Play now, so it drops below
	// the video as a card instead (up-next.css: .has-up-next-below)
	function fitToPlayer() {
		host.classList.remove('has-up-next-below');
		const scroller = popup.querySelector('.ebo-end-video-popup__scroll');
		if (scroller && scroller.scrollHeight > scroller.clientHeight + 1) {
			host.classList.add('has-up-next-below');
			const r = popup.getBoundingClientRect();
			if (r.bottom > window.innerHeight) {
				popup.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
			}
		}
	}

	function hidePopup() {
		clearTimers();
		host.classList.remove('has-up-next-below');
		popup.classList.remove('is-open');
		popup.setAttribute('aria-hidden', 'true');
		isOpen = false;
		paused = false;
		forcedRun = false;
		overlayPause = false;
		touchPaused = false;
		remaining = countdownSeconds * 1000;
		if (lastFocus && document.contains(lastFocus)) lastFocus.focus({ preventScroll: true });
		lastFocus = null;
	}

	// autoplayed reads are tagged in the next page's 1062 title (single-book.php),
	// so the countdown's effect can be measured apart from a "Play now" click
	function playNext(isAutoplay) {
		if (!hasNext()) return;
		clearTimers();
		const target = new URL(nextURL, window.location.href);
		target.searchParams.set('ebo_autoplay', '1');
		if (isAutoplay) target.searchParams.set('ebo_read_method', 'autoplayed');
		window.location.assign(target.href);
	}

	function startCountdown() {
		if (!hasNext() || tickTimer || paused) return;
		deadline = Date.now() + remaining;
		tickTimer = window.setInterval(() => {
			remaining = Math.max(0, deadline - Date.now());
			setCountdownText();
			if (remaining <= 0) playNext(true);
		}, 100);
	}

	function pauseCountdown() {
		if (!hasNext() || paused || forcedRun) return;
		paused = true;
		if (tickTimer) {
			remaining = Math.max(0, deadline - Date.now());
			window.clearInterval(tickTimer);
			tickTimer = null;
			setCountdownText();
		}
		resetInactivityTimer();
	}

	function resumeCountdown() {
		if (!hasNext() || !paused || forcedRun || overlayPause || touchPaused) return;
		paused = false;
		window.clearTimeout(idleTimer);
		idleTimer = null;
		idleDeadline = 0;
		startCountdown();
	}

	function resetInactivityTimer() {
		if (!hasNext() || !paused || forcedRun || overlayPause || touchPaused) return;
		window.clearTimeout(idleTimer);
		idleDeadline = Date.now() + IDLE_MS;
		idleTimer = window.setTimeout(continueAfterInactivity, IDLE_MS);
	}

	function continueAfterInactivity() {
		if (!hasNext() || !paused || forcedRun || overlayPause || touchPaused) return;
		// another tab in front: wait until the viewer is back (checkInactivityDeadline)
		if (document.visibilityState !== 'visible') return;
		remaining = countdownSeconds * 1000;
		forcedRun = true;
		paused = false;
		idleDeadline = 0;
		setCountdownText();
		startCountdown();
	}

	// hold the countdown while a Learning overlay is open; the observer below
	// restarts it once the last one closes
	function pauseForOverlay() {
		forcedRun = false;
		overlayPause = true;
		paused = true;
		if (tickTimer) remaining = Math.max(0, deadline - Date.now());
		clearTimers();
	}

	function open() {
		// a fullscreen player sits above the popup, so the countdown would run
		// unseen; rejects when not fullscreen, which is fine
		player.exitFullscreen().catch(() => {});
		clearTimers();
		isOpen = true;
		remaining = countdownSeconds * 1000;
		paused = false;
		forcedRun = false;
		overlayPause = false;
		touchPaused = false;
		if (countdownLabel) delete countdownLabel.dataset.seconds;
		setCountdownText();
		rotateSuggestion();
		popup.classList.add('is-open');
		popup.setAttribute('aria-hidden', 'false');
		fitToPlayer();

		// nothing queued to autoplay, so the viewer needs a way out
		if (closeBtn) closeBtn.hidden = !!nextURL;

		// Play now first; the flag stops this focus counting as the viewer
		// picking a button (focusin below), which would hold the countdown
		lastFocus = document.activeElement;
		const first = popup.querySelector('.ebo-end-video-popup__play') || popup.querySelector('.ebo-end-video-popup__cta');
		if (first) {
			openingFocus = true;
			first.focus({ preventScroll: true });
			openingFocus = false;
		}

		if (nextURL) {
			if (isPopupHovered()) pauseCountdown();
			else startCountdown();
		}
	}

	// the page-load 1062 only fires once per visit, so a replay logs its own,
	// tagged " Read Again" the same way lote4kids does
	function logReadAgain() {
		if (!popup.dataset.bookId) return;
		fetch(popup.dataset.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
			body: new URLSearchParams({
				action: 'ebo_addWebActivityViaAjax',
				alert_code: '1062',
				story_id: popup.dataset.bookId,
				story_title: (popup.dataset.bookTitle || '') + ' Read Again',
				type: popup.dataset.bookType || '',
			}),
		}).then((response) => {
			if (!response.ok) throw new Error(`Activity log request failed (${response.status})`);
			return response.json();
		}).then((result) => {
			if (result.status !== 1) console.error('Unable to log Read again:', result.message || result);
		}).catch((error) => console.error('Unable to log Read again:', error));
	}

	// ---- Suggested: one prompt at a time, arrows and dots to move along ----
	// Each showing starts on the prompt after the last one shown (remembered in
	// this browser), so a member who finishes book after book sees all four in
	// turn, as lote4kids' Suggested rotates.
	const suggestions = Array.from(popup.querySelectorAll('.ebo-end-video-popup__suggestion'));
	const suggestionDots = Array.from(popup.querySelectorAll('.ebo-end-video-popup__carousel-dot'));
	const suggestionSlides = popup.querySelector('.ebo-end-video-popup__carousel-slides');
	const ROTATION_KEY = 'eboUpNextSuggestion';
	let suggestionIndex = 0;

	function showSuggestion(index) {
		if (!suggestions.length) return;
		suggestionIndex = (index + suggestions.length) % suggestions.length;
		// the row of prompts slides along (up-next.css); the ones out of view
		// are out of the tab order and away from screen readers
		if (suggestionSlides) suggestionSlides.style.transform = `translateX(${-100 * suggestionIndex}%)`;
		suggestions.forEach((card, i) => {
			const shown = i === suggestionIndex;
			card.inert = !shown;
			if (shown) card.removeAttribute('aria-hidden');
			else card.setAttribute('aria-hidden', 'true');
		});
		suggestionDots.forEach((dot, i) => {
			if (i === suggestionIndex) dot.setAttribute('aria-current', 'true');
			else dot.removeAttribute('aria-current');
		});
	}

	function rotateSuggestion() {
		if (suggestions.length < 2) return;
		let last = -1;
		try { last = parseInt(window.localStorage.getItem(ROTATION_KEY), 10); } catch (e) { /* storage off: start at the first */ }
		// the prompt a showing opens on is just there, not slid to
		if (suggestionSlides) suggestionSlides.style.transition = 'none';
		showSuggestion(Number.isFinite(last) ? last + 1 : 0);
		if (suggestionSlides) {
			void suggestionSlides.offsetWidth;   // apply the jump before turning the slide back on
			suggestionSlides.style.transition = '';
		}
		try { window.localStorage.setItem(ROTATION_KEY, String(suggestionIndex)); } catch (e) { /* no memory: fine */ }
	}

	popup.querySelectorAll('.ebo-end-video-popup__carousel-arrow').forEach((arrow) => {
		arrow.addEventListener('click', () => showSuggestion(suggestionIndex + (arrow.classList.contains('is-prev') ? -1 : 1)));
	});
	suggestionDots.forEach((dot, i) => dot.addEventListener('click', () => showSuggestion(i)));

	// the PDF activity opens in a new tab: log it as the sidebar's Related
	// Activities links do (1060, book.js), and hold the countdown so the next
	// book doesn't start behind the viewer's back -- it carries on 30s after
	// they come back, as any other hold does
	function logPdfActivity(link) {
		fetch(popup.dataset.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
			body: new URLSearchParams({
				action: 'ebo_addWebActivityViaAjax',
				alert_code: '1060',
				activity_name: link.dataset.activityName || '',
				activity_title: link.dataset.activityTitle || '',
				activity_type: link.dataset.activityType || '',
			}),
		}).then((response) => {
			if (!response.ok) throw new Error(`Activity log request failed (${response.status})`);
			return response.json();
		}).then((result) => {
			if (result.status !== 1) console.error('Unable to log the PDF activity:', result.message || result);
		}).catch((error) => console.error('Unable to log the PDF activity:', error));
	}

	if (closeBtn) closeBtn.addEventListener('click', hidePopup);

	popup.addEventListener('click', (event) => {
		if (event.target.closest('.ebo-end-video-popup__play, .ebo-end-video-popup__book')) {
			event.preventDefault();
			playNext(false);
			return;
		}

		const pdfLink = event.target.closest('[data-pdf-activity]');
		if (pdfLink) {
			logPdfActivity(pdfLink);
			pauseCountdown();
			return;   // the link opens its new tab
		}

		const learning = event.target.closest('[data-learning-index]');
		if (learning) {
			event.preventDefault();
			// the sidebar's own button, so the overlay, its activity log and
			// closing all behave as usual
			const trigger = document.querySelector(`.sidebar__item.learning [data-index="${learning.dataset.learningIndex}"]`);
			if (!trigger) {
				console.error('Unable to find the Learning button:', learning.dataset.learningIndex);
				return;
			}
			pauseForOverlay();
			trigger.click();
			return;
		}

		if (event.target.closest('[data-read-again]')) {
			event.preventDefault();
			hidePopup();
			logReadAgain();
			player.setCurrentTime(0)
				.then(() => player.play())
				.catch((error) => console.warn('Unable to replay the video:', error));
		}
	});

	popup.addEventListener('pointerenter', (event) => {
		if (event.pointerType === 'mouse') pauseCountdown();
	});
	popup.addEventListener('pointerleave', (event) => {
		if (event.pointerType === 'mouse') resumeCountdown();
	});
	// a tap inside the dialog holds the countdown; a tap anywhere else lets it go
	document.addEventListener('pointerdown', (event) => {
		if (event.pointerType !== 'touch' || !hasNext()) return;
		if (dialog.contains(event.target)) {
			forcedRun = false;
			touchPaused = true;
			pauseCountdown();
		} else if (touchPaused) {
			touchPaused = false;
			resumeCountdown();
		}
	});
	// keyboard: Tab onto a Learning or Watch again button holds it
	popup.addEventListener('focusin', (event) => {
		if (openingFocus) return;
		if (event.target.closest('.ebo-end-video-popup__cta') && event.target.matches(':focus-visible')) pauseCountdown();
	});
	popup.addEventListener('focusout', (event) => {
		if (event.target.closest('.ebo-end-video-popup__cta') && !isPopupHovered()) resumeCountdown();
	});
	popup.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !nextURL && isOpen) hidePopup();
	});

	['pointermove', 'click', 'keydown'].forEach((type) => document.addEventListener(type, resetInactivityTimer));
	const checkInactivityDeadline = () => {
		if (document.visibilityState === 'visible' && paused && idleDeadline && Date.now() >= idleDeadline) {
			continueAfterInactivity();
		}
	};
	document.addEventListener('visibilitychange', checkInactivityDeadline);
	window.addEventListener('focus', checkInactivityDeadline);

	// the sidebar's own Learning buttons (and the dashboard) hold it too while
	// the popup shows. Capture phase, so it runs before book.js opens the overlay.
	document.addEventListener('click', (event) => {
		if (!hasNext() || !popup.classList.contains('is-open')) return;
		// not the guide: it opens in a new tab, with no overlay to wait for
		if (event.target.closest('.sidebar__item.learning .quiz__btn, .sidebar__item.learning .assessment__btn, .sidebar__item.learning .tool__btn, .sidebar__item.learning .ld__btn')) pauseForOverlay();
	}, true);

	// book.js closes overlays with fadeOut (display: none at the end), so watch
	// their style and restart the countdown when the last one has gone
	const overlayObserver = new MutationObserver(() => {
		if (!overlayPause) return;
		const anyOpen = Array.from(document.querySelectorAll('.embed__overlay'))
			.some((overlay) => getComputedStyle(overlay).display !== 'none');
		if (anyOpen) return;
		overlayPause = false;
		touchPaused = false;
		if (hasNext() && !isPopupHovered()) {
			paused = false;
			startCountdown();
		}
	});
	document.querySelectorAll('.embed__overlay').forEach((overlay) => {
		overlayObserver.observe(overlay, { attributes: true, attributeFilter: ['style', 'class'] });
	});

	// back/forward cache restores the page with the popup open and its timers stale
	window.addEventListener('pageshow', (event) => {
		if (event.persisted) hidePopup();
	});

	player.ready().then(() => {
		const params = new URLSearchParams(window.location.search);
		// drop the hand-off params so a refresh or a copied link can't re-log or
		// fake an autoplay. Every read along now plays on load (book.js), so the
		// next book needs no play() of its own here; ebo_read_method still tags
		// the visit as autoplayed or clicked (single-book.php).
		if (params.has('ebo_autoplay') || params.has('ebo_read_method')) {
			const clean = new URL(window.location.href);
			clean.searchParams.delete('ebo_autoplay');
			clean.searchParams.delete('ebo_read_method');
			window.history.replaceState(null, '', clean.href);
		}
		player.on('ended', open);
	}).catch(() => {});
});
