jQuery(function ($) {


	// populate the "library" field that's hidden in the comment form
	$('#custom_field_6939180959ceb-0_0').val($('#comment-library-name').val());

	// initialise the Vimeo player (for future events: ended, progress, etc.)
	var iframe = document.querySelector('.aiovg-player iframe');
	if (iframe && window.Vimeo && window.Vimeo.Player) {
		try {
			window.eboBookPlayer = new Vimeo.Player(iframe);
		} catch (e) {
			console.log('Vimeo player init failed:', e);
		}
	}

	// play the read along on page load, like the playlists do (pattern from
	// lote4kids single-book.php). A browser that blocks it just leaves the play
	// button showing; a page opened in a background tab gets one retry once it's
	// in view, rather than starting with nobody watching.
	if (window.eboBookPlayer) {
		var bookPlayer = window.eboBookPlayer;
		bookPlayer.ready().then(function () {
			bookPlayer.play().catch(function (error) {
				console.warn('Unable to autoplay the book:', error);
				if (document.visibilityState === 'visible') { return; }
				var retry = function () {
					if (document.visibilityState !== 'visible') { return; }
					document.removeEventListener('visibilitychange', retry);
					bookPlayer.play().catch(function () {});
				};
				document.addEventListener('visibilitychange', retry);
			});
		}).catch(function () {});
	}

	/*
	    ----------------------------------------------------------------
	    Quick copy link (same behavior as lote4kids)
	    ----------------------------------------------------------------
	*/

	$('.actions-wrapper .copy-link').on('click', function(e) {
	    e.preventDefault();

	    const url      = $(this).data('url');
	    const duration = 6000;
	    const toastId  = $(this).data('toast-id');

	    navigator.clipboard.writeText(url).then(function () {

	        const $toastWrap = $('._toast');

	        let $toastItem = $toastWrap.find(`._toast-item[data-toast-id="${toastId}"]`); // find existing toast for THIS button only

	        if ($toastItem.length) {
	            // RESET existing toast
	            $toastItem.stop(true, true).removeClass('counting-down').show();
	        } else {
	            // CREATE new toast
	            $toastItem = $(`
	                <div class="_toast-item" data-toast-id="${toastId}">
	                    <i class="lni lni-check-circle-1"></i>
	                    <div>Link copied!<span>Paste this link into your LMS, email, or class portal.</span></div>
	                </div>
	            `).hide();

	            $toastWrap.prepend($toastItem);
	            $toastItem.fadeIn(250);
	        }

	        $toastItem.css('--duration', duration + 'ms'); // set this toast's timer
	        setTimeout(() => { $toastItem.addClass('counting-down'); }, 20); // restart countdown bar
	        clearTimeout($toastItem.data('removeTimeout')); // clear old removal timer FOR THIS toast
	        const removeTimeout = setTimeout(function () { $toastItem.fadeOut(250, function () { $(this).remove(); }); }, duration);
	        $toastItem.data('removeTimeout', removeTimeout); // store timer on element

	    }).catch(function (err) {
	        console.error('Copy failed', err);
	    });
	});

	/*
	    ----------------------------------------------------------------
	    Related activities — record a 1060 web activity on click
	    (patterned from lote4kids activity.js; the link still opens in
	    its new tab, the logging is fire-and-forget)
	    ----------------------------------------------------------------
	*/

	$('.sidebar__item.related-activities .activities__btn').on('click', function() {
		$.ajax({
            url: book_ajax.url, // WP auto-provides this in admin; for frontend use wp_localize_script
            type: 'POST',
            data: {
                action: 'ebo_addWebActivityViaAjax',
                alert_code: '1060',
                activity_name: $(this).data('activity-name'),
                activity_title: $(this).data('activity-title'),
                activity_type: $(this).data('activity-type'),
            },
        });
	});

	/*
	    ----------------------------------------------------------------
	    Quiz overlay (same behavior as lote4kids)
	    ----------------------------------------------------------------
	*/

	// when clicked -> inject the embed and show the overlay, then log activity.
	// Quiz, Reading Assessment and Learning Tool all log a 1060 "activity" event,
	// but only the Quiz and Reading Assessment also log the 1062 "book view" event
	// (Quiz matching lote4kids) — the Learning Tool must fire a single 1060 only.
	$('.sidebar__item.learning .quiz__btn, .sidebar__item.learning .assessment__btn, .sidebar__item.learning .tool__btn').on('click', function() {
		var $btn = $(this);

		// The overlay sits over the book, it doesn't replace it, so a playing
		// read-along carries on narrating underneath the quiz/tool audio. Only
		// read_along renders the Vimeo iframe book.js attaches eboBookPlayer to --
		// flipbook and embedded books have no player, so this is a no-op there.
		if ($btn.data('book-type') === 'read_along' &&
			window.eboBookPlayer && typeof window.eboBookPlayer.pause === 'function') {
			window.eboBookPlayer.pause().catch(() => {});
		}

		var iframeCode = $('.iframe__wrap[data-index="' + $btn.data('index') + '"]').data('iframe');
		$('.iframe__wrap[data-index="' + $btn.data('index') + '"]').html(iframeCode);

		$('.embed__overlay[data-index="' + $btn.data('index') + '"]').fadeIn();
		$('body').addClass('_noscroll'); // prevent scrolling

		// log the activity (Quiz / Learning Tool) — lote4kids' 1060 log
		$.ajax({
			url: book_ajax.url,
			type: 'POST',
			data: {
				action: 'ebo_addWebActivityViaAjax',
				alert_code: '1060',
				activity_name: $btn.attr('title') || 'Quiz',
				activity_title: $btn.data('book-title'),
				activity_type: 'Embedded',
			},
		});

		// the 1062 "book view" event is for the Quiz and Reading Assessment only —
		// the Learning Tool must NOT register it (it fires the single 1060 above only)
		if ($btn.hasClass('quiz__btn') || $btn.hasClass('assessment__btn')) {
			$.ajax({
				url: book_ajax.url,
				type: 'POST',
				data: {
					action: 'ebo_addWebActivityViaAjax',
					alert_code: '1062',
					story_id: $btn.data('book-id'),
					story_title: $btn.data('book-title'),
					type: $btn.data('book-type'),
				},
			});
		}
	});

	// Learning Guide link -> log a 1060 "activity" event on click (fire-and-forget;
	// the link still opens in its new tab, same idea as the related-activities logging)
	$('.sidebar__item.learning .guide__btn').on('click', function() {
		var $btn = $(this);
		$.ajax({
			url: book_ajax.url,
			type: 'POST',
			data: {
				action: 'ebo_addWebActivityViaAjax',
				alert_code: '1060',
				activity_name: 'Guide',
				activity_title: $btn.data('book-title'),
				activity_type: 'Guide',
			},
		});
	});

	// auto-open the quiz overlay when the URL carries #quiz (same as lote4kids);
	// triggering the button (not the overlay directly) also fires the delegated
	// trial-checklist hook in main.js
	if (window.location.hash === '#quiz') {
		setTimeout(function() {
			$('.sidebar__item.learning .quiz__btn').first().trigger('click');
		}, 500);
	}

	// close overlay when background is clicked
	$('.embed__overlay').on('click', function() {
		$(this).fadeOut();
		$('body').removeClass('_noscroll'); // restore scroll
		$('.iframe__wrap iframe').attr('src', '');
	});

	// close overlay when X is clicked
	$('.embed__overlay .embed__close').on('click', function(e) {
		e.preventDefault();
		$(this).closest('.embed__overlay').fadeOut();
		$('body').removeClass('_noscroll'); // restore scroll
		$('.iframe__wrap iframe').attr('src', '');
	});

	// close overlay when ESC is pressed
	$(document).on('keyup.embedOverlay', function(e) {
		if (e.key === "Escape") {
			$('.embed__overlay:visible').fadeOut();
			$('body').removeClass('_noscroll'); // restore scroll
			$('.iframe__wrap iframe').attr('src', '');
		}
	});

	// do NOT close when the box inside the overlay is clicked
	$('.embed__overlay .embed__wrap').on('click', function(e) {
		e.stopPropagation();
	});

});

