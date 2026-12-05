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

function sendFoodOrderStatusEmail(mysqli $conn, int $orderId, string $status): bool
{
  $statusMessages = [
    "pending" => [
      "label" => "Pending",
      "message" => "We received your food order, and it is pending confirmation."
    ],
    "confirmed" => [
      "label" => "Confirmed",
      "message" => "Your food order has been confirmed."
    ],
    "preparing" => [
      "label" => "Preparing",
      "message" => "The chef is preparing your food order."
    ],
    "ready" => [
      "label" => "Ready",
      "message" => "Your food order is ready."
    ],
    "delivered" => [
      "label" => "Done",
      "message" => "Your food order is done and has been delivered."
    ]
  ];

  if (!isset($statusMessages[$status])) {
    error_log("Unsupported food order email status: " . $status);
    return false;
  }

  $customerStmt = $conn->prepare("
      SELECT u.fullname, u.email
      FROM food_orders fo
      INNER JOIN users u ON u.id = fo.user_id
      WHERE fo.id = ?
      LIMIT 1
  ");

  if (!$customerStmt) {
    error_log("Unable to prepare food order email recipient lookup: " . $conn->error);
    return false;
  }

  $customerStmt->bind_param("i", $orderId);

  if (!$customerStmt->execute()) {
    error_log("Unable to load food order email recipient: " . $customerStmt->error);
    $customerStmt->close();
    return false;
  }

  $customer = $customerStmt->get_result()->fetch_assoc();
  $customerStmt->close();

  if (
    !$customer ||
    !filter_var($customer["email"] ?? "", FILTER_VALIDATE_EMAIL)
  ) {
    error_log("Food order #" . $orderId . " has no valid customer email address.");
    return false;
  }

  $subject = "Food Order #" . $orderId . ": " . $statusMessages[$status]["label"];
  $message = "Hello " . ($customer["fullname"] ?? "Guest") . ",\n\n" .
    $statusMessages[$status]["message"] . "\n\n" .
    "Order number: #" . $orderId . "\n" .
    "Starian Hotel";

  return sendHotelEmail(
    $customer["email"],
    $customer["fullname"] ?? "Guest",
    $subject,
    $message
  );
}
