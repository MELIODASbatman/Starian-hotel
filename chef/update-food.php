<?php

// Protect the page - only active chefs can access it
require_once __DIR__ . "/includes/auth.php";

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: menu.php");
  exit;
}

// Verify CSRF token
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

// Get and validate food ID
$foodId = filter_input(INPUT_POST, "food_id", FILTER_VALIDATE_INT);

if (!$foodId || $foodId <= 0) {
  exit("Invalid food item ID.");
}

// Load allowed food categories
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

// Ensure the food name fits the database column
if (mb_strlen($foodName, "UTF-8") > 150) {
  exit("Food name must not exceed 150 characters.");
}

// Ensure the description fits within the database TEXT column
if (strlen($description) > 60000) {
  exit("Food description is too long.");
}

// Validate submitted details
if (
  $foodName === "" ||
  $description === "" ||
  !in_array($category, $categories, true) ||
  !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $price) ||
  (float) $price <= 0 ||
  !in_array($isAvailable, ["0", "1"], true)
) {
  exit("Invalid food details. Please check your entries.");
}

// Fetch the existing food image
$stmt = $conn->prepare("
    SELECT image
    FROM food_menu
    WHERE id = ? AND is_archived = 0
    LIMIT 1
");

if (!$stmt) {
  error_log("Unable to prepare food image lookup: " . $conn->error);
  exit("Unable to retrieve the food item.");
}

if (
  !$stmt->bind_param("i", $foodId) ||
  !$stmt->execute()
) {
  error_log("Unable to retrieve existing food image: " . $stmt->error);
  $stmt->close();
  exit("Unable to retrieve the food item.");
}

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

  // Confirm that the file was genuinely uploaded through PHP
  if (!is_uploaded_file($_FILES["image"]["tmp_name"])) {
    exit("Invalid image upload.");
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

  // Check image dimensions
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

  $imageDirectory = __DIR__ . "/../img/";

  $newImageDestination = $imageDirectory . $imageFilename;

  // Ensure the image directory exists and is writable
  if (!is_dir($imageDirectory) || !is_writable($imageDirectory)) {
    exit("The food image directory is unavailable. Please contact the administrator.");
  }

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
    WHERE id = ? AND is_archived = 0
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


$updateSuccessful = $stmt->execute();

if (!$updateSuccessful) {
  error_log("Chef menu update failed: " . $stmt->error);
  $stmt->close();

  if ($newImageDestination !== null && is_file($newImageDestination)) {
    unlink($newImageDestination);
  }

  exit("Unable to update the food item.");
}

$affectedRows = $stmt->affected_rows;
$stmt->close();

if ($affectedRows === 0) {

  // Check whether the food item still exists and is active
  $checkStmt = $conn->prepare("
    SELECT id
    FROM food_menu
    WHERE id = ? AND is_archived = 0
    LIMIT 1
  ");

  if (!$checkStmt) {
    error_log("Unable to verify chef menu item: " . $conn->error);

    if ($newImageDestination !== null && is_file($newImageDestination)) {
      unlink($newImageDestination);
    }

    http_response_code(500);
    exit("Unable to verify the food item.");
  }

  if (
    !$checkStmt->bind_param("i", $foodId) ||
    !$checkStmt->execute()
  ) {
    error_log("Unable to verify chef menu item: " . $checkStmt->error);
    $checkStmt->close();

    if ($newImageDestination !== null && is_file($newImageDestination)) {
      unlink($newImageDestination);
    }

    http_response_code(500);
    exit("Unable to verify the food item.");
  }

  $stillActive = $checkStmt->get_result()->num_rows === 1;
  $checkStmt->close();

  if (!$stillActive) {
    if ($newImageDestination !== null && is_file($newImageDestination)) {
      unlink($newImageDestination);
    }

    http_response_code(404);
    exit("Food item not found or has been archived.");
  }
}

// Notify the administrator about the updated menu item
if ($affectedRows === 1) {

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
}

// Delete the previous image only after a successful update
if ($affectedRows === 1 && $newImageDestination !== null) {

  $oldImagePath = (string) $existingFood["image"];

  if (strpos($oldImagePath, "img/") === 0) {

    $oldImageFilename = basename($oldImagePath);
    $oldImageFile = __DIR__ . "/../img/" . $oldImageFilename;

    $oldImageCheck = $conn->prepare("
      SELECT COUNT(*) AS usage_count
      FROM food_menu
      WHERE image = ? AND id <> ? AND is_archived = 0
    ");

    if ($oldImageCheck) {
      $oldImageCheck->bind_param("si", $oldImagePath, $foodId);

      if ($oldImageCheck->execute()) {
        $imageUsage = $oldImageCheck->get_result()->fetch_assoc();

        if (
          $imageUsage &&
          (int) $imageUsage["usage_count"] === 0 &&
          is_file($oldImageFile)
        ) {
          unlink($oldImageFile);
        }
      } else {
        error_log("Unable to check old food image usage: " . $oldImageCheck->error);
      }

      $oldImageCheck->close();
    } else {
      error_log("Unable to prepare old food image check: " . $conn->error);
    }
  }
}

header("Location: menu.php?success=updated");
exit;
