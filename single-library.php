<?php
// /libraries/{slug}/trial (public trial fields) and /dashboard (staff reporting)
// are sub-paths set by the rewrite rules (pattern from lote4kids).
$isTrial       = ((int) get_query_var('trial') === 1)       || (strpos($_SERVER['REQUEST_URI'], '/trial') !== false);
$isCompetition = ((int) get_query_var('competition') === 1) || (strpos($_SERVER['REQUEST_URI'], '/competition') !== false);
$isTraining    = ((int) get_query_var('webinar') === 1)     || (strpos($_SERVER['REQUEST_URI'], '/webinar') !== false);
$isReview      = ((int) get_query_var('staff-training') === 1) || (strpos($_SERVER['REQUEST_URI'], '/staff-training') !== false);
$isDashboard   = ((int) get_query_var('dashboard') === 1)   || (strpos($_SERVER['REQUEST_URI'], '/dashboard') !== false);

if ($isTrial) {
	if (session_status() === PHP_SESSION_NONE) { session_start(); } // public page — no login redirect
	// gate on the explicit "Show Trial Fields" toggle; send home if it's off
	if (!get_field('show_trial_fields', get_queried_object_id())) {
		wp_safe_redirect(home_url());
		exit;
	}
} elseif ($isCompetition) {
	if (session_status() === PHP_SESSION_NONE) { session_start(); } // public page — no login redirect
	// gate on the explicit "Show Competition Fields" toggle; send home if it's off
	if (!get_field('show_competition_fields', get_queried_object_id())) {
		wp_safe_redirect(home_url());
		exit;
	}
} elseif ($isTraining) {
	if (session_status() === PHP_SESSION_NONE) { session_start(); } // public page — no login redirect
	// gate on the explicit "Show Training Fields" toggle; send home if it's off
	if (!get_field('show_training_fields', get_queried_object_id())) {
		wp_safe_redirect(home_url());
		exit;
	}
} elseif ($isReview) {
	if (session_status() === PHP_SESSION_NONE) { session_start(); } // public page — no login redirect
	// staff-training has no toggle field; gate on the review content being set
	if (!get_field('review_content', get_queried_object_id())) {
		wp_safe_redirect(home_url());
		exit;
	}
} elseif ($isDashboard) {
	if (session_status() === PHP_SESSION_NONE) { session_start(); }
	// dashboard is for logged-in staff (WP user) or an active member session
	if (!is_user_logged_in() && empty($_SESSION['library_barcode'])) {
		wp_safe_redirect(home_url('/staff-access'));
		exit;
	}
} else {
	if (isset($_GET['trial-login'])) { ebo_trialFormAutoLogin(); } // coming from the trial signup confirmation — start the member session
	if (isset($_GET['teacher-login'])) { ebo_trialFormAutoLogin(true); } // coming from the teacher signup confirmation — start the member session
	ebo_checkIpAutoLogin(); // if the visitor IP is within this library's whitelist — start the member session
	ebo_checkMemberLoggedIn(); // starts session; redirects logged-in users to member-home
}

// teacher profile (pattern from lote4kids): the dashboard of the shared
// Teacher Login library renders the teacher's profile instead of the report
$teacherPage = get_page_by_path('teacher-subscription');
$isTeacher   = !empty($_SESSION['is_teacher']);
if ($isTeacher) { $teacherDetails = ebo_getTeacherDetails($_SESSION['library_barcode']); }

get_header(); // display header
?>

<div class='library-wrap<?php echo $isTrial ? ' trial' : ($isCompetition ? ' competition' : ($isTraining ? ' training' : ($isReview ? ' review' : ($isDashboard ? ' dashboard' : '')))); ?>'>
<div class='_maxwrap<?php echo ($isDashboard && $isTeacher) ? ' small' : ''; ?>'>

