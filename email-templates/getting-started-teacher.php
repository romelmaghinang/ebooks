<html>
<body style='font-family: Arial, sans-serif; color:#333; line-height:1.6;'>
    <p style='margin-top: 0px;'>Dear <?php echo $first_name; ?>,</p>
    <p>Welcome to <i>Era Books Online</i> - we're thrilled to have you on board!</p>
    <p>You now have full access to our library of decodable readers, read-alongs and learning activities, ready to use with your students from today.</p>
    <p style='margin-top: 30px;'><strong>HOW TO LOG IN</strong></p>
    <p>On a computer:</p>
    <ol>
        <li>Head to <a href="<?php echo $lib_login_url; ?>"><?php echo $lib_login_url; ?></a></li>
        <li>Enter your access code: <strong><?php echo $barcode; ?></strong></li>
        <li>Bookmark the link for quick access</li>
    </ol>
    <?php if ($apple_link || $google_link) : ?>
    <p>On your phone or tablet:</p>
    <ol>
        <li>Download the <i>Era Books Online App</i> - available on <?php if ($apple_link) : ?><a href="<?php echo $apple_link; ?>">iOS</a><?php endif; ?><?php if ($apple_link && $google_link) : ?> and <?php endif; ?><?php if ($google_link) : ?><a href="<?php echo $google_link; ?>">Android</a><?php endif; ?></li>
        <li>Open the app and search for <strong>Teacher Subscription</strong></li>
        <li>Enter your access code: <strong><?php echo $barcode; ?></strong></li>
    </ol>
    <?php endif; ?>
    <p style='margin-top: 30px;'><strong>WHAT TO EXPECT FROM US</strong></p>
    <p>Keep an eye on your inbox for new titles, platform updates, and classroom tips.</p>
    <p>And if you have any questions at all, please don't hesitate to reach out - we're always happy to help make <i>Era Books Online</i> a success for you and your students.</p>

    <div class="signature-block"><?php echo $email_signature; ?></div>
</body>
</html>
