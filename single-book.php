<?php
ebo_checkMemberLoggedIn(); // require login (redirects home if no session) + start session

// ----------------------------------------------------------------
// COMMENTS-ONLY MODE (pattern from lote4kids): when ?comments-only is in the URL,
// output just the comments section — no header/footer/layout — so it can be
// embedded in an iframe (the single-playlist page shows each video's comments
// this way). Exits before get_header and the 1062 log.
// ----------------------------------------------------------------
if (isset($_GET['comments-only'])) { 
	if (ebo_commentsEnabled() && (comments_open() || get_comments_number())) {
		add_filter('show_admin_bar', '__return_false');   // no admin bar
		remove_action('wp_head', '_admin_bar_bump_cb');   // no admin-bar body offset
		add_filter('qm/dispatch/html', '__return_false'); // no Query Monitor footer
		wp_head();
		wp_footer();
		?>
		<style> html, body { background: transparent !important; } .wpd-form-wrap { margin: 0 !important; } </style>
		<input id='comment-library-name' type='hidden' value='<?php echo esc_attr(!empty($_SESSION['library_group']) ? $_SESSION['library_group'] : ($_SESSION['library_name'] ?? '')); ?>' />
		<?php comments_template();
	}
	exit;
}

get_header(); // display header

$videoParts  = ebo_parseVimeoUrl(get_field('video_source')); // [ id, hash ]
$storyId     = get_post_meta(get_the_ID(), 'native_story', true);
$bookTitle   = $storyId ? get_the_title($storyId) : get_the_title();
$views       = get_post_meta(get_the_ID(), 'additional_details_views', true);
$description  = get_post_meta(get_the_ID(), 'details_description', true);
$author       = get_post_meta(get_the_ID(), 'details_author', true);

// every media URL below goes through ebo_forceHttps()/ebo_forceHttpsInHtml():
// legacy rows still hold http:// URLs and the browser blocks those as mixed
// content on an https page, so the PDF/audio/game silently never loads
$flipbookBG  = ebo_forceHttps(get_field('flipbook_background_image', 'option'));

// one lookup for the sidebar and the Up Next popup: Similar Books is random, so
// two calls would give the popup a different next book from the sidebar's first
$sidebar     = ebo_getBookSidebarData(get_the_ID());
$isVideoBook = get_field('book_type') === 'read_along' && !empty($videoParts[0]);
$upNext      = $isVideoBook ? ($sidebar['similarBooks'][0] ?? null) : null;

// A read that arrived via the Up Next countdown is tagged in the story title
// (pattern from lote4kids), so autoplay's effect can be measured; a "Play now"
// click or any other visit keeps the plain title. up-next.js strips the param
// from the URL again once the player is ready.
$logTitle = $bookTitle;
if ($isVideoBook && isset($_GET['ebo_read_method']) && is_string($_GET['ebo_read_method'])
	&& sanitize_key(wp_unslash($_GET['ebo_read_method'])) === 'autoplayed') {
	$logTitle .= ' Autoplay';
}

// on load, log 1062 event (l4k pattern, no "Language" on EBO)
ebo_addWebActivity(1062, array(
	"Story ID" 		=> get_the_ID(),
	"Story Title" 	=> $logTitle,
	"Type" 			=> get_field('book_type', get_the_ID()) ));
?>