<?php if ($isTrial) : ?>

	<div class='trial-wrap'>

		<div class='intro-section'>
			<div class='main-text'><?php echo get_field('trial_main_text'); ?></div>
			<?php if (get_field('trial_main_image')) : ?>
				<div class='main-image'><img alt='' src='<?php echo esc_url(get_field('trial_main_image')); ?>' /></div>
			<?php endif; ?>
		</div>

		<div class='form-video-section'>
			<div class='form-wrap'>
				<?php if (get_field('trial_form_label')) : ?>
					<div class='form-label'><?php echo get_field('trial_form_label'); ?></div>
				<?php endif; ?>
				<?php if (get_field('trial_form')) : ?>
					<div class='form trial-form'><?php echo do_shortcode('[wpforms id="' . esc_attr(get_field('trial_form')) . '" title="false"]'); ?></div>
				<?php endif; ?>
			</div>

			<?php if (get_field('trial_video')) : ?>
				<div class='video-wrap'>
					<?php if (get_field('trial_video_label')) : ?>
						<div class='video-label'><?php echo get_field('trial_video_label'); ?></div>
					<?php endif; ?>
					<div class='video'>
						<?php $trialVideo = ebo_parseVimeoUrl(get_field('trial_video')); ?>
						<iframe
							src='https://player.vimeo.com/video/<?php echo esc_attr($trialVideo[0]); ?>?title=0&byline=0&portrait=0<?php echo !empty($trialVideo[1]) ? '&h=' . esc_attr($trialVideo[1]) : ''; ?>'
							frameborder='0' title='Trial Video' allow='autoplay; fullscreen; picture-in-picture' allowfullscreen></iframe>
					</div>
					<?php if (have_rows('trial_buttons')) : ?>
						<div class='video-buttons'>
							<?php if (get_field('trial_buttons_text')) : ?>
								<div class='video-buttons-label'><?php echo get_field('trial_buttons_text'); ?></div>
							<?php endif; ?>
							<?php while (have_rows('trial_buttons')) : the_row(); ?>
								<a href='<?php echo esc_url(get_sub_field('url')); ?>' class='_btn' target='_blank'><?php echo esc_html(get_sub_field('text')); ?></a>
							<?php endwhile; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>

	</div>

<?php elseif ($isCompetition) : ?>

	<div class='competition-wrap'>

		<div class='left-image'>
			<?php if (get_field('competition_left_image')) : ?>
				<img alt='Main Image' src='<?php echo esc_url(get_field('competition_left_image')); ?>' loading='lazy' decoding='async' />
			<?php endif; ?>
		</div>

		<div class='main-content'>
			<div class='text competition-text'><?php echo get_field('competition_main_text'); ?></div>
			<div class='banners'> <?php // shown on mobile only (see library.css) ?>
				<?php if (get_field('competition_left_image')) : ?>
					<img src='<?php echo esc_url(get_field('competition_left_image')); ?>' loading='lazy' decoding='async' />
				<?php endif; ?>
				<?php if (get_field('competition_right_image')) : ?>
					<img src='<?php echo esc_url(get_field('competition_right_image')); ?>' loading='lazy' decoding='async' />
				<?php endif; ?>
			</div>
			<?php if (get_field('competition_form')) : ?>
				<div class='form competition-form'><?php echo do_shortcode('[wpforms id="' . esc_attr(get_field('competition_form')) . '" title="false"]'); ?></div>
			<?php endif; ?>
		</div>

		<div class='right-image'>
			<?php if (get_field('competition_right_image')) : ?>
				<img alt='Secondary Image' src='<?php echo esc_url(get_field('competition_right_image')); ?>' loading='lazy' decoding='async' />
			<?php endif; ?>
		</div>

	</div>

<?php elseif ($isTraining) : ?>

	<div class='training-wrap'>

		<div class='intro-section'>
			<div class='main-text training-text'><?php echo get_field('training_main_text'); ?></div>
		</div>

		<div class='form-video-section'>
			<div class='form-wrap'>
				<?php if (get_field('training_form_label')) : ?>
					<div class='form-label'><?php echo get_field('training_form_label'); ?></div>
				<?php endif; ?>
				<?php if (get_field('training_form')) : ?>
					<?php // reuse the trial-form styling (same simple signup-form look) ?>
					<div class='form trial-form'><?php echo do_shortcode('[wpforms id="' . esc_attr(get_field('training_form')) . '" title="false"]'); ?></div>
				<?php endif; ?>
			</div>
			<div class='video-wrap'>
				<?php if (get_field('training_image_label')) : ?>
					<div class='image-label'><?php echo get_field('training_image_label'); ?></div>
				<?php endif; ?>
				<?php if (get_field('training_main_image')) : ?>
					<div class='image'>
						<img alt='Training Image' src='<?php echo esc_url(get_field('training_main_image')); ?>' loading='lazy' decoding='async' />
					</div>
				<?php endif; ?>
			</div>
		</div>

	</div>

