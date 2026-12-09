<?php /* Template Name: Want to Read Page Template */ ?>

<?php
ebo_checkMemberLoggedIn(); // require login (redirects home if no session) + start session

// the whole list page is behind the flag — with it off there's no way to save
// anything here, so the page shouldn't be reachable either
if (!ebo_isFeatureEnabled('MARK_WANT_TO_READ')) {
	wp_safe_redirect(home_url());
	exit;
}

get_header();

// the player runs off the member's saved want-to-read books (resolved to their
// playable read-along versions), clustered by collection in saved order
$books = ebo_getVideosFromWantToRead();

// on load, log 1062 for the first book (same pattern as single-playlist.php)
if (!empty($books)) {
	ebo_addWebActivity(1062, [
		'Story ID'    => $books[0]['id'],
		'Story Title' => $books[0]['title'] . ' Want to Read',
		'Type'        => 'read_along',
	]);
}

// the player swaps videos client-side, so the Mark as Favorite button needs the
// whole saved-favorites set up front rather than one per-book lookup
$favoriteMap  = ebo_isFeatureEnabled('FAVORITES') ? ebo_getFavoritePlayableMap() : [];
$hasFavorites = ebo_isFeatureEnabled('FAVORITES') && ebo_getFavoritesPageURL() && !empty($favoriteMap);

/*
	Two empty states for this page:

	  'empty'    — nothing saved yet, rendered server-side on an empty list
	  'finished' — everything saved has now been watched (and so un-saved), held
	               in a <template> and dropped in by the JS when the last video
	               ends, replacing the player

	They differ only in wording, so they're built from one block.
*/
$eboListEmptyState = function ($variant) use ($hasFavorites) {

	$isFinished = ($variant === 'finished');

	ob_start();
	?>
	<div class='list-empty'>
		<img class='list-empty__art' src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp' alt='' width='650' height='650' />
		<h1 class='list-empty__title'>
			<?php echo $isFinished ? 'You watched everything you saved!' : 'Nothing saved to read yet'; ?>
		</h1>
		<p class='list-empty__text'>
			<?php if ($isFinished) : ?>
				Your Want to Read list is empty now that you've finished it. Save some
				more with the <i class="lni lni-star-fat"></i> star on any book.
			<?php else : ?>
				Tap the <i class="lni lni-star-fat"></i> star on any book to save it here.
				Everything you save turns into a playlist you can watch straight through.
			<?php endif; ?>
		</p>
		<div class='list-empty__actions'>
			<a class='_btn' href='<?php echo esc_url(ebo_getMemberHomePageURL()); ?>'>Find a Book</a>
			<?php if ($hasFavorites) : ?>
				<a class='_btn alt' href='<?php echo esc_url(ebo_getFavoritesPageURL()); ?>'><i class="lni lni-heart"></i> Favorites List</a>
			<?php endif; ?>
		</div>
	</div>
	<?php
	return ob_get_clean();

};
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
						<?php // sits outside .action-item__buttons on purpose — that block is hidden on mobile, and this is a primary action ?>
						<?php if (ebo_isFeatureEnabled('FAVORITES')) : ?>
							<?php $firstIsFavorite = isset($favoriteMap[$first['id']]); ?>
							<a href="javascript: void(0);" class='_btn mark-favorite<?php echo $firstIsFavorite ? ' is-favorite' : ''; ?>' id='js-favorite-btn'>
								<?php if ($firstIsFavorite) : ?>
									<i class="lni lni-check"></i> Marked as Favorite
								<?php else : ?>
									<i class="lni lni-heart"></i> Mark as Favorite
								<?php endif; ?>
							</a>
						<?php endif; ?>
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
				<?php echo $eboListEmptyState('empty'); ?>
			<?php endif; ?>

		</div>

		<?php if (!empty($books)) : ?>
			<?php // held back for the "just finished the whole list" case ?>
			<template id='js-finished-state'><?php echo $eboListEmptyState('finished'); ?></template>
		<?php endif; ?>

		<?php if (!empty($books)) : ?>
			<div class='book-sidebar'>
				<div class='sidebar-section'>
					<h3 class='sidebar-title'>Want to Read</h3>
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

<?php
// The "Congratulations!" end-of-list overlay used to live here. It no longer
// fits this page: finishing a video un-saves it, so by the time the list ends
// there is nothing to "Watch again". The #js-finished-state block above replaces
// it. (The Favorites page keeps its overlay — watching doesn't empty that list.)
?>

<?php get_footer(); ?>
