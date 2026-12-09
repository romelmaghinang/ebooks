<?php
ebo_checkMemberLoggedIn(); // require login (redirects home if no session) + start session

$collectionId = get_the_ID();

// some collections (e.g. Learning Journey) are just nav placeholders that
// point at a real page/template instead of rendering this template — same
// link_out field the collection-card tiles already use, but here it applies
// to visiting the collection's own permalink directly
$linkOut = get_field('link_out', $collectionId);
if ($linkOut) {
	wp_safe_redirect($linkOut);
	exit;
}

// the toggle sits before the breadcrumbs, which header.php prints
add_action('ebo_breadcrumb_before', function () {
	$open = ($_COOKIE['ebo_collections_nav'] ?? '') !== 'closed';
	?>
	<button type='button' class='cl-nav-toggle' aria-controls='collections-rail' aria-expanded='<?php echo $open ? 'true' : 'false'; ?>'>
		<svg class='cl-nav-toggle__grid' viewBox='0 0 16 16' width='16' height='16' aria-hidden='true' fill='currentColor'><rect x='1' y='1' width='6' height='6' rx='1'/><rect x='9' y='1' width='6' height='6' rx='1'/><rect x='1' y='9' width='6' height='6' rx='1'/><rect x='9' y='9' width='6' height='6' rx='1'/></svg>
		Collections
		<svg class='cl-nav-toggle__chev' viewBox='0 0 16 16' width='14' height='14' aria-hidden='true' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><path d='M6 3l5 5-5 5'/></svg>
	</button>
	<?php
});

get_header(); // display header

$data = ebo_getCollectionPageData($collectionId); // all data prep lives in the helper

// "My Favorites" card data + per-book marked lookups for the heart/star icons
// (pattern from lote4kids single-language)
$markedData            = ebo_getCollectionMarkedBooksData($collectionId);
$favCardShow           = $markedData['favCardShow'];
$favKeys               = $markedData['favKeys'];
$favStackImages        = $markedData['favStackImages'];
$markedFavoriteBookIds = $markedData['markedFavoriteBookIds'];
$markedForLaterBookIds = $markedData['markedForLaterBookIds'];
$favKeyMap             = array_flip($favKeys); // O(1) lookups while rendering the grid

// the heart / star on each card are each behind their own flag (hoisted out of the grid loop)
$showFavorites         = ebo_isFeatureEnabled('FAVORITES');
$showWantToRead        = ebo_isFeatureEnabled('MARK_WANT_TO_READ');

// Collections nav (round 11): open by default; a member who hides it keeps it
// hidden on every collection page. collection.js saves the choice in a cookie
// (not localStorage) so the page arrives already in the right state, with no
// flash of the nav opening and closing.
$navOpen = ($_COOKIE['ebo_collections_nav'] ?? '') !== 'closed';

// Guided Reading's groups are levels; everywhere else they're categories
$groupWord = array_filter($data['groupLabelVars']) ? 'Level' : 'Category';   // only Guided Reading's groups carry a level colour
?>

<div class='collection-wrap'<?php echo $data['labelVars'] ? " style='" . esc_attr($data['labelVars']) . "'" : ''; ?>>
<div class='_maxwrap'>
<div class='cl-split<?php echo $navOpen ? '' : ' is-nav-closed'; ?>'>

	<?php // left nav: Bunji / Buddy and the profile's collections, this one ticked (shared with the member home) ?>
	<?php get_template_part('template-parts/collections-rail', null, [
		'collections' => $data['collections'],
		'current'     => $collectionId,
		'bubble'      => 'Pick a collection to explore.',
		'id'          => 'collections-rail',
	]); ?>