<?php elseif ($isReview) : ?>

	<div class='review-wrap'>

		<div class='intro-section'>
			<div class='main-text'><?php echo get_field('review_content'); ?></div>
		</div>

		<?php if (have_rows('review_videos')) : ?>
			<div class='video-wrap'>
				<?php while (have_rows('review_videos')) : the_row(); ?>
					<?php $videoURL = ebo_parseVimeoUrl(get_sub_field('url')); ?>
					<div class='video'>
						<iframe
							src="https://player.vimeo.com/video/<?php echo esc_attr($videoURL[0]); ?>?title=0&byline=0&portrait=0<?php echo !empty($videoURL[1]) ? '&h=' . esc_attr($videoURL[1]) : ''; ?>&app_id=122963"
							frameborder="0"
							title='Video Frame'
							allow="autoplay; fullscreen; picture-in-picture"
							allowfullscreen>
						</iframe>
					</div>
				<?php endwhile; ?>
			</div>
		<?php endif; ?>

		<?php if (have_rows('review_buttons')) : ?>
			<div class='video-buttons'>
				<?php while (have_rows('review_buttons')) : the_row(); ?>
					<a href="<?php echo esc_url(get_sub_field('url')); ?>" class='_btn' target='_blank'><?php echo esc_html(get_sub_field('text')); ?></a>
				<?php endwhile; ?>
			</div>
		<?php endif; ?>

	</div>

