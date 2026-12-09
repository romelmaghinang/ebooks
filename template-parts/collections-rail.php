<?php
/**
 * ----------------------------------------------------------------
 * Collections rail (round 11) — Bunji's or Buddy's greeting and the profile's
 * collections as tiles, two to a row (collections-rail.css). Shared by the
 * member home and every collection page.
 *
 * $args:
 *   collections  array   the profile's collections (IDs or posts)
 *   current      int     the collection being viewed (ringed + ticked), or 0
 *   bubble       string  what they say after "Hi, I'm Bunji." / "Hi, I'm Buddy." (plain text)
 *   id           string  the <aside>'s id, for a toggle's aria-controls ('' for none)
 *   hidden       bool    render closed (a collection page's nav, hidden by its member)
 *
 * The tiles keep .collection-card + data-main/data-hover: member-home.js
 * swaps in the hover gif.
 * ----------------------------------------------------------------
 */

$collections = $args['collections'] ?? [];
$current     = (int) ($args['current'] ?? 0);
$bubble      = $args['bubble'] ?? '';
$railId      = $args['id'] ?? '';
$isHidden    = !empty($args['hidden']);

// Who says hello follows the library's region, by the same rule as the book
// sidebar's art (section-sidebar-book.php): AU and CA libraries get Bunji, the
// platypus; every other region Buddy, the beaver.
$isBunji   = in_array(strtoupper($_SESSION['library_region'] ?? ''), ['AU', 'CA'], true);
$mascot    = $isBunji ? 'Bunji' : 'Buddy';
$mascotImg = $isBunji ? 'bunji-polaroid.png' : 'buddy-polaroid.png';
?>
<aside class='cr-rail'<?php echo $railId ? " id='" . esc_attr($railId) . "'" : ''; ?> aria-label='Collections'<?php echo $isHidden ? ' hidden' : ''; ?>>

	<div class='cr-buddy'>
		<div class='cr-buddy__photo' aria-hidden='true'>
			<img src='<?php echo esc_url(get_stylesheet_directory_uri() . '/assets/img/' . $mascotImg); ?>' alt='' width='180' height='170' />
		</div>
		<p class='cr-buddy__bubble'>Hi, I&rsquo;m <b><?php echo esc_html($mascot); ?>.</b> <?php echo esc_html($bubble); ?></p>
	</div>

	<?php if ($collections) : ?>
		<nav aria-labelledby='cr-rail-label'>
			<h2 class='cr-rail__label' id='cr-rail-label'>Browse collections</h2>
			<ul class='cr-tiles'>
				<?php foreach ($collections as $c) :
					$cid = is_object($c) ? $c->ID : intval($c);
					if (!$cid) { continue; }
					// ebo_forceHttps(): collection art saved before the https move still
					// holds http:// URLs — blocked as mixed content, so the tile renders
					// broken. Applied here so the data-main/data-hover swap gets it too.
					$img       = ebo_forceHttps(get_field('main_image', $cid));
					$hover     = ebo_forceHttps(get_field('main_hover_image', $cid));
					$name      = get_field('display_title', $cid) ?: get_the_title($cid);
					$linkOut   = get_field('link_out', $cid);   // external URL wins over the single-collection page
					$bg        = get_field('background_color', $cid);
					$isCurrent = $cid === $current;
				?>
					<li>
						<a class='cr-tile collection-card' href='<?php echo esc_url($linkOut ?: get_permalink($cid)); ?>'<?php echo ebo_isExternalLink($linkOut) ? " target='_blank' rel='noopener'" : ''; ?><?php echo $isCurrent ? " aria-current='page'" : ''; ?><?php echo ($img && $hover) ? " data-main='" . esc_url($img) . "' data-hover='" . esc_url($hover) . "'" : ''; ?>>
							<span class='cr-tile__art collection-card__img'<?php echo $bg ? " style='background-color: " . esc_attr($bg) . "'" : ''; ?>>
								<?php if ($img) : ?><img src='<?php echo esc_url($img); ?>' alt='' loading='lazy' decoding='async' /><?php endif; ?>
							</span>
							<span class='cr-tile__name'><?php echo esc_html($name); ?><?php echo $isCurrent ? "<span class='screen-reader-text'>, you are here</span>" : ''; ?></span>
							<?php if ($isCurrent) : ?>
								<span class='cr-tile__here' aria-hidden='true'><svg viewBox='0 0 24 24'><path d='M9.5 16.2 5.3 12l-1.4 1.4 5.6 5.6 11-11-1.4-1.4z' fill='currentColor'/></svg></span>
							<?php endif; ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</nav>
	<?php else : ?>
		<p class='collections-empty'>No collections are available for your library yet.</p>
	<?php endif; ?>

</aside>
