<?php /* Template Name: Favorites Page Template */ ?>

<?php
ebo_checkMemberLoggedIn(); // require login (redirects home if no session) + start session

// the whole list page is behind the flag — with it off there's no way to save
// anything here, so the page shouldn't be reachable either
if (!ebo_isFeatureEnabled('FAVORITES')) {
	wp_safe_redirect(home_url());
	exit;
}

get_header();

// the player runs off the member's saved favorite books (resolved to their
// playable read-along versions), clustered by collection in saved order
$books = ebo_getVideosFromFavorites();

// on load, log 1062 for the first book (same pattern as single-playlist.php)
if (!empty($books)) {
	ebo_addWebActivity(1062, [
		'Story ID'    => $books[0]['id'],
		'Story Title' => $books[0]['title'] . ' Favorites',
		'Type'        => 'read_along',
	]);
}

// only offer the Want to Read shortcut when the feature is on and the member
// actually has a list to go to
$hasWantToRead = ebo_isFeatureEnabled('MARK_WANT_TO_READ')
	&& ebo_getWantToReadPageURL()
	&& !empty(ebo_getCharacterBookList('for_later'));

// Built once and used twice: rendered directly when there are no favorites to
// begin with, and stashed in a <template> otherwise so the JS can drop the same
// markup in if the viewer removes their last one without reloading.
ob_start();
?>
<div class='list-empty'>
	<img class='list-empty__art' src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp' alt='' width='650' height='650' />
	<h1 class='list-empty__title'>No favorites yet</h1>
	<p class='list-empty__text'>
		Tap the <i class="lni lni-heart"></i> heart on any book to save it here.
		Everything you favorite turns into a playlist you can watch straight through.
	</p>
	<div class='list-empty__actions'>
		<a class='_btn' href='<?php echo esc_url(ebo_getMemberHomePageURL()); ?>'>Find a Book</a>
		<?php if ($hasWantToRead) : ?>
			<a class='_btn alt' href='<?php echo esc_url(ebo_getWantToReadPageURL()); ?>'><i class="lni lni-star-fat"></i> Want to Read List</a>
		<?php endif; ?>
	</div>
</div>
<?php
$emptyStateHtml = ob_get_clean();
?>

<div class='main-mid book playlist'>
<div class='_maxwrap medium'>

	<div class='book-wrap<?php echo empty($books) ? ' is-empty' : ''; ?>'>

		<div class='book-parent__wrapper'>

			<?php if (!empty($books)) : $first = $books[0]; ?>

				<div class='video-wrapper'>
					<div class='aiovg-player'>
						<iframe	id='vimeo-main-player'
								title='Video player'
								data-vimeo-id='<?php echo esc_attr($first['vimeo_id']); ?>'
								data-vimeo-hash='<?php echo esc_attr($first['vimeo_hash']); ?>'
								src='https://player.vimeo.com/video/<?php echo esc_attr($first['vimeo_id']); ?>?title=0&byline=0&portrait=0<?php echo $first['vimeo_hash'] ? '&h=' . esc_attr($first['vimeo_hash']) : ''; ?>'
								frameborder='0'
								allow='autoplay; fullscreen; picture-in-picture'
								allowfullscreen></iframe>
					</div>
				</div>

				<div class='book-info__wrapper'>
					<div class='actions-wrapper'>
						<div class='playlist-nav-btns'>
							<button id='playlist-prev-btn' class='_btn small'><i class="lni lni-arrow-left"></i> <span>Previous</span></button>
							<button id='playlist-next-btn' class='_btn small'><span>Next</span> <i class="lni lni-arrow-right"></i></button>
						</div>
						<div class='action-item playback-reminder'>You can change the playback speed using the settings menu in the bottom right corner of the player.</div>
						<?php // everything in this list is a favorite by definition, so the button starts in its "remove" state.
						      // sits outside .action-item__buttons on purpose — that block is hidden on mobile, and this is a primary action ?>
						<a href="javascript: void(0);" class='_btn remove-favorite is-favorite' id='js-favorite-btn'>
							<i class="lni lni-xmark"></i> Remove from Favorites
						</a>
						<div class='action-item__buttons'>
							<a href="" class='_btn copy-link' id='js-copy-link' data-toast-id="copy-link" data-url="<?php echo esc_url($first['copy_url']); ?>">
								<i class="lni lni-share-1"></i> Copy Video Link
							</a>
						</div>
					</div>

					<div class='book-info'>
						<h1 id='js-native-title'><?php echo esc_html($first['title']); ?></h1>
						<div class='meta'>
							<span class='post-title'><i class="lni lni-book-1"></i><span id='js-post-title'><?php echo esc_html($first['post_title']); ?></span></span>
							<span class='date'><i class="lni lni-calendar-days"></i><span id='js-date'><?php echo esc_html($first['date']); ?></span></span>
						</div>
						<div class='description' id='js-description'><?php echo !empty($first['author']) ? '<i>' . esc_html($first['author']) . '</i><br>' : ''; echo nl2br(esc_html($first['description'])); ?></div>

						<?php if (ebo_commentsEnabled()) : ?>
							<?php // current video's comments, embedded from single-book.php?comments-only (auto-resized by playlist.js) ?>
							<iframe id='comments-iframe' src='' style='background:transparent;width:100%;border:none;display:block;' scrolling='no'></iframe>
						<?php endif; ?>
					</div>
				</div>

			<?php else : ?>
				<?php echo $emptyStateHtml; ?>
			<?php endif; ?>

		</div>

		<?php if (!empty($books)) : ?>
			<?php // same markup, held back for the "removed the last favorite" case ?>
			<template id='js-empty-state'><?php echo $emptyStateHtml; ?></template>
		<?php endif; ?>

		<?php if (!empty($books)) : ?>
			<div class='book-sidebar'>
				<div class='sidebar-section'>
					<h3 class='sidebar-title'>My Favorites</h3>
					<div class='playlist-list'>
						<?php foreach ($books as $b) : ?>
							<div class='playlist-row' data-id='<?php echo esc_attr($b['id']); ?>' data-permalink='<?php echo esc_url($b['permalink']); ?>'>
								<div class='img-wrap'>
									<?php if ($b['image']) : ?>
										<img src='<?php echo esc_url(ebo_forceHttps($b['image'])); ?>' alt='<?php echo esc_attr($b['title']); ?>' loading='lazy' />
									<?php endif; ?>
									<i class="lni lni-play"></i>
								</div>
								<div class='title-wrap'>
									<div class='video-playing'><div class='playing'></div></div>
									<div class='video-title'><?php echo esc_html($b['title']); ?></div>
									<?php // the list mixes collections, so each row names its own ?>
									<?php if ($b['collection']) : ?>
										<div class='video-collection'><?php echo esc_html($b['collection']); ?></div>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		<?php endif; ?>

	</div>

</div>
</div>

<?php if (!empty($books)) : ?>
	<!-- end-of-list overlay (reuses the site .embed__overlay) -->
	<div class='embed__overlay end-playlist'>
		<div class='embed__wrap'>
			<div class='embed__wrap__inner'>
				<div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
				<div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
				<a class='embed__close'><i class="lni lni-xmark"></i></a>
				<div class='embed__title'>Congratulations!</div>
				<div class='embed__content'>
					<div class='text'><p>You watched all the stories you saved!</p></div>
					<a class='_btn' id='watch-again-btn' href='<?php echo esc_url(get_permalink()); ?>'><i class="lni lni-play"></i> Watch again</a>
				</div>
			</div>
		</div>
	</div>
<?php endif; ?>

<?php get_footer(); ?>
