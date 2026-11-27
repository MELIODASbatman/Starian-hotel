<?php

// Protect this page - administrators only
require_once __DIR__ . "/includes/auth.php";

// Connect to the database
require_once __DIR__ . "/../php/db.php";

// Load the email function
require_once __DIR__ . "/../php/send-email.php";

// Only allow POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: contact-messages.php");
  exit;
}

// Verify CSRF token
$csrfToken = $_POST["csrf_token"] ?? "";

if (
  empty($_SESSION["contact_messages_csrf_token"]) ||
  !hash_equals($_SESSION["contact_messages_csrf_token"], $csrfToken)
) {
  die("Invalid security token. Please go back and try again.");
}

// Verify one-time reply submission token
$submissionToken = $_POST["submission_token"] ?? "";

if (
  empty($_SESSION["reply_submission_token"]) ||
  !hash_equals($_SESSION["reply_submission_token"], $submissionToken)
) {
  header("Location: contact-messages.php");
  exit;
}

// Consume the token so it cannot be reused
unset($_SESSION["reply_submission_token"]);

// Get submitted information
$messageId = filter_input(INPUT_POST, "message_id", FILTER_VALIDATE_INT);
$replyMessage = trim($_POST["reply_message"] ?? "");

if (!$messageId || $messageId <= 0 || $replyMessage === "") {
  header("Location: contact-messages.php");
  exit;
}

// Retrieve the original customer message
$stmt = $conn->prepare("
    SELECT id, name, email
    FROM contact_messages
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $messageId);
$stmt->execute();

$result = $stmt->get_result();
$contactMessage = $result->fetch_assoc();

$stmt->close();

if (!$contactMessage) {
  header("Location: contact-messages.php");
  exit;
}

// Get customer details from the database
$recipientEmail = $contactMessage["email"];
$recipientName = $contactMessage["name"];

if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
  header("Location: reply-contact-message.php?id=" . $messageId . "&error=invalid_email");
  exit;
}

// Get logged-in administrator ID
$adminId = (int) $_SESSION["user_id"];

// Save reply before attempting email delivery
$emailStatus = "pending";

$insertStmt = $conn->prepare("
    INSERT INTO contact_message_replies
    (contact_message_id, admin_id, recipient_email, reply_message, email_status)
    VALUES (?, ?, ?, ?, ?)
");

$insertStmt->bind_param(
  "iisss",
  $messageId,
  $adminId,
  $recipientEmail,
  $replyMessage,
  $emailStatus
);

if (!$insertStmt->execute()) {
  error_log("Unable to save contact reply: " . $insertStmt->error);
  $insertStmt->close();

  header("Location: reply-contact-message.php?id=" . $messageId . "&error=save_failed");
  exit;
}

$replyId = $conn->insert_id;
$insertStmt->close();

// Send the email through Mailtrap
$subject = "Response from Starian Hotel";

$emailSent = sendHotelEmail(
  $recipientEmail,
  $recipientName,
  $subject,
  $replyMessage
);

// Update email delivery status
if ($emailSent) {

  $updateStmt = $conn->prepare("
        UPDATE contact_message_replies
        SET email_status = 'sent', sent_at = NOW()
        WHERE id = ?
    ");

  $updateStmt->bind_param("i", $replyId);
  $updateStmt->execute();
  $updateStmt->close();

  header("Location: reply-contact-message.php?id=" . $messageId . "&success=sent");
  exit;
} else {

  $updateStmt = $conn->prepare("
        UPDATE contact_message_replies
        SET email_status = 'failed'
        WHERE id = ?
    ");

  $updateStmt->bind_param("i", $replyId);
  $updateStmt->execute();
  $updateStmt->close();

  header("Location: reply-contact-message.php?id=" . $messageId . "&error=send_failed");
  exit;
}
