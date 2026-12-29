<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

$categories = require __DIR__ . "/../php/menu_categories.php";
$adminName = $_SESSION["fullname"] ?? "Administrator";
$message = "";
$messageType = "";

$id = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
  http_response_code(400);
  exit("Invalid menu item ID.");
}

$stmt = $conn->prepare("
    SELECT id, food_name, description, category, price, image, is_available
    FROM food_menu
    WHERE id = ? AND is_archived = 0
    LIMIT 1
");

if (!$stmt) {
  error_log("Unable to prepare menu item lookup: " . $conn->error);
  http_response_code(500);
  exit("Unable to load this menu item right now.");
}

if (
  !$stmt->bind_param("i", $id) ||
  !$stmt->execute()
) {
  error_log("Unable to load menu item: " . $stmt->error);
  $stmt->close();
  http_response_code(500);
  exit("Unable to load this menu item right now.");
}

$result = $stmt->get_result();
$item = $result->fetch_assoc();

$stmt->close();

if (!$item) {
  http_response_code(404);
  exit("Menu item not found.");
}

$formValues = [];
$flash = $_SESSION["menu_item_form_flash"] ?? null;
unset($_SESSION["menu_item_form_flash"]);

if (is_array($flash) && (int) ($flash["id"] ?? 0) === $id) {
  $message = is_string($flash["message"] ?? null) ? $flash["message"] : "";
  $messageType = "error";
  $formValues = is_array($flash["values"] ?? null) ? $flash["values"] : [];
} elseif (isset($_GET["updated"]) && $_GET["updated"] === "1") {
  $message = "Menu item updated successfully!";
  $messageType = "success";
}

if (empty($_SESSION["menu_item_csrf_token"])) {
  $_SESSION["menu_item_csrf_token"] = bin2hex(random_bytes(32));
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title>Edit Menu Item | Starian Hotel Admin</title>

  <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/admin.css?v=<?php echo filemtime(__DIR__ . "/css/admin.css"); ?>">
</head>

<body>

  <div class="admin-shell">

    <input class="menu-checkbox" type="checkbox" id="admin-menu">

    <aside class="sidebar">

      <a class="brand" href="index.php">
        <img src="../img/starianlogo.png" alt="">
        <span class="brand-name">Starian <span>Hotel</span></span>
      </a>

      <div class="admin-identity">
        <span class="admin-avatar">
          <i class="fa-solid fa-user-shield"></i>
        </span>

        <span>
          <strong><?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?></strong>
          <small>Administrator</small>
        </span>
      </div>

      <nav class="side-nav" aria-label="Admin navigation">

        <a href="index.php">
          <i class="fa-solid fa-house"></i>Dashboard
        </a>

        <a href="rooms.php">
          <i class="fa-solid fa-bed"></i>Rooms
        </a>

        <a class="active" href="menu-orders.php" aria-current="page">
          <i class="fa-solid fa-utensils"></i>Menu
        </a>
        <a href="recent-orders.php"><i class="fa-solid fa-clock-rotate-left"></i>Recent Orders</a>

        <a href="bookings.php">
          <i class="fa-regular fa-calendar-check"></i>Bookings
        </a>

        <a href="customers.php">
          <i class="fa-solid fa-users"></i>Customers
        </a>

        <a href="staff.php">
          <i class="fa-solid fa-user-group"></i>Staff
        </a>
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

        <a href="reports.php">
          <i class="fa-solid fa-chart-column"></i>Reports
        </a>
        <a href="contact-messages.php">
          <i class="fa-regular fa-envelope"></i>Contact Messages
        </a>

      </nav>

      <p class="sidebar-motto">
        Better Service<span>Better Stays</span>
      </p>

    </aside>

    <div class="workspace">

      <header class="topbar">

        <label class="menu-toggle" for="admin-menu"
          aria-label="Toggle admin menu">
          <i class="fa-solid fa-bars"></i>
        </label>

        <span class="topbar-spacer"></span>

        <?php require __DIR__ . "/includes/notification-widget.php"; ?>

        <div class="top-admin">
          <span class="admin-avatar">
            <i class="fa-solid fa-user-shield"></i>
          </span>

          <span>
            <strong><?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?></strong>
            <small>Administrator</small>
          </span>
        </div>

        <form class="admin-logout-form" method="post" action="../logout.php">
          <input type="hidden" name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["profile_csrf_token"] ?? "", ENT_QUOTES, "UTF-8") ?>">

          <button class="logout-link" type="submit">
            <i class="fa-solid fa-right-from-bracket"></i>
            Log out
          </button>
        </form>

      </header>

      <main class="page-content">

        <div class="page-heading room-form-heading">

          <div>
            <h1>Edit Menu Item</h1>
            <p>Update the details of this food or drink.</p>
          </div>

          <a href="menu-orders.php" class="button-secondary">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            Back to Menu
          </a>

        </div>

        <?php if ($message !== ""): ?>

          <div class="room-form-alert <?= htmlspecialchars($messageType, ENT_QUOTES, "UTF-8") ?>"
            role="status">

            <i class="fa-solid <?= $messageType === "success"
                                  ? "fa-circle-check"
                                  : "fa-circle-exclamation" ?>"
              aria-hidden="true"></i>

            <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>

          </div>

        <?php endif; ?>

        <section class="panel room-form-panel">

          <div class="room-form-intro">

            <span class="room-form-icon">
              <i class="fa-solid fa-utensils" aria-hidden="true"></i>
            </span>

            <div>
              <h2>Food details</h2>
              <p>Fields marked with * are required.</p>
            </div>

          </div>

          <form class="room-form"
            method="POST"
            action="save-menu-item.php"
            enctype="multipart/form-data">

            <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
            <input
              type="hidden"
              name="csrf_token"
              value="<?php echo htmlspecialchars($_SESSION["menu_item_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

            <div class="room-form-grid">

              <div class="room-form-field">

                <label for="food_name">
                  Food name *
                </label>

                <input
                  type="text"
                  id="food_name"
                  name="food_name"
                  placeholder="Example: Grilled Chicken"
                  value="<?= htmlspecialchars($formValues["food_name"] ?? $item["food_name"], ENT_QUOTES, "UTF-8") ?>"
                  required>

                <small>Enter the name of the food or drink.</small>

              </div>

              <div class="room-form-field">

                <label for="category">
                  Category *
                </label>

                <select
                  id="category"
                  name="category"
                  required>
                  <option value="" disabled
                    <?= empty($formValues["category"] ?? $item["category"]) ? "selected" : "" ?>>
                    Select a category
                  </option>
                  <?php foreach ($categories as $option): ?>
                    <option value="<?= htmlspecialchars($option, ENT_QUOTES, "UTF-8") ?>"
                      <?= ($formValues["category"] ?? $item["category"]) === $option ? "selected" : "" ?>>
                      <?= htmlspecialchars($option, ENT_QUOTES, "UTF-8") ?>
                    </option>
                  <?php endforeach; ?>
                </select>

                <small>Choose the menu section where this item should appear.</small>

              </div>

              <div class="form-group">

                <label for="description">
                  Food description *
                </label>

                <textarea
                  name="description"
                  id="description"
                  rows="4"
                  placeholder="Describe the food or drink..."
                  required><?= htmlspecialchars($formValues["description"] ?? $item["description"], ENT_QUOTES, "UTF-8") ?></textarea>

              </div>

              <div class="room-form-field">

                <label for="price">
                  Price (KSh) *
                </label>

                <div class="room-price-input">
                  <span>KSh</span>

                  <input
                    type="number"
                    id="price"
                    name="price"
                    min="0.01"
                    step="0.01"
                    placeholder="450.00"
                    value="<?= htmlspecialchars($formValues["price"] ?? $item["price"], ENT_QUOTES, "UTF-8") ?>"
                    required>
                </div>

                <small>Enter the selling price of the item.</small>

              </div>

              <div class="room-form-field">

                <label for="is_available">
                  Availability *
                </label>

                <select id="is_available" name="is_available" required>

                  <option value="1"
                    <?= (string) ($formValues["is_available"] ?? $item["is_available"] ?? "1") === "1" ? "selected" : "" ?>>
                    Available
                  </option>

                  <option value="0"
                    <?= (string) ($formValues["is_available"] ?? $item["is_available"] ?? "1") === "0" ? "selected" : "" ?>>
                    Unavailable
                  </option>

                </select>

                <small>Choose whether customers can order this item.</small>

              </div>

              <div class="room-form-field room-image-field">

                <label for="food_image">
                  Replace food image (optional)
                </label>

                <div>
                  <?php if (!empty($item["image"])): ?>

                    <img
                      src="../img/<?= htmlspecialchars(basename((string) $item["image"]), ENT_QUOTES, "UTF-8") ?>"
                      alt="<?= htmlspecialchars($item["food_name"], ENT_QUOTES, "UTF-8") ?>"
                      style="width: 150px; height: 110px; object-fit: cover; border-radius: 8px;">

                  <?php else: ?>

                    <p>No image uploaded for this food item.</p>

                  <?php endif; ?>
                </div>

                <input
                  type="file"
                  id="food_image"
                  name="food_image"
                  accept="image/jpeg,image/png,image/webp">

                <small>
                  Leave empty to keep the current image. JPG, PNG or WEBP.
                  Maximum file size: 5MB.
                </small>

              </div>

            </div>

            <div class="room-form-actions">

              <a href="menu-orders.php" class="button-secondary">
                Cancel
              </a>

              <button type="submit" class="button-primary">
                <i class="fa-solid fa-save" aria-hidden="true"></i>
                Update Menu Item
              </button>

            </div>

          </form>

        </section>

      </main>

    </div>

  </div>

</body>

</html>