<?php elseif ($isDashboard && $isTeacher) : ?>

	<div class='teacher-wrap'>
		<div class='teacher-details'>
			<?php
			$user_id       = get_current_user_id();
			$avatar_att_id = get_user_meta($user_id, 'ebo_avatar_attachment_id', true);
			$avatar_url    = $avatar_att_id
			    ? wp_get_attachment_image_url($avatar_att_id, 'thumbnail')
			    : get_stylesheet_directory_uri() . '/assets/img/logo-only-avatar.webp';
			?>
			<div class='teacher-avatar__wrap'>
			    <div class='teacher-avatar' id='teacher-avatar-trigger'>
			        <a class='edit' href='#'><i class="lni lni-file-pencil"></i><span>Ideal size: 230x230</span></a>
			        <img id='teacher-avatar-img'
			             src="<?php echo esc_url($avatar_url); ?>"
			             alt="Teacher Avatar">
			    </div>

			    <input type='file' id='teacher-avatar-input' accept='image/*' style='display:none;'>
			    <span id='ebo-avatar-nonce' data-nonce='<?php echo wp_create_nonce("ebo_avatar_nonce"); ?>' style='display:none;'></span>

			    <div class='actions'>
					<?php if (get_field('content_catalogue_link', $teacherPage->ID)) : ?>
						<a class='_btn' target='_blank' href='<?php echo esc_url(get_field('content_catalogue_link', $teacherPage->ID)); ?>'>Content Catalog</a>
					<?php endif; ?>
					<?php if (get_field('refer_link', $teacherPage->ID)) : ?>
						<a class='_btn' target='_blank' href='<?php echo esc_url(get_field('refer_link', $teacherPage->ID)); ?>'>Refer a Teacher or School</a>
					<?php endif; ?>
					<a class='_btn' href='<?php echo esc_url(home_url('?member-and-staff-logout')); ?>'>Logout</a>
				</div>
			</div>
			<div class='teacher-info__wrap'>
				<div class='name'>
				    <span id='teacher-name-display'><?php echo esc_html($teacherDetails['wp_name']); ?></span>
				    <input id='teacher-name-input' type='text' value='<?php echo esc_attr($teacherDetails['wp_name']); ?>' style='display:none;' />
				    <a href='#' id='teacher-name-edit'>Edit</a>
				    <div class='teacher-name-actions'><a href='#' id='teacher-name-save' style='display:none;'>Save</a><span id='teacher-name-divider' style='display: none;'> | </span><a href='#' id='teacher-name-cancel' style='display:none;'>Cancel</a></div>
				    <span id='ebo-name-nonce' data-nonce='<?php echo wp_create_nonce("ebo_name_nonce"); ?>' style='display:none;'></span>
				</div>
				<div class='quick-details'>
					<p><span class='info-label'>Barcode:</span> <?php echo esc_html($_SESSION['library_barcode']); ?></p>
					<p><span class='info-label'>Member Since:</span> <?php echo $teacherDetails['member_since_nicename']; ?></p>
					<p><span class='info-label'>Subscription Expiry:</span> <?php echo $teacherDetails['expiration_date_nicename']; ?></p>
					<p>
					    <span class='info-label'>Newsletter:</span>
					    <span class='newsletter-status'>
					        <?php if ($teacherDetails['newsletter_subscription']) : ?>
					            Subscribed | <a href='#' class='newsletter-toggle' data-value='0'>Unsubscribe</a>
					        <?php else : ?>
					            Unsubscribed | <a href='#' class='newsletter-toggle' data-value='1'>Subscribe</a>
					        <?php endif; ?>
					    </span>
					</p>
				</div>
				<div class='information'>
					<?php $info = function($val) { return esc_html($val) ?: '<span class="not-provided">Not provided</span>'; }; ?>
					<div class='btn-edit__wrap'>
					    <a class='btn-edit' href='#' id='teacher-info-edit'>Edit</a>
					    <a class='btn-edit' href='#' id='teacher-info-save' style='display:none;'>Save</a>
					    <span id='teacher-info-divider' style='display:none;'> | </span>
					    <a class='btn-edit' href='#' id='teacher-info-cancel' style='display:none;'>Cancel</a>
					</div>
				    <span id='ebo-info-nonce' data-nonce='<?php echo wp_create_nonce("ebo_info_nonce"); ?>' style='display:none;'></span>
					<h3>Profile Details</h3>
					<p>
					    <span class='info-label'>Email:</span>
					    <span id='teacher-email-display'><?php echo $info($teacherDetails['wp_email']); ?></span>
					    <input id='teacher-email-input' placeholder='Required' type='email' value='<?php echo esc_attr($teacherDetails['wp_email']); ?>' style='display:none;' />
					</p>
					<p>
					    <span class='info-label'>School:</span>
					    <span id='teacher-school-display'><?php echo $info($teacherDetails['school']); ?></span>
					    <input id='teacher-school-input' type='text' value='<?php echo esc_attr($teacherDetails['school']); ?>' style='display:none;' />
					</p>
					<p>
					    <span class='info-label'>Country:</span>
					    <span id='teacher-country-display'><?php echo $info($teacherDetails['country']); ?></span>
					    <input id='teacher-country-input' type='text' value='<?php echo esc_attr($teacherDetails['country']); ?>' style='display:none;' />
					</p>
					<p>
					    <span class='info-label'>State:</span>
					    <span id='teacher-state-display'><?php echo $info($teacherDetails['state']); ?></span>
					    <input id='teacher-state-input' type='text' value='<?php echo esc_attr($teacherDetails['state']); ?>' style='display:none;' />
					</p>
					<p>
					    <span class='info-label'>Phone:</span>
					    <span id='teacher-phone-display'><?php echo $info($teacherDetails['phone']); ?></span>
					    <input id='teacher-phone-input' type='text' value='<?php echo esc_attr($teacherDetails['phone']); ?>' style='display:none;' />
					</p>
					<div id='teacher-info-errors'></div>
					<div class='_divider'></div>
					<div class='teacher-disclaimer'><i>Your information is solely for the purpose of managing your account and improving your experience on our platform. We do not sell, share, or disclose your data to third parties, and all information is stored securely.</i></div>
				</div>
			</div>
			<?php if (get_field('feedback_form_teacher', $teacherPage->ID)) : ?>
				<div class='teacher-form'>
					<?php echo do_shortcode('[wpforms id="' . esc_attr(get_field('feedback_form_teacher', $teacherPage->ID)) . '" title="false"]'); ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

