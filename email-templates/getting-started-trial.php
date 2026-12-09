<html>
<body style='font-family: Arial, sans-serif; color:#333; line-height:1.6;'>
    <p style='margin-top: 0px;'>Dear <?php echo esc_html($first_name); ?>,</p>
    <p>Thank you for registering for your <i>Era Books Online</i> trial!</p>
    <p><i>Era Books Online</i> is a digital literacy library for children from pre-school through early primary school (K–3+), spanning phonics, guided reading, and picture book collections. Every title comes with levelled reading guides, read-along videos, and built-in comprehension quizzes.</p>
    <?php if ($checklistTable) : ?>
        <p>To get the most from your trial, we've put together a few things to help you get started - just click the links below to explore:</p>
        <p><?php echo $checklistTable; ?></p>
    <?php endif; ?>
    <p>Your 14-day trial details:</p>
    <ul>
        <li><strong>Website:</strong> <a href='<?php echo esc_url($login_url); ?>'><?php echo esc_html($login_url); ?></a></li>
        <?php if ($apple_link || $google_link) : ?>
            <li><strong>Mobile App:</strong> <?php if ($apple_link) : ?><a href='<?php echo esc_url($apple_link); ?>'>iOS</a><?php endif; ?><?php if ($apple_link && $google_link) : ?> and <?php endif; ?><?php if ($google_link) : ?><a href='<?php echo esc_url($google_link); ?>'>Android</a><?php endif; ?> (select <em><?php echo esc_html($mobile_text); ?></em>)</li>
        <?php endif; ?>
        <li><strong>Access code:</strong> <?php echo esc_html($barcode); ?></li>
    </ul>
    <p>Feel free to reach out if you have any questions or would like pricing information.</p>
    <p>Happy exploring!</p>

    <div class="signature-block"><?php echo $email_signature; ?></div>
</body>
</html>