/* 
    ----------------------------------------------------------------
    Script for flipbook
    ----------------------------------------------------------------
*/

// pdf.js is only enqueued for flipbooks (functions.php), so a read-along or
// embedded book page has no pdfjsLib -- guard it or this line throws and stops
// the rest of book.js
if (window.pdfjsLib) {
    pdfjsLib.GlobalWorkerOptions.workerSrc = "https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js";
}

// updated size variants
const BASE_VARIANTS = {
    'square':    	{ width: 1040, height: 600 },
    'square-1':  	{ width: 1850, height: 1400 },
    'square-2':  	{ width: 925,  height: 1400 },
    'square-3':  	{ width: 1497, height: 1961 },
    'landscape': 	{ width: 1100, height: 450 },
    'portrait':  	{ width: 900,  height: 650 },
    'portrait-2':  	{ width: 1000, height: 650 },
};

function getSizeVariant(layout) 
{
    const base  = BASE_VARIANTS[layout] || BASE_VARIANTS.square;
    const ratio = base.height / base.width;

    const container = document.querySelector('.flipbook-parent');
    const style = window.getComputedStyle(container);
	const paddingLeft = parseFloat(style.paddingLeft) || 0;
	const paddingRight = parseFloat(style.paddingRight) || 0;
	const availableWidth = container.clientWidth - paddingLeft - paddingRight;

    const width  = Math.min(availableWidth, base.width);
    const height = Math.round(width * ratio);

    return { width, height };
}

// How many pages are drawn before the book is shown; the rest render in the
// background. Four covers the opening spread even with the double-page
// leading sheet.
const FLIPBOOK_FIRST_PAGES = 4;

// Bumped on every convertPDF() call. A rebuild (resize, refresh, LTR/RTL
// toggle) empties #flipbook and starts again, so an older call that is still
// sizing or rendering pages must stop rather than append into the new book.
let flipbookBuildId = 0;

async function convertPDF(ltr)
{

	showLoader();
	const buildId = ++flipbookBuildId;

    const flipbookDetails = document.getElementById('flipbook-details');
    let url = ltr ? flipbookDetails.dataset.pdf : flipbookDetails.dataset.rtl;

    // Fetch the PDF from the page's CURRENT origin so pdf.js stays same-origin and
    // doesn't throw a CORS error when the site is served via a proxy host
    // (OpenAthens/EZproxy). Keeps the path/query, just swaps the host to whatever
    // is currently being used. On a normal (non-proxied) load this is a no-op.
    try {
        const u = new URL(url, window.location.href);
        url = window.location.origin + u.pathname + u.search;
    } catch (e) { /* leave url as-is if it can't be parsed */ }

    // use layout instead of size
    const fb_layout = flipbookDetails.dataset.layout;
    // const size = SIZE_VARIANTS[fb_layout] || SIZE_VARIANTS.square;
    const size = getSizeVariant(fb_layout);


    const pdf = await pdfjsLib.getDocument(url).promise;
    if (buildId !== flipbookBuildId) { return; }
    const container = document.getElementById("flipbook");

    // Size every page's canvas up front (cheap: no drawing), so turn.js gets the
    // book's full page count from the start -- the end-of-book checks here and in
    // learning-journey.js read turn('pages') -- and draw only the first few
    // before showing the book. Drawing every page first is what kept long
    // flipbooks on the loader. turn.js moves these same canvas elements into its
    // page wrappers, so drawing into them later still shows up.
    const pages = [];
    for (let i = 1; i <= pdf.numPages; i++)
    {
        const page = await pdf.getPage(i);
        if (buildId !== flipbookBuildId) { return; }

        // scale PDF width to match selected layout width
        const unscaledViewport = page.getViewport({ scale: 1 });
        const scale = size.width / unscaledViewport.width;
        const viewport = page.getViewport({ scale });

        const canvas = document.createElement("canvas");
        canvas.width = viewport.width;
        canvas.height = viewport.height;

        container.appendChild(canvas);
        pages.push({ page, viewport, canvas });
    }

    const drawPage = (p) => p.page.render({ canvasContext: p.canvas.getContext("2d"), viewport: p.viewport }).promise;

    const firstCount = Math.min(FLIPBOOK_FIRST_PAGES, pages.length);
    for (let i = 0; i < firstCount; i++)
    {
        await drawPage(pages[i]);
        if (buildId !== flipbookBuildId) { return; }
    }

    convertToFlipbook(ltr);

    // the rest, one at a time, in page order (not awaited: callers such as
    // learning-journey.js only need the book to be built)
    (async () => {
        for (let i = firstCount; i < pages.length; i++)
        {
            if (buildId !== flipbookBuildId) { return; }
            try { await drawPage(pages[i]); }
            catch (e) { console.warn('flipbook page ' + (i + 1) + ' failed to render', e); }
        }
    })();
}

if (document.getElementById('flipbook') && window.pdfjsLib) { convertPDF(true); }

