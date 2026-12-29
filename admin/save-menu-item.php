<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: menu-orders.php");
  exit;
}

$id = filter_var($_POST["id"] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
  http_response_code(400);
  exit("Invalid menu item ID.");
}

$redirectWithError = function ($message, $values = []) use ($id) {
  $_SESSION["menu_item_form_flash"] = [
    "id" => $id,
    "message" => $message,
    "values" => $values
  ];
  header("Location: edit-menu-item.php?id=" . $id);
  exit;
};

$csrfToken = $_POST["csrf_token"] ?? null;
if (
  !is_string($csrfToken) ||
  !hash_equals($_SESSION["menu_item_csrf_token"] ?? "", $csrfToken)
) {
  $redirectWithError("This form has expired. Please refresh and try again.");
}

$stmt = $conn->prepare("
    SELECT image
    FROM food_menu
    WHERE id = ? AND is_archived = 0
    LIMIT 1
");

if (!$stmt) {
  error_log("Unable to prepare menu item lookup: " . $conn->error);
  $redirectWithError("Unable to load this menu item. Please try again.");
}

$stmt->bind_param("i", $id);
if (!$stmt->execute()) {
  error_log("Unable to load menu item for update: " . $stmt->error);
  $stmt->close();
  $redirectWithError("Unable to load this menu item. Please try again.");
}

$existingItem = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$existingItem) {
  http_response_code(404);
  exit("Menu item not found.");
}

$foodNameInput = $_POST["food_name"] ?? "";
$descriptionInput = $_POST["description"] ?? "";
$categoryInput = $_POST["category"] ?? "";
$priceInput = $_POST["price"] ?? "";
$availabilityInput = $_POST["is_available"] ?? "";

$foodName = is_string($foodNameInput) ? trim($foodNameInput) : "";
$description = is_string($descriptionInput) ? trim($descriptionInput) : "";
$category = is_string($categoryInput) ? trim($categoryInput) : "";
$price = is_string($priceInput) ? trim($priceInput) : "";
$availability = is_string($availabilityInput) ? $availabilityInput : "";
$formValues = [
  "food_name" => $foodName,
  "description" => $description,
  "category" => $category,
  "price" => $price,
  "is_available" => $availability
];

$categories = require __DIR__ . "/../php/menu_categories.php";
if (
  $foodName === "" ||
  $description === "" ||
  !in_array($category, $categories, true) ||
  !is_numeric($price) ||
  !is_finite((float) $price) ||
  (float) $price <= 0 ||
  !in_array($availability, ["0", "1"], true)
) {
  $redirectWithError("Please enter valid menu item details.", $formValues);
}

$imageName = basename((string) $existingItem["image"]);
$newImagePath = null;
$upload = $_FILES["food_image"] ?? null;
$uploadError = is_array($upload) ? ($upload["error"] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;

if ($uploadError !== UPLOAD_ERR_NO_FILE) {
  if (
    $uploadError !== UPLOAD_ERR_OK ||
    !isset($upload["tmp_name"], $upload["size"]) ||
    !is_string($upload["tmp_name"]) ||
    !is_int($upload["size"]) ||
    $upload["size"] > 5 * 1024 * 1024
  ) {
    $redirectWithError("There was a problem uploading the image. Maximum file size is 5MB.", $formValues);
  }

  $imageInfo = getimagesize($upload["tmp_name"]);
  $finfo = new finfo(FILEINFO_MIME_TYPE);
  $mimeType = $finfo->file($upload["tmp_name"]);
  $allowedTypes = [
    "image/jpeg" => "jpg",
    "image/png" => "png",
    "image/webp" => "webp"
  ];

  if ($imageInfo === false || !isset($allowedTypes[$mimeType])) {
    $redirectWithError("Only JPG, PNG and WEBP images are allowed.", $formValues);
  }

  $imageName = bin2hex(random_bytes(16)) . "." . $allowedTypes[$mimeType];
  $uploadDirectory = __DIR__ . "/../img/";
  if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
    error_log("Unable to create menu image upload directory: " . $uploadDirectory);
    $redirectWithError("Unable to save the new image. Please try again.", $formValues);
  }

  $newImagePath = $uploadDirectory . $imageName;
  if (!move_uploaded_file($upload["tmp_name"], $newImagePath)) {
    error_log("Unable to move uploaded menu item image.");
    $newImagePath = null;
    $redirectWithError("Unable to save the new image. Please try again.", $formValues);
  }
}

$priceValue = (float) $price;
$isAvailable = (int) $availability;
$updateStmt = $conn->prepare("
    UPDATE food_menu
    SET
        food_name = ?,
        description = ?,
        category = ?,
        price = ?,
        image = ?,
        is_available = ?
    WHERE id = ? AND is_archived = 0
");

if (!$updateStmt) {
  error_log("Unable to prepare menu item update: " . $conn->error);
  if ($newImagePath !== null && is_file($newImagePath)) {
    unlink($newImagePath);
  }
  $redirectWithError("Unable to update menu item. Please try again.", $formValues);
}

if (
  !$updateStmt->bind_param(
    "sssdsii",
    $foodName,
    $description,
    $category,
    $priceValue,
    $imageName,
    $isAvailable,
    $id
  ) ||
  !$updateStmt->execute()
) {
  error_log("Unable to update menu item: " . $updateStmt->error);
  $updateStmt->close();
  if ($newImagePath !== null && is_file($newImagePath)) {
    unlink($newImagePath);
  }
  $redirectWithError("Unable to update menu item. Please try again.", $formValues);
}

$affectedRows = $updateStmt->affected_rows;
$updateStmt->close();

if ($affectedRows === 0) {
  $checkStmt = $conn->prepare("
    SELECT id
    FROM food_menu
    WHERE id = ? AND is_archived = 0
    LIMIT 1
  ");

  if (!$checkStmt) {
    error_log("Unable to verify menu item after update: " . $conn->error);

    if ($newImagePath !== null && is_file($newImagePath)) {
      unlink($newImagePath);
    }

    $redirectWithError("Unable to verify the menu item. Please try again.", $formValues);
  }

  $checkStmt->bind_param("i", $id);

  if (!$checkStmt->execute()) {
    error_log("Unable to verify menu item update: " . $checkStmt->error);
    $checkStmt->close();

    if ($newImagePath !== null && is_file($newImagePath)) {
      unlink($newImagePath);
    }

    $redirectWithError("Unable to verify the menu item. Please try again.", $formValues);
  }

  $stillActive = $checkStmt->get_result()->num_rows === 1;
  $checkStmt->close();

  if (!$stillActive) {
    if ($newImagePath !== null && is_file($newImagePath)) {
      unlink($newImagePath);
    }

    http_response_code(404);
    exit("Menu item not found or has been archived.");
  }
}

header("Location: edit-menu-item.php?id=" . $id . "&updated=1");
exit;
