<?php
/* Template Name: Staff Access Page Template */

$isForgot = isset($_GET['forgot']);

// logged-in staff -> straight to their library dashboard (not on the forgot screen)
if (!$isForgot) { ebo_checkStaffLoggedIn(); }

get_header();

/**
 * ----------------------------------------------------------------
 * The library barcode login's look (single-library.php, .lib-login):
 * one card in two halves, a cream welcome and the form, on the
 * sky-to-meadow background (body.ebo-meadow). There's no library
 * here, so no regional Bunji / Buddy: the EBO avatar takes its place.
 * The forms themselves still come from the [ebo_staff_login] /
 * [ebo_staff_forgot_password] shortcodes (functions.php).
 * ----------------------------------------------------------------
 */
?>

<div class="main-mid page-staff-access">
<div class="_maxwrap">

	<div class="staff-login">
		<div class="staff-login__card">

			<div class="staff-login__welcome">
				<img class="staff-login__avatar" src="<?php echo esc_url(get_stylesheet_directory_uri() . '/assets/img/logo-only-avatar.webp'); ?>" alt="" width="120" height="120" />
				<h1 class="staff-login__title">Reporting &amp; <span>promotions portal</span></h1>
				<p class="staff-login__intro">Library staff can log in here to view usage reports and access promotional materials.</p>
			</div>

			<div class="staff-login__form">

				<?php if ($isForgot) : ?>

					<?php // asked BEFORE the shortcode renders: once the reset mail is away
					      // the form is replaced by the confirmation, and this reminder --
					      // which tells them to enter their email -- has to go with it.
					      // The result is computed once and reused (see the helper). ?>
					<?php $forgotResult = ebo_staffForgotPasswordResult(); ?>

					<h2 class="staff-login__heading">Reset your password</h2>
					<?php if ($forgotResult['success'] === '') : ?>
						<p class="staff-login__hint">Enter your email and we&rsquo;ll send a password reset link to your inbox.</p>
					<?php endif; ?>

					<?php echo do_shortcode('[ebo_staff_forgot_password]'); ?>

					<p class="staff-login__links"><a href="<?php echo esc_url(home_url('/staff-access/')); ?>">Back to staff sign in</a></p>

				<?php else : ?>

					<h2 class="staff-login__heading">Staff sign in</h2>
					<p class="staff-login__hint">Please enter your username and password.</p>

					<?php echo do_shortcode('[ebo_staff_login]'); ?>

					<p class="staff-login__links"><a href="<?php echo esc_url(home_url('/staff-access/?forgot')); ?>">Lost your password?</a></p>

				<?php endif; ?>

			</div>

		</div>
	</div>

</div>
</div>

<?php get_footer(); ?>
