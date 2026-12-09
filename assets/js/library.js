jQuery(function ($) {


    // put focus on the login input on desktop
    if (window.innerWidth > 1000) {
        $('#barcode').focus();
    }

    // submit on Enter inside the barcode field
    $('#barcode').on('keypress', function (e) {
        if (e.which === 13) {
            e.preventDefault();
            $('#library_submit_btn').click();
        }
    });

    // barcodes are alphanumeric only — strip anything else as it's typed or
    // pasted. Spaces are tolerated (pastes often carry padding) and trimmed
    // off behind the scenes on submit.
    $('#barcode').on('input', function () {
        var cleaned = $(this).val().replace(/[^a-zA-Z0-9 ]/g, '');
        if (cleaned !== $(this).val()) { $(this).val(cleaned); }
    });

    // an error marks the field (red edge, aria-invalid) and puts the cursor
    // back in it; typing again clears it. .lib__error is role=alert, so the
    // message is read out as it appears.
    function showLoginError(msg) {
        $('.lib__error').html(msg).fadeIn();
        $('#barcode').attr('aria-invalid', 'true').trigger('focus');
    }
    $('#barcode').on('input', function () {
        if ($(this).attr('aria-invalid')) { $(this).removeAttr('aria-invalid'); $('.lib__error').html('').hide(); }
    });

    // attempt to log in via ajax
    $('#library_submit_btn').on('click', function (e) {

        e.preventDefault();

        // clear any previous error
        $('.lib__error').html('').hide();

        // require a barcode
        if ($('#barcode').val().trim() === '') {
            showLoginError('Please enter your card number or access code.');
            return;
        }

        var $btn = $('#library_submit_btn');
        $btn.prop('disabled', true).html('<i class="lni lni-spinner-solid" aria-hidden="true"></i> Signing in…');

        var barcode    = $('#barcode').val().trim();
        var library_id = $('#library_id').val();
        var remember   = $('#remember_me').is(':checked') ? 1 : 0;

        $.ajax({
            url: (window.library_ajax && library_ajax.url) ? library_ajax.url : '/wp-admin/admin-ajax.php',
            type: 'POST',
            data: {
                action:     'ebo_loginToLibrary',
                barcode:    barcode,
                library_id: library_id,
                remember:   remember
            },
            success: function (response) {
                setTimeout(function () {

                    if (response.status == 0) {
                        $btn.prop('disabled', false).html('<i class="lni lni-locked-2" aria-hidden="true"></i> Secure Login');
                        showLoginError(response.message);
                    }

                    if (response.status == 1) {
                        $btn.html('<i class="lni lni-check-circle-1"></i> Redirecting...');
                        window.location.href = response.redirect_to || window.location.href;
                    }

                }, 800);
            },
            error: function () {
                $btn.prop('disabled', false).html('<i class="lni lni-locked-2" aria-hidden="true"></i> Secure Login');
                showLoginError('Something went wrong. Please try again.');
            }
        });
    });

    /*
        ----------------------------------------------------------------
        Trial page — Terms & Conditions popup (pattern from lote4kids)
        ----------------------------------------------------------------
    */

    // make the word "Terms" inside a WPForms consent-checkbox label clickable
    $('.terms-text-wrapper label').each(function () {
        $(this).html($(this).html().replace('Terms', '<span class="terms-btn">Terms</span>'));
    });

    // any .terms-btn opens the terms overlay
    $(document).on('click', '.terms-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $('.embed__overlay.terms').fadeIn();
        $('body').addClass('_noscroll');
    });

    // close the overlay on backdrop / X / ESC (clicks inside the box are ignored)
    $('.embed__overlay').on('click', function () { $(this).fadeOut(); $('body').removeClass('_noscroll'); });
    $('.embed__overlay .embed__wrap').on('click', function (e) { e.stopPropagation(); });
    $('.embed__overlay .embed__close').on('click', function (e) { e.preventDefault(); $(this).closest('.embed__overlay').fadeOut(); $('body').removeClass('_noscroll'); });
    $(document).on('keyup', function (e) { if (e.key === 'Escape') { $('.embed__overlay:visible').fadeOut(); $('body').removeClass('_noscroll'); } });

    /*
        ----------------------------------------------------------------
        Competition / Training pages — swap the intro copy for a checkmark
        once the form submits successfully (pattern from lote4kids)
        ----------------------------------------------------------------
    */
    $(document).on('wpformsAjaxSubmitSuccess', function () {
        var successImg = '<img class="check" src="' + library_ajax.theme_url + '/assets/img/competition-success.png" alt="Submitted">';

        var $competitionText = $('.competition-text');
        if ($competitionText.length) {
            $competitionText.html(successImg);
        }

        // training (webinar): also drop the form label and the side image, and
        // center the confirmation in a narrower column
        var $trainingText = $('.training-text');
        if ($trainingText.length) {
            $('.training-wrap .form-label').hide();
            $('.training-wrap .video-wrap').remove();
            $('.training-wrap .form-video-section').addClass('confirmation');
            $trainingText.html(successImg);
        }
    });

    /*
        ----------------------------------------------------------------
        Staff dashboard sidebar (pattern from lote4kids)
        ----------------------------------------------------------------
    */

    // MARC records popup
    $('.btn-marc').on('click', function () {
        $('.embed__overlay.marc').fadeIn();
        $('body').addClass('_noscroll');
    });

    // self service — toggle between the report and the self-service form
    $('.btn-self-service').each(function () {
        $(this).attr('data-original-label', $(this).text().trim());
    });

    $('.btn-self-service').on('click', function () {
        $('.report__wrap').toggle();
        $('.self-service__wrap').toggle();

        var $btn = $(this);
        if ($('.self-service__wrap').is(':visible')) {
            $btn.text('Go back to Dashboard');
            $('.sidebar.dashboard').addClass('is-self-service-active');
        } else {
            $btn.text($btn.attr('data-original-label'));
            $('.sidebar.dashboard').removeClass('is-self-service-active');
        }
    });

    $(document).on('click', '.self-service__wrap .switch-btn', function () {
        $('.btn-self-service').first().trigger('click');
    });

    /*
        ----------------------------------------------------------------
        Teacher profile management (pattern from lote4kids library.js):
        avatar upload, name edit, profile info edit, newsletter toggle.
        ----------------------------------------------------------------
    */

    // "Changes saved!" toast, shared by all the profile save actions
    function eboProfileSavedToast(toastId) {
        const duration = 5000;
        const $toastWrap = $('._toast');

        let $toastItem = $toastWrap.find(`._toast-item[data-toast-id="${toastId}"]`); // find existing toast for THIS action only

        if ($toastItem.length) {
            $toastItem.stop(true, true).removeClass('counting-down').show(); // RESET existing toast
        } else {
            $toastItem = $(`
                <div class="_toast-item" data-toast-id="${toastId}">
                    <i class="lni lni-check-circle-1"></i>
                    <div>Changes saved!</div>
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
    }

    // --- avatar: click the avatar div → open file picker ---
    $('#teacher-avatar-trigger').on('click', function (e) {
        e.preventDefault();
        $('#teacher-avatar-input').trigger('click');
    });

    // file selected → upload via AJAX
    $('#teacher-avatar-input').on('change', function () {
        var file = this.files[0];
        if (!file) return;

        if (!file.type.match(/^image\//)) {
            alert('Please select an image file.');
            return;
        }

        var formData = new FormData();
        formData.append('action', 'ebo_upload_teacher_avatar');
        formData.append('nonce',  $('#ebo-avatar-nonce').data('nonce'));
        formData.append('avatar', file);

        $('#teacher-avatar-img').css('opacity', '0.4'); // dim while uploading

        $.ajax({
            url: library_ajax.url,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function (response) {
                if (response.success) {
                    $('#teacher-avatar-img').attr('src', response.data.url).css('opacity', '1');
                    eboProfileSavedToast('teacher-avatar-saved');
                } else {
                    alert('Upload failed: ' + response.data.message);
                    $('#teacher-avatar-img').css('opacity', '1');
                }
            },
            error: function () {
                alert('Something went wrong. Please try again.');
                $('#teacher-avatar-img').css('opacity', '1');
            }
        });

        $(this).val(''); // reset input so the same file can be re-selected
    });

    // --- name edit ---
    $('#teacher-name-edit').on('click', function (e) {
        e.preventDefault();
        var currentName = $('#teacher-name-display').text();
        $('#teacher-name-input').val(currentName).show().focus();
        var input = $('#teacher-name-input')[0];
        var len = input.value.length;
        input.setSelectionRange(len, len);
        $('#teacher-name-display').hide();
        $(this).hide();
        $('#teacher-name-save, #teacher-name-divider, #teacher-name-cancel').show();
    });

    $('#teacher-name-cancel').on('click', function (e) {
        e.preventDefault();
        $('#teacher-name-input').hide();
        $('#teacher-name-display').show();
        $('#teacher-name-edit').show();
        $(this).hide();
        $('#teacher-name-save, #teacher-name-divider').hide();
    });

    $('#teacher-name-save').on('click', function (e) {
        e.preventDefault();
        var newName = $('#teacher-name-input').val().trim();

        if (!newName) {
            alert('Name cannot be empty.');
            return;
        }

        $.ajax({
            url:  library_ajax.url,
            type: 'POST',
            data: {
                action: 'ebo_update_teacher_name',
                nonce:  $('#ebo-name-nonce').data('nonce'),
                name:   newName
            },
            success: function (response) {
                if (response.success) {
                    $('#teacher-name-display').text(response.data.name).show();
                    $('#teacher-name-input').hide();
                    $('#teacher-name-edit').show();
                    $('#teacher-name-save, #teacher-name-divider, #teacher-name-cancel').hide();
                    eboProfileSavedToast('teacher-name-saved');
                } else {
                    alert('Error: ' + response.data.message);
                }
            },
            error: function () {
                alert('Something went wrong. Please try again.');
            }
        });
    });

    // Enter saves / Escape cancels
    $('#teacher-name-input').on('keydown', function (e) {
        if (e.key === 'Enter') $('#teacher-name-save').trigger('click');
        if (e.key === 'Escape') $('#teacher-name-cancel').trigger('click');
    });

    $('#teacher-email-input, #teacher-school-input, #teacher-country-input, #teacher-state-input, #teacher-phone-input').on('keydown', function (e) {
        if (e.key === 'Enter') $('#teacher-info-save').trigger('click');
        if (e.key === 'Escape') $('#teacher-info-cancel').trigger('click');
    });

    // --- newsletter subscription toggle ---
    $(document).on('click', '.newsletter-toggle', function (e) {
        e.preventDefault();

        const $link    = $(this);
        const newValue = $link.data('value');

        $.ajax({
            url:  library_ajax.url,
            type: 'POST',
            data: {
                action: 'ebo_update_newsletter_subscription',
                nonce:  $('#ebo-info-nonce').data('nonce'),
                value:  newValue
            },
            success: function (response) {
                if (response.success) {
                    const isActive = response.data.newsletter_subscription == 1;
                    $link.closest('p').find('.newsletter-status').html(
                        isActive
                            ? 'Subscribed | <a href="#" class="newsletter-toggle" data-value="0">Unsubscribe</a>'
                            : 'Unsubscribed | <a href="#" class="newsletter-toggle" data-value="1">Subscribe</a>'
                    );
                    eboProfileSavedToast('teacher-newsletter-saved');
                } else {
                    alert('Error: ' + response.data.message);
                }
            },
            error: function () {
                alert('Something went wrong. Please try again.');
            }
        });
    });

    // --- profile info edit ---
    var infoFields = ['email', 'school', 'country', 'state', 'phone'];

    $('#teacher-info-edit').on('click', function (e) {
        e.preventDefault();
        infoFields.forEach(function (field) {
            $('#teacher-' + field + '-display').hide();
            $('#teacher-' + field + '-input').show();
        });
        $(this).hide();
        $('#teacher-info-save, #teacher-info-divider, #teacher-info-cancel').show();
    });

    $('#teacher-info-cancel').on('click', function (e) {
        e.preventDefault();
        infoFields.forEach(function (field) {
            $('#teacher-' + field + '-display').show();
            $('#teacher-' + field + '-input').hide();
        });
        $('#teacher-info-edit').show();
        $('#teacher-info-save, #teacher-info-divider, #teacher-info-cancel').hide();
    });

    // clear email error as soon as the user starts typing
    $(document).on('input', '#teacher-info-edit input, #teacher-info-edit select', function () {
        $('#teacher-info-errors').empty();
    });

    $('#teacher-info-save').on('click', function (e) {
        e.preventDefault();

        var email = $('#teacher-email-input').val().trim();

        // client-side empty check
        $('#teacher-info-errors').empty().fadeOut(200, function () {
            if (!email) {
                $(this).append('Email address cannot be empty.').fadeIn(200);
                $('#teacher-email-input').focus();
            }
        });
        if (!email) { return; }

        // check email uniqueness before saving
        $.ajax({
            url:  library_ajax.url,
            type: 'POST',
            data: {
                action: 'ebo_check_email_unique',
                nonce:  $('#ebo-info-nonce').data('nonce'),
                email:  email
            },
            success: function (response) {
                if (!response.success) {
                    $('#teacher-info-errors').html(response.data.message).fadeIn(200);
                    $('#teacher-email-input').focus();
                    return;
                }
                eboDoSaveTeacherInfo(); // email is free — proceed
            },
            error: function () {
                $('#teacher-info-errors').html('Could not verify email. Please try again.').fadeIn(200);
            }
        });
    });

    function eboDoSaveTeacherInfo() {

        var data = {
            action: 'ebo_update_teacher_info',
            nonce:  $('#ebo-info-nonce').data('nonce')
        };

        infoFields.forEach(function (field) {
            data[field] = $('#teacher-' + field + '-input').val().trim();
        });

        $.ajax({
            url:  library_ajax.url,
            type: 'POST',
            data: data,
            success: function (response) {
                if (response.success) {
                    infoFields.forEach(function (field) {
                        var val = response.data[field];
                        $('#teacher-' + field + '-display')
                            .html(val ? val : '<span class="not-provided">Not provided</span>')
                            .show();
                        $('#teacher-' + field + '-input').hide();
                    });
                    $('#teacher-info-edit').show();
                    $('#teacher-info-save, #teacher-info-divider, #teacher-info-cancel').hide();
                    eboProfileSavedToast('teacher-info-saved');
                } else {
                    alert('Error: ' + response.data.message);
                }
            },
            error: function () {
                alert('Something went wrong. Please try again.');
            }
        });
    }

});

/*
    ----------------------------------------------------------------
    Export the dashboard report iframe as a printable PDF
    (pattern from lote4kids printDashboardReport)
    ----------------------------------------------------------------
*/

function printDashboardReport()
{
    const iframe = document.querySelector('.report__wrap iframe');

    if (!iframe) {
        alert("No iframe found on the page!");
        return;
    }

    const iframeSrc = iframe.src;
    const newWin = window.open('', '_blank');

    newWin.document.write(`
        <html>
            <head>
                <title>Print</title>
                <style>
                    @page { size: landscape; }
                </style>
            </head>
            <body style="margin:0;overflow:hidden">
                <iframe src="${iframeSrc}"
                        style="border:none;width:100%;height:100vh"></iframe>
                <script>
                    setTimeout(() => {
                        window.print();
                        setTimeout(() => window.close(), 2000);
                    }, 3000);
                <\/script>
            </body>
        </html>
    `);
    newWin.document.close();
}