function convertToFlipbook(ltr) {

  	jQuery(function ($) {

		// hide the both audio wrappers by default
		$('.flipbook-audio').hide();
		$('.flipbook-audio-bilingual').hide();
		$('.flipbook-audio audio').off('ended.autoplay'); // clear any stale autoplay listeners from a previous build
		$('#flipbook-btn-autoplay').removeClass('active') // reset autoplay button to its default (play) state
			.children('i').removeClass('pulse-shadow').removeClass('lni-pause').addClass('lni-play');
		disableRefreshBtn(); // hide refresh button on load

	  	// flipbook details
	  	var fb_rtl   		= $('#flipbook-details').data('rtl');
		var fb_layout 		= $('#flipbook-details').data('layout'); 
		var fb_doublepage  	= $('#flipbook-details').data('doublepage');
		// var size 		= SIZE_VARIANTS[fb_layout] || SIZE_VARIANTS.square; // match layout to size variant
		var size 			= getSizeVariant(fb_layout);
		var resizeTimer;
		var isAutoplaying   = false; // autoplay state
		var autoplayTimer   = null;  // lead-in / tail-out / no-audio timer
		var autoplayPlayingEl = null; // the <audio> element autoplay is currently playing

		// resize wrapper based on book layout
		$('.flipbook-wrapper').css('width', size.width+'px');
		$('.flipbook-wrapper').css('height', size.height+'px');

		if (fb_doublepage) { $("#flipbook").prepend('<div class="sheet"></div>'); }

		if (ltr) { setupLtrControls(); } else { setupRtlControls(); }

		// initialize book
		$("#flipbook").turn({
			width: size.width,
			height: size.height,
			autoCenter: true,
			overlays: true,
			display: 'double',
			direction: (ltr == true ? 'ltr' : 'rtl'),
			gradients: true,
			acceleration: true,
			duration: 500,
			page: (fb_doublepage == true ? 3 : 1),
			turnCorners: 'tl,tr',
		});

		// controls --> refresh
		$("#flipbook-btn-refresh").off('click').on('click', function() {
			if (isRefreshBtnActive())
			{
				stopAllAudio();
		    	destroyFlipbook();
    			convertPDF(true); 

				// record web activity
				$.ajax({
		            url: book_ajax.url, // WP auto-provides this in admin; for frontend use wp_localize_script
		            type: 'POST',
		            data: {
		                action: 'ebo_addWebActivityViaAjax',
		                alert_code: '1062',
				        story_id: $('body').data('book-id'),
				        story_title: $('body').data('book-title'),
				        language: $('body').data('book-lang'),
				        type: 'flipbook',
		            },
		        });

    			/*
				if (fb_doublepage) { $('#flipbook').turn('page', 3); }
				else { $('#flipbook').turn('page', 1); }

				$('#flipbook-btn-audio').removeClass('active');
				$('#flipbook-btn-audio').children('i').removeClass('pulse-shadow');
				$('#flipbook-btn-audio-bilingual').removeClass('active');
				$('#flipbook-btn-audio-bilingual').children('i').removeClass('pulse-shadow');
				stopAllAudio();
				*/
			}
		});

		// controls --> next
		$("#flipbook-btn-next").off('click').on('click', function() {
			if (isNextBtnActive()) {
				$("#flipbook").turn("next");
				// keep autoplay going: play the page we just landed on
				if (isAutoplaying) { autoplayPlayCurrentPage(); }
			}
		});

		// controls --> previous
		$("#flipbook-btn-prev").off('click').on('click', function() {
			if (isPrevBtnActive()) {
				$("#flipbook").turn("previous");
				// keep autoplay going: play the page we just landed on
				if (isAutoplaying) { autoplayPlayCurrentPage(); }
			}
		});

		// controls --> fullscreen
		$("#flipbook-btn-fullscreen").off('click').on('click', function() {
		    toggleFakeFullscreen();
		});	

		$(window).off('resize.flipbook').on('resize.flipbook', function() {
		    if ($('.flipbook-parent').hasClass('is-fullscreen')) {
		        // fullscreen: just scale, no need to regenerate
		        updateFullscreenScale();
		    } else {
		        // normal: debounce regeneration to avoid firing mid-drag
		        clearTimeout(resizeTimer);
		        resizeTimer = setTimeout(function() {
		            const newSize = getSizeVariant(fb_layout);
		            // only regenerate if width actually changed
		            if (newSize.width !== size.width) {
		                stopAllAudio();
		                destroyFlipbook();
		                convertPDF(ltr);
		            }
		        }, 300); // wait 300ms after resize stops
		    }
		});

		// controls --> play audio file
		$('#flipbook-btn-audio').off('click').on('click', function()
		{
			if (isAutoplaying) { stopAutoplay(); } // manual audio control cancels autoplay
			toggleAudioPulse(this);
			deactivateAudioBilingualOption();

		    if (isAudioPlayerActive) 
		    { 
		    	stopAllAudio();
		    	playAudioFile(getCurrentAudioPage($("#flipbook").turn("page"))); 
		    }
		});

		// controls --> play audio bilingual file
		$('#flipbook-btn-audio-bilingual').off('click').on('click', function()
		{
		    if (isAutoplaying) { stopAutoplay(); } // manual audio control cancels autoplay
		    toggleAudioPulse(this);
		    deactivateAudioOption();

		    if (isAudioBilingualPlayerActive)
		    {
		    	stopAllAudio();
		    	playAudioBilingualFile(getCurrentAudioPage($("#flipbook").turn("page")));
		    }
		});

		// controls --> autoplay: read the book aloud page by page, turning to the
		// next page each time the current page's audio finishes
		$('#flipbook-btn-autoplay').off('click').on('click', function()
		{
			if (isAutoplaying) { stopAutoplay(); }
			else { startAutoplay(); }
		});

		// when a page turn completes during autoplay, play that page's audio
		$("#flipbook").off('turned.autoplay').on('turned.autoplay', function(event, page)
		{
			if (isAutoplaying) { autoplayPlayCurrentPage(); }
		});

		// clicking a control button cancels autoplay, EXCEPT:
		// - the autoplay button itself (toggles in its own handler)
		// - next / prev, which keep autoplay running and continue from the landed page
		// - the audio buttons, which cancel in their own handlers before manual playback
		var autoplayKeepButtons = ['flipbook-btn-autoplay', 'flipbook-btn-next', 'flipbook-btn-prev'];
		$('.flipbook-controls').off('click.autoplaycancel').on('click.autoplaycancel', 'button', function()
		{
			if (autoplayKeepButtons.indexOf(this.id) !== -1) { return; }
			if (isAutoplaying) { stopAutoplay(); }
		});

		// controls --> rtl
		$('#flipbook-btn-rtl').off('click').on('click', function() 
		{
			if (isCurrentlyInLTR()) 
			{
				stopAllAudio();
			    destroyFlipbook();
			 	convertPDF(false);

				// record web activity
				$.ajax({
		            url: book_ajax.url, // WP auto-provides this in admin; for frontend use wp_localize_script
		            type: 'POST',
		            data: {
		                action: 'ebo_addWebActivityViaAjax',
		                alert_code: '1062',
				        story_id: $('body').data('book-id'),
				        story_title: $('body').data('book-title') + ' R2L',
				        language: $('body').data('book-lang'),
				        type: 'flipbook',
		            },
		        });
			 }
		});

		// controls --> ltr
		$('#flipbook-btn-ltr').off('click').on('click', function() 
		{	
			if (isCurrentlyInRTL()) 
			{
				stopAllAudio();
			    destroyFlipbook();
	    		convertPDF(true); 

				// record web activity
				$.ajax({
		            url: book_ajax.url, // WP auto-provides this in admin; for frontend use wp_localize_script
		            type: 'POST',
		            data: {
		                action: 'ebo_addWebActivityViaAjax',
		                alert_code: '1062',
				        story_id: $('body').data('book-id'),
				        story_title: $('body').data('book-title') + ' L2R',
				        language: $('body').data('book-lang'),
				        type: 'flipbook',
		            },
		        });
	    	}
		});

  		// controls -> left and right arrow buttons on the keyboard
		$(document).off('keyup.flipbookArrows').on('keyup.flipbookArrows', function(e) 
		{
		    if (e.key === "ArrowRight") { $("#flipbook-btn-next").trigger('click'); }
		    if (e.key === "ArrowLeft")  { $("#flipbook-btn-prev").trigger('click'); }
		});

		// controls -> F key for fullscreen
		$(document).off('keyup.flipbookFullscreen').on('keyup.flipbookFullscreen', function(e) {
		    if (e.key === 'f' || e.key === 'F') {
		        $("#flipbook-btn-fullscreen").trigger('click');
		    }
		});

		// controls -> close fullscreen using ESC button
		$(document).off('keyup.flipbookEsc').on('keyup.flipbookEsc', function(e) 
		{
		    if (e.key === "Escape") {
		        if ($('.flipbook-parent').hasClass('is-fullscreen')) {
		            toggleFakeFullscreen();
		        }
		    }
		});

		getCurrentAudioPage($("#flipbook").turn("page"));

		// page turning
		$("#flipbook").bind('turning', function(event, page) 
		{
			// prevent users from going to page 1 if book is double paged
			if (fb_doublepage) {
			    if (page === 1) {
			        event.preventDefault();
			        $(this).turn('page', 3);
			    }
			}

		    var totalPages = (fb_doublepage) ? (parseInt($(this).turn('pages'))-1) : $(this).turn('pages'); 
		    var firstPage = (fb_doublepage) ? 3 : 1; 

		    // disable next button if reached the last page
		    if (page === totalPages) { disableNextBtn(); } 
		    else { enableNextBtn(); }

			// disable prev button if reached the first page
		    if ((page === firstPage) || (page === 1)) { disablePrevBtn(); disableRefreshBtn(); } 
		    else { enablePrevBtn(); enableRefreshBtn(); }

		    stopAllAudio();
		    if (isAudioPlayerActive()) { playAudioFile(getCurrentAudioPage(page)); }
		    else if (isAudioBilingualPlayerActive()) { playAudioBilingualFile(getCurrentAudioPage(page)); }
		    else { getCurrentAudioPage(page); }
		});

		/*
	    // full page navigation
		$("#flipbook").off('click').on('click', function(e) 
		{
			let offset = $(this).offset();
			let x = e.pageX || (e.originalEvent.touches ? e.originalEvent.touches[0].pageX : 0);
			let pageWidth = $(this).width() / 2;

			if (x - offset.left < pageWidth) { $(this).turn('previous'); } 
			else { $(this).turn('next'); }
		});
		*/

		// full page navigation with RTL support
		$("#flipbook").off('click').on('click', function(e) 
		{
		    let $this = $(this);
		    let offset = $this.offset();
		    let x = e.pageX || (e.originalEvent.touches ? e.originalEvent.touches[0].pageX : 0);
		    let pageWidth = $this.width() / 2;

		    if (ltr) 
		    {
	         	if (x - offset.left < pageWidth) { $this.turn('previous'); } 
	         	else { $this.turn('next'); }
		    } 
		    else 
		    {
		       	if (x - offset.left < pageWidth) { $this.turn('next'); }
		       	else { $this.turn('previous'); }
		    }
		});

		// corner peel hint on hover (top-right over right half, top-left over left half)
		var $fb = $("#flipbook");
		var currentPeel = null;
		var lastMouseX = null; // track cursor x relative to flipbook so we can re-peel after a page turn
		var hoveredBtnSide = null; // track which control button is hovered so peel re-applies after a turn
		// in rtl, next sits on the left and prev on the right — flip the corners accordingly
		var nextSide = ltr ? 'tr' : 'tl';
		var prevSide = ltr ? 'tl' : 'tr';

		function applyPeel(side) {
			if (currentPeel === side) return;
			try {
				// clear any in-progress peel instantly before starting a new one
				// this prevents mid-animation "diagonal" artifacts when switching sides
				// or re-entering the book before the previous unpeel finishes
				if (currentPeel !== null) { $fb.turn('peel', false, false); }
				currentPeel = side;
				if (side) { $fb.turn('peel', side, true); }
			} catch (err) {}
		}

		function peelFromX(x) {
			if (x === null) { applyPeel(null); return; }
			var pageWidth = $fb.width() / 2;
			var leftHalf = (x < pageWidth);
			// in ltr: left=prev, right=next; in rtl: left=next, right=prev
			var goingNext = ltr ? !leftHalf : leftHalf;
			var side = leftHalf ? 'tl' : 'tr';

			// don't peel if there's no page to turn to in that direction
			if (goingNext && !isNextBtnActive()) { applyPeel(null); return; }
			if (!goingNext && !isPrevBtnActive()) { applyPeel(null); return; }

			applyPeel(side);
		}

		$fb.off('mousemove.peel mouseleave.peel turned.peel');

		$fb.on('mousemove.peel', function(e) {
			var offset = $fb.offset();
			lastMouseX = (e.pageX || 0) - offset.left;
			peelFromX(lastMouseX);
		});

		$fb.on('mouseleave.peel', function() {
			lastMouseX = null;
			applyPeel(null);
		});

		// after a page turn, the peel state is consumed — re-apply based on last known cursor position
		// or based on which control button is still hovered
		$fb.on('turned.peel', function() {
			currentPeel = null;
			if (hoveredBtnSide === nextSide && isNextBtnActive()) { applyPeel(nextSide); return; }
			if (hoveredBtnSide === prevSide && isPrevBtnActive()) { applyPeel(prevSide); return; }
			peelFromX(lastMouseX);
		});

		// hovering the next/prev buttons triggers the same corner peel hint
		$("#flipbook-btn-next")
			.off('mouseenter.peel mouseleave.peel')
			.on('mouseenter.peel', function() {
				hoveredBtnSide = nextSide;
				if (isNextBtnActive()) { applyPeel(nextSide); }
			})
			.on('mouseleave.peel', function() {
				hoveredBtnSide = null;
				applyPeel(null);
			});

		$("#flipbook-btn-prev")
			.off('mouseenter.peel mouseleave.peel')
			.on('mouseenter.peel', function() {
				hoveredBtnSide = prevSide;
				if (isPrevBtnActive()) { applyPeel(prevSide); }
			})
			.on('mouseleave.peel', function() {
				hoveredBtnSide = null;
				applyPeel(null);
			});

		hideLoader(); // hide loading once done + show controls

		function getCurrentAudioPage(page) 
		{
			// get audio page
			var result = Math.floor((parseInt(page) / 2) + 1);
		    var audioPage = (page == 4) ? 3 : result;
		    return audioPage;
		}

		function enableNextBtn() { $("#flipbook-btn-next").removeClass('disabled'); return; }
		function enablePrevBtn() { $("#flipbook-btn-prev").removeClass('disabled'); return; }
		function enableRefreshBtn() { $("#flipbook-btn-refresh").removeClass('disabled'); return; }
		function enableLtrBtn() { $("#flipbook-btn-ltr").removeClass('disabled'); return; }
		function enableRtlBtn() { $("#flipbook-btn-rtl").removeClass('disabled'); return; }

		function disableNextBtn() { $("#flipbook-btn-next").addClass('disabled'); return; }
		function disablePrevBtn() { $("#flipbook-btn-prev").addClass('disabled'); return; }
		function disableRefreshBtn() { $("#flipbook-btn-refresh").addClass('disabled'); return; }
		function disableLtrBtn() { $("#flipbook-btn-ltr").addClass('disabled'); return; }
		function disableRtlBtn() { $("#flipbook-btn-rtl").addClass('disabled'); return; }

		function isPrevBtnActive() 
		{
			if ($('#flipbook-btn-prev').hasClass('disabled')) { return false; }
			else { return true; }
		}

		function isNextBtnActive() 
		{
			if ($('#flipbook-btn-next').hasClass('disabled')) { return false; }
			else { return true; }
		}

		function isRefreshBtnActive() 
		{
			if ($('#flipbook-btn-refresh').hasClass('disabled')) { return false; }
			else { return true; }
		}

		function isAudioPlayerActive() 
		{
			if ($('#flipbook-btn-audio').hasClass('active')) { return true; }
			else { return false; }
		}

		function isAudioBilingualPlayerActive() 
		{
			if ($('#flipbook-btn-audio-bilingual').hasClass('active')) { return true; }
			else { return false; }
		}

		function isCurrentlyInRTL() 
		{
			if ($('#flipbook-btn-rtl').hasClass('disabled')) { return true; }
			else { return false; }
		}

		function isCurrentlyInLTR() 
		{
			if ($('#flipbook-btn-ltr').hasClass('disabled')) { return true; }
			else { return false; }
		}

		function playAudioFile(audioPage) 
		{
			var audioElement = $('.flipbook-audio audio[data-page-number="'+audioPage+'"]');

		    if (isAudioPlayerActive() && (audioElement.length > 0)) // check too if audio element is present
		    {
			    $('.flipbook-audio').show(); // show the audio wrapper
			    $('.flipbook-audio audio[data-page-number="'+audioPage+'"]').fadeIn(); // show audio of current audioPage

			    const audio = audioElement.get(0);
				if (audio) { audio.play(); }
		    }
		}

		function playAudioBilingualFile(audioPage) 
		{
			var audioElement = $('.flipbook-audio-bilingual audio[data-page-number="'+audioPage+'"]');

		    if (isAudioBilingualPlayerActive() && (audioElement.length > 0)) // check too if audio element is present
		    {
			    $('.flipbook-audio-bilingual').show(); // show the audio wrapper
			    $('.flipbook-audio-bilingual audio[data-page-number="'+audioPage+'"]').fadeIn(); // show audio of current audioPage

			    const audio = audioElement.get(0);
				if (audio) { audio.play(); }
		    }
		}

		function stopAllAudio() 
		{
			$('.flipbook-audio').hide();
			$('.flipbook-audio audio').each(function () { this.pause(); this.currentTime = 0; }); // stop all audio
		    $('.flipbook-audio audio').hide(); // hide all other audio

			$('.flipbook-audio-bilingual').hide();
			$('.flipbook-audio-bilingual audio').each(function () { this.pause(); this.currentTime = 0; }); // stop all audio
		    $('.flipbook-audio-bilingual audio').hide(); // hide all other audio
		}

		function toggleAudioPulse(element)
		{
			$(element).toggleClass('active');
		    $(element).children('i').toggleClass('pulse-shadow');
		}

		// ----------------------------------------------------------------
		// Autoplay
		// ----------------------------------------------------------------
		// each page's audio is padded with a 1-second pause at the start (lead-in)
		// and a 1-second pause at the end (before turning the page).
		var AUTOPLAY_PAD_MS = 1000;

		function startAutoplay()
		{
			isAutoplaying = true;
			// show the pause icon while autoplay is running
			$('#flipbook-btn-autoplay').addClass('active')
				.children('i').addClass('pulse-shadow').removeClass('lni-play').addClass('lni-pause');
			autoplayPlayCurrentPage();
		}

		function stopAutoplay()
		{
			isAutoplaying = false;
			autoplayPlayingEl = null;
			if (autoplayTimer) { clearTimeout(autoplayTimer); autoplayTimer = null; }
			$('.flipbook-audio audio').off('ended.autoplay');
			// back to the play icon when autoplay is off
			$('#flipbook-btn-autoplay').removeClass('active')
				.children('i').removeClass('pulse-shadow').removeClass('lni-pause').addClass('lni-play');
			stopAllAudio();
		}

		// play the current page's audio, then advance to the next page when it ends
		function autoplayPlayCurrentPage()
		{
			if (!isAutoplaying) { return; }

			var audioPage    = getCurrentAudioPage($("#flipbook").turn("page"));
			var audioElement = $('.flipbook-audio audio[data-page-number="' + audioPage + '"]');

			// no audio for this page — stay for 3 seconds, then move on
			if (audioElement.length === 0)
			{
				autoplayPlayingEl = null;
				if (autoplayTimer) { clearTimeout(autoplayTimer); }
				stopAllAudio();
				autoplayTimer = setTimeout(autoplayNext, 3000);
				return;
			}

			var audio = audioElement.get(0);

			// duplicate call for the same page (e.g. a manual next/prev click AND the flipbook's
			// 'turned' event both fired): a lead-in/tail-out timer or playback is already in
			// progress for this element — leave it alone so we don't restart or double-schedule
			if (audio === autoplayPlayingEl && (autoplayTimer || (!audio.paused && !audio.ended))) { return; }

			if (autoplayTimer) { clearTimeout(autoplayTimer); autoplayTimer = null; }
			stopAllAudio();
			autoplayPlayingEl = audio;

			$('.flipbook-audio').show();
			audioElement.first().fadeIn();
			audio.currentTime = 0;

			$(audio).off('ended.autoplay').on('ended.autoplay', function() {
				if (!isAutoplaying) { return; }
				// 1-second pause AFTER the audio finishes, then advance to the next page
				autoplayTimer = setTimeout(function() {
					autoplayTimer = null;
					autoplayNext();
				}, AUTOPLAY_PAD_MS);
			});

			// 1-second pause BEFORE the audio starts
			autoplayTimer = setTimeout(function() {
				autoplayTimer = null;
				if (isAutoplaying && autoplayPlayingEl === audio) { audio.play(); }
			}, AUTOPLAY_PAD_MS);
		}

		// advance to the next page (the 'turned' handler plays its audio), or stop at the end.
		// we compute the target page the same way turn.js's own next() does, instead of relying
		// on the next-button state — that button can be disabled a step early (double-page offset
		// / in-view landings), which would stop autoplay before the last page ever plays.
		function autoplayNext()
		{
			if (!isAutoplaying) { return; }

			var $fb         = $("#flipbook");
			var totalPages  = parseInt($fb.turn("pages"), 10);
			var view        = $fb.turn("view") || [];
			var lastVisible = view.length ? view[view.length - 1] : $fb.turn("page");
			var target      = Math.min(totalPages, lastVisible + 1);

			// still a page ahead — turn to it ('turned' will play its audio); otherwise we're at the end
			if (target > lastVisible) { $fb.turn("page", target); }
			else { stopAutoplay(); }
		}

		function deactivateAudioOption() 
		{
			$('#flipbook-btn-audio').removeClass('active');
		    $('#flipbook-btn-audio').children('i').removeClass('pulse-shadow');
		}

		function deactivateAudioBilingualOption() 
		{
			$('#flipbook-btn-audio-bilingual').removeClass('active');
		    $('#flipbook-btn-audio-bilingual').children('i').removeClass('pulse-shadow');
		}

		function destroyFlipbook() 
		{
			try { $("#flipbook").turn("destroy"); } 
			catch (e) { console.log("Flipbook not initialized yet."); }
			$("#flipbook").empty();
		}

		function setupLtrControls() 
		{
			// flipbook is currently in LTR mode
			$('.flipbook-controls').removeClass('rtl');
			enableRtlBtn(); 
			disableLtrBtn();
		}

		function setupRtlControls() 
		{
			// flipbook is currently in RTL mode
			$('.flipbook-controls').addClass('rtl');
			disablePrevBtn();
			enableLtrBtn(); 
			disableRtlBtn();
		}

		function toggleFakeFullscreen() 
		{
		    const $wrapper = $('.flipbook-parent');
		    const $btn = $('#flipbook-btn-fullscreen');

		    if ($wrapper.hasClass('is-fullscreen')) {
		        // exit: move back to original position
		        $('#flipbook-parent-placeholder').replaceWith($wrapper);
		        $wrapper.removeClass('is-fullscreen');
		        $btn.removeClass('active');
		        $('body').removeClass('_noscroll');

		        // restore flipbook to original dimensions
		        $('#flipbook').css({ width: size.width + 'px', height: size.height + 'px' });
		        try { $('#flipbook').turn('size', size.width, size.height); } catch(e) {}

		        // restore wrapper to original dimensions (was missing before)
		        $('.flipbook-wrapper').css({ width: size.width + 'px', height: size.height + 'px' });

		        // clear any leftover transform scale
		        $wrapper[0].style.removeProperty('--fb-scale');
		        $('#flipbook').css('transform', '');

		        $btn.html('<i class="lni lni-expand-arrow-1"></i>');
		        $btn.attr('data-tooltip', 'Maximize');
		    } else {
		        // enter: leave a placeholder behind, move wrapper to body
		        $('<div id="flipbook-parent-placeholder"></div>').insertAfter($wrapper);
		        $wrapper.appendTo('body');
		        $wrapper.addClass('is-fullscreen');
		        $btn.addClass('active');
		        $('body').addClass('_noscroll');

		        $btn.html('<i class="lni lni-expand-square-4"></i>');
		        $btn.attr('data-tooltip', 'Minimize');
		        updateFullscreenScale();
		    }
		}

		function updateFullscreenScale() 
		{
		    if (!$('.flipbook-parent').hasClass('is-fullscreen')) return;

		    const padding = 80; // px breathing room on each axis
		    const controlsHeight = 100; // approximate height of .flipbook-controls

		    const availW = window.innerWidth  - (padding * 2);
		    const availH = window.innerHeight - (padding * 2) - controlsHeight;

		    const scaleX = availW / size.width;
		    const scaleY = availH / size.height;
		    const scale  = Math.min(scaleX, scaleY);

		    const newW = Math.floor(size.width  * scale);
		    const newH = Math.floor(size.height * scale);

		    // resize the flipbook element itself
		    $('#flipbook').css({ width: newW + 'px', height: newH + 'px' });

		    // also resize turn.js to match
		    try {
		        $('#flipbook').turn('size', newW, newH);
		    } catch(e) {
		        // turn.js not ready yet, css resize is enough
		    }

		    // update wrapper to match
		    $('.flipbook-wrapper').css({ width: newW + 'px', height: newH + 'px' });

		    // no CSS transform scale needed anymore — reset it
		    $('.flipbook-parent')[0].style.removeProperty('--fb-scale');
		    $('#flipbook').css('transform', '');
		}

  	});

}

