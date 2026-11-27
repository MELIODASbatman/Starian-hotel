<?php

// Protect the page - only active chefs can access it
require_once __DIR__ . "/includes/auth.php";

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: menu.php");
  exit;
}

// Verify the CSRF token
if (
  !isset($_POST["csrf_token"]) ||
  !hash_equals(
    $_SESSION["chef_csrf_token"] ?? "",
    $_POST["csrf_token"]
  )
) {
  exit("Invalid security token. Please return and try again.");
}

// Load food categories
$categories = require __DIR__ . "/../php/menu_categories.php";

// Collect form data
$foodName = trim($_POST["food_name"] ?? "");
$description = trim($_POST["description"] ?? "");
$category = trim($_POST["category"] ?? "");
$price = $_POST["price"] ?? "";
$isAvailable = $_POST["is_available"] ?? "";

// Validate required fields
if (
  $foodName === "" ||
  $description === "" ||
  !in_array($category, $categories, true) ||
  !is_numeric($price) ||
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

// Maximum image size: 5 MB
if ($_FILES["image"]["size"] > 5 * 1024 * 1024) {
  exit("Image size must not exceed 5 MB.");
}

// Check the actual image type
$imageInfo = getimagesize($_FILES["image"]["tmp_name"]);

if ($imageInfo === false) {
  exit("The uploaded file is not a valid image.");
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
