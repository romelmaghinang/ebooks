<?php /* Template Name: Mobile App Page Template */ ?>

<?php
get_header();

// EBO stores these as ACF groups: main{content,image}, android/apple{download_link,qr_code}
$main    = get_field('main') ?: [];
$android = get_field('android') ?: [];
$apple   = get_field('apple') ?: [];

// resolve an ACF value (array / attachment id / url) to a plain URL
$imgUrl  = function ($v) {
	if (is_array($v)) { return $v['url'] ?? ''; }
	if (is_numeric($v)) { return wp_get_attachment_image_url((int) $v, 'full') ?: ''; }
	return (string) $v;
};
$linkUrl = function ($v) { return is_array($v) ? ($v['url'] ?? '') : (string) $v; };
?>

<div class="main-mid page-mobile-app">
	<div class="_maxwrap">

		<div class="mobile-app-wrap">

			<div class="mobile-app-header _maintxt"><?php echo get_field('header'); ?></div>

			<div class="main-text"><?php echo $main['content'] ?? ''; ?></div>

			<div class="mobile-app-content">

				<div class="column download-links">
					<h3>Android</h3>
					<p>Click the Play Store button to download</p>
					<a href="<?php echo esc_url($linkUrl($android['download_link'] ?? '')); ?>" aria-label="Download on Google Play" target="_blank" rel="noopener">
						<img alt="Get it on Google Play" src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/download-google-no-line.webp" width="500" height="151" />
					</a>
					<?php if ($imgUrl($android['qr_code'] ?? '')) : ?>
						<p>Scan the QR code to download</p>
						<img alt="Android QR Code" src="<?php echo esc_url($imgUrl($android['qr_code'])); ?>" />
					<?php endif; ?>
				</div>

				<div class="column main-image">
					<?php if ($imgUrl($main['image'] ?? '')) : ?>
						<img alt="Mobile app" src="<?php echo esc_url($imgUrl($main['image'])); ?>" />
					<?php endif; ?>
				</div>

				<div class="column download-links">
					<h3>Apple</h3>
					<p>Click the App Store button to download</p>
					<a href="<?php echo esc_url($linkUrl($apple['download_link'] ?? '')); ?>" aria-label="Download on Apple Store" target="_blank" rel="noopener">
						<img alt="Download on the App Store" src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/download-apple-no-line.webp" width="500" height="151" />
					</a>
					<?php if ($imgUrl($apple['qr_code'] ?? '')) : ?>
						<p>Scan the QR code to download</p>
						<img alt="Apple QR Code" src="<?php echo esc_url($imgUrl($apple['qr_code'])); ?>" />
					<?php endif; ?>
				</div>

			</div>

		</div>

	</div>
</div>

<?php get_footer(); ?>
