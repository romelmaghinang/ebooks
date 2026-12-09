<?php
// "Read it your way" (pattern from lote4kids' section-book-versions.php): the
// story's other formats as an "Also available as:" button row at the top of .book-info,
// right under the player. Used to be a cover-thumbnail block in the sidebar.
// Data comes from ebo_getBookSidebarData() — single-book.php passes its copy.
$sidebar = is_array($args['sidebar'] ?? null) ? $args['sidebar'] : null;

if (!$sidebar || empty($sidebar['hasLinked'])) {
	return;
}

$iconByType = [
	'read_along' => 'lni-play',
	'flipbook'   => 'lni-book-1',
];
?>
<div class='ebo-book-versions' aria-label='Read it your way'>
	<strong>Also available as:</strong>
	<div class='ebo-book-versions__links'>
		<?php foreach ($sidebar['linkedBooks'] as $type => $lb) : ?>
			<?php if (!$lb || $type === $sidebar['currentType']) { continue; } ?>
			<a class='_btn' href='<?php echo esc_url($lb['permalink']); ?>'>
				<i class='lni <?php echo esc_attr($iconByType[$type] ?? 'lni-book-1'); ?>' aria-hidden='true'></i>
				<?php echo esc_html($sidebar['linkedLabels'][$type] ?? ucwords(str_replace('_', ' ', $type))); ?>
			</a>
		<?php endforeach; ?>
	</div>
</div>
