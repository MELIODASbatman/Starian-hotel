<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Load Composer autoloader
require_once __DIR__ . "/../vendor/autoload.php";

// Load private Mailtrap configuration
$mailConfig = require __DIR__ . "/../config/mail.php";

// Function for sending emails
function sendHotelEmail($recipientEmail, $recipientName, $subject, $message)
{
  global $mailConfig;

  $mail = new PHPMailer(true);

  try {
    // SMTP settings
    $mail->isSMTP();
    $mail->Host = $mailConfig["host"];
    $mail->SMTPAuth = true;
    $mail->Username = $mailConfig["username"];
    $mail->Password = $mailConfig["password"];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = $mailConfig["port"];

    // Sender
    $mail->setFrom(
      $mailConfig["from_email"],
      $mailConfig["from_name"]
    );

    // Recipient
    $mail->addAddress($recipientEmail, $recipientName);

    // Email content
    $mail->isHTML(true);
    $mail->Subject = $subject;

    $mail->Body = nl2br(htmlspecialchars($message, ENT_QUOTES, "UTF-8"));

    $mail->AltBody = $message;

    // Send email
    $mail->send();

    return true;
  } catch (Exception $e) {

    error_log("Email sending failed: " . $mail->ErrorInfo);

    return false;
  }
}
