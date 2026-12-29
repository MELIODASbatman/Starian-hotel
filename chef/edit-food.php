<?php

// Protect the page - only active chefs can access it
require_once __DIR__ . "/includes/auth.php";

// Get the food ID from the URL
$foodId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$foodId || $foodId <= 0) {
  header("Location: menu.php");
  exit;
}

// Fetch the selected food item
$stmt = $conn->prepare("
    SELECT
        id,
        food_name,
        description,
        category,
        price,
        image,
        is_available
    FROM food_menu
    WHERE id = ? AND is_archived = 0
    LIMIT 1
");

if (!$stmt) {
  error_log("Unable to prepare chef food edit query: " . $conn->error);
  http_response_code(500);
  exit("Unable to load the food item right now.");
}

if (!$stmt->bind_param("i", $foodId) || !$stmt->execute()) {
  error_log("Unable to load chef food item: " . $stmt->error);
  $stmt->close();
  http_response_code(500);
  exit("Unable to load the food item right now.");
}
$result = $stmt->get_result();
$food = $result->fetch_assoc();

$stmt->close();

// Check whether the food item exists
if (!$food) {
  header("Location: menu.php");
  exit;
}

// Load the food categories
$categories = require __DIR__ . "/../php/menu_categories.php";

// Generate a CSRF token
if (empty($_SESSION["chef_csrf_token"])) {
  $_SESSION["chef_csrf_token"] = bin2hex(random_bytes(32));
}

$currentImage = rawurldecode(basename((string) $food["image"]));
$currentImagePath = "../img/" . rawurlencode($currentImage);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Edit Food | Starian Hotel</title>

  <link rel="stylesheet" href="css/chef.css?v=20261205-secure-logout">
  <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>
  <div class="dashboard">
    <input class="menu-checkbox" type="checkbox" id="chef-menu">

    <header class="topbar">
      <a class="brand" href="index.php" aria-label="Starian Hotel home">
        <img src="../img/starianlogo.png" alt="">
        <span>Starian <strong>Hotel</strong></span>
      </a>
      <label class="menu-toggle" for="chef-menu" aria-label="Toggle navigation">
        <i class="fa-solid fa-bars"></i>
      </label>
      <div class="topbar-actions">
        <?php require __DIR__ . "/includes/notification-widget.php"; ?>
        <button class="account-button" type="button">
          <span class="account-avatar" aria-hidden="true">👨‍🍳</span>
          <span><?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?></span>
        </button>
        <form class="chef-logout-form" method="post" action="../logout.php">
          <input type="hidden" name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
          <button class="logout-button" type="submit">
            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Logout
          </button>
        </form>
      </div>
    </header>

    <aside class="sidebar">
      <div class="chef-profile">
        <span class="chef-avatar" aria-hidden="true">👨‍🍳</span>
        <strong><?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?></strong>
        <span>Chef</span>
      </div>
      <nav class="side-nav" aria-label="Chef navigation">
        <a href="index.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
        <a href="orders.php"><i class="fa-solid fa-utensils"></i><span>Orders</span></a>
        <a href="stock.php"><i class="fa-solid fa-cube"></i><span>Stock</span></a>
        <a class="active" href="menu.php" aria-current="page">
          <i class="fa-solid fa-bell-concierge"></i><span>Menu</span>
        </a>
        <a href="messages.php"><i class="fa-solid fa-envelope"></i><span>Messages</span></a>
      </nav>
      <p class="sidebar-motto">Good Food<br>Great Stay<span>Better Moments</span></p>
    </aside>

    <main class="main-content chef-menu-page">
      <div class="chef-menu-heading">
        <div class="chef-menu-title">
          <i class="fa-solid fa-pen" aria-hidden="true"></i>
          <div>
            <h1>Edit Food</h1>
            <p>Update food menu details</p>
          </div>
        </div>
        <a href="menu.php" class="add-food-button">
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Menu
        </a>
      </div>

      <form class="chef-food-form"
        action="update-food.php"
        method="POST"
        enctype="multipart/form-data">
        <input
          type="hidden"
          name="csrf_token"
          value="<?php echo htmlspecialchars($_SESSION['chef_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="food_id" value="<?php echo (int) $food['id']; ?>">

        <div class="chef-food-form-field">
          <label for="food_name">Food name <span aria-hidden="true">*</span></label>
          <input
            type="text"
            id="food_name"
            name="food_name"
            value="<?php echo htmlspecialchars($food['food_name'], ENT_QUOTES, 'UTF-8'); ?>"
            required>
        </div>

        <div class="chef-food-form-field">
          <label for="category">Category <span aria-hidden="true">*</span></label>
          <select id="category" name="category" required>
            <?php foreach ($categories as $category): ?>
              <option
                value="<?php echo htmlspecialchars($category, ENT_QUOTES, 'UTF-8'); ?>"
                <?php echo $food['category'] === $category ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($category, ENT_QUOTES, 'UTF-8'); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="chef-food-form-field chef-food-form-wide">
          <label for="description">Description <span aria-hidden="true">*</span></label>
          <textarea id="description" name="description" rows="4" required><?php echo htmlspecialchars($food['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
        </div>

        <div class="chef-food-form-field">
          <label for="price">Price <span aria-hidden="true">*</span></label>
          <div class="chef-food-price-input">
            <span aria-hidden="true">KSh</span>
            <input
              type="number"
              id="price"
              name="price"
              min="0.01"
              step="0.01"
              value="<?php echo htmlspecialchars((string) $food['price'], ENT_QUOTES, 'UTF-8'); ?>"
              required>
          </div>
        </div>

        <div class="chef-food-form-field">
          <label for="is_available">Availability <span aria-hidden="true">*</span></label>
          <select id="is_available" name="is_available" required>
            <option value="1" <?php echo (int) $food['is_available'] === 1 ? 'selected' : ''; ?>>Available</option>
            <option value="0" <?php echo (int) $food['is_available'] === 0 ? 'selected' : ''; ?>>Unavailable</option>
          </select>
        </div>

        <div class="chef-food-form-field">
          <label for="current-image">Current food image</label>
          <img
            class="chef-current-food-image"
            id="current-image"
            src="<?php echo htmlspecialchars($currentImagePath, ENT_QUOTES, 'UTF-8'); ?>"
            alt="<?php echo htmlspecialchars($food['food_name'], ENT_QUOTES, 'UTF-8'); ?>">
        </div>

        <div class="chef-food-form-field">
          <label for="image">Change image</label>
          <input
            type="file"
            id="image"
            name="image"
            accept="image/jpeg,image/png,image/webp">
          <small>Optional. JPG, PNG, or WEBP; maximum 5 MB.</small>
        </div>

        <div class="chef-food-form-actions">
          <button type="submit" class="chef-form-submit">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Update food
          </button>
          <a href="menu.php" class="chef-form-cancel">Cancel</a>
        </div>
      </form>
    </main>
  </div>
</body>

</html>