<?php
require_once __DIR__ . "/includes/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  http_response_code(405);
  header("Allow: POST");
  exit("Method not allowed.");
}

$submittedToken = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["profile_csrf_token"] ?? "";

if (
  !is_string($submittedToken) ||
  !is_string($sessionToken) ||
  $sessionToken === "" ||
  !hash_equals($sessionToken, $submittedToken)
) {
  http_response_code(403);
  exit("Invalid security token. Refresh the page and try again.");
}

require_once __DIR__ . "/../php/db.php";

if (!$conn->begin_transaction()) {
  error_log("Unable to begin mark-all-notifications transaction: " . $conn->error);
  http_response_code(500);
  exit("Unable to mark notifications as read right now.");
}

if (!$conn->query("UPDATE contact_messages SET message_status = 'read' WHERE message_status = 'unread'")) {
  error_log("Unable to mark contact notifications as read: " . $conn->error);
  $conn->rollback();
  http_response_code(500);
  exit("Unable to mark notifications as read right now.");
}

if (!$conn->query("UPDATE admin_notifications SET is_read = 1 WHERE is_read = 0")) {
  error_log("Unable to mark admin notifications as read: " . $conn->error);
  $conn->rollback();
  http_response_code(500);
  exit("Unable to mark notifications as read right now.");
}

if (!$conn->commit()) {
  error_log("Unable to commit mark-all-notifications transaction: " . $conn->error);
  $conn->rollback();
  http_response_code(500);
  exit("Unable to mark notifications as read right now.");
}

$acceptHeader = $_SERVER["HTTP_ACCEPT"] ?? "";
if (strpos($acceptHeader, "application/json") !== false) {
  header("Content-Type: application/json; charset=UTF-8");
  echo json_encode(["success" => true]);
  exit;
}

$returnTo = $_POST["return_to"] ?? "index.php";
if (
  !is_string($returnTo) ||
  !preg_match('/^[a-zA-Z0-9_-]+\.php$/', $returnTo) ||
  !is_file(__DIR__ . "/" . $returnTo)
) {
  $returnTo = "index.php";
}

header("Location: " . $returnTo, true, 303);
exit;