<div class='main-mid book'>
<div class='_maxwrap medium'>

	<div class='book-wrap'>

		<div class='book-parent__wrapper'>

			<?php if (get_field('book_type') === 'flipbook') : ?>

				<div class="flipbook-parent"<?php echo $flipbookBG ? ' style=\'background-image: url("' . esc_url($flipbookBG) . '")\'' : ''; ?>>

					<div class="flipbook-wrapper">

						<div class="flipbook-wrapper__loading"><div class="_loader"></div></div>

						<div 	id='flipbook-details'
								data-pdf='<?php echo esc_url(ebo_forceHttps(get_field('pdf_file'))); ?>'
								data-rtl='<?php echo esc_url(ebo_forceHttps(get_field('pdf_rtl_file'))); ?>'
								data-layout='<?php echo get_field('layout'); ?>'
								data-doublepage='<?php echo get_field('is_double_page'); ?>'></div>

						<div id="flipbook"></div>

					</div>

					<div class='flipbook-controls'>
						<button id="flipbook-btn-refresh" data-tooltip='Reset'>
							<i class="lni lni-refresh-circle-1-clockwise"></i>
						</button>

						<button id="flipbook-btn-autoplay" data-tooltip='Autoplay'>
							<i class="lni lni-play"></i>
						</button>

						<?php if (have_rows('audio')) : ?>

							<button id="flipbook-btn-audio" data-tooltip='Play Audio'>
								<i class="lni lni-volume-1"></i>
							</button>

							<div class='flipbook-audio'>
							    <?php while (have_rows('audio')) : the_row(); ?>

							    	<!-- play 1st audio in the 1st page of the book -->
    								<?php if (get_row_index() === 1): ?>
    									<?php if ((get_field('is_double_page') == true) && (get_sub_field('page_number') != 2)) : ?>
		    							 	<audio 	controls=""
										        	controlslist="nodownload"
										        	data-page-number="<?php echo get_field('is_double_page') ? '2' : '1'; ?>"
										        	src="<?php echo esc_url(ebo_forceHttps(get_sub_field('audio_file'))); ?>">
									        </audio>
										<?php elseif (get_field('is_double_page') == false) : ?>
		    							 	<audio 	controls=""
										        	controlslist="nodownload"
										        	data-page-number="1"
										        	src="<?php echo esc_url(ebo_forceHttps(get_sub_field('audio_file'))); ?>">
									        </audio>
										<?php endif; ?>
									<?php endif; ?>

							        <audio 	controls=""
							        	 	controlslist="nodownload"
							        	 	data-page-number="<?php echo get_sub_field('page_number'); ?>"
							        	 	src="<?php echo esc_url(ebo_forceHttps(get_sub_field('audio_file'))); ?>">
							        </audio>

							    <?php endwhile; ?>
							</div>

						<?php endif; ?>

						<?php if (have_rows('audio_billingual')) : ?>

							<button id="flipbook-btn-audio-bilingual" data-tooltip='Play Audio Bilingual'>
								<i class="lni lni-volume-1"></i>
							</button>

							<div class='flipbook-audio-bilingual'>
							    <?php while (have_rows('audio_billingual')) : the_row(); ?>

									<!-- play 1st audio in the 1st page of the book -->
    								<?php if (get_row_index() === 1): ?>
    									<?php if ((get_field('is_double_page') == true) && (get_sub_field('page_number') != 2)) : ?>
		    							 	<audio 	controls=""
										        	controlslist="nodownload"
										        	data-page-number="<?php echo get_field('is_double_page') ? '2' : '1'; ?>"
										        	src="<?php echo esc_url(ebo_forceHttps(get_sub_field('audio_file'))); ?>">
									        </audio>
										<?php elseif (get_field('is_double_page') == false) : ?>
		    							 	<audio 	controls=""
										        	controlslist="nodownload"
										        	data-page-number="1"
										        	src="<?php echo esc_url(ebo_forceHttps(get_sub_field('audio_file'))); ?>">
									        </audio>
										<?php endif; ?>
									<?php endif; ?>

							        <audio 	controls=""
							        	 	controlslist="nodownload"
							        	 	data-page-number="<?php echo get_sub_field('page_number'); ?>"
							        	 	src="<?php echo esc_url(ebo_forceHttps(get_sub_field('audio_file'))); ?>">
							        </audio>

							    <?php endwhile; ?>
							</div>

						<?php endif; ?>

						<button id="flipbook-btn-prev" class='disabled' data-tooltip='Go To Previous Page'><i class="lni lni-arrow-left"></i></button>
						<button id="flipbook-btn-next" class='active' data-tooltip='Go To Next Page'><i class="lni lni-arrow-right"></i></button>

						<?php if (get_field('pdf_rtl_file')) : ?>

							<button id="flipbook-btn-rtl" data-tooltip='Right to Left'><i class="lni lni-direction-rtl"></i></button>
							<button id="flipbook-btn-ltr" class='disabled' data-tooltip='Left to Right'><i class="lni lni-direction-ltr"></i></button>

						<?php endif; ?>

						<button id="flipbook-btn-fullscreen" data-tooltip='Maximize'><i class="lni lni-expand-arrow-1"></i></button>
					</div>

				</div>

			<?php elseif (get_field('book_type') === 'embedded' && get_field('embed_code')) : ?>

				<div class='embedded-wrapper'>
					<?php echo ebo_forceHttpsInHtml(get_field('embed_code')); ?>
				</div>

			<?php elseif (!empty($videoParts[0])) : ?>
				<div class='video-wrapper'>
					<div class='aiovg-player'>
						<iframe title='Video player'
								src='https://player.vimeo.com/video/<?php echo esc_attr($videoParts[0]); ?>?title=0&byline=0&portrait=0<?php echo !empty($videoParts[1]) ? '&h=' . esc_attr($videoParts[1]) : ''; ?>'
								frameborder='0'
								allow='autoplay; fullscreen; picture-in-picture'
								allowfullscreen></iframe>
					</div>
				</div>
			<?php endif; ?>

			<div class='book-info__wrapper'>
				<div class='actions-wrapper'>
					<?php if (get_field('book_type') === 'read_along') : ?>
						<div class='action-item playback-reminder'>You can change the playback speed using the settings menu in the bottom right corner of the player.</div>
					<?php endif; ?>
					<div class='action-item__buttons'>
						<?php
						// Mark as Favorite / Want to Read (pattern from lote4kids, with the
						// book's collection standing in for the language)
						// each only looked up when the button that uses it is actually rendering
						$isFavorite   = ebo_isFeatureEnabled('FAVORITES')
							? ebo_isBookInCharacterList(get_the_ID(), 'favorites')
							: false;
						$isForLater   = ebo_isFeatureEnabled('MARK_WANT_TO_READ')
							? ebo_isBookInCharacterList(get_the_ID(), 'for_later')
							: false;
						$collectionId = (int) get_post_meta(get_the_ID(), 'book_details_collection', true);
						?>
						<?php if (ebo_isFeatureEnabled('FAVORITES')) : ?>
							<a href="javascript: void(0);" class='_btn mark-favorite<?php echo $isFavorite ? ' is-favorite' : ''; ?>' data-book-id="<?php echo get_the_ID(); ?>" data-collection="<?php echo esc_attr($collectionId); ?>">
								<?php if ($isFavorite) : ?>
									<i class="lni lni-check"></i> Marked as Favorite
								<?php else : ?>
									<i class="lni lni-heart"></i> Mark as Favorite
								<?php endif; ?>
							</a>
						<?php endif; ?>
						<?php if (ebo_isFeatureEnabled('MARK_WANT_TO_READ')) : ?>
							<a href="javascript: void(0);" class='_btn watch-later<?php echo $isForLater ? ' is-saved' : ''; ?>' data-book-id="<?php echo get_the_ID(); ?>" data-collection="<?php echo esc_attr($collectionId); ?>">
								<?php if ($isForLater) : ?>
									<i class="lni lni-check"></i> Marked as Want to Read
								<?php else : ?>
									<i class="lni lni-star-fat"></i> Mark as <span style="font-weight: 500;">Want to Read</span>
								<?php endif; ?>
							</a>
						<?php endif; ?>
						<a href="" class='_btn copy-link' data-toast-id="copy-link" data-url="<?php echo ebo_generateQuickCopyLink(get_the_ID()); ?>">
							<i class="lni lni-share-1"></i> Copy <?php echo (get_field('book_type') === 'flipbook') ? 'Book' : ((get_field('book_type') === 'embedded') ? 'Game' : 'Video'); ?> Link
						</a>
					</div>
				</div>
				<div class='book-info'>

					<?php // "Read it your way" — the story's other formats, under the player (pattern from lote4kids) ?>
					<?php get_template_part('template-parts/section', 'book-versions', ['sidebar' => $sidebar]); ?>

					<h1><?php echo esc_html($bookTitle); ?></h1>

					<div class='meta'>
						<span class='post-title'><i class="lni lni-book-1"></i><?php echo esc_html(get_the_title()); ?></span>
						<span class='date'><i class="lni lni-calendar-days"></i><?php echo get_the_date('M j, Y'); ?></span>
						<?php /*
						<?php if ($views !== '') : ?>
							<span class='views'><i class="lni lni-eye"></i><?php echo number_format((int) $views); ?> views</span>
						<?php endif; ?>
						*/ ?>
					</div>

					<?php if ($author || $description) : ?>
						<?php // author leads the description as italics, same markup the mobile
						      // API returns in _content and the same as lote4kids single-book.php.
						      // book.css styles a leading <i> here and hides the <br> that follows. ?>
						<div class='description'><?php
							echo $author ? '<i>' . esc_html($author) . '</i><br>' : '';
							echo nl2br($description);
						?></div>
					<?php endif; ?>

					<div class='comments'>
						<?php if (ebo_commentsEnabled()) : ?>
							<input id='comment-library-name' type='hidden' value='<?php echo esc_attr(!empty($_SESSION['library_group']) ? $_SESSION['library_group'] : ($_SESSION['library_name'] ?? '')); ?>' />
							<?php if (comments_open() || get_comments_number()) { comments_template(); } ?>
						<?php endif; ?>
					</div>

				</div>
			</div>

		</div>

		<?php get_template_part('template-parts/section', 'sidebar-book', ['book_id' => get_the_ID(), 'sidebar' => $sidebar]); ?>

	</div>

</div>
</div>

<?php if ($isVideoBook) : ?>
	<?php get_template_part('template-parts/popup', 'end-video', [
		'book_id'    => get_the_ID(),
		'book_type'  => get_field('book_type'),
		'book_title' => $bookTitle,
		'up_next'    => $upNext,
		'sidebar'    => $sidebar,
	]); ?>
<?php endif; ?>

<?php get_footer(); ?>
