
<?php

// Start the session
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

// Redirect users who are not logged in
if (!isset($_SESSION["user_id"])) {
  header("Location: ../login.php");
  exit;
}

// Connect to the database
require_once __DIR__ . "/../../php/db.php";

if (!isset($conn) || !($conn instanceof mysqli)) {
  error_log("Chef authentication: database connection is unavailable.");
  http_response_code(500);
  exit("Unable to verify your account right now.");
}

// Verify the current user's account
$userId = (int) $_SESSION["user_id"];

$stmt = $conn->prepare("
    SELECT fullname, role, status, employment_status
    FROM users
    WHERE id = ?
    LIMIT 1
");

if (!$stmt) {
  error_log("Unable to prepare chef authentication query: " . $conn->error);
  http_response_code(500);
  exit("Unable to verify your account right now.");
}

if (
  !$stmt->bind_param("i", $userId) ||
  !$stmt->execute()
) {
  error_log("Unable to execute chef authentication query: " . $stmt->error);
  $stmt->close();
  http_response_code(500);
  exit("Unable to verify your account right now.");
}

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

// Ensure the account belongs to an active chef
if (
  !$user ||
  $user["role"] !== "chef" ||
  $user["status"] !== "active" ||
  $user["employment_status"] !== "active"
) {
  session_unset();
  session_destroy();

  header("Location: ../login.php");
  exit;
}

if (empty($_SESSION["profile_csrf_token"])) {
  $_SESSION["profile_csrf_token"] = bin2hex(random_bytes(32));
}

// Use the current database value so profile changes appear across chef pages.
$chefName = trim((string) ($user["fullname"] ?? ""));
if ($chefName === "") {
  $chefName = trim((string) ($_SESSION["fullname"] ?? ""));
}
if ($chefName === "") {
  $chefName = "Chef";
}

$_SESSION["fullname"] = $chefName;