<div class='cl-main'>

	<h1 class='screen-reader-text'><?php echo esc_html($data['collectionTitle']); ?></h1>

	<?php // Filter by level (category outside Guided Reading) and free-text search;
	      // the brief drops the tag filter. Classes are what collection.js binds to. ?>
	<?php if ($data['orderedGroups']) : ?>
		<div class='filter' role='search' aria-label='Filter <?php echo esc_attr($data['collectionTitle']); ?> books'>
			<?php if ($data['showCategoryFilter']) : ?>
				<div class='filter__item type'>
					<label for='filter-category-select'>Filter by <?php echo esc_html($groupWord); ?>:</label>
					<select id='filter-category-select' class='filter-category-select'>
						<option value=''>All</option>
						<?php foreach ($data['orderedGroups'] as $gid => $groupBooks) : ?>
							<option value='group-<?php echo esc_attr(sanitize_title(get_the_title($gid))); ?>'><?php echo esc_html(get_the_title($gid)); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>
			<div class='filter__item search'>
				<label class='screen-reader-text' for='filter-search'>Search books</label>
				<input type='search' id='filter-search' placeholder='Search' autocomplete='off' />
			</div>
			<div class='filter__item reset'>
				<button type='button' class='filter-reset'>Reset Filters</button>
			</div>
		</div>
	<?php endif; ?>

	<?php // Playlists under this collection (patterned from lote4kids single-language);
	      // each card's cover stack is the read-along version of the books. The
	      // "My Favorites" card rides in the same row as the FIRST slide. ?>
	<?php if ($data['playlists'] || $favCardShow) : ?>
		<section class='collection-playlists' aria-labelledby='cl-playlists-h'>
			<h2 class='cl-section-title' id='cl-playlists-h'><?php echo esc_html($data['collectionTitle']); ?> playlists</h2>
			<div class='playlist-wrap'>
				<?php if ($favCardShow) : ?>
					<div class='playlist-item favorites-card' data-favorite-ids='<?php echo esc_attr(json_encode(array_map('strval', $favKeys))); ?>'>
						<div class='title'><h4>My Favorites</h4></div>
						<div class='book'>
							<a href='javascript: void(0);' class='filter-favorites playlist-stack' style='--count: <?php echo max(1, count($favStackImages)); ?>;' aria-label='My Favorites'>
								<?php foreach ($favStackImages as $i => $img) : ?>
									<img class='playlist-stack__img' style='--i: <?php echo (int) $i; ?>;' alt='My Favorites' src='<?php echo esc_url(ebo_forceHttps($img)); ?>' loading='lazy' decoding='async' />
								<?php endforeach; ?>
							</a>
						</div>
						<div class='featured-buttons'>
							<a href='javascript: void(0);' class='_btn filter-favorites'>See all <i class="lni lni-heart"></i></a>
						</div>
					</div>
				<?php endif; ?>

				<?php foreach ($data['playlists'] as $p) : ?>
					<?php $stack = $p['stack_images'] ?: []; ?>
					<div class='playlist-item'>
						<?php // a trailing "Playlist" goes on its own, smaller line: "Level 01" / "Playlist" ?>
						<?php $plName = preg_replace('/\s*playlist\s*$/iu', '', $p['display_title']); ?>
						<div class='title'><h4>
							<?php if ($plName !== $p['display_title'] && $plName !== '') : ?>
								<span class='playlist-item__name'><?php echo esc_html($plName); ?></span>
								<span class='playlist-item__word'>Playlist</span>
							<?php else : ?>
								<?php echo esc_html($p['display_title']); ?>
							<?php endif; ?>
						</h4></div>
						<div class='book'>
							<a href='<?php echo esc_url($p['permalink']); ?>' class='playlist-stack' style='--count: <?php echo max(1, count($stack)); ?>;' aria-label='<?php echo esc_attr($p['display_title']); ?>'>
								<?php foreach ($stack as $i => $img) : ?>
									<img class='playlist-stack__img' style='--i: <?php echo (int) $i; ?>;' alt='<?php echo esc_attr($p['display_title']); ?>' src='<?php echo esc_url(ebo_forceHttps($img)); ?>' loading='lazy' decoding='async' />
								<?php endforeach; ?>
							</a>
						</div>
						<div class='featured-buttons'>
							<a href='<?php echo esc_url($p['permalink']); ?>' class='_btn'>View<span class='_btn__long'>Playlist</span> <img src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/icon-play.png' alt='' width='24' height='24' loading='lazy' decoding='async' /></a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php // Books in this collection, one section per configured group ?>
	<?php if ($data['orderedGroups']) : ?>

		<?php $groupNum = 0; ?>
		<?php foreach ($data['orderedGroups'] as $gid => $groupBooks) :
			$groupNum++;
			$groupTitle = get_the_title($gid);
			$groupSlug  = sanitize_title($groupTitle);
			// Guided Reading colours each level's pill individually; everywhere
			// else this is '' and the label keeps the collection's --label-bg.
			// Declared on the group (not the label) so the covers below inherit
			// the level colour too — see .has-level-color in collection.css.
			$groupVars  = isset($data['groupLabelVars'][$gid]) ? $data['groupLabelVars'][$gid] : '';
		?>
			<div class='books-group<?php echo $groupVars ? ' has-level-color' : ''; ?>' id='group-<?php echo esc_attr($groupSlug); ?>'<?php echo $groupVars ? " style='" . esc_attr($groupVars) . "'" : ''; ?>>

				<?php // numbered heading; books fold to one row until "See all" (collection.js),
				      // which stays hidden while everything already fits on that row ?>
				<div class='books-group__head'>
					<span class='books-group__num' aria-hidden='true'><?php echo (int) $groupNum; ?></span>
					<h3 class='books-group__title'>
						<?php echo esc_html($data['collectionTitle'] . ': ' . $groupTitle); ?>
						<span class='books-group__count'><?php echo count($groupBooks) === 1 ? '1 book' : count($groupBooks) . ' books'; ?> in this collection</span>
					</h3>
					<button type='button' class='books-group__more' aria-expanded='false' aria-controls='books-<?php echo esc_attr($groupSlug); ?>' hidden>
						<span class='books-group__more-text'>See all</span>
						<svg viewBox='0 0 16 16' width='14' height='14' aria-hidden='true' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><path d='M3 6l5 5 5-5'/></svg>
					</button>
				</div>

				<div class='books-wrap' id='books-<?php echo esc_attr($groupSlug); ?>'>
					<?php foreach ($groupBooks as $b) : ?>
						<?php // favorited cards get tagged so the "My Favorites" card filter includes
						      // them (matched by the book itself OR its native-story group) ?>
						<?php $isGridFav = isset($favKeyMap[intval($b['book_id'])]) || (!empty($b['story_id']) && isset($favKeyMap[intval($b['story_id'])])); ?>
						<?php // landscape covers start on a fresh row (ordered in ebo_getCollectionPageData) ?>
						<?php if (!empty($b['break_before'])) : ?><div class='books-wrap__break' aria-hidden='true'></div><?php endif; ?>
						<?php // the cover's real size: the browser reserves its space before it loads ?>
						<?php $imgSize = !empty($b['img_w']) ? " width='" . (int) $b['img_w'] . "' height='" . (int) $b['img_h'] . "'" : ''; ?>
						<div class='book-item<?php echo $b['book_type'] === 'coming_soon' ? ' coming-soon' : ''; ?>' data-book-id='<?php echo esc_attr($b['book_id']); ?>' data-story-id='<?php echo esc_attr($b['story_id'] ?? 0); ?>'<?php echo $isGridFav ? " data-favorite='1'" : ''; ?> data-category='<?php echo esc_attr($b['group']); ?>' data-tags='<?php echo esc_attr($b['tags']); ?>' data-title='<?php echo esc_attr($b['title']); ?>'>
							<div class='title'><h4><?php echo esc_html($b['title']); ?></h4></div>
							<?php // 'link' books point straight out (link_out); 'coming_soon' books aren't clickable ?>
							<div class='book'>
								<?php if ($b['book_type'] === 'coming_soon') : ?>
									<span class='no-link'>
										<?php if ($b['image_url']) : ?>
											<img src='<?php echo esc_url(ebo_forceHttps($b['image_url'])); ?>' alt='<?php echo esc_attr($b['title']); ?>'<?php echo $imgSize; ?> loading='lazy' decoding='async' />
										<?php endif; ?>
									</span>
								<?php else : ?>
									<?php if ($b['book_type'] === 'link') : ?>
										<a href='<?php echo esc_url($b['link_out']); ?>' target='_blank' rel='noopener'>
									<?php else : ?>
										<a href='<?php echo esc_url($b['permalink']); ?>'>
									<?php endif; ?>
										<?php if ($b['image_url']) : ?>
											<img src='<?php echo esc_url(ebo_forceHttps($b['image_url'])); ?>' alt='<?php echo esc_attr($b['title']); ?>'<?php echo $imgSize; ?> loading='lazy' decoding='async' />
										<?php endif; ?>
									</a>
									<?php // heart / star save icons (pattern from lote4kids single-language);
									      // not on 'link' books — they point straight out, so there's
									      // nothing on-site to save (coming_soon never reaches this branch) ?>
									<?php if ($b['book_type'] !== 'link') : ?>
										<?php
											$markBookId    = intval($b['book_id']);
											$isFavMarked   = isset($markedFavoriteBookIds[$markBookId]);
											$isLaterMarked = isset($markedForLaterBookIds[$markBookId]);
											$favTooltip    = $isFavMarked   ? 'Unmark as Favorite'     : 'Mark as Favorite';
											$laterTooltip  = $isLaterMarked ? 'Unmark as Want to Read' : 'Mark as Want to Read';
										?>
										<?php // the heart is behind FAVORITES, the star behind MARK_WANT_TO_READ;
										      // with neither on there's nothing to put in the overlay at all ?>
										<?php if ($showFavorites || $showWantToRead) : ?>
										<div class='book-actions'>
											<?php if ($showFavorites) : ?>
											<a href='javascript: void(0);' class='book-action book-action--favorite<?php echo $isFavMarked ? ' is-active' : ''; ?>' data-tooltip='<?php echo esc_attr($favTooltip); ?>' aria-label='<?php echo esc_attr($favTooltip); ?>'><i class="lni lni-heart"></i></a>
											<?php endif; ?>
											<?php if ($showWantToRead) : ?>
											<a href='javascript: void(0);' class='book-action book-action--later<?php echo $isLaterMarked ? ' is-active' : ''; ?>' data-tooltip='<?php echo esc_attr($laterTooltip); ?>' aria-label='<?php echo esc_attr($laterTooltip); ?>'><i class="lni lni-star-fat"></i></a>
											<?php endif; ?>
										</div>
										<?php endif; ?>
									<?php endif; ?>
								<?php endif; ?>
							</div>

							<?php // action buttons — embedded books get a single Play button, link books a Download ?>
							<div class='featured-buttons'>
								<?php if ($b['book_type'] === 'coming_soon') : ?>
									<span class='_btn disabled'>Coming Soon</span>
								<?php elseif ($b['book_type'] === 'link') : ?>
									<a href='<?php echo esc_url($b['link_out']); ?>' class='_btn' target='_blank' rel='noopener'>Download <img src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/icon-pdf.png' alt='' width='24' height='24' loading='lazy' decoding='async' /></a>
								<?php elseif ($b['book_type'] === 'embedded') : ?>
									<a href='<?php echo esc_url($b['permalink']); ?>' class='_btn'>Play <img src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/icon-game.png' alt='' width='24' height='24' loading='lazy' decoding='async' /></a>
								<?php else : ?>
									<?php if (!empty($b['linked']['flipbook'])) : ?>
										<a href='<?php echo esc_url($b['linked']['flipbook']['permalink']); ?>' class='_btn'>View <img src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/icon-book.png' alt='' width='24' height='24' loading='lazy' decoding='async' /></a>
									<?php endif; ?>
									<?php if (!empty($b['linked']['read_along'])) : ?>
										<a href='<?php echo esc_url($b['linked']['read_along']['permalink']); ?>' class='_btn'>Read-along <img src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/icon-play.png' alt='' width='24' height='24' loading='lazy' decoding='async' /></a>
									<?php endif; ?>
								<?php endif; ?>
								<?php if (!empty($b['guide_url'])) : ?>
									<a href='<?php echo esc_url($b['guide_url']); ?>' class='_btn guide-btn' target='_blank' rel='noopener'>Guide <img src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/icon-pdf.png' alt='' width='24' height='24' loading='lazy' decoding='async' /></a>
								<?php endif; ?>
								<?php // Reading Assessment opens in the popup below, right here on the
								      // collection page (collection.js fills it from data-embed) ?>
								<?php if (!empty($b['assessment_embed'])) : ?>
									<a href='javascript: void(0);' class='_btn assessment-btn'
										data-embed='<?php echo htmlspecialchars(ebo_forceHttpsInHtml($b['assessment_embed']), ENT_QUOTES, 'UTF-8'); ?>'
										data-book-id='<?php echo esc_attr($b['book_id']); ?>'
										data-book-title='<?php echo esc_attr($b['title']); ?>'
										data-book-type='<?php echo esc_attr($b['book_type']); ?>'>Assessment <img src='<?php echo get_stylesheet_directory_uri(); ?>/assets/img/icon-assessment.png' alt='' width='24' height='24' loading='lazy' decoding='async' /></a>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

			</div>
		<?php endforeach; ?>

		<div id="no-results">No results found</div>

		<!-- reading assessment popup, shared by every card's "Assessment" button
		     (same embed__overlay markup as the single-book sidebar's) -->
		<div class='embed__overlay assessment' data-index='assessment-0'>
			<div class='embed__wrap'>
				<div class='embed__wrap__inner'>
					<div class='embed__decoration'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/logo-only-avatar.webp" alt="platypus" width="650" height="650" loading="lazy" decoding="async"></div>
					<div class='embed__decoration-2'><img src="<?php echo get_stylesheet_directory_uri(); ?>/assets/img/deco-book1.svg" alt="books" width="100" height="100" loading="lazy" decoding="async"></div>
					<a class='embed__close'><i class="lni lni-xmark"></i></a>
					<div class='embed__title'><span class='assessment-title'></span></div>
					<div class='iframe__wrap' data-index='assessment-0'></div>
				</div>
			</div>
		</div>

	<?php else : ?>
		<p class='books-empty'>No books found for this collection.</p>
	<?php endif; ?>

</div><?php // .cl-main ?>
</div><?php // .cl-split ?>
</div>
</div>

<?php get_footer(); ?>
