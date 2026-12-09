/*
	----------------------------------------------------------------
	Post-login feedback popup (ported from LOTE4Kids)
	----------------------------------------------------------------
	Opens the "Staff Portal Popup" form once per login for subscribers. Enqueued
	only when there is something to show (see ebo_showLoginFeedbackPopup), so this
	file does no gating of its own beyond finding the markup.

	There is deliberately no localStorage here, unlike staff-announcement.js: the
	"once per login" decision is the server's, and the flag behind it is already
	spent by the time this runs. A refresh cannot bring the popup back, so the
	browser has nothing worth remembering.

	Closing submits nothing -- the form posts on its own through WPForms, and a
	reader who closes without sending has simply declined this time. Nothing is
	moved or restored on close: the dashboard sidebar carries its own separate
	form (the "Feedback Form"), which stays on the page throughout, so closing
	this leaves them a form either way.
*/

jQuery(function ($) {

	var $popup = $('#login-feedback-popup');
	if (!$popup.length) { return; }

	/* WPForms escapes every field label with esc_html() before output
	   (src/Frontend/Classic.php, Modern.php), so a label authored in the
	   builder as "<i>Era Books Online</i>" reaches the page as visible angle brackets
	   instead of italics. The plugin exposes no filter for this and its files
	   are not ours to edit, so the popup restores the emphasis itself.

	   The tags are parsed out of the label's TEXT and rebuilt as real <em>
	   nodes. Only <i>/<em> are honoured and every other character goes back in
	   as a text node, so nothing else in a label can become live markup. */
	function renderLabelEmphasis() {

		var TAGS = /<(i|em)>([\s\S]*?)<\/\1>/g;

		$popup.find('.wpforms-field-label').each(function () {

			var raw = this.textContent;
			if (raw.indexOf('<i>') === -1 && raw.indexOf('<em>') === -1) { return; }

			var frag = document.createDocumentFragment();
			var last = 0;
			var m;

			TAGS.lastIndex = 0; // shared regex object -- reset per label

			while ((m = TAGS.exec(raw)) !== null) {

				if (m.index > last) {
					frag.appendChild(document.createTextNode(raw.slice(last, m.index)));
				}

				var em = document.createElement('em');
				em.textContent = m[2];
				frag.appendChild(em);

				last = TAGS.lastIndex;
			}

			if (last < raw.length) {
				frag.appendChild(document.createTextNode(raw.slice(last)));
			}

			this.textContent = '';
			this.appendChild(frag);
		});
	}

	renderLabelEmphasis();

	$popup.fadeIn();

	function close() { $popup.fadeOut(200); }

	// the X, the backdrop and Escape -- the same three gestures the other popups
	// answer to (see staff-announcement.js), bound here because the page scripts
	// that normally carry them are not loaded on every page this popup reaches
	$popup.find('.embed__close').on('click', function (e) {
		e.preventDefault();
		close();
	});

	$popup.on('click', function (e) {
		if (e.target === this) { close(); }
	});

	$(document).on('keyup.loginFeedback', function (e) {
		if (e.key === 'Escape') { close(); }
	});

});