function hideLoader() 
{
    const loader = document.querySelector('.flipbook-wrapper__loading');
    const controls = document.querySelector('.flipbook-controls');

    if (loader) loader.style.display = 'none';
    if (controls) controls.classList.add('show');

   	// if we're in fullscreen, re-apply the scaled dimensions after flipbook reinitializes
    if (document.querySelector('.flipbook-parent.is-fullscreen')) {
        const fb_layout = document.getElementById('flipbook-details').dataset.layout;
        // const size = SIZE_VARIANTS[fb_layout] || SIZE_VARIANTS.square;
        const size = getSizeVariant(fb_layout);

        const padding = 80;
        const controlsHeight = 100;

        const availW = window.innerWidth  - (padding * 2);
        const availH = window.innerHeight - (padding * 2) - controlsHeight;

        const scaleX = availW / size.width;
        const scaleY = availH / size.height;
        const scale  = Math.min(scaleX, scaleY);

        const newW = Math.floor(size.width  * scale);
        const newH = Math.floor(size.height * scale);

        jQuery('#flipbook').css({ width: newW + 'px', height: newH + 'px' });
        jQuery('.flipbook-wrapper').css({ width: newW + 'px', height: newH + 'px' });

        try {
            jQuery('#flipbook').turn('size', newW, newH);
        } catch(e) {
            console.log('turn resize after refresh:', e);
        }
    }
}

