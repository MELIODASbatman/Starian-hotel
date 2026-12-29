<?php
require_once __DIR__ . "/includes/auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  http_response_code(405);
  header("Allow: POST");
  exit("Invalid request method.");
}

$submittedToken = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["chef_csrf_token"] ?? "";

if (
  !is_string($submittedToken) ||
  !is_string($sessionToken) ||
  $sessionToken === "" ||
  !hash_equals($sessionToken, $submittedToken)
) {
  http_response_code(403);
  exit("Invalid security token. Please return and try again.");
}

$foodId = filter_var($_POST["food_id"] ?? null, FILTER_VALIDATE_INT);
$action = $_POST["action"] ?? "";

if (
  $foodId === false ||
  $foodId === null ||
  $foodId < 1 ||
  !is_string($action) ||
  !in_array($action, ["archive", "restore"], true)
) {
  header("Location: menu.php?menu_status=invalid");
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
  error_log("Unable to prepare chef menu archive update: " . $conn->error);
  http_response_code(500);
  exit("Unable to update the food item right now.");
}

$stmt->bind_param("iii", $targetArchiveState, $foodId, $expectedArchiveState);

if (!$stmt->execute()) {
  error_log("Unable to update chef menu archive state: " . $stmt->error);
  $stmt->close();
  http_response_code(500);
  exit("Unable to update the food item right now.");
}

$updated = $stmt->affected_rows === 1;
$stmt->close();

if (!$updated) {
  $checkStmt = $conn->prepare("SELECT id FROM food_menu WHERE id = ? LIMIT 1");
  if (!$checkStmt) {
    error_log("Unable to prepare chef menu item check: " . $conn->error);
    http_response_code(500);
    exit("Unable to update the food item right now.");
  }

  $checkStmt->bind_param("i", $foodId);
  if (!$checkStmt->execute()) {
    error_log("Unable to check chef menu item: " . $checkStmt->error);
    $checkStmt->close();
    http_response_code(500);
    exit("Unable to update the food item right now.");
  }

  $exists = $checkStmt->get_result()->num_rows === 1;
  $checkStmt->close();

  if (!$exists) {
    header("Location: menu.php?menu_status=invalid");
    exit;
  }

  header("Location: menu.php?menu_status=unchanged");
  exit;
}

header("Location: menu.php?menu_status=" . $status);
exit;
