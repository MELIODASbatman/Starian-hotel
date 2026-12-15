<?php

// Protect the page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Only accept POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: stock.php");
  exit;
}

// Get the stock ID
$stockId = filter_var(
  $_POST["stock_id"] ?? null,
  FILTER_VALIDATE_INT
);

if (!$stockId || $stockId < 1) {
  header("Location: stock.php");
  exit;
}

// Verify CSRF token
$csrfToken = $_POST["csrf_token"] ?? "";

if (
  empty($_SESSION["chef_stock_csrf_token"]) ||
  !hash_equals($_SESSION["chef_stock_csrf_token"], $csrfToken)
) {
  die("Invalid form submission. Please go back and try again.");
}

// Collect submitted information
$ingredientName = trim($_POST["ingredient_name"] ?? "");
$category = trim($_POST["category"] ?? "");
$quantity = filter_var($_POST["quantity"] ?? null, FILTER_VALIDATE_FLOAT);
$unit = trim($_POST["unit"] ?? "");
$unitCost = filter_var($_POST["unit_cost"] ?? null, FILTER_VALIDATE_FLOAT);
$minimumQuantity = filter_var($_POST["minimum_quantity"] ?? null, FILTER_VALIDATE_FLOAT);
$selectedImage = trim($_POST["image"] ?? "");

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

// Allowed units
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

// Allowed existing images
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

// Validate submitted information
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
  ($selectedImage !== "" && !in_array($selectedImage, $allowedImages, true))
) {
  header("Location: update-stock.php?id=" . $stockId . "&error=invalid");
  exit;
}

// Get the existing stock information before updating
$currentStmt = $conn->prepare("
    SELECT
        image,
        ingredient_name,
        category,
        quantity,
        unit,
        unit_cost,
        minimum_quantity
    FROM kitchen_stock
    WHERE id = ?
    LIMIT 1
");

if (!$currentStmt) {
  error_log("Unable to prepare current stock query: " . $conn->error);
  die("Unable to load the stock record.");
}

$currentStmt->bind_param("i", $stockId);
$currentStmt->execute();

$currentResult = $currentStmt->get_result();
$currentStock = $currentResult->fetch_assoc();

$currentStmt->close();

if (!$currentStock) {
  header("Location: stock.php");
  exit;
}

// Capture the previous stock details
$previousQuantity = (float) $currentStock["quantity"];
$previousUnit = $currentStock["unit"];
$previousName = $currentStock["ingredient_name"];

// Capture the original ingredient details
$previousDetails = [
  "ingredient_name" => $currentStock["ingredient_name"],
  "category" => $currentStock["category"],
  "unit_cost" => (float) $currentStock["unit_cost"],
  "minimum_quantity" => (float) $currentStock["minimum_quantity"],
  "unit" => $currentStock["unit"],
  "image" => $currentStock["image"] ?? ""
];

// Keep the current image unless another one is selected
$image = $currentStock["image"] ?? "";

// Stock image directory
$uploadDirectory = __DIR__ . "/../img/stock/";

// Track whether a new image was uploaded
$uploadedImage = false;

// Check whether the chef selected a new existing image
if ($selectedImage !== "") {

  if (!is_file($uploadDirectory . $selectedImage)) {
    header("Location: update-stock.php?id=" . $stockId . "&error=image");
    exit;
  }

  $image = $selectedImage;
}

// Check whether the chef uploaded a custom image
if (
  isset($_FILES["custom_image"]) &&
  $_FILES["custom_image"]["error"] !== UPLOAD_ERR_NO_FILE
) {

  $file = $_FILES["custom_image"];

  // Check upload errors
  if ($file["error"] !== UPLOAD_ERR_OK) {
    header("Location: update-stock.php?id=" . $stockId . "&error=upload");
    exit;
  }

  // Maximum size: 2 MB
  if ($file["size"] > 2 * 1024 * 1024) {
    header("Location: update-stock.php?id=" . $stockId . "&error=upload");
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
    header("Location: update-stock.php?id=" . $stockId . "&error=upload");
    exit;
  }

  // Check that the image directory is writable
  if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
    error_log("Stock image directory is missing or not writable.");

    header("Location: update-stock.php?id=" . $stockId . "&error=upload");
    exit;
  }

  // Generate a unique filename
  $extension = $allowedMimeTypes[$mimeType];

  $image = "stock_" . bin2hex(random_bytes(12)) . "." . $extension;

  // Move the uploaded image
  if (!move_uploaded_file(
    $file["tmp_name"],
    $uploadDirectory . $image
  )) {
    header("Location: update-stock.php?id=" . $stockId . "&error=upload");
    exit;
  }

  $uploadedImage = true;
}

// Convert empty image value to NULL
if ($image === "") {
  $image = null;
}