<?php elseif ($isDashboard) : ?>

	<div class='dash-wrap'>
		<div class='mainbar'>
			<div class='report__wrap'>
				<div class='report__loading' id='report-loading'>
					<div class='report__spinner'></div>
					<p>Loading report&hellip;</p>
				</div>
				<?php
				// Which dashboard a staff member sees is gated on the NEW_STAFF_DASHBOARD constant
				// (wp-config.php): on = the built-in interactive report below, off = whatever
				// external report the library's "Dashboard Iframe Source" ACF field points at.
				// An environment whose wp-config doesn't carry the constant gets the legacy one.
				if (ebo_isFeatureEnabled('NEW_STAFF_DASHBOARD')) :

					// Built-in staff usage report, scoped to the library being viewed.
					// (Staff WP users are auto-locked to their own library by the endpoint; the
					// libname arg scopes the view for admins previewing a specific library.)
					$dashboard_src = add_query_arg('libname', get_the_title(), home_url('/endpoints/staff-usage-report/'));
				?>
					<iframe title='Report Frame'
							src='<?php echo esc_url($dashboard_src); ?>'
							id='new-dashboard-report-iframe' scrolling='no'
							onload="document.getElementById('report-loading').style.display='none';this.style.opacity='1';eboResizeReportIframe(this);eboEnableExportPdfButton();"
							style='opacity:0;'></iframe>
				<?php else : ?>
					<?php // Legacy external report. Deliberately NOT auto-resized -- it's a third-party
					      // origin we can't read into, so it keeps the CSS min-height and scrolls in
					      // its own box (hence no id/scrolling='no' either). ?>
					<iframe title='Report Frame'
							src='<?php echo esc_url(get_field('dashboard_iframe_source')); ?>'
							onload="document.getElementById('report-loading').style.display='none';this.style.opacity='1';eboEnableExportPdfButton();"
							style='opacity:0;'></iframe>
				<?php endif; ?>
					<script>
					// Grow the frame to its content instead of letting the dashboard scroll
					// inside a fixed-height box — the page itself does the scrolling, so the
					// dashboard is never a scrollable pane within a scrollable page.
					// Only ever called for the built-in (same-origin) dashboard; the legacy
					// dashboard_iframe_source iframe doesn't call it.
					// (Same approach as lote4kids.)
					function eboResizeReportIframe(iframe) {
						try {
							const doc = iframe.contentWindow.document;
							const resize = () => {
								const h = doc.documentElement.scrollHeight;
								if (h) iframe.style.height = h + 'px';
							};
							resize();
							// the dashboard re-renders on filter/cross-filter changes, so keep following it
							if (window.ResizeObserver) {
								new ResizeObserver(resize).observe(doc.body);
							} else {
								iframe.contentWindow.addEventListener('resize', resize);
							}
						} catch (e) {
							// Blocked (e.g. unexpectedly cross-origin) -- leave the CSS min-height/scroll as a fallback
						}
					}

					// Enables the sidebar's "Export PDF Report" link, which starts disabled in the
					// markup, once the report iframe has actually finished loading (called from onload).
					function eboEnableExportPdfButton() {
						var btn = document.getElementById('export-pdf-report-btn');
						if (btn) {
							btn.classList.remove('is-disabled');
							btn.removeAttribute('aria-disabled');
						}
					}
					</script>
			</div>
			<?php if (get_field('self_service_form', ebo_getStaffAccessPageID())) : ?>
				<div class='self-service__wrap'>
					<a class='switch-btn'><i class="lni lni-xmark"></i></a>
					<?php echo do_shortcode('[wpforms id="' . esc_attr(get_field('self_service_form', ebo_getStaffAccessPageID())) . '" title="false"]'); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php get_template_part('template-parts/section', 'sidebar-dashboard'); ?>
	</div>