function showLoader()
{
    const loader = document.querySelector('.flipbook-wrapper__loading');
    const controls = document.querySelector('.flipbook-controls');

    if (loader) loader.style.display = 'block';
    if (controls) controls.classList.remove('show');
}

/**
 * ----------------------------------------------------------------
 * Mark as Favorite (pattern from lote4kids book.js)
 * Sends the book id + collection to wp_characters.favorites
 * ----------------------------------------------------------------
 */
jQuery(function ($) {

	var $favBtn = $('.action-item__buttons .mark-favorite');
	if (!$favBtn.length) return;

	// label variants for the three states of the favorite button
	var FAV_UNMARKED = '<i class="lni lni-heart"></i> Mark as Favorite';
	var FAV_MARKED   = '<i class="lni lni-check"></i> Marked as Favorite';
	var FAV_UNMARK   = '<i class="lni lni-xmark"></i> Unmark as Favorite';

	// while marked, hovering reveals the "Unmark" action
	$favBtn.on('mouseenter', function () {
		if ($favBtn.hasClass('is-favorite') && !$favBtn.hasClass('is-loading')) {
			$favBtn.html(FAV_UNMARK);
		}
	}).on('mouseleave', function () {
		if ($favBtn.hasClass('is-favorite') && !$favBtn.hasClass('is-loading')) {
			$favBtn.html(FAV_MARKED);
		}
	});

	$favBtn.on('click', function () {

		if ($favBtn.hasClass('is-loading')) return;

		// already marked -> unmark it
		if ($favBtn.hasClass('is-favorite')) {

			$favBtn.addClass('is-loading').html('<i class="lni lni-spinner-3 lni-is-spinning"></i> Removing...');

			$.ajax({
				type: 'POST',
				url: book_ajax.url,
				data: {
					action:  'ebo_removeBookFromListViaAjax',
					nonce:   book_ajax.book_list_nonce,
					book_id: $favBtn.data('book-id'),
					column:  'favorites'
				},
				success: function (res) {
					if (res && res.success) {
						$favBtn.removeClass('is-favorite').html(FAV_UNMARKED);
						eboUpdateBookToolbox('favorites', res.data && res.data.toolbox_html);
					} else {
						console.warn('Unmark as Favorite failed:', res && res.data ? res.data.message : res);
						$favBtn.html(FAV_MARKED);
					}
				},
				error: function (err) {
					console.error('Unmark as Favorite error:', err);
					$favBtn.html(FAV_MARKED);
				},
				complete: function () {
					$favBtn.removeClass('is-loading');
				}
			});
			return;
		}

		// not marked yet -> mark it
		var originalHtml = $favBtn.html();
		$favBtn.addClass('is-loading').html('<i class="lni lni-spinner-3 lni-is-spinning"></i> Saving...');

		$.ajax({
			type: 'POST',
			url: book_ajax.url,
			data: {
				action:     'ebo_markFavoriteViaAjax',
				nonce:      book_ajax.favorite_nonce,
				book_id:    $favBtn.data('book-id'),
				collection: $favBtn.data('collection')
			},
			success: function (res) {
				if (res && res.success) {
					$favBtn.addClass('is-favorite').html(FAV_MARKED);
					eboUpdateBookToolbox('favorites', res.data && res.data.toolbox_html);
				} else {
					console.warn('Mark as Favorite failed:', res && res.data ? res.data.message : res);
					$favBtn.html(originalHtml);
				}
			},
			error: function (err) {
				console.error('Mark as Favorite error:', err);
				$favBtn.html(originalHtml);
			},
			complete: function () {
				$favBtn.removeClass('is-loading');
			}
		});
	});

	// keep this button in sync when the same book is removed from favorites
	// elsewhere (e.g. the toolbox trash button)
	$(document).on('ebo:book-removed', function (e, info) {
		if (!info || info.column !== 'favorites') return;
		if (String($favBtn.data('book-id')) !== String(info.bookId)) return;
		if (!$favBtn.hasClass('is-favorite')) return;
		$favBtn.removeClass('is-favorite is-loading').html(FAV_UNMARKED);
	});
});

