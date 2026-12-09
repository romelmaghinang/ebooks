<?php // low-engagement summary: offer a complimentary trial extension ?>
<html>
<body style='font-family: Arial, sans-serif; color:#333; line-height:1.6;'>
    <p style='margin-top: 0px;'>Hi <?php echo esc_html($first_name); ?>,</p>
    <p>I hope you and your staff had a chance to explore <i>Era Books Online</i>. Here is a summary of your trial activity for access code <?php echo esc_html($barcodes_str); ?>:</p>
    <ul>
        <li>Categories viewed: <?php echo !empty($stats['categories_viewed']) ? esc_html(implode(', ', $stats['categories_viewed'])) : 'None'; ?></li>
        <li>Number of books read: <?php echo esc_html($stats['books_read'] ?? '0'); ?></li>
        <li>Number of quizzes started: <?php echo esc_html($stats['quizzes_started'] ?? '0'); ?></li>
        <li>Number of activities: <?php echo esc_html($stats['activities'] ?? '0'); ?></li>
        <li>Total engagements: <?php echo esc_html($stats['total_engagement'] ?? '0'); ?></li>
    </ul>

    <?php if ($checklistTable) : ?>
        <p>Here's how you tracked against the trial checklist:</p>
        <p><?php echo $checklistTable; ?></p>
    <?php endif; ?>

    <p>It looks like there may not have been enough time to fully explore everything <i>Era Books Online</i> has to offer. If that's the case, we'd be happy to arrange a complimentary extension so you and your team can take a proper look.</p>
    <p>To register for a new trial, <a href="<?php echo esc_url($trial_page_url); ?>">click here</a>.</p>
    <?php if (!empty($clickHereLink)) : ?>
        <p>Feel free to reach out with any questions, or book a time with our team directly, <a href="<?php echo esc_url($clickHereLink); ?>">here</a>.</p>
    <?php endif; ?>

    <div class="signature-block"><?php echo $email_signature; ?></div>
</body>
</html>