// Prepare the updated ingredient details
$newDetails = [
  "ingredient_name" => $ingredientName,
  "category" => $category,
  "unit_cost" => (float) $unitCost,
  "minimum_quantity" => (float) $minimumQuantity,
  "unit" => $unit,
  "image" => $image ?? ""
];

// Identify which ingredient details have changed
$changedDetails = [];

foreach ($newDetails as $field => $newValue) {

  $oldValue = $previousDetails[$field];

  if (in_array($field, ["unit_cost", "minimum_quantity"], true)) {
    $hasChanged = abs((float) $oldValue - (float) $newValue) > 0.00001;
  } else {
    $hasChanged = (string) $oldValue !== (string) $newValue;
  }

  if ($hasChanged) {
    $changedDetails[$field] = [
      "old" => (string) $oldValue,
      "new" => (string) $newValue
    ];
  }
}

// Detect stock quantity changes
$quantityDifference = abs($quantity - $previousQuantity);

$transactionType = null;

if ($unit === $previousUnit && $quantityDifference > 0.00001) {
  $transactionType = $quantity > $previousQuantity
    ? "stock_in"
    : "stock_out";
}

// Update the database
$updateStmt = $conn->prepare("
    UPDATE kitchen_stock
    SET
        ingredient_name = ?,
        category = ?,
        quantity = ?,
        unit = ?,
        unit_cost = ?,
        minimum_quantity = ?,
        image = ?
    WHERE id = ?
");

if (!$updateStmt) {

  error_log("Unable to prepare stock update: " . $conn->error);

  if ($uploadedImage) {
    unlink($uploadDirectory . $image);
  }

  die("Unable to update the ingredient. Please try again.");
}

$updateStmt->bind_param(
  "ssdsddsi",
  $ingredientName,
  $category,
  $quantity,
  $unit,
  $unitCost,
  $minimumQuantity,
  $image,
  $stockId
);

// Execute the update
if ($updateStmt->execute()) {

  $updateStmt->close();

  // Record stock quantity changes in the activity log
  if ($transactionType !== null) {

    $reason = "Stock quantity adjusted during ingredient edit";

    $transactionStmt = $conn->prepare("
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

    if (!$transactionStmt) {
      error_log("Unable to prepare stock activity record: " . $conn->error);
      die("Stock was updated, but the activity record could not be prepared.");
    }

    $chefId = (int) $_SESSION["user_id"];

    $transactionStmt->bind_param(
      "iisddds",
      $stockId,
      $chefId,
      $transactionType,
      $quantityDifference,
      $previousQuantity,
      $quantity,
      $reason
    );

    if (!$transactionStmt->execute()) {
      error_log("Unable to record stock activity: " . $transactionStmt->error);
      $transactionStmt->close();
      die("Stock was updated, but the activity record could not be saved.");
    }

    $transactionStmt->close();
  }

  // Record ingredient detail changes
  if (!empty($changedDetails)) {

    $chefId = (int) $_SESSION["user_id"];

    $editLogStmt = $conn->prepare("
        INSERT INTO kitchen_stock_edit_logs (
            stock_id,
            chef_id,
            field_name,
            old_value,
            new_value
        )
        VALUES (?, ?, ?, ?, ?)
    ");

    if (!$editLogStmt) {
      error_log("Unable to prepare ingredient edit log: " . $conn->error);
      die("Ingredient updated, but the edit log could not be prepared.");
    }

    foreach ($changedDetails as $field => $values) {

      $oldValue = $values["old"];
      $newValue = $values["new"];

      $editLogStmt->bind_param(
        "iisss",
        $stockId,
        $chefId,
        $field,
        $oldValue,
        $newValue
      );

      if (!$editLogStmt->execute()) {
        error_log("Unable to save ingredient edit log: " . $editLogStmt->error);
        $editLogStmt->close();
        die("Ingredient updated, but an edit record could not be saved.");
      }
    }

    $editLogStmt->close();
  }

  // Generate a fresh CSRF token
  $_SESSION["chef_stock_csrf_token"] = bin2hex(random_bytes(32));

  header("Location: stock.php?updated=1");
  exit;

  // Generate a fresh CSRF token
  $_SESSION["chef_stock_csrf_token"] = bin2hex(random_bytes(32));

  header("Location: stock.php?updated=1");
  exit;
} else {

  error_log("Unable to update kitchen stock: " . $updateStmt->error);

  // Remove newly uploaded image if database update fails
  if ($uploadedImage) {
    $newImagePath = $uploadDirectory . $image;

    if (is_file($newImagePath)) {
      unlink($newImagePath);
    }
  }

  $updateStmt->close();

  header("Location: update-stock.php?id=" . $stockId . "&error=save");
  exit;
}
