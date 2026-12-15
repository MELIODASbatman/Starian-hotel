<?php

// Protect the page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Only accept POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: stock.php");
  exit;
}

// Verify the CSRF token
$csrfToken = $_POST["csrf_token"] ?? "";

if (
  empty($_SESSION["chef_stock_csrf_token"]) ||
  !hash_equals($_SESSION["chef_stock_csrf_token"], $csrfToken)
) {
  die("Invalid form submission. Please go back and try again.");
}

// Collect form information
$ingredientName = trim($_POST["ingredient_name"] ?? "");
$category = trim($_POST["category"] ?? "");
$quantity = filter_var($_POST["quantity"] ?? null, FILTER_VALIDATE_FLOAT);
$unit = trim($_POST["unit"] ?? "");
$minimumQuantity = filter_var($_POST["minimum_quantity"] ?? null, FILTER_VALIDATE_FLOAT);
$unitCost = filter_var($_POST["unit_cost"] ?? null, FILTER_VALIDATE_FLOAT);
$image = trim($_POST["image"] ?? "");
// Allowed categories
$allowedCategories = [
  "Meat",
  "Vegetables",
  "Dairy",
  "Dry Goods",
  "Cooking Supplies",
  "Fruits",
  "Other"
];


// Allowed stock images
$allowedImages = [
  "chicken.jpg",
  "beef.jpg",
  "tomatoes.jpg",
  "cooking-oil.jpg",
  "rice.jpg",
  "onions.jpg",
  "potatoes.jpg",
  "milk.jpg"
];

// Allowed categories
$allowedCategories = [
  "Meat",
  "Vegetables",
  "Dairy",
  "Dry Goods",
  "Cooking Supplies",
  "Fruits",
  "Other"
];

// Allowed measurement units
$allowedUnits = [
  "kg",
  "grams",
  "litres",
  "ml",
  "pieces",
  "packets",
  "bags",
  "bottles"
];

// Validate the information
if (
  $ingredientName === "" ||
  strlen($ingredientName) > 150 ||
  !in_array($category, $allowedCategories, true) ||
  $quantity === false ||
  $quantity < 0 ||
  !in_array($unit, $allowedUnits, true) ||
  $minimumQuantity === false ||
  $minimumQuantity < 0 ||
  $unitCost === false ||
  $unitCost < 0 ||
  ($image !== "" && !in_array($image, $allowedImages, true))
) {
  header("Location: add-stock.php?error=invalid");
  exit;
}

// Stock image upload directory
$uploadDirectory = __DIR__ . "/../img/stock/";

// Initially use the selected existing image
$uploadedImage = false;

if ($image === "") {
  $image = null;
}

// Check whether the chef uploaded a new image
if (
  isset($_FILES["custom_image"]) &&
  $_FILES["custom_image"]["error"] !== UPLOAD_ERR_NO_FILE
) {

  $file = $_FILES["custom_image"];

  // Check upload errors
  if ($file["error"] !== UPLOAD_ERR_OK) {
    header("Location: add-stock.php?error=upload");
    exit;
  }

  // Maximum image size: 2 MB
  if ($file["size"] > 2 * 1024 * 1024) {
    header("Location: add-stock.php?error=upload");
    exit;
  }

  // Check actual image type
  $imageInfo = @getimagesize($file["tmp_name"]);

  $finfo = new finfo(FILEINFO_MIME_TYPE);
  $mimeType = $finfo->file($file["tmp_name"]);

  $allowedMimeTypes = [
    "image/jpeg" => "jpg",
    "image/png" => "png",
    "image/webp" => "webp"
  ];

  if (
    $imageInfo === false ||
    !isset($allowedMimeTypes[$mimeType])
  ) {
    header("Location: add-stock.php?error=upload");
    exit;
  }

  // Make sure the stock image folder exists and is writable
  if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
    error_log("Stock image directory is missing or not writable.");
    header("Location: add-stock.php?error=upload");
    exit;
  }

  // Generate a unique filename
  $extension = $allowedMimeTypes[$mimeType];

  $image = "stock_" . bin2hex(random_bytes(12)) . "." . $extension;

  // Move the uploaded image into img/stock/
  if (!move_uploaded_file(
    $file["tmp_name"],
    $uploadDirectory . $image
  )) {
    header("Location: add-stock.php?error=upload");
    exit;
  }

  $uploadedImage = true;
}

