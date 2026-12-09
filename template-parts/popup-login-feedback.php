<?php
/**
 * Post-login feedback popup (ported from LOTE4Kids).
 *
 * Shows the dashboard sidebar's feedback form once per login, rendered from
 * footer.php so it appears wherever the subscriber happens to land -- which is
 * normally {library}/dashboard, see ebo_checkStaffLoggedIn().
 *
 * Same chrome as the other popups (see popup-language-form.php) MINUS the
 * .embed__decoration leaves, which this one deliberately does without. Nothing
 * else changes: .embed__overlay is styled once in style.css, loaded everywhere,
 * so this part needs no CSS of its own.
 *
 * The gate lives in ebo_showLoginFeedbackPopup() -- this part only draws it, and
 * returns without markup when there is nothing to show, so footer.php does not
 * have to repeat the check.
 *
 * The form here is the "Staff Portal Popup" form, which is the popup's own --
 * NOT the dashboard sidebar's "Feedback Form", which it used to borrow. Two
 * separate forms is what lets the sidebar keep its copy while this is open:
 * WPForms scopes field ids by form id, so one form rendered twice duplicates
 * 21 element ids, but two different forms never collide.
 */

if (!ebo_showLoginFeedbackPopup()) { return; }

/* The gate has already established there is a form -- it checks this before
   marking the log, so the two cannot disagree. Resolved again here only to get
   the id for wpforms_display(). */
$formID = ebo_getLoginFeedbackFormID();
if (!$formID) { return; }
?>

<div class="embed__overlay" id="login-feedback-popup" role="dialog" aria-modal="true" aria-labelledby="login-feedback-title">
	<div class="embed__wrap">
		<div class="embed__wrap__inner">
			<?php // the two .embed__decoration leaf images the other popups carry are deliberately absent here ?>
			<a class="embed__close" data-close aria-label="Close"><i class="lni lni-xmark"></i></a>
			<?php /* The title sits inside the white box, as an <h3> at the top of
			         .embed__content -- the same place popup-language-form.php puts its
			         heading. The shared .embed__title class is deliberately NOT used: it is
			         positioned absolute at top:-70px, which floats the text above the box
			         in white against the overlay. */ ?>
			<div class="embed__content">
				<h3 class="login-feedback__title" id="login-feedback-title">What would you like to see on <em>Era Books Online</em></h3>
				<?php wpforms_display(intval($formID), false, false); ?>
			</div>
		</div>
	</div>
</div>

<style>
/* Scoped to this popup and inlined with it, the way popup-staff-announcement.php
   carries its own styling -- it ships only on the page the popup ships on.

   margin-top is zeroed because .embed__content already pads the top; the h3's
   default margin on top of that padding leaves the heading floating. */

#login-feedback-popup .login-feedback__title {
	margin: 0 0 15px 0;
	line-height: 1.3em;
}

/* WPForms ships `div.wpforms-container-full:not(:empty) { margin: 24px auto }`, which
   inside .embed__content stacks on top of that box's own padding. The id here outranks
   the plugin's plain element+class selector without !important. */

#login-feedback-popup div.wpforms-container-full:not(:empty) {
	margin: 0;
}

/* ----------------------------------------------------------------
   Form styling, mirroring the dashboard sidebar's feedback form
   ----------------------------------------------------------------
   The sidebar's version of these rules lives in sidebar-dashboard.css, hung
   off the .feedback-form / ._btn classes that form carries in its WPForms
   settings. Neither is reused here, for two reasons: this form has no such
   classes set, and sidebar-dashboard.css only loads on the dashboard while
   this popup renders from footer.php onto whatever page the reader landed on.
   So the styling ships inline with the popup, like the rest of this file.

   Values are kept in step with sidebar-dashboard.css deliberately -- the two
   forms should not look like they come from different sites. */

/* Hidden in case the form ever tags its email field `staff-popup-email` (the
   LOTE4Kids convention). The EBO form fills its hidden Name / Email / Page fields
   with WPForms smart tags ({user_email} ...), so nothing here needs prefilling. Hidden
   rather than removed because the form needs the value submitted, and because
   a required field the builder still lists should stay in the DOM.

   display:none on the container is safe with WPForms validation -- jQuery
   Validate ignores :hidden inputs -- and the field always carries a value. */
#login-feedback-popup .staff-popup-email {
	display: none !important;
}