/**
 * ----------------------------------------------------------------
 * Save for Later / Want to Read (pattern from lote4kids book.js)
 * Sends the book id + collection to wp_characters.for_later
 * ----------------------------------------------------------------
 */
jQuery(function ($) {

	var $laterBtn = $('.action-item__buttons .watch-later');
	if (!$laterBtn.length) return;

	// label variants for the three states of the want-to-read button
	var LATER_UNMARKED = '<i class="lni lni-star-fat"></i> Mark as <span style="font-weight: 500;">Want to Read</span>';
	var LATER_MARKED   = '<i class="lni lni-check"></i> Marked as Want to Read';
	var LATER_UNMARK   = '<i class="lni lni-xmark"></i> Unmark as Want to Read';

	// while marked, hovering reveals the "Unmark" action
	$laterBtn.on('mouseenter', function () {
		if ($laterBtn.hasClass('is-saved') && !$laterBtn.hasClass('is-loading')) {
			$laterBtn.html(LATER_UNMARK);
		}
	}).on('mouseleave', function () {
		if ($laterBtn.hasClass('is-saved') && !$laterBtn.hasClass('is-loading')) {
			$laterBtn.html(LATER_MARKED);
		}
	});

	$laterBtn.on('click', function () {

		if ($laterBtn.hasClass('is-loading')) return;

		// already saved -> unmark it
		if ($laterBtn.hasClass('is-saved')) {

			$laterBtn.addClass('is-loading').html('<i class="lni lni-spinner-3 lni-is-spinning"></i> Removing...');

			$.ajax({
				type: 'POST',
				url: book_ajax.url,
				data: {
					action:  'ebo_removeBookFromListViaAjax',
					nonce:   book_ajax.book_list_nonce,
					book_id: $laterBtn.data('book-id'),
					column:  'for_later'
				},
				success: function (res) {
					if (res && res.success) {
						$laterBtn.removeClass('is-saved').html(LATER_UNMARKED);
						eboUpdateBookToolbox('for_later', res.data && res.data.toolbox_html);
					} else {
						console.warn('Unmark Want to Read failed:', res && res.data ? res.data.message : res);
						$laterBtn.html(LATER_MARKED);
					}
				},
				error: function (err) {
					console.error('Unmark Want to Read error:', err);
					$laterBtn.html(LATER_MARKED);
				},
				complete: function () {
					$laterBtn.removeClass('is-loading');
				}
			});
			return;
		}

		// not saved yet -> save it
		var originalHtml = $laterBtn.html();
		$laterBtn.addClass('is-loading').html('<i class="lni lni-spinner-3 lni-is-spinning"></i> Saving...');

		$.ajax({
			type: 'POST',
			url: book_ajax.url,
			data: {
				action:     'ebo_markForLaterViaAjax',
				nonce:      book_ajax.for_later_nonce,
				book_id:    $laterBtn.data('book-id'),
				collection: $laterBtn.data('collection')
			},
			success: function (res) {
				if (res && res.success) {
					$laterBtn.addClass('is-saved').html(LATER_MARKED);
					eboUpdateBookToolbox('for_later', res.data && res.data.toolbox_html);
				} else {
					console.warn('Save for Later failed:', res && res.data ? res.data.message : res);
					$laterBtn.html(originalHtml);
				}
			},
			error: function (err) {
				console.error('Save for Later error:', err);
				$laterBtn.html(originalHtml);
			},
			complete: function () {
				$laterBtn.removeClass('is-loading');
			}
		});
	});

	// keep this button in sync when the same book is removed from want-to-read
	// elsewhere (e.g. the toolbox trash button)
	$(document).on('ebo:book-removed', function (e, info) {
		if (!info || info.column !== 'for_later') return;
		if (String($laterBtn.data('book-id')) !== String(info.bookId)) return;
		if (!$laterBtn.hasClass('is-saved')) return;
		$laterBtn.removeClass('is-saved is-loading').html(LATER_UNMARKED);
	});
});

