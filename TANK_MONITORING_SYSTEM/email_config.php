<?php
// Email configuration for maintenance alerts
// WARNING: This file contains plaintext credentials. Keep it secure and do not commit to public repos.

// Enable/disable email sending
$mail_enabled = true;

// SMTP settings (Gmail example)
$mail_host = 'smtp.gmail.com';
$mail_port = 587;
$mail_secure = 'tls'; // 'ssl' or 'tls'
$mail_username = 'reneishimwe94@gmail.com';
$mail_password = 'pzbz csff dslr bdor';

// From address and sender name
$mail_from = 'reneishimwe94@gmail.com';
$mail_from_name = 'Water Tank Alerts';

// Recipient is loaded from the database for active staff users.
// mail_to is still available for manual tests and developer tools.
$mail_to = 'ishimwerene77@gmail.com';

// Subject prefix
$mail_subject_prefix = '[Tank Alert] ';

?>