// Verify that a selected existing image actually exists
if (
  !$uploadedImage &&
  $image !== null &&
  !is_file($uploadDirectory . basename($image))
) {
  header("Location: add-stock.php?error=image");
  exit;
}

// ------------------------------------
// SAVE INGREDIENT AND INITIAL ACTIVITY
// ------------------------------------

$conn->begin_transaction();

$stockStmt = $conn->prepare("
    INSERT INTO kitchen_stock
    (
        ingredient_name,
        category,
        quantity,
        unit,
        unit_cost,
        minimum_quantity,
        image
    )
    VALUES (?, ?, ?, ?, ?, ?, ?)
");

if (!$stockStmt) {

  $conn->rollback();

  error_log("Unable to prepare stock insert: " . $conn->error);

  if ($uploadedImage && $image !== null) {
    $imagePath = $uploadDirectory . basename($image);

    if (is_file($imagePath)) {
      unlink($imagePath);
    }
  }

  header("Location: add-stock.php?error=save");
  exit;
}

$stockStmt->bind_param(
  "ssdsdds",
  $ingredientName,
  $category,
  $quantity,
  $unit,
  $unitCost,
  $minimumQuantity,
  $image
);

if (!$stockStmt->execute()) {

  error_log("Unable to save kitchen stock: " . $stockStmt->error);

  $stockStmt->close();
  $conn->rollback();

  if ($uploadedImage && $image !== null) {
    $imagePath = $uploadDirectory . basename($image);

    if (is_file($imagePath)) {
      unlink($imagePath);
    }
  }

  header("Location: add-stock.php?error=save");
  exit;
}

// Get the newly created ingredient ID
$stockId = $conn->insert_id;

$stockStmt->close();


// ------------------------------------
// RECORD INITIAL STOCK ACTIVITY
// ------------------------------------

$transactionType = "stock_in";
$previousQuantity = 0;
$newQuantity = $quantity;
$reason = "Initial stock entry";

$activityStmt = $conn->prepare("
    INSERT INTO kitchen_stock_transactions
    (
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

if (!$activityStmt) {

  error_log(
    "Unable to prepare initial stock activity: " .
      $conn->error
  );

  $conn->rollback();

  if ($uploadedImage && $image !== null) {
    $imagePath = $uploadDirectory . basename($image);

    if (is_file($imagePath)) {
      unlink($imagePath);
    }
  }

  header("Location: add-stock.php?error=save");
  exit;
}

$chefId = (int) $_SESSION["user_id"];

$activityStmt->bind_param(
  "iisddds",
  $stockId,
  $chefId,
  $transactionType,
  $quantity,
  $previousQuantity,
  $newQuantity,
  $reason
);

if (!$activityStmt->execute()) {

  error_log(
    "Unable to record initial stock activity: " .
      $activityStmt->error
  );

  $activityStmt->close();
  $conn->rollback();

  if ($uploadedImage && $image !== null) {
    $imagePath = $uploadDirectory . basename($image);

    if (is_file($imagePath)) {
      unlink($imagePath);
    }
  }

  header("Location: add-stock.php?error=save");
  exit;
}

$activityStmt->close();


// ------------------------------------
// COMPLETE THE DATABASE TRANSACTION
// ------------------------------------

if (!$conn->commit()) {

  error_log("Unable to commit stock transaction: " . $conn->error);

  $conn->rollback();

  if ($uploadedImage && $image !== null) {
    $imagePath = $uploadDirectory . basename($image);

    if (is_file($imagePath)) {
      unlink($imagePath);
    }
  }

  header("Location: add-stock.php?error=save");
  exit;
}

// Generate a new token after successful submission
$_SESSION["chef_stock_csrf_token"] = bin2hex(random_bytes(32));

header("Location: stock.php?added=1");
exit;
