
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

// Verify the current user's account
$userId = (int) $_SESSION["user_id"];

$stmt = $conn->prepare("
    SELECT role, status, employment_status
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $userId);
$stmt->execute();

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

// Get the chef's name
$chefName = $_SESSION["fullname"] ?? "Chef";
