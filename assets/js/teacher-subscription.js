/*
	----------------------------------------------------------------
	Wrap form fields into two independent columns (left / right).
	Runs synchronously before DOMContentLoaded so the Stripe field's
	parent is moved BEFORE WPForms mounts the Stripe iframe inside it
	(moving an iframe after mount would cause it to reload).
	(pattern from lote4kids teacher-subscription.js)
	----------------------------------------------------------------
*/
(function() {
	var container = document.querySelector('.teacher-wrap .wpforms-field-container');
	if (!container) return;

	var stripe = null;
	for (var i = 0; i < container.children.length; i++) {
		if (container.children[i].classList.contains('wpforms-field-stripe-credit-card')) {
			stripe = container.children[i];
			break;
		}
	}
	if (!stripe) return;

	var left = document.createElement('div');
	left.className = 'teacher-col-left';
	var right = document.createElement('div');
	right.className = 'teacher-col-right';

	while (container.firstChild && container.firstChild !== stripe) {
		left.appendChild(container.firstChild);
	}
	while (container.firstChild) {
		right.appendChild(container.firstChild);
	}

	container.appendChild(left);
	container.appendChild(right);

	// Move currency field (if present) above Stripe in the right column
	var currencyField = left.querySelector('.ebo-currency-field');
	if (currencyField) {
		right.insertBefore(currencyField, stripe);
	}

	// On mobile (single-column), move the terms field to the very end
	// (just before the submit button). Restore to its desktop position
	// when the viewport widens again.
	var termsField = container.querySelector('.terms-text-wrapper');
	if (termsField) {
		var termsOriginalParent = termsField.parentNode;
		var termsOriginalNext = termsField.nextSibling;

		var placeTermsField = function(isMobile) {
			if (isMobile) {
				right.appendChild(termsField);
			} else if (termsOriginalNext) {
				termsOriginalParent.insertBefore(termsField, termsOriginalNext);
			} else {
				termsOriginalParent.appendChild(termsField);
			}
		};

		var mq = window.matchMedia('(max-width: 1000px)');
		placeTermsField(mq.matches);
		if (mq.addEventListener) {
			mq.addEventListener('change', function(e) { placeTermsField(e.matches); });
		} else if (mq.addListener) {
			mq.addListener(function(e) { placeTermsField(e.matches); });
		}
	}
})();