<?php else : ?>

	<?php
	/**
	 * ----------------------------------------------------------------
	 * Barcode login (round 11): one card in two halves -- the library's
	 * own welcome (logo, Bunji or Buddy) and the sign-in form. The ids /
	 * classes library.js binds to are kept: #barcode, #library_id,
	 * #remember_me, #library_submit_btn, .lib__error. Nobody is signed in
	 * yet, so the mascot follows the LIBRARY's region (same AU/CA rule as
	 * the collections rail, which reads it from the session). The
	 * library's logo_login_background (a corner character on a white
	 * ground, in the old box) isn't used: Bunji / Buddy take its place.
	 * ----------------------------------------------------------------
	 */
	$libRegion   = strtoupper(trim((string) get_field('library_group_region')));
	$libBunji    = in_array($libRegion, ['AU', 'CA'], true);
	$libMascot   = $libBunji ? 'Bunji' : 'Buddy';
	$staffPageID = ebo_getStaffAccessPageID();
	?>
	<div class='lib-login'>
		<div class='lib-login__card'>

			<div class='lib-login__welcome'>
				<?php if (get_field('logo_dashboard')) : ?>
					<img class='lib-login__logo' alt='<?php echo esc_attr(get_the_title()); ?>' src='<?php echo esc_url(get_field('logo_dashboard')); ?>' />
				<?php endif; ?>
				<h1 class='lib-login__title'>Welcome to <span><?php echo esc_html(get_the_title()); ?></span></h1>
				<div class='lib-login__buddy'>
					<div class='lib-login__photo' aria-hidden='true'>
						<img src='<?php echo esc_url(get_stylesheet_directory_uri() . '/assets/img/' . ($libBunji ? 'bunji' : 'buddy') . '-polaroid.png'); ?>' alt='' width='180' height='170' />
					</div>
					<p class='lib-login__bubble'>Hi, I&rsquo;m <b><?php echo esc_html($libMascot); ?>.</b> Have your library card or access code ready, and let&rsquo;s read!</p>
				</div>
			</div>

			<div class='lib-login__form'>

				<?php if (!empty($_SESSION['library_barcode'])) : ?>

					<h2 class='lib-login__heading'>You&rsquo;re signed in</h2>
					<p class='lib-login__signed'>as <span><?php echo esc_html($_SESSION['library_barcode']); ?></span></p>
					<a href='<?php echo esc_url(home_url('/member-home')); ?>' class='_btn lib-login__go'>Go to my library</a>
					<a href='<?php echo esc_url(home_url('/?member-logout')); ?>' class='lib-login__logout'>Log out</a>

				<?php else : ?>

					<h2 class='lib-login__heading'>Sign in</h2>
					<?php // library.js signs in over AJAX; the form only gives the field its label and Enter its meaning ?>
					<form class='lib-login__fields' onsubmit='return false;' novalidate>
						<label class='lib-login__label' for='barcode'>Library card number or access code</label>
						<p class='lib-login__hint' id='barcode-hint'>Type it exactly as it appears on your card, letters and all.</p>
						<input 	id='barcode'
								class='lib-login__input'
								type='text'
								name='barcode'
								autocomplete='off'
								autocapitalize='characters'
								autocorrect='off'
								spellcheck='false'
								aria-describedby='barcode-hint barcode-error' />
						<input 	id='library_id'
								type='hidden'
								name='library_id'
								value='<?php echo get_the_id(); ?>' />
						<div class='lib__error lib-login__error' id='barcode-error' role='alert'></div>

						<label class='lib-login__remember'>
							<input id='remember_me' type='checkbox' />
							<span>Keep me signed in on this device</span>
						</label>

						<button id='library_submit_btn' type='button' class='_btn lib-login__submit'>
							<i class='lni lni-locked-2' aria-hidden='true'></i> Secure Login
						</button>
					</form>

					<p class='lib-login__terms'>By signing in, you agree to our <a href='<?php echo esc_url(home_url('/terms-of-use/')); ?>' target='_blank' rel='noopener'>Terms of Use</a>.</p>
					<?php if ($staffPageID) : ?>
						<p class='lib-login__staff'>Library staff? <a href='<?php echo esc_url(get_permalink($staffPageID)); ?>'>Sign in here</a></p>
					<?php endif; ?>

				<?php endif; ?>

			</div>

		</div>
	</div>

<?php endif; ?>

</div>
</div>

<div class='ajax-response__wrapper'></div>

<?php // Terms & Conditions popup (pattern from lote4kids) — opened by any .terms-btn.
      // Trial and Competition each have their own T&C ACF fields; pick the set
      // matching the current sub-path.
$termsBody  = $isCompetition ? get_field('competition_terms_and_conditions')       : ($isTrial ? get_field('trial_terms_and_conditions')       : '');
$termsTitle = $isCompetition ? get_field('competition_terms_and_conditions_title') : ($isTrial ? get_field('trial_terms_and_conditions_title') : '');
?>
<?php if (($isTrial || $isCompetition) && $termsBody) : ?>
	<div class='embed__overlay terms'>
		<div class='embed__wrap'>
			<div class='embed__wrap__inner'>
				<div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
				<div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
				<a class='embed__close'><i class="lni lni-xmark"></i></a>
				<?php if ($termsTitle) : ?>
					<div class='embed__title'><?php echo $termsTitle; ?></div>
				<?php endif; ?>
				<div class='embed__content terms'>
					<?php echo $termsBody; ?>
				</div>
			</div>
		</div>
	</div>
<?php endif; ?>

<?php get_footer(); ?>
