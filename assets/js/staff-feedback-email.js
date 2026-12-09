/*
	----------------------------------------------------------------
	Staff feedback form -- prefill the email field
	----------------------------------------------------------------
	The Staff Sidebar Feedback Form carries a `staff-email` CSS class, set on the
	email field in WPForms. This fills it with the signed-in subscriber's own
	address so they are not retyping what we already know.

	The class sits on the WPForms field CONTAINER (`wpforms-field wpforms-field-email
	staff-email`), not on the input, so the input is selected through it rather than
	by the `#wpforms-{form}-field_{n}` id -- that id would break the moment the field
	is rebuilt in the form editor, and it differs between the two places this form
	appears.

	Both surfaces are covered by the one script: the dashboard sidebar and the
	post-login popup. They never render together (the sidebar drops its copy while
	the popup is open, see section-sidebar-dashboard.php), but the loop does not
	care either way.

	Enqueued only for signed-in subscribers on a page carrying the form, so there is
	no gating here beyond finding the field.
*/

jQuery(function ($) {

	var email = (window.eboStaffFeedback && window.eboStaffFeedback.email) || '';
	if (!email) { return; }

	$('.staff-email input').each(function () {

		var $input = $(this);

		// never clobber something already typed: WPForms restores values after a
		// failed validation pass, and that entry is the reader's, not ours
		if ($.trim($input.val() || '') !== '') { return; }

		// change, so WPForms' validation and any conditional logic watching this
		// field see the value the same way they would a keystroke
		$input.val(email).trigger('change');
	});

});
