<?php

// Protect this page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Only accept POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: stock.php");
  exit;
}

// Verify CSRF token
$csrfToken = $_POST["csrf_token"] ?? "";

if (
  empty($_SESSION["chef_stock_csrf_token"]) ||
  !hash_equals($_SESSION["chef_stock_csrf_token"], $csrfToken)
) {
  header("Location: stock.php?error=security");
  exit;
}

// Validate stock ID
$stockId = filter_input(INPUT_POST, "stock_id", FILTER_VALIDATE_INT);

if (!$stockId || $stockId < 1) {
  header("Location: stock.php?error=invalid");
  exit;
}

// Archive the ingredient instead of permanently deleting it
$deleteStmt = $conn->prepare("
    UPDATE kitchen_stock
    SET is_active = 0
    WHERE id = ? AND is_active = 1
");

if (!$deleteStmt) {
  error_log("Unable to prepare stock archive query: " . $conn->error);
  header("Location: stock.php?error=delete");
  exit;
}

$deleteStmt->bind_param("i", $stockId);

if ($deleteStmt->execute() && $deleteStmt->affected_rows === 1) {

  // Generate a new CSRF token
  $_SESSION["chef_stock_csrf_token"] = bin2hex(random_bytes(32));

  $deleteStmt->close();

  header("Location: stock.php?deleted=1");
  exit;
} else {

  error_log("Unable to archive kitchen stock: " . $deleteStmt->error);

  $deleteStmt->close();

  header("Location: stock.php?error=delete");
  exit;
}
