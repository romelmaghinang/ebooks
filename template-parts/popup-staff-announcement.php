<?php
/**
 * Staff announcement popup (ported from LOTE4Kids).
 *
 * Rendered from footer.php on every front-end page, so it is available wherever
 * a staff member happens to land rather than only on the dashboard. The gate and
 * the copy both live in ebo_getStaffAnnouncement() -- this part only draws it,
 * and returns without markup when there is nothing to show, so footer.php does
 * not have to repeat the check.
 *
 * Same structure as the other popups (see popup-language-form.php), leaves and
 * all: the .embed__overlay chrome is styled once in style.css,
 * which is loaded on every page, so only the rules below are new.
 * staff-announcement.js
 * opens it.
 */

$announcement = ebo_getStaffAnnouncement();

if ($announcement === '') { return; }
?>

<div class="embed__overlay" id="staff-announcement-popup" role="dialog" aria-modal="true" aria-label="Staff announcement">
	<div class="embed__wrap">
		<div class="embed__wrap__inner">
			<div class="embed__decoration"><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/blowing-leaf1.png" alt="leaf" width="100" height="100" loading="lazy" decoding="async"></div>
			<div class="embed__decoration-2"><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/blowing-leaf3.png" alt="leaf" width="127" height="100" loading="lazy" decoding="async"></div>
			<a class="embed__close" data-close aria-label="Close"><i class="lni lni-xmark"></i></a>
			<div class="embed__content">
				<!-- staff-announcement.js hashes THIS element, not the whole popup:
				     the footnote below is boilerplate, and editing it should not read as
				     a new announcement and reopen the popup for everyone -->
				<div class="staff-announcement__body"><?php echo $announcement; // WYSIWYG -- already wrapped in <p> tags ?></div>
			</div>
		</div>
		<p class="staff-announcement__note">This message is only shown to library / school staff</p>
	</div>
</div>

<style>
/* Scoped to this popup and inlined with it, the way popup-media-playback-error.php
   carries its own styling -- it ships only on the pages the popup ships on. */

/* Tighter at the top than the shared 20px: this popup has no title above the
   body, so the full inset leaves the first line floating. ID beats the two
   .embed__overlay .embed__content rules in style.css (base + 800px snap)
   without touching any other popup. */
#staff-announcement-popup .embed__content {
	padding: 10px 20px 20px 20px;
}

#staff-announcement-popup .staff-announcement__body,
#staff-announcement-popup .staff-announcement__body p,
#staff-announcement-popup .staff-announcement__body li {
	line-height: 1.4em;
}

/* The body is WYSIWYG copy, so whatever the editor offers can turn up in it.
   <b>/<strong> and <i>/<em> are already carried by the global rules in
   style.css, but links are not: the theme's base `a` is colour #44443d with
   text-decoration:none, which inside a paragraph of the same colour leaves a
   link indistinguishable from the text around it.

   Restored here to the treatment links get everywhere else in the theme --
   underline at a 2px offset, #f90 on hover (.cookie-floating-footer a and
   .announcement-bar a are the same pattern). The transition comes from the
   base `a` rule, so the hover eases the way every other link does. */
#staff-announcement-popup .staff-announcement__body a {
	text-decoration: underline;
	text-underline-offset: 2px;
}

#staff-announcement-popup .staff-announcement__body a:hover {
	color: #f90;
}

/* The CSS reset at the top of style.css strips list markers and indent from
   every element, so a list written in the editor would otherwise render as
   unmarked run-on lines. Only the popup is affected. */
#staff-announcement-popup .staff-announcement__body ul,
#staff-announcement-popup .staff-announcement__body ol {
	margin: 0 0 10px 0;
	padding-left: 20px;
}

#staff-announcement-popup .staff-announcement__body ul { list-style: disc; }
#staff-announcement-popup .staff-announcement__body ol { list-style: decimal; }

/* wpautop wraps each block in <p>, and the reset zeroes their margins, so
   consecutive paragraphs would otherwise close up into one. Last-child stays
   flush against the bottom padding. */
#staff-announcement-popup .staff-announcement__body p {
	margin: 0 0 10px 0;
}

#staff-announcement-popup .staff-announcement__body > *:last-child {
	margin-bottom: 0;
}

/* Sits below the white box rather than in it: .embed__wrap is the positioned
   box, so top:100% puts this just past its bottom edge, against the dark
   overlay. Nothing clips it -- the leaves escape the same box already. */
#staff-announcement-popup .staff-announcement__note {
	position: absolute;
	top: 100%;
	left: 0;
	right: 0;
	margin: 15px 0 0 0;
	font-size: 13px;
	line-height: 1.2em;
	text-align: center;
	color: rgba(255, 255, 255, 0.6);
}
</style>
