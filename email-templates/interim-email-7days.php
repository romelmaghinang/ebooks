<html>
<body style='font-family: Arial, sans-serif; color:#333; line-height:1.6;'>
    <p style='margin-top: 0px;'>Hi <?php echo esc_html($first_name); ?>,</p>
    <p>You're halfway through your <i>Era Books Online</i> trial - here's a quick snapshot of your activity so far:</p>
    <ul>
        <li>Categories viewed: <?php echo !empty($stats['categories_viewed']) ? esc_html(implode(', ', $stats['categories_viewed'])) : 'None'; ?></li>
        <li>Number of books read: <?php echo esc_html($stats['books_read'] ?? '0'); ?></li>
        <li>Number of quizzes started: <?php echo esc_html($stats['quizzes_started'] ?? '0'); ?></li>
        <li>Number of activities: <?php echo esc_html($stats['activities'] ?? '0'); ?></li>
        <li>Total engagements: <?php echo esc_html($stats['total_engagement'] ?? '0'); ?></li>
    </ul>

    <?php if ($checklistTable) : ?>
        <p>Here's how you're tracking against the trial checklist:</p>
        <p><?php echo $checklistTable; ?></p>
    <?php endif; ?>

    <p>You still have 7 days remaining - plenty of time to keep exploring! Your trial details are below:</p>
    <ul>
        <li><strong>Website:</strong> <a href='<?php echo esc_url($login_url); ?>'><?php echo esc_html($login_url); ?></a></li>
        <?php if ($apple_link || $google_link) : ?>
            <li><strong>Mobile App:</strong> <?php if ($apple_link) : ?><a href='<?php echo esc_url($apple_link); ?>'>iOS</a><?php endif; ?><?php if ($apple_link && $google_link) : ?> and <?php endif; ?><?php if ($google_link) : ?><a href='<?php echo esc_url($google_link); ?>'>Android</a><?php endif; ?> (select <em><?php echo esc_html($mobile_text); ?></em>)</li>
        <?php endif; ?>
        <li><strong>Access code:</strong> <?php echo esc_html($barcodes_str); ?></li>
    </ul>
    <?php if (!empty($clickHereLink)) : ?>
        <p>I'll be in touch at the end of your trial with a final report. In the meantime, feel free to email me with any questions, or book a time with our team directly, <a href="<?php echo esc_url($clickHereLink); ?>">here</a>.</p>
    <?php endif; ?>

    <div class="signature-block"><?php echo $email_signature; ?></div>
</body>
</html>
