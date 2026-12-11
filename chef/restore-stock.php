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

$restoreStmt = $conn->prepare("
    UPDATE kitchen_stock
    SET is_active = 1
    WHERE id = ? AND is_active = 0
");

if (!$restoreStmt) {
  error_log("Unable to prepare stock restore query: " . $conn->error);
  header("Location: stock.php?error=restore");
  exit;
}

$restoreStmt->bind_param("i", $stockId);
$restoreSucceeded = $restoreStmt->execute();

if ($restoreSucceeded && $restoreStmt->affected_rows === 1) {
  $restoreStmt->close();
  $_SESSION["chef_stock_csrf_token"] = bin2hex(random_bytes(32));

  header("Location: stock.php?restored=1");
  exit;
}

if (!$restoreSucceeded) {
  error_log("Unable to restore kitchen stock: " . $restoreStmt->error);
}

$restoreStmt->close();
header("Location: stock.php?error=restore");
exit;
