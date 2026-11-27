<?php

// Protect the page - only active chefs can access it
require_once __DIR__ . "/includes/auth.php";

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: menu.php");
  exit;
}

// Verify CSRF token
if (
  !isset($_POST["csrf_token"]) ||
  !hash_equals(
    $_SESSION["chef_csrf_token"] ?? "",
    $_POST["csrf_token"]
  )
) {
  exit("Invalid security token. Please return and try again.");
}

// Get and validate food ID
$foodId = filter_input(INPUT_POST, "food_id", FILTER_VALIDATE_INT);

if (!$foodId || $foodId <= 0) {
  exit("Invalid food item ID.");
}

// Load allowed food categories
$categories = require __DIR__ . "/../php/menu_categories.php";

// Collect submitted details
$foodName = trim($_POST["food_name"] ?? "");
$description = trim($_POST["description"] ?? "");
$category = trim($_POST["category"] ?? "");
$price = $_POST["price"] ?? "";
$isAvailable = $_POST["is_available"] ?? "";

// Validate submitted details
if (
  $foodName === "" ||
  $description === "" ||
  !in_array($category, $categories, true) ||
  !is_numeric($price) ||
  (float) $price <= 0 ||
  !in_array($isAvailable, ["0", "1"], true)
) {
  exit("Invalid food details. Please check your entries.");
}

// Fetch the existing food image
$stmt = $conn->prepare("
    SELECT image
    FROM food_menu
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $foodId);
$stmt->execute();

$result = $stmt->get_result();
$existingFood = $result->fetch_assoc();

$stmt->close();

if (!$existingFood) {
  exit("Food item not found.");
}

// Keep the existing image unless a new one is uploaded
$imagePath = $existingFood["image"];
$newImageDestination = null;

if (
  isset($_FILES["image"]) &&
  $_FILES["image"]["error"] !== UPLOAD_ERR_NO_FILE
) {

  if ($_FILES["image"]["error"] !== UPLOAD_ERR_OK) {
    exit("There was a problem uploading the new image.");
  }

  // Maximum image size: 5 MB
  if ($_FILES["image"]["size"] > 5 * 1024 * 1024) {
    exit("Image size must not exceed 5 MB.");
  }

  // Verify actual image type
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

  $imageDirectory = __DIR__ . "/../img/";

  $newImageDestination = $imageDirectory . $imageFilename;

  if (!move_uploaded_file($_FILES["image"]["tmp_name"], $newImageDestination)) {
    exit("Unable to upload the new food image.");
  }

  $imagePath = "img/" . $imageFilename;
}

// Convert values to correct data types
$price = (float) $price;
$isAvailable = (int) $isAvailable;

// Update the food item
$stmt = $conn->prepare("
    UPDATE food_menu
    SET
        food_name = ?,
        description = ?,
        category = ?,
        price = ?,
        image = ?,
        is_available = ?
    WHERE id = ?
");

if (!$stmt) {
  if ($newImageDestination !== null) {
    unlink($newImageDestination);
  }

  exit("Unable to prepare the food update.");
}

$stmt->bind_param(
  "sssdsii",
  $foodName,
  $description,
  $category,
  $price,
  $imagePath,
  $isAvailable,
  $foodId
);

if ($stmt->execute()) {

  $stmt->close();

  // Notify the administrator about the updated menu item
  $notificationTitle = "Menu item updated";
  $notificationMessage = $foodName . " was updated in the food menu.";
  $notificationType = "menu_updated";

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
      $foodId
    );

    if (!$notificationStmt->execute()) {
      error_log("Menu update notification error: " . $notificationStmt->error);
    }

    $notificationStmt->close();
  } else {
    error_log("Unable to prepare menu update notification: " . $conn->error);
  }

  // Delete the previous image only after a successful update
  if ($newImageDestination !== null) {

    $oldImagePath = (string) $existingFood["image"];

    if (strpos($oldImagePath, "img/") === 0) {

      $oldImageFilename = basename($oldImagePath);
      $oldImageFile = __DIR__ . "/../img/" . $oldImageFilename;

      if (is_file($oldImageFile)) {
        unlink($oldImageFile);
      }
    }
  }

  header("Location: menu.php?success=updated");
  exit;
} else {

  // Remove the newly uploaded image if the update fails
  if ($newImageDestination !== null && is_file($newImageDestination)) {
    unlink($newImageDestination);
  }

  $stmt->close();

  exit("Unable to update the food item.");
}
