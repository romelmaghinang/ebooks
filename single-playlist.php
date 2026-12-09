<?php
ebo_checkMemberLoggedIn(); // require login (redirects home if no session) + start session
get_header();

$playlistId = get_the_ID();
$books      = ebo_getPlaylistBooks($playlistId); // read-along videos, in order
$next       = ebo_getNextPlaylist($playlistId);

// on load, log 1062 for the first book (same pattern as single-book.php).
// Story Title reads "{story} – {collection} Playlist" (pattern from lote4kids,
// where the collection stands in for lote4kids' language)
if (!empty($books)) {
	$b0 = $books[0];
	$logTitle = $b0['title'] . ($b0['collection'] ? ' – ' . $b0['collection'] : '') . ' Playlist';
	ebo_addWebActivity(1062, [
		'Story ID'    => $b0['id'],
		'Story Title' => $logTitle,
		'Type'        => 'read_along',
	]);
}
?>

<div class='main-mid book playlist'>
<div class='_maxwrap medium'>

	<div class='book-wrap'>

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
						<div class='action-item__buttons'>
							<a href="" class='_btn copy-link' id='js-copy-link' data-toast-id="copy-link" data-url="<?php echo esc_url(ebo_generateQuickCopyLink($first['id'])); ?>">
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
				<p class='books-empty'>No videos found for this playlist.</p>
			<?php endif; ?>

		</div>

		<?php if (!empty($books)) : ?>
			<div class='book-sidebar'>
				<div class='sidebar-section'>
					<h3 class='sidebar-title'>Playlist Items</h3>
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
	<!-- end-of-playlist overlay (reuses the site .embed__overlay) -->
	<div class='embed__overlay end-playlist'>
		<div class='embed__wrap'>
			<div class='embed__wrap__inner'>
				<div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
				<div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
				<a class='embed__close'><i class="lni lni-xmark"></i></a>
				<div class='embed__title'>You finished the playlist!</div>
				<div class='embed__content'>
					<div class='text'><p>Watch it again, or move on to the next one.</p></div>
					<?php if ($next && !empty($next['permalink'])) : ?>
						<a class='_btn' href='<?php echo esc_url($next['permalink']); ?>'><i class="lni lni-arrow-right"></i> Next: <?php echo esc_html($next['display_title']); ?></a>
					<?php endif; ?>
					<a class='_btn' id='watch-again-btn' href='<?php echo esc_url(get_permalink()); ?>'><i class="lni lni-play"></i> Watch again</a>
				</div>
			</div>
		</div>
	</div>
<?php endif; ?>

<?php get_footer(); ?>
