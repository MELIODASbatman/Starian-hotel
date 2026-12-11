<?php

// Protect the chef's page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Only accept POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: stock-movement.php");
  exit;
}

// Verify CSRF token
$csrfToken = $_POST["csrf_token"] ?? "";

if (
  empty($_SESSION["chef_stock_movement_csrf_token"]) ||
  !hash_equals($_SESSION["chef_stock_movement_csrf_token"], $csrfToken)
) {
  header("Location: stock-movement.php?error=security");
  exit;
}

// Collect form data
$stockId = filter_input(INPUT_POST, "stock_id", FILTER_VALIDATE_INT);

$transactionType = $_POST["transaction_type"] ?? "";

$quantityInput = $_POST["quantity"] ?? "";

$reason = trim($_POST["reason"] ?? "");

// Validate ingredient ID
if (!$stockId || $stockId < 1) {
  header("Location: stock-movement.php?error=invalid");
  exit;
}

// Validate transaction type
if (!in_array($transactionType, ["stock_in", "stock_out"], true)) {
  header("Location: stock-movement.php?error=invalid");
  exit;
}

// Validate quantity
if (
  !is_numeric($quantityInput) ||
  !is_finite((float) $quantityInput) ||
  (float) $quantityInput <= 0 ||
  (float) $quantityInput > 99999999.99
) {
  header("Location: stock-movement.php?error=quantity");
  exit;
}

$quantity = (float) $quantityInput;

// Validate reason
if ($reason === "" || strlen($reason) > 255) {
  header("Location: stock-movement.php?error=reason");
  exit;
}

// Get logged-in chef ID
$chefId = (int) $_SESSION["user_id"];

// Begin database transaction
$conn->begin_transaction();

try {

  // Lock the selected ingredient while processing
  $stockStmt = $conn->prepare("
        SELECT quantity, is_active
        FROM kitchen_stock
        WHERE id = ?
        FOR UPDATE
    ");

  if (!$stockStmt) {
    throw new Exception("Unable to prepare stock query.");
  }

  $stockStmt->bind_param("i", $stockId);

  if (!$stockStmt->execute()) {
    throw new Exception("Unable to fetch stock.");
  }

  $stockResult = $stockStmt->get_result();

  $stockItem = $stockResult->fetch_assoc();

  $stockStmt->close();

  // Check that the ingredient exists and is active
  if (!$stockItem || (int) $stockItem["is_active"] !== 1) {
    throw new Exception("invalid_stock");
  }

  // Get current stock quantity
  $previousQuantity = (float) $stockItem["quantity"];

  // Calculate new quantity
  if ($transactionType === "stock_in") {

    $newQuantity = $previousQuantity + $quantity;
  } else {

    // Prevent stock from becoming negative
    if ($quantity > $previousQuantity) {
      throw new Exception("insufficient_stock");
    }

    $newQuantity = $previousQuantity - $quantity;
  }

  // Update available stock
  $updateStmt = $conn->prepare("
        UPDATE kitchen_stock
        SET quantity = ?
        WHERE id = ? AND is_active = 1
    ");

  if (!$updateStmt) {
    throw new Exception("Unable to prepare stock update.");
  }

  $updateStmt->bind_param("di", $newQuantity, $stockId);

  if (!$updateStmt->execute()) {
    throw new Exception("Unable to update stock.");
  }

  $updateStmt->close();

  // Save stock movement history
  $historyStmt = $conn->prepare("
        INSERT INTO kitchen_stock_transactions (
            stock_id,
            chef_id,
            transaction_type,
            quantity,
            previous_quantity,
            new_quantity,
            reason
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

  if (!$historyStmt) {
    throw new Exception("Unable to prepare transaction history.");
  }

  $historyStmt->bind_param(
    "iisddds",
    $stockId,
    $chefId,
    $transactionType,
    $quantity,
    $previousQuantity,
    $newQuantity,
    $reason
  );

  if (!$historyStmt->execute()) {
    throw new Exception("Unable to save stock history.");
  }

  $historyStmt->close();

  // Commit both database changes
  $conn->commit();

  // Generate a new security token
  $_SESSION["chef_stock_movement_csrf_token"] =
    bin2hex(random_bytes(32));

  header("Location: stock-movement.php?success=1");
  exit;
} catch (Throwable $e) {

  // Undo changes if anything goes wrong
  $conn->rollback();

  if ($e->getMessage() === "insufficient_stock") {
    header("Location: stock-movement.php?error=insufficient");
    exit;
  }

  if ($e->getMessage() === "invalid_stock") {
    header("Location: stock-movement.php?error=invalid");
    exit;
  }

  error_log("Stock movement error: " . $e->getMessage());

  header("Location: stock-movement.php?error=save");
  exit;
}
