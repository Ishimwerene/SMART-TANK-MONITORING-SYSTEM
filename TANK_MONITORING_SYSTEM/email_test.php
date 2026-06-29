<?php
require __DIR__ . '/vendor/autoload.php';
include __DIR__ . '/email_config.php';

if (empty($mail_enabled)) {
    echo "Email sending is disabled in email_config.php\n";
    exit(1);
}

if (empty($mail_host) || empty($mail_username) || empty($mail_password) || empty($mail_to)) {
    echo "Please set mail_host, mail_username, mail_password, and mail_to in email_config.php\n";
    exit(1);
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host = $mail_host;
    $mail->SMTPAuth = true;
    $mail->Username = $mail_username;
    $mail->Password = $mail_password;
    $mail->SMTPSecure = $mail_secure ?? 'tls';
    $mail->Port = $mail_port ?? 587;
    $mail->setFrom($mail_from ?? $mail_username, $mail_from_name ?? 'Water Tank Alerts');
    $mail->addAddress($mail_to);
    $mail->isHTML(true);
    $mail->Subject = ($mail_subject_prefix ?? '[Tank Alert] ') . 'Test Message';
    $mail->Body    = '<p>This is a test email from the Water Tank Monitoring System.</p><p>If you received this, SMTP is working.</p>';
    $mail->AltBody = "This is a test email from the Water Tank Monitoring System.";
    $mail->send();
    echo "Test email sent successfully to {$mail_to}\n";
} catch (Exception $e) {
    echo "Email failed: {$mail->ErrorInfo}\n";
    echo "Exception: {$e->getMessage()}\n";
    exit(1);
}
