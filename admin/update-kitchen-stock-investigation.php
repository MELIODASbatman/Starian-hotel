<?php

// Protect the handler so only administrators can access it
require_once __DIR__ . "/includes/auth.php";

// Connect to the database
require_once __DIR__ . "/../php/db.php";

// Only accept POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: kitchen-stock-investigations.php");
  exit;
}

// ------------------------------------
// VERIFY CSRF TOKEN
// ------------------------------------

$csrfToken = $_POST["csrf_token"] ?? "";

if (
  empty($_SESSION["kitchen_stock_investigation_csrf_token"]) ||
  !hash_equals(
    $_SESSION["kitchen_stock_investigation_csrf_token"],
    $csrfToken
  )
) {
  die("Security verification failed. Please refresh and try again.");
}

// ------------------------------------
// VALIDATE INVESTIGATION ID
// ------------------------------------

$investigationId = filter_var(
  $_POST["investigation_id"] ?? null,
  FILTER_VALIDATE_INT
);

if (!$investigationId || $investigationId < 1) {
  header("Location: kitchen-stock-investigations.php");
  exit;
}

// ------------------------------------
// VALIDATE STATUS
// ------------------------------------

$newStatus = $_POST["status"] ?? "";

$allowedStatuses = [
  "open",
  "under_review",
  "resolved"
];

if (!in_array($newStatus, $allowedStatuses, true)) {
  die("Invalid investigation status.");
}

// ------------------------------------
// GET INVESTIGATION NOTES
// ------------------------------------

$newNotes = trim($_POST["notes"] ?? "");

if (strlen($newNotes) > 10000) {
  die("Investigation notes are too long.");
}

// Current administrator
$adminId = (int) $_SESSION["user_id"];

// ------------------------------------
// FETCH EXISTING INVESTIGATION
// ------------------------------------

$fetchStmt = $conn->prepare("
    SELECT status, investigation_notes
    FROM kitchen_stock_audit_investigations
    WHERE id = ?
    LIMIT 1
");

if (!$fetchStmt) {
  die("Unable to prepare investigation query.");
}

$fetchStmt->bind_param("i", $investigationId);

$fetchStmt->execute();

$fetchResult = $fetchStmt->get_result();

$currentInvestigation = $fetchResult->fetch_assoc();

$fetchStmt->close();

if (!$currentInvestigation) {
  header("Location: kitchen-stock-investigations.php");
  exit;
}

// ------------------------------------
// PREPARE UPDATED VALUES
// ------------------------------------

$oldStatus = $currentInvestigation["status"];

$updatedNotes = $currentInvestigation["investigation_notes"] ?? "";

if ($newNotes !== "") {

  $noteEntry = date("d M Y, H:i")
    . " - "
    . $newNotes;

  $updatedNotes = $updatedNotes === ""
    ? $noteEntry
    : $updatedNotes . "\n\n" . $noteEntry;
}

// Determine whether anything changed
$statusChanged = ($oldStatus !== $newStatus);
$notesChanged = ($newNotes !== "");

if (!$statusChanged && !$notesChanged) {
  header("Location: view-kitchen-stock-investigation.php?id=" . $investigationId);
  exit;
}

// ------------------------------------
// SAVE INVESTIGATION AND HISTORY
// ------------------------------------

$conn->begin_transaction();

try {

  // Update investigation
  $updateStmt = $conn->prepare("
        UPDATE kitchen_stock_audit_investigations
        SET
            status = ?,
            investigation_notes = ?,
            investigated_by = ?
        WHERE id = ?
    ");

  if (!$updateStmt) {
    throw new Exception("Unable to prepare investigation update.");
  }

  $updateStmt->bind_param(
    "ssii",
    $newStatus,
    $updatedNotes,
    $adminId,
    $investigationId
  );

  if (!$updateStmt->execute()) {
    throw new Exception("Unable to update investigation.");
  }

  $updateStmt->close();

  // Determine history action
  if ($statusChanged && $notesChanged) {
    $actionType = "status_and_notes_updated";
  } elseif ($statusChanged) {
    $actionType = "status_updated";
  } else {
    $actionType = "note_added";
  }

  // Record investigation history
  $historyStmt = $conn->prepare("
        INSERT INTO kitchen_stock_audit_investigation_logs
        (
            investigation_id,
            action_type,
            old_status,
            new_status,
            notes,
            performed_by
        )
        VALUES (?, ?, ?, ?, ?, ?)
    ");

  if (!$historyStmt) {
    throw new Exception("Unable to prepare investigation history.");
  }

  $historyStmt->bind_param(
    "issssi",
    $investigationId,
    $actionType,
    $oldStatus,
    $newStatus,
    $newNotes,
    $adminId
  );

  if (!$historyStmt->execute()) {
    throw new Exception("Unable to save investigation history.");
  }

  $historyStmt->close();

  // Commit both operations
  $conn->commit();

  header(
    "Location: view-kitchen-stock-investigation.php?id="
      . $investigationId
  );

  exit;
} catch (Throwable $e) {

  $conn->rollback();

  error_log("Kitchen investigation update error: " . $e->getMessage());

  die("Unable to save the investigation. Please try again.");
}