/**
 * ----------------------------------------------------------------
 * Learning Dashboard (pattern from lote4kids v2, trimmed for EBO —
 * no feathers, streaks or avatar; the explore grid shows the member
 * profile's OTHER collections instead of languages)
 * ----------------------------------------------------------------
 */
jQuery(function ($) {

	var $ldBtn = $('.sidebar__item.learning .ld__btn');
	if (!$ldBtn.length || !$('.embed__overlay.learning-dashboard').length) return;

	var LD_PREVIEW_COUNT = 4; // playlist cards shown before "Show all"

	function ldEscape(str) {
		if (!str) return '';
		var txt = document.createElement('textarea');
		txt.innerHTML = String(str);
		return txt.value
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	// SECTION 2: continue your stories (last viewed, one card per book)
	function renderRecentStories(stories) {
		var container = $('#recent-stories');
		if (!container.length) return;

		if (!stories || !stories.length) {
			container.html('<div class="ld-empty"><p>You haven\'t started any stories yet.</p></div>');
			return;
		}

		var html = '';
		stories.slice(0, 4).forEach(function (story) {
			var img = story.image
				? '<img src="' + story.image + '" alt="' + ldEscape(story.title) + '" class="ld-story__img" loading="lazy" decoding="async">'
				: '<div class="ld-story__img ld-story__img--placeholder"></div>';
			html +=
				'<a href="' + story.url + '" class="ld-story" target="_blank" rel="noopener">' +
					'<div class="ld-story__media">' + img + '<i class="lni lni-play"></i></div>' +
					'<div class="ld-story-content">' +
						'<div class="ld-story-title">' + ldEscape(story.title) + '</div>' +
						'<div class="ld-story-collection">' + ldEscape(story.collection) + '</div>' +
					'</div>' +
				'</a>';
		});

		var seeAllUrl = container.attr('data-see-all-url');
		if (seeAllUrl) {
			html +=
				'<a href="' + seeAllUrl + '" class="ld-story ld-story--see-all" target="_blank" rel="noopener">' +
					'<div class="ld-story__media"><span class="ld-story__see-all-arrow"><i class="lni lni-arrow-right-circle"></i></span></div>' +
					'<div class="ld-story-content"><div class="ld-story-title">See all stories</div></div>' +
				'</a>';
		}

		container.html(html);

		// match the see-all cell's height to the first cover
		var $firstImg = container.find('.ld-story:not(.ld-story--see-all) img').first();
		var $seeAllMedia = container.find('.ld-story--see-all .ld-story__media');
		if ($firstImg.length && $seeAllMedia.length) {
			var sync = function () { $seeAllMedia.css('height', $firstImg.height() + 'px'); };
			if ($firstImg[0].complete && $firstImg[0].naturalHeight) { sync(); }
			else { $firstImg.one('load', sync); }
		}
	}

	// SECTION 3: playlists progress cards
	function renderPlaylistList(items) {
		var el = document.getElementById('ld-playlists');
		if (!el) return;
		if (!items.length) {
			el.innerHTML = '<p class="ld-empty-msg">No playlists yet.</p>';
			return;
		}
		el.innerHTML = items.map(function (item, i) {
			var pct    = item.total > 0 ? Math.round((item.viewed / item.total) * 100) : 0;
			var hidden = i >= LD_PREVIEW_COUNT ? ' ld-pc--extra ld-pc--hidden' : '';
			return '<a href="' + item.permalink + '" class="ld-progress-card' + hidden + '" target="_blank" rel="noopener">' +
				'<div class="ld-pc__row">' +
					'<div class="ld-pc__lang"><span>' + ldEscape(item.label) + '</span></div>' +
					'<span class="ld-pc__count">' + item.viewed + '/' + item.total + '</span>' +
				'</div>' +
				'<div class="ld-pc__bar"><div class="ld-pc__bar-fill" style="width:' + pct + '%"></div></div>' +
			'</a>';
		}).join('');
	}

	function bindShowAll() {
		document.querySelectorAll('.ld-showall-btn').forEach(function (btn) {
			// only show the button when the target list has hidden extras to reveal
			var target   = document.getElementById(btn.getAttribute('data-target'));
			var hasExtra = !!(target && target.querySelector('.ld-pc--extra'));
			btn.style.display = hasExtra ? '' : 'none';
			if (hasExtra) {
				btn.dataset.expanded = '0';
				btn.textContent = 'Show all';
			}

			if (btn.dataset.bound) return;
			btn.dataset.bound = '1';
			btn.addEventListener('click', function () {
				var el = document.getElementById(this.getAttribute('data-target'));
				if (!el) return;
				var expanded = btn.dataset.expanded === '1';
				expanded = !expanded;
				btn.dataset.expanded = expanded ? '1' : '0';
				el.querySelectorAll('.ld-pc--extra').forEach(function (card) {
					card.classList.toggle('ld-pc--hidden', !expanded);
				});
				btn.textContent = expanded ? 'Show less' : 'Show all';
			});
		});
	}

	// SECTION 4: the profile's other collections (the current book's is excluded server-side)
	function renderExploreCollections(items) {
		var container = $('#ld-explore-collections');
		if (!container.length) return;

		if (!items.length) {
			container.html('<p class="ld-empty-msg">No other collections available.</p>');
			return;
		}

		var html = '';
		items.forEach(function (item) {
			var img = item.image ? '<img src="' + item.image + '" alt="' + ldEscape(item.name) + '" loading="lazy" decoding="async">' : '';
			html +=
				'<a href="' + item.url + '" class="ld-collection-card" target="_blank" rel="noopener">' +
					img +
					'<span>' + ldEscape(item.name) + '</span>' +
				'</a>';
		});
		container.html(html);
	}

	// SECTION 5: grown-ups
	function renderGrownUps(data) {
		$('#gu-books').html(data.countBooks || 0);
		$('#gu-quizzes').html(data.countQuizzes || 0);
		$('#gu-activities').html(data.countActivities || 0);
		$('#gu-time').html(data.totalTimeEstimate || 0);
	}

	$('#grownups-toggle').on('click', function () {
		$('#grownups-body').slideToggle(200);
		var $toggle = $(this);
		$toggle.toggleClass('is-open');
		var $icon = $toggle.find('.ld-grownups__arrow i');
		if ($toggle.hasClass('is-open')) {
			$icon.removeClass('lni-plus').addClass('lni-minus-circle');
		} else {
			$icon.removeClass('lni-minus-circle').addClass('lni-plus');
		}
	});

	// clicks inside the dashboard shouldn't bubble to the overlay's close-on-
	// backdrop handler (the quiz popups never needed this — their content is
	// an iframe, which swallows clicks)
	$('.embed__overlay.learning-dashboard .embed__wrap').on('click', function (e) {
		e.stopPropagation();
	});

	// open + populate
	$ldBtn.on('click', function () {

		$('#ld-loading').show();

		$.ajax({
			url: book_ajax.url,
			type: 'POST',
			data: {
				action: 'ebo_getLearningDashboardContent',
				barcode: $(this).data('barcode'),
				book_id: $(this).data('book-id')
			},
			success: function (response) {
				$('#ld-loading').hide();
				if (!response || response.status !== 1) return;

				var data       = response.dashboardContentArr;
				var books      = data.countBooks || 0;
				var quizzes    = data.countQuizzes || 0;
				var activities = data.countActivities || 0;

				$('#tile-books').html(books + (books === 1 ? ' total book' : ' total books'));
				$('#tile-quizzes').html(quizzes + (quizzes === 1 ? ' total quiz' : ' total quizzes'));
				$('#tile-activities').html(activities + (activities === 1 ? ' total activity' : ' total activities'));

				renderRecentStories(data.recentStories || []);
				renderPlaylistList(data.playlists || []);
				bindShowAll();
				renderExploreCollections(data.exploreCollections || []);
				renderGrownUps(data);
			}
		});

		$('.embed__overlay[data-index="learning-dashboard"]').fadeIn();
		$('body').addClass('_noscroll');
	});

});
