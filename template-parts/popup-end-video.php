<?php
/**
 * ----------------------------------------------------------------
 * End-of-video popup with Up Next (pattern from lote4kids
 * popup-end-video.php, book mode only). Shown over the player when a
 * read-along video ends: Learning buttons + Watch again on the left, the
 * next book with an 8-second countdown on the right. up-next.js moves it
 * into .video-wrapper and drives it.
 *
 * The quiz reuses the sidebar's own button, so the overlay, activity log
 * and close behaviour are the usual ones. EBO's Suggested carousel
 * cycles through four fixed prompts (phonics, a traditional tale, Hidden
 * Treasures, the app) rather than lote4kids' avatar / feathers rotation.
 * ----------------------------------------------------------------
 */
$bookID   = absint($args['book_id'] ?? 0);
$bookType = sanitize_text_field($args['book_type'] ?? '');
$logTitle = (string) ($args['book_title'] ?? '');
$upNext   = is_array($args['up_next'] ?? null) ? $args['up_next'] : null;
$sidebar  = is_array($args['sidebar'] ?? null) ? $args['sidebar'] : [];

// Left side, by what the book has (as on lote4kids):
//  - a quiz: Take the quiz, then the countdown to Up Next, or Watch again
//  - no quiz (phonics, traditional tales, picture books) but a PDF
//    activity: Try the PDF Activity
//  - neither: Watch again, or the countdown to Up Next
// Under them, the Suggested carousel (below).
$hasQuiz = !empty($sidebar['quizEmbed']);
$pdf     = null;   // the book's first PDF activity (Related Activities' non-Embedded rows)
if (!$hasQuiz) {
	foreach ((array) ($sidebar['activityRows'] ?? []) as $a) {
		if (strcasecmp($a['type'], 'Embedded') !== 0) { $pdf = $a; break; }
	}
}

// Suggested: four prompts the carousel cycles through (lote4kids' Suggested
// carousel) -- three of the member's own collections, found by name so the
// AU and US ones both match, then the app. A collection the profile
// doesn't have is left out.
$suggested   = [];
$libraryId   = (int) ($_SESSION['library_id'] ?? 0);
$profileId   = $libraryId ? get_field('profile', $libraryId) : 0;
$profileCols = $profileId ? (array) get_field('collections', $profileId) : [];
foreach ([
	['Phonics',          'Practise your sounds with a Phonics & Decodables book.', 'Try phonics'],
	['Traditional Tales', 'Hear a story told for hundreds of years.',              'Try a traditional tale'],
	['Hidden Treasures', 'Find something special in Hidden Treasures.',            'Explore Hidden Treasures'],
] as [$prefix, $copy, $button]) {
	foreach ($profileCols as $c) {
		$cid = is_object($c) ? (int) $c->ID : (int) $c;
		if ($cid && stripos(get_the_title($cid), $prefix) === 0) {
			$suggested[] = ['copy' => $copy, 'button' => $button, 'url' => get_field('link_out', $cid) ?: get_permalink($cid), 'icon' => 'lni-book-1'];
			break;
		}
	}
}
$appPage = get_pages(['meta_key' => '_wp_page_template', 'meta_value' => 'page-templates/page-mobile-app.php', 'number' => 1]);
if ($appPage) {
	$suggested[] = ['copy' => 'Take your books anywhere with the Era Books Online app.', 'button' => 'Try the app', 'url' => get_permalink($appPage[0]), 'icon' => 'lni-phone'];
}

// no next book: the way out is back to the book's collection
$collectionID  = (int) get_post_meta($bookID, 'book_details_collection', true);
$collectionURL = '';
if ($collectionID) {
	$collectionURL = get_field('link_out', $collectionID) ?: get_permalink($collectionID);
}

$imgDir = get_stylesheet_directory_uri() . '/assets/img/';
?>
<div
	id="ebo-end-video-popup"
	class="ebo-end-video-popup"
	role="dialog"
	aria-labelledby="ebo-end-video-title"
	aria-hidden="true"
	data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
	data-book-id="<?php echo esc_attr($bookID); ?>"
	data-book-title="<?php echo esc_attr($logTitle); ?>"
	data-book-type="<?php echo esc_attr($bookType); ?>"
	data-next-url="<?php echo esc_url($upNext['permalink'] ?? ''); ?>"
	data-countdown="8"