jQuery(function($){

    /*
        ----------------------------------------------------------------
        Do not allow copy-pasting in the confirm email address field
        ----------------------------------------------------------------
    */

	$('.teacher-wrap .copy-paste-not-allowed input.wpforms-field-email-secondary').on(
	'copy cut paste',
		function(e) {
			e.preventDefault();
		}
	);

    /*
        ----------------------------------------------------------------
        Terms overlay — open/close (markup lives in the page template)
        ----------------------------------------------------------------
    */

	// close overlay when background is clicked
	$('.embed__overlay').on('click', function() {
		$(this).fadeOut();
		$('body').removeClass('_noscroll'); // restore scroll
	});

	// close overlay when X is clicked
	$('.embed__close').on('click', function(e) {
        e.preventDefault();
        $(this).closest('.embed__overlay').fadeOut();
        $('body').removeClass('_noscroll'); // restore scroll
	});

	// close overlay when ESC is pressed
	$(document).on('keyup', function(e) {
	    if (e.key === "Escape") {
	        $('.embed__overlay:visible').fadeOut();
	        $('body').removeClass('_noscroll'); // restore scroll
	    }
	});

	// do NOT close when the box inside the overlay is clicked
	$('.embed__overlay .embed__wrap').on('click', function(e) {
		e.stopPropagation();
	});

	/*
        ----------------------------------------------------------------
        Add confirm email address * label in the form
        ----------------------------------------------------------------
    */

    var $emailLegend = $('legend.wpforms-field-label').filter(function() {
        return $.trim($(this).contents().filter(function() {
            return this.nodeType === 3; // text node
        }).text()).indexOf('Email Address') === 0;
    });

    if ($emailLegend.length) {
        var $requiredSpan = $emailLegend.find('.wpforms-required-label').first();
        var requiredHtml  = $requiredSpan.length ? $requiredSpan.prop('outerHTML') : '';

        $emailLegend.html(
            '<span class="ebo-label-col ebo-label-left">Email Address ' + requiredHtml + '</span>' +
            '<span class="ebo-label-col ebo-label-right"><span class="ebo-label-full">Confirm Email Address</span><span class="ebo-label-short">Confirm Email</span> ' + requiredHtml + '</span>'
        ).css({
            width: '100%',
            display: 'flex'
        });

        $emailLegend.find('.ebo-label-col').css({
            flex: '0 0 50%',
            boxSizing: 'border-box'
        });

        // symmetric 10px inner padding on each side => centered 20px gutter, even 50/50
        $emailLegend.find('.ebo-label-left').css({
            paddingRight: '10px'
        });

        $emailLegend.find('.ebo-label-right').css({
            paddingLeft: '10px'
        });

        // Lay out the two email inputs side-by-side as 50/50 columns
        var $fieldRow = $emailLegend.siblings('.wpforms-field-row').first();

        $fieldRow.css({
            display: 'flex',
            width: '100%'
        });

        $fieldRow.children('.wpforms-field-row-block').css({
            flex: '0 0 50%',
            boxSizing: 'border-box',
            width: '50%'
        });

        $fieldRow.children('.wpforms-field-row-block.wpforms-first').css({
            paddingRight: '10px'
        });

        $fieldRow.children('.wpforms-field-row-block').not('.wpforms-first').css({
            paddingLeft: '10px'
        });
    }

    /*
        ----------------------------------------------------------------
        Change currency field from dropdown to radio buttons
        ----------------------------------------------------------------
    */

    var $currencySelect = $('.ebo-currency-field select.wpforms-payment-price').first();

    if ($currencySelect.length) {

        // Preselect a currency from the URL query: ?usd / ?euro / ?aud (no query => usd).
        // Maps to the option position: 0 = USD, 1 = Euro, 2 = AUD.
        var params = new URLSearchParams(window.location.search);
        var currencyIndex = 0; // default to USD
        if (params.has('euro'))      currencyIndex = 1;
        else if (params.has('aud'))  currencyIndex = 2;
        else if (params.has('usd'))  currencyIndex = 0;

        // ISO currency code per option position (must match the option order:
        // 0 = USD, 1 = Euro, 2 = AUD). Posted to the server via a hidden field so
        // the WPForms 'wpforms_get_currency' filter can set the actual Stripe
        // charge currency (functions.php).
        var currencyCodes = ['USD', 'EUR', 'AUD'];

        // Build radios from the existing <option> list
        var $radioWrap = $('<div class="ebo-currency-radios"></div>');

        $currencySelect.find('option').each(function(i) {
            var $opt   = $(this);
            var val    = $opt.val();
            var amount = $opt.data('amount');
            var label  = $opt.text();
            var id     = 'ebo-currency-radio-' + i;

            var $row = $(
                '<label for="' + id + '" style="display:block; margin:6px 0; cursor:pointer;">' +
                    '<input type="radio" id="' + id + '" name="ebo-currency-radio" value="' + val + '" ' +
                           'data-amount="' + amount + '" data-currency="' + (currencyCodes[i] || '') + '"' + (i === currencyIndex ? ' checked' : '') + '> ' +
                    '<span>' + label + '</span>' +
                '</label>'
            );

            $radioWrap.append($row);
        });

        // Hide the select but keep it in the DOM so WPForms still reads it
        $currencySelect.hide().after($radioWrap);

        // Hidden field carrying the chosen ISO currency code. It lives INSIDE the
        // WPForms <form>, so it's included in the AJAX FormData submission and read
        // server-side by the 'wpforms_get_currency' filter.
        var $form = $currencySelect.closest('form');
        var $currencyCodeField = $form.find('input[name="ebo_currency_code"]');
        if (!$currencyCodeField.length) {
            $currencyCodeField = $('<input type="hidden" name="ebo_currency_code">');
            $form.append($currencyCodeField);
        }

        var syncCurrencyCode = function($radio) {
            if ($radio && $radio.length) {
                $currencyCodeField.val($radio.data('currency') || '');
            }
        };

        // Sync radio -> select (trigger change so WPForms recalculates totals) + currency code
        $radioWrap.on('change', 'input[type="radio"]', function() {
            $currencySelect.val($(this).val()).trigger('change');
            syncCurrencyCode($(this));
        });

        // Push the preselected radio into the underlying select so WPForms uses its amount
        var $checkedRadio = $radioWrap.find('input[type="radio"]:checked');
        if ($checkedRadio.length) {
            $currencySelect.val($checkedRadio.val()).trigger('change');
            syncCurrencyCode($checkedRadio);
        }
    }

    /*
        ----------------------------------------------------------------
        Terms popup — make the word "Terms" in the consent checkbox label
        clickable (opens the overlay above)
        ----------------------------------------------------------------
    */

    $('.terms-text-wrapper label').each(function() {
        var html = $(this).html();
        var newHtml = html.replace('Terms', '<span class="terms-btn">Terms of Use</span>');
        $(this).html(newHtml);
    });

	// add click event to the newly created span
	$(document).on('click', '.terms-btn', function(e) {
	    e.preventDefault(); // prevents the checkbox from toggling
	    e.stopPropagation(); // stops the click from bubbling up to the label

		// when clicked -> show the terms overlay
		$('.embed__overlay.terms').fadeIn();
		$('body').addClass('_noscroll'); // prevent scrolling
	});

});
