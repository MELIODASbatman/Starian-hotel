<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

$adminName = $_SESSION["fullname"] ?? "Administrator";

$message = "";
$messageType = "";

// Process room registration
if ($_SERVER["REQUEST_METHOD"] === "POST") {

  $roomCode = trim($_POST["room_code"] ?? "");
  $roomName = trim($_POST["room_name"] ?? "");
  $category = trim($_POST["category"] ?? "");
  $description = trim($_POST["description"] ?? "");
  $bedType = trim($_POST["bed_type"] ?? "");
  $roomDetails = trim($_POST["room_details"] ?? "");
  $amenities = trim($_POST["amenities"] ?? "");

  $price = $_POST["price_per_night"] ?? "";

  $wifi = isset($_POST["wifi"]) ? 1 : 0;
  $roomService = isset($_POST["room_service"]) ? 1 : 0;

  // Validate input
  $allowedCategories = ["standard", "deluxe", "executive", "family"];

  if (
    $roomCode === "" ||
    $roomName === "" ||
    !in_array($category, $allowedCategories, true) ||
    $description === "" ||
    $bedType === "" ||
    $roomDetails === "" ||
    $amenities === "" ||
    !is_numeric($price) ||
    !is_finite((float)$price) ||
    (float)$price <= 0
  ) {

    $message = "Please enter valid room details.";
    $messageType = "error";
  } elseif (empty($_FILES["room_image"]["name"])) {

    $message = "Please select a room image.";
    $messageType = "error";
  } elseif ($_FILES["room_image"]["error"] !== UPLOAD_ERR_OK) {

    $message = "There was a problem uploading the image.";
    $messageType = "error";
  } elseif ($_FILES["room_image"]["size"] > 5 * 1024 * 1024) {

    $message = "Image size must not exceed 5MB.";
    $messageType = "error";
  } else {

    // Validate image type
    $imageInfo = getimagesize($_FILES["room_image"]["tmp_name"]);

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($_FILES["room_image"]["tmp_name"]);

    $allowedTypes = [
      "image/jpeg" => "jpg",
      "image/png" => "png",
      "image/webp" => "webp"
    ];

    if ($imageInfo === false || !isset($allowedTypes[$mimeType])) {

      $message = "Only JPG, PNG and WEBP images are allowed.";
      $messageType = "error";
    } else {

      // Generate a unique image filename
      $extension = $allowedTypes[$mimeType];
      $imageName = bin2hex(random_bytes(16)) . "." . $extension;

      $uploadDirectory = __DIR__ . "/../img/";
      $imagePath = $uploadDirectory . $imageName;

      if (!is_dir($uploadDirectory)) {
        mkdir($uploadDirectory, 0755, true);
      }

      if (move_uploaded_file($_FILES["room_image"]["tmp_name"], $imagePath)) {

        // Save room details in database
        $stmt = $conn->prepare("
    INSERT INTO rooms
    (
        room_code,
        room_name,
        price_per_night,
        status,
        image,
        category,
        description,
        bed_type,
        wifi,
        room_service,
        room_details,
        amenities
    )
    VALUES (?, ?, ?, 'available', ?, ?, ?, ?, ?, ?, ?, ?)
");

        $stmt->bind_param(
          "ssdssssiiss",
          $roomCode,
          $roomName,
          $price,
          $imageName,
          $category,
          $description,
          $bedType,
          $wifi,
          $roomService,
          $roomDetails,
          $amenities
        );
        if ($stmt->execute()) {

          $message = "Room added successfully!";
          $messageType = "success";
        } else {

          // Remove uploaded image if database insertion fails
          unlink($imagePath);

          if ($stmt->errno === 1062) {
            $message = "This room code already exists.";
          } else {
            $message = "Unable to add room. Please try again.";
          }

          $messageType = "error";
        }

        $stmt->close();
      } else {

        $message = "Unable to upload the room image.";
        $messageType = "error";
      }
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title>Add Room | Starian Hotel Admin</title>

  <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/admin.css?v=<?php echo filemtime(__DIR__ . "/css/admin.css"); ?>">
</head>

<body>

  <div class="admin-shell">
    <input class="menu-checkbox" type="checkbox" id="admin-menu">
    <aside class="sidebar">
      <a class="brand" href="index.php"><img src="../img/starianlogo.png" alt=""><span class="brand-name">Starian <span>Hotel</span></span></a>
      <div class="admin-identity">
        <span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span>
        <span><strong><?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?></strong><small>Administrator</small></span>
      </div>
      <nav class="side-nav" aria-label="Admin navigation">
        <a href="index.php"><i class="fa-solid fa-house"></i>Dashboard</a>
        <a class="active" href="rooms.php" aria-current="page"><i class="fa-solid fa-bed"></i>Rooms</a>
        <a href="menu-orders.php"><i class="fa-solid fa-utensils"></i>Menu</a>
        <a href="recent-orders.php"><i class="fa-solid fa-clock-rotate-left"></i>Recent Orders</a>
        <a href="bookings.php"><i class="fa-regular fa-calendar-check"></i>Bookings</a>
        <a href="customers.php"><i class="fa-solid fa-users"></i>Customers</a>
        <a href="staff.php"><i class="fa-solid fa-user-group"></i>Staff</a>
        <a href="staff-conversations.php"><i class="fa-solid fa-comments"></i>Staff Conversations</a>
        <a href="former-staff.php"><i class="fa-solid fa-user-clock"></i>Former Staff</a>
                <a href="kitchen-stock-audit.php">
          <i class="fa-solid fa-clipboard-check"></i>
          Kitchen Stock Audit
        </a>
                <a href="kitchen-stock-investigations.php">
                  <i class="fa-solid fa-shield-halved"></i>
                  Stock Investigations
                </a>

<a href="reports.php"><i class="fa-solid fa-chart-column"></i>Reports</a>
       <a href="contact-messages.php"><i class="fa-regular fa-envelope"></i>Contact Messages</a>
      </nav>
      <p class="sidebar-motto">Better Service<span>Better Stays</span></p>
    </aside>
    <div class="workspace">
      <header class="topbar">
        <label class="menu-toggle" for="admin-menu" aria-label="Toggle admin menu"><i class="fa-solid fa-bars"></i></label>
        <span class="topbar-spacer"></span>
        <?php require __DIR__ . "/includes/notification-widget.php"; ?>
        <div class="top-admin">
          <span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span>
          <span><strong><?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?></strong><small>Administrator</small></span>
        </div>
        <form class="admin-logout-form" method="post" action="../logout.php">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8") ?>">
          <button class="logout-link" type="submit"><i class="fa-solid fa-right-from-bracket"></i>Log out</button>
        </form>
      </header>

      <main class="page-content">
        <div class="page-heading room-form-heading">
          <div>
            <h1>Add New Room</h1>
            <p>Add a room and its nightly rate to your hotel inventory.</p>
          </div>
          <a href="rooms.php" class="button-secondary">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            Back to Rooms
          </a>
        </div>

        <?php if ($message !== ""): ?>
          <div class="room-form-alert <?= htmlspecialchars($messageType, ENT_QUOTES, "UTF-8") ?>" role="status">
            <i class="fa-solid <?= $messageType === "success" ? "fa-circle-check" : "fa-circle-exclamation" ?>" aria-hidden="true"></i>
            <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
          </div>
        <?php endif; ?>

        <section class="panel room-form-panel">
          <div class="room-form-intro">
            <span class="room-form-icon"><i class="fa-solid fa-bed" aria-hidden="true"></i></span>
            <div>
              <h2>Room details</h2>
              <p>Fields marked with <span aria-hidden="true">*</span> are required.</p>
            </div>
          </div>

          <form class="room-form" method="POST" action="add-room.php" enctype="multipart/form-data">
            <div class="room-form-grid">
              <div class="room-form-field">
                <label for="room_code">Room code <span aria-hidden="true">*</span></label>
                <input
                  type="text"
                  id="room_code"
                  name="room_code"
                  placeholder="Example: RM001"
                  value="<?= htmlspecialchars($_POST["room_code"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                  autocomplete="off"
                  required>
                <small>A unique code used to identify this room.</small>
              </div>

              <div class="room-form-field">
                <label for="room_name">Room name <span aria-hidden="true">*</span></label>
                <input
                  type="text"
                  id="room_name"
                  name="room_name"
                  placeholder="Example: Deluxe Room"
                  value="<?= htmlspecialchars($_POST["room_name"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                  required>
                <small>Choose a clear name guests and staff will recognize.</small>
              </div>

              <div class="form-group">

                <label for="category">Room Category <span aria-hidden="true">*</span></label>

                <select name="category" id="category" required>

                  <option value="">Select Category</option>

                  <option value="standard" <?= ($_POST["category"] ?? "") === "standard" ? "selected" : "" ?>>Standard</option>
                  <option value="deluxe" <?= ($_POST["category"] ?? "") === "deluxe" ? "selected" : "" ?>>Deluxe</option>
                  <option value="executive" <?= ($_POST["category"] ?? "") === "executive" ? "selected" : "" ?>>Executive</option>
                  <option value="family" <?= ($_POST["category"] ?? "") === "family" ? "selected" : "" ?>>Family</option>

                </select>

              </div>
              <div class="form-group">

                <label for="description">Short Description <span aria-hidden="true">*</span></label>

                <textarea
                  name="description"
                  id="description"
                  rows="3"
                  placeholder="Describe the room briefly..."
                  required><?= htmlspecialchars($_POST["description"] ?? "", ENT_QUOTES, "UTF-8") ?></textarea>

              </div>
              <div class="form-group">

                <label for="bed_type">Bed Type <span aria-hidden="true">*</span></label>

                <input
                  type="text"
                  name="bed_type"
                  id="bed_type"
                  placeholder="Example: 1 Queen Bed"
                  value="<?= htmlspecialchars($_POST["bed_type"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                  required>

              </div>

              <div class="form-group">

                <label for="room_details">Room Details <span aria-hidden="true">*</span></label>

                <textarea
                  name="room_details"
                  id="room_details"
                  rows="4"
                  placeholder="Provide more information about the room..."
                  required><?= htmlspecialchars($_POST["room_details"] ?? "", ENT_QUOTES, "UTF-8") ?></textarea>

              </div>

              <div class="form-group">

                <label for="amenities">Room Amenities <span aria-hidden="true">*</span></label>

                <textarea
                  name="amenities"
                  id="amenities"
                  rows="3"
                  placeholder="Private bathroom, Television, Wardrobe..."
                  required><?= htmlspecialchars($_POST["amenities"] ?? "", ENT_QUOTES, "UTF-8") ?></textarea>

                <small>Separate each amenity using a comma.</small>

              </div>

              <div class="form-group">

                <label>Room Facilities</label>

                <div class="checkbox-group">
                  <label class="checkbox-item">
                    <input type="checkbox" name="wifi" value="1" <?= ($_SERVER["REQUEST_METHOD"] === "POST" ? isset($_POST["wifi"]) : true) ? "checked" : "" ?>>
                    <span>Free Wi-Fi</span>
                  </label>

                  <label class="checkbox-item">
                    <input type="checkbox" name="room_service" value="1" <?= ($_SERVER["REQUEST_METHOD"] === "POST" ? isset($_POST["room_service"]) : true) ? "checked" : "" ?>>
                    <span>Room Service</span>
                  </label>
                </div>

              </div>


              <div class="room-form-field">
                <label for="price_per_night">Price per night (KSh) <span aria-hidden="true">*</span></label>
                <div class="room-price-input">
                  <span>KSh</span>
                  <input
                    type="number"
                    id="price_per_night"
                    name="price_per_night"
                    min="0.01"
                    step="0.01"
                    placeholder="3,500.00"
                    value="<?= htmlspecialchars($_POST["price_per_night"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    required>
                </div>
                <small>Enter the room's rate for one night.</small>
              </div>

              <div class="room-form-field room-image-field">
                <label for="room_image">Room image <span aria-hidden="true">*</span></label>
                <input
                  type="file"
                  id="room_image"
                  name="room_image"
                  accept="image/jpeg,image/png,image/webp"
                  aria-describedby="room-image-help"
                  required>
                <small id="room-image-help">JPG, PNG or WEBP. Maximum file size: 5MB.</small>
              </div>
            </div>

            <div class="room-form-actions">
              <a href="rooms.php" class="button-secondary">Cancel</a>
              <button type="submit" class="button-primary">
                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                Add Room
              </button>
            </div>
          </form>
        </section>
      </main>
    </div>
  </div>

</body>

</html>