>
	<div class="ebo-end-video-popup__backdrop"></div>
	<div class="ebo-end-video-popup__dialog" role="document">
		<div class="ebo-end-video-popup__decoration"><img src="<?php echo esc_url($imgDir . 'logo-only-avatar.webp'); ?>" alt="" width="650" height="650" loading="lazy" decoding="async"></div>
		<div class="ebo-end-video-popup__decoration-2"><img src="<?php echo esc_url($imgDir . 'deco-book1.svg'); ?>" alt="" width="100" height="100" loading="lazy" decoding="async"></div>
		<button type="button" class="ebo-end-video-popup__close" aria-label="Close" hidden><i class="lni lni-xmark" aria-hidden="true"></i></button>
		<div class="ebo-end-video-popup__scroll">
		<h2 id="ebo-end-video-title" class="ebo-end-video-popup__title">Finished! What next?</h2>
		<div class="ebo-end-video-popup__body<?php echo $upNext ? '' : ' has-no-next'; ?>">
			<div class="ebo-end-video-popup__left">
				<div class="ebo-end-video-popup__ctas">
					<?php if ($hasQuiz) : ?>
						<button type="button" class="ebo-end-video-popup__cta _btn" data-learning-index="quiz-0">
							<i class="lni lni-question-mark-circle" aria-hidden="true"></i> Take the quiz
						</button>
					<?php endif; ?>
					<?php if ($pdf) : ?>
						<a class="ebo-end-video-popup__cta _btn" href="<?php echo esc_url($pdf['link']); ?>" target="_blank" rel="noopener"
							data-pdf-activity
							data-activity-name="<?php echo esc_attr($pdf['title']); ?>"
							data-activity-title="<?php echo esc_attr($sidebar['bookTitle'] ?? $logTitle); ?>"
							data-activity-type="<?php echo esc_attr($pdf['type']); ?>">
							<i class="lni lni-file-pencil" aria-hidden="true"></i> Try the PDF Activity
						</a>
					<?php endif; ?>
					<button type="button" class="ebo-end-video-popup__cta ebo-end-video-popup__cta--outline _btn" data-read-again>
						<i class="lni lni-refresh-circle-1-clockwise" aria-hidden="true"></i> Watch again
					</button>
					<?php if (!$upNext && $collectionURL) : ?>
						<a class="ebo-end-video-popup__cta ebo-end-video-popup__cta--outline _btn" href="<?php echo esc_url($collectionURL); ?>">
							<i class="lni lni-arrow-left" aria-hidden="true"></i> Back to <?php echo esc_html(get_the_title($collectionID)); ?>
						</a>
					<?php endif; ?>
				</div>

				<?php if ($suggested) : ?>
					<?php // one prompt at a time; up-next.js starts each showing on the next one ?>
					<section class="ebo-end-video-popup__suggested" aria-label="Suggested">
						<h3>SUGGESTED</h3>
						<div class="ebo-end-video-popup__carousel">
							<button type="button" class="ebo-end-video-popup__carousel-arrow is-prev" aria-label="Previous suggestion"<?php echo count($suggested) < 2 ? ' hidden' : ''; ?>><i class="lni lni-chevron-left" aria-hidden="true"></i></button>
							<div class="ebo-end-video-popup__carousel-track" aria-live="polite">
								<div class="ebo-end-video-popup__carousel-slides">
									<?php foreach ($suggested as $i => $s) : ?>
										<div class="ebo-end-video-popup__suggestion"<?php echo $i ? ' aria-hidden="true" inert' : ''; ?>>
											<p><?php echo esc_html($s['copy']); ?></p>
											<a class="ebo-end-video-popup__suggestion-action" href="<?php echo esc_url($s['url']); ?>">
												<i class="lni <?php echo esc_attr($s['icon']); ?>" aria-hidden="true"></i> <?php echo esc_html($s['button']); ?>
											</a>
										</div>
									<?php endforeach; ?>
								</div>
							</div>
							<button type="button" class="ebo-end-video-popup__carousel-arrow is-next" aria-label="Next suggestion"<?php echo count($suggested) < 2 ? ' hidden' : ''; ?>><i class="lni lni-chevron-left" aria-hidden="true"></i></button>
						</div>
						<?php if (count($suggested) > 1) : ?>
							<div class="ebo-end-video-popup__carousel-dots" role="group" aria-label="Choose a suggestion">
								<?php foreach ($suggested as $i => $s) : ?>
									<button type="button" class="ebo-end-video-popup__carousel-dot" aria-label="Suggestion <?php echo $i + 1; ?> of <?php echo count($suggested); ?>"<?php echo $i ? '' : ' aria-current="true"'; ?>></button>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</section>
				<?php endif; ?>
			</div>

			<?php if ($upNext) : ?>
				<div class="ebo-end-video-popup__right">
					<section class="ebo-end-video-popup__up-next" aria-label="Up Next">
						<h3>UP NEXT</h3>
						<a class="ebo-end-video-popup__book" href="<?php echo esc_url($upNext['permalink']); ?>">
							<span class="ebo-end-video-popup__thumb">
								<?php if (!empty($upNext['image_url'])) : ?>
									<img src="<?php echo esc_url(ebo_forceHttps($upNext['image_url'])); ?>" alt="" loading="lazy" decoding="async" />
								<?php endif; ?>
								<i class="lni lni-play" aria-hidden="true"></i>
							</span>
							<span class="ebo-end-video-popup__book-copy">
								<strong><?php echo esc_html($upNext['title'] ?? 'Next story'); ?></strong>
								<?php if ($collectionID) : ?><span><?php echo esc_html(get_the_title($collectionID)); ?></span><?php endif; ?>
							</span>
						</a>
						<div class="ebo-end-video-popup__countdown-row">
							<span class="ebo-end-video-popup__countdown" aria-hidden="true"><span data-countdown-number>8</span></span>
							<span data-countdown-label aria-live="polite">Up Next plays in 8s</span>
						</div>
						<a class="ebo-end-video-popup__play _btn" href="<?php echo esc_url($upNext['permalink']); ?>">
							<i class="lni lni-play" aria-hidden="true"></i> Play now
						</a>
					</section>
				</div>
			<?php endif; ?>
		</div>
		</div>
	</div>
</div>
