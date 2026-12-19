<?php

// Protect the page - only active chefs can access it
require_once __DIR__ . "/includes/auth.php";

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: menu.php");
  exit;
}

// Verify the CSRF token
$submittedToken = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["chef_csrf_token"] ?? "";

if (
  !is_string($submittedToken) ||
  !is_string($sessionToken) ||
  $sessionToken === "" ||
  !hash_equals($sessionToken, $submittedToken)
) {
  exit("Invalid security token. Please return and try again.");
}

// Load food categories
$categories = require __DIR__ . "/../php/menu_categories.php";

// Collect and validate submitted data types
$foodName = $_POST["food_name"] ?? "";
$description = $_POST["description"] ?? "";
$category = $_POST["category"] ?? "";
$price = $_POST["price"] ?? "";
$isAvailable = $_POST["is_available"] ?? "";

if (
  !is_string($foodName) ||
  !is_string($description) ||
  !is_string($category) ||
  !is_string($price) ||
  !is_string($isAvailable)
) {
  exit("Invalid form data. Please try again.");
}

// Remove unnecessary surrounding whitespace
$foodName = trim($foodName);
$description = trim($description);
$category = trim($category);
$price = trim($price);
$isAvailable = trim($isAvailable);

// Validate food name length
if (mb_strlen($foodName, "UTF-8") > 150) {
  exit("Food name must not exceed 150 characters.");
}

// Validate food description length
if (strlen($description) > 60000) {
  exit("Food description is too long.");
}

// Validate required fields
if (
  $foodName === "" ||
  $description === "" ||
  !in_array($category, $categories, true) ||
  !is_string($price) ||
  !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $price) ||
  (float) $price <= 0 ||
  !in_array($isAvailable, ["0", "1"], true)
) {
  exit("Invalid food details. Please return and check your entries.");
}

// Validate the uploaded image
if (
  !isset($_FILES["image"]) ||
  $_FILES["image"]["error"] !== UPLOAD_ERR_OK
) {
  exit("Please upload a valid food image.");
}

// Confirm the uploaded file is a genuine HTTP upload
if (!is_uploaded_file($_FILES["image"]["tmp_name"])) {
  exit("Invalid image upload.");
}

// Maximum image size: 5 MB
if ($_FILES["image"]["size"] > 5 * 1024 * 1024) {
  exit("Image size must not exceed 5 MB.");
}

// Check the actual image type
$imageInfo = getimagesize($_FILES["image"]["tmp_name"]);

if ($imageInfo === false) {
  exit("The uploaded file is not a valid image.");
}

// Limit image dimensions
$imageWidth = $imageInfo[0];
$imageHeight = $imageInfo[1];

if ($imageWidth > 6000 || $imageHeight > 6000) {
  exit("Image dimensions must not exceed 6000 × 6000 pixels.");
}

$allowedImages = [
  "image/jpeg" => "jpg",
  "image/png" => "png",
  "image/webp" => "webp"
];

$imageMime = $imageInfo["mime"];

if (!isset($allowedImages[$imageMime])) {
  exit("Only JPG, PNG and WEBP images are allowed.");
}

// Generate a unique filename
$imageExtension = $allowedImages[$imageMime];

$imageFilename = "food_" . bin2hex(random_bytes(8)) . "." . $imageExtension;

// Save images in the main project's img folder
$imageDirectory = __DIR__ . "/../img/";

$imageDestination = $imageDirectory . $imageFilename;

// Confirm the image directory exists and is writable
if (!is_dir($imageDirectory) || !is_writable($imageDirectory)) {
  exit("The food image directory is unavailable. Please contact the administrator.");
}

if (!move_uploaded_file($_FILES["image"]["tmp_name"], $imageDestination)) {
  exit("Unable to upload the food image.");
}


// Store the image path in the database
$imagePath = "img/" . $imageFilename;

// Convert values to their correct data types
$price = (float) $price;
$isAvailable = (int) $isAvailable;

// Insert the food item into the database
$stmt = $conn->prepare("
    INSERT INTO food_menu
    (food_name, description, category, price, image, is_available)
    VALUES (?, ?, ?, ?, ?, ?)
");

if (!$stmt) {
  unlink($imageDestination);
  exit("Unable to prepare the food record.");
}

$stmt->bind_param(
  "sssdsi",
  $foodName,
  $description,
  $category,
  $price,
  $imagePath,
  $isAvailable
);

if ($stmt->execute()) {

  // Get the ID of the newly added food item
  $newFoodId = $conn->insert_id;

  $stmt->close();

  // Notify the administrator about the new menu item
  $notificationTitle = "New menu item added";
  $notificationMessage = $foodName . " was added to the food menu.";
  $notificationType = "menu_added";

  $notificationStmt = $conn->prepare("
        INSERT INTO admin_notifications
        (title, message, notification_type, related_id)
        VALUES (?, ?, ?, ?)
    ");

  if ($notificationStmt) {

    $notificationStmt->bind_param(
      "sssi",
      $notificationTitle,
      $notificationMessage,
      $notificationType,
      $newFoodId
    );

    if (!$notificationStmt->execute()) {
      error_log("Menu notification error: " . $notificationStmt->error);
    }

    $notificationStmt->close();
  } else {
    error_log("Unable to prepare menu notification: " . $conn->error);
  }

  // Redirect back to the menu
  header("Location: menu.php?success=added");
  exit;
} else {

  // Remove uploaded image if database insertion fails
  unlink($imageDestination);

  $stmt->close();

  exit("Unable to save the food item.");
}
