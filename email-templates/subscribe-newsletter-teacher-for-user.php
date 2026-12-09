<html>
<body style='font-family: Arial, sans-serif; color:#333; line-height:1.6;'>
    <p style='margin-top: 0px;'>Hi <?php echo !empty($first_name) ? htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8') : 'there'; ?>,</p>
    <p>Thanks for subscribing to the <i>Era Books Online</i> teacher newsletter. We've successfully added <strong><?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?></strong> to our mailing list.</p>
    <p>Warm regards,<br>The <i>Era Books Online</i> Team</p>
</body>
</html>