#login-feedback-popup .wpforms-field-label {
	display: block !important;
	font-size: 14px !important;
	margin: 0 0 10px !important;
	font-weight: 500 !important;
	color: #222 !important;
}

/* Spacing goes on the MARGIN, never the padding.

   WPForms hides its anti-spam honeypot -- a decoy text field it injects just
   above the submit button -- by clamping that one container to 1px square with
   `#wpforms-<form>-field_<n>-container { height:1px; width:1px; overflow:hidden;
   padding:0 !important }`. That is a single-id selector, so `#login-feedback-popup
   .wpforms-field` (id + class) outranks it: padding here re-inflated the clipped
   box and leaked a thin sliver of the decoy onto the page, right above Submit.

   Margin cannot do that -- it offsets the box without enlarging it -- and on a
   container with no background or border it renders identically. */
#login-feedback-popup .wpforms-field {
	padding: 0 !important;
	margin: 0 0 15px 0 !important;
}

#login-feedback-popup .wpforms-field-description,
#login-feedback-popup .wpforms-error {
	margin: 0 0 10px 0 !important;
}

/* Text-like inputs only. The sidebar rule targets bare `input`, which also
   catches radios and checkboxes and stretches them to 100% -- this form leads
   with a radio group, so the selector is narrowed rather than copied. */
#login-feedback-popup textarea,
#login-feedback-popup select,
#login-feedback-popup input[type="text"],
#login-feedback-popup input[type="email"],
#login-feedback-popup input[type="tel"],
#login-feedback-popup input[type="url"],
#login-feedback-popup input[type="number"] {
	margin: 0 !important;
	padding: 12px 15px !important;
	width: 100% !important;
	max-width: 100% !important;
	box-sizing: border-box !important;
	border-radius: 5px !important;
	border: 1px solid #ccc !important;
}

#login-feedback-popup input[type="radio"],
#login-feedback-popup input[type="checkbox"] {
	width: auto !important;
	margin: 0 8px 0 0 !important;
}

/* The choice list reads as a grouped panel rather than loose rows, which is
   what separates it from the free-text fields under it. */
#login-feedback-popup ul.wpforms-field-required,
#login-feedback-popup .wpforms-field-radio ul,
#login-feedback-popup .wpforms-field-checkbox ul {
	list-style: none !important;
	margin: 0 !important;
	padding: 20px 20px 10px 20px !important;
	border-radius: 10px;
	background: #efefef;
}

#login-feedback-popup .wpforms-field-radio li,
#login-feedback-popup .wpforms-field-checkbox li {
	display: flex !important;
	align-items: center !important;
	margin: 0 0 6px 0 !important;
}

#login-feedback-popup .wpforms-field-radio label,
#login-feedback-popup .wpforms-field-checkbox label {
	font-size: 14px !important;
	font-weight: 400 !important;
	margin: 0 !important;
	cursor: pointer;
}

/* The orange submit, same as the sidebar's ._btn. Targeted by element rather
   than by class because this form carries no submit_class of its own. */
/* WPForms ships a margin-top on the submit container via
   `div.wpforms-container-full .wpforms-form .wpforms-submit-container`. The
   plugin's own selector chain is repeated here under the popup id so the
   override is scoped to THIS form -- the sidebar's copy keeps the stock
   spacing. */
#login-feedback-popup .wpforms-submit-container,
#login-feedback-popup div.wpforms-container-full .wpforms-form .wpforms-submit-container {
	margin-top: 0 !important;
	padding: 0 !important;
}

#login-feedback-popup button.wpforms-submit {
	display: inline-flex !important;
	align-items: center !important;
	justify-content: center !important;
	gap: 5px !important;
	background: #f90 !important;
	color: #1e1e1e !important;
	border: 0 !important;
	padding: 14px 20px !important;
	font-size: 16px !important;
	font-weight: 500 !important;
	line-height: 1em !important;
	border-radius: 10px !important;
	box-shadow: 0em .15em .65em 0em rgba(0,0,0,.25) !important;
	text-align: center !important;
	white-space: nowrap !important;
	box-sizing: border-box !important;
	cursor: pointer !important;
	margin: 10px 0 0 0 !important;
	outline: none;
	transition: all .25s ease !important;
}

#login-feedback-popup button.wpforms-submit:hover {
	background: #ffa733 !important;
	transform: translateY(-2px) !important;
	box-shadow: 0em .35em 1em rgba(0,0,0,.3) !important;
	text-decoration: none !important;
}
</style>
