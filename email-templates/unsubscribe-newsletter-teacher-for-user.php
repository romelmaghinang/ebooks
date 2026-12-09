<html>
<body style='font-family: Arial, sans-serif; color:#333; line-height:1.6;'>
    <p style='margin-top: 0px;'>Hi <?php echo !empty($first_name) ? htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8') : 'there'; ?>,</p>
    <p>We're confirming that <strong><?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?></strong> has been unsubscribed from the <i>Era Books Online</i> teacher newsletter. You won't receive any further newsletter emails from us.</p>
    <p>Your <i>Era Books Online</i> account itself is unaffected - you can continue to log in and read as usual. Changed your mind? You can re-subscribe at any time from your Teacher Subscription Management page.</p>
    <p>Warm regards,<br>The <i>Era Books Online</i> Team</p>
</body>
</html>
