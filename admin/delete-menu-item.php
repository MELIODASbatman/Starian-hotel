<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  http_response_code(405);
  header("Allow: POST");
  exit("Invalid request method.");
}

$submittedToken = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["menu_delete_csrf_token"] ?? "";

if (
  !is_string($submittedToken) ||
  !is_string($sessionToken) ||
  $sessionToken === "" ||
  !hash_equals($sessionToken, $submittedToken)
) {
  http_response_code(403);
  exit("Invalid request. Please refresh the page and try again.");
}

$id = filter_var($_POST["id"] ?? null, FILTER_VALIDATE_INT);
$action = $_POST["action"] ?? "";

if (
  $id === false ||
  $id === null ||
  $id < 1 ||
  !is_string($action) ||
  !in_array($action, ["archive", "restore"], true)
) {
  header("Location: menu-orders.php?delete_status=invalid");
  exit;
}

$targetArchiveState = $action === "archive" ? 1 : 0;
$expectedArchiveState = $action === "archive" ? 0 : 1;
$status = $action === "archive" ? "archived" : "restored";

$stmt = $conn->prepare("
  UPDATE food_menu
  SET is_archived = ?
  WHERE id = ? AND is_archived = ?
");

if (!$stmt) {
  error_log("Unable to prepare admin menu archive update: " . $conn->error);
  http_response_code(500);
  exit("Unable to update the menu item right now.");
}

if (
  !$stmt->bind_param("iii", $targetArchiveState, $id, $expectedArchiveState) ||
  !$stmt->execute()
) {
  error_log("Unable to update admin menu archive state: " . $stmt->error);
  $stmt->close();
  http_response_code(500);
  exit("Unable to update the menu item right now.");
}

$updated = $stmt->affected_rows === 1;
$stmt->close();

if (!$updated) {
  $checkStmt = $conn->prepare("
  SELECT id, is_archived
  FROM food_menu
  WHERE id = ?
  LIMIT 1
");
  if (!$checkStmt) {
    error_log("Unable to prepare admin menu item check: " . $conn->error);
    http_response_code(500);
    exit("Unable to update the menu item right now.");
  }

  if (
    !$checkStmt->bind_param("i", $id) ||
    !$checkStmt->execute()
  ) {
    error_log("Unable to check admin menu item: " . $checkStmt->error);
    $checkStmt->close();
    http_response_code(500);
    exit("Unable to update the menu item right now.");
  }
  $existingItem = $checkStmt->get_result()->fetch_assoc();
  $checkStmt->close();

  if (!$existingItem) {
    header("Location: menu-orders.php?delete_status=invalid");
    exit;
  }

  if ((int) $existingItem["is_archived"] === $targetArchiveState) {
    header("Location: menu-orders.php?delete_status=unchanged");
    exit;
  }

  error_log("Admin menu archive state was not updated as expected for food ID: " . $id);
  http_response_code(500);
  exit("Unable to update the menu item right now.");
}

header("Location: menu-orders.php?delete_status=" . $status);
exit;
