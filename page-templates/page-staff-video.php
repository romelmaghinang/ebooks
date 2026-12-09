<?php /* Template Name: Staff Video Page Template */ ?>

<?php
// Vimeo sources render through the same player as single-book (read_along);
// anything else (e.g. a self-hosted mp4) falls back to the plain <video> tag.
$videoSource = get_field('video_source');
$videoParts  = (strpos((string) $videoSource, 'vimeo.com') !== false) ? ebo_parseVimeoUrl($videoSource) : [];
?>

<?php get_header(); ?>

<div class='main-mid'>
<div class='_maxwrap '>

	<div class="staff-video-wrap">

		<div class='text'>
			<?php echo get_field('main_content'); ?>
		</div>

		<div class='video'>
			<?php if (!empty($videoParts[0])) : ?>
				<div class='video-wrapper'>
					<div class='aiovg-player'>
						<iframe title='Video player'
								src='https://player.vimeo.com/video/<?php echo esc_attr($videoParts[0]); ?>?title=0&byline=0&portrait=0<?php echo !empty($videoParts[1]) ? '&h=' . esc_attr($videoParts[1]) : ''; ?>'
								frameborder='0'
								allow='autoplay; fullscreen; picture-in-picture'
								allowfullscreen></iframe>
					</div>
				</div>
			<?php elseif ($videoSource) : ?>
		        <video controls poster="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/staff-video-bg.png">
		            <source src="<?php echo esc_url($videoSource); ?>" type="video/mp4">
		            Your browser does not support the video tag.
		        </video>
			<?php endif; ?>
		</div>

	</div>

</div>
</div>

<?php get_footer(); ?>