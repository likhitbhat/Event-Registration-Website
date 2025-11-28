<?php
// includes/send_mail_utility.php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Load PHPMailer classes from the vendor directory
require_once __DIR__ . '/../vendor/src/Exception.php';
require_once __DIR__ . '/../vendor/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/src/SMTP.php'; // Required for SMTP sending

// Note: Replace these placeholders with your actual SMTP server details (e.g., Gmail, SendGrid)
define('MAIL_HOST', 'smtp.gmail.com');          // Example: SMTP server address
define('MAIL_USERNAME', 'lakkibhat297@gmail.com'); // Your email address
define('MAIL_PASSWORD', 'yiae sqtz fyru vpxm');   // Your unique app password (NOT your login password)
define('MAIL_PORT', 587);                       // Standard TLS port
define('MAIL_SENDER', 'FESdmIT Admin');         // Name that appears as the sender

function sendBulkEmail($recipient_emails, $subject, $body_message) {
    
    if (empty($recipient_emails)) {
        return ['success' => true, 'count' => 0, 'message' => 'No recipients found.'];
    }
    
    $mail = new PHPMailer(true); // Passing 'true' enables exceptions
    $successful_sends = 0;
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USERNAME;
        $mail->Password   = MAIL_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // Use ENCRYPTION_SMTPS for port 465
        $mail->Port       = MAIL_PORT;
        $mail->CharSet    = 'UTF-8';
        
        // Sender details
        $mail->setFrom(MAIL_USERNAME, MAIL_SENDER);
        $mail->isHTML(false); // Set email format to plain text
        $mail->Subject = $subject;
        $mail->Body    = $body_message;
        
        // Loop through all recipients and add them
        foreach ($recipient_emails as $email) {
            $mail->addAddress($email);
            $successful_sends++; // Count as successful if adding address works
        }

        $mail->send();
        
        return ['success' => true, 'count' => $successful_sends, 'message' => 'Emails queued successfully.'];
        
    } catch (Exception $e) {
        // This exception catches server connection and send failures
        return ['success' => false, 'count' => 0, 'message' => "Mail failed: {$mail->ErrorInfo}"];
    }
}
?>