<?php

// Protect the page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Generate a CSRF token
if (empty($_SESSION["chef_stock_csrf_token"])) {
  $_SESSION["chef_stock_csrf_token"] = bin2hex(random_bytes(32));
}

// Available stock images
$stockImages = [
  "chicken.jpg" => "Chicken",
  "beef.jpg" => "Beef",
  "tomatoes.jpg" => "Tomatoes",
  "cooking-oil.jpg" => "Cooking Oil",
  "rice.jpg" => "Rice",
  "onions.jpg" => "Onions",
  "potatoes.jpg" => "Potatoes",
  "milk.jpg" => "Milk"
];

?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>Add Kitchen Stock | Starian Hotel</title>

  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/chef.css">
</head>

<body>

  <div class="dashboard">

    <header class="topbar">

      <a class="brand" href="index.php">
        <img src="../img/starianlogo.png" alt="">
        <span>Starian <strong>Hotel</strong></span>
      </a>

      <div class="topbar-actions">
        <?php require __DIR__ . "/includes/notification-widget.php"; ?>
      </div>

    </header>

    <aside class="sidebar">

      <div class="chef-profile">
        <span class="chef-avatar">👨‍🍳</span>
        <strong><?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?></strong>
        <span>Chef</span>
      </div>

      <nav class="side-nav">

        <a href="index.php">
          <i class="fa-solid fa-house"></i>
          <span>Dashboard</span>
        </a>

        <a href="orders.php">
          <i class="fa-solid fa-utensils"></i>
          <span>Orders</span>
        </a>

        <a class="active" href="stock.php">
          <i class="fa-solid fa-cube"></i>
          <span>Stock</span>
        </a>

        <a href="menu.php">
          <i class="fa-solid fa-bell-concierge"></i>
          <span>Menu</span>
        </a>

        <a href="messages.php">
          <i class="fa-solid fa-envelope"></i>
          <span>Messages</span>
        </a>

      </nav>

      <p class="sidebar-motto">
        Good Food<br>
        Great Stay
        <span>Better Moments</span>
      </p>

    </aside>

    <main class="main-content stock-page">
      <?php if (isset($_GET["error"])): ?>

        <div class="stock-error-message" role="alert" aria-live="assertive">

          <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>

          <?php if ($_GET["error"] === "invalid"): ?>

            Please check your entries. Some information is missing or invalid.

          <?php elseif ($_GET["error"] === "image"): ?>

            The selected image could not be found. Please check your stock images folder.

          <?php elseif ($_GET["error"] === "save"): ?>

            Unable to save the ingredient. Please try again.

          <?php elseif ($_GET["error"] === "upload"): ?>

            Image upload failed. Ensure the image is JPG, PNG or WebP and does not exceed 2 MB.

          <?php else: ?>

            Something went wrong. Please try again.

          <?php endif; ?>

        </div>

      <?php endif; ?>

      <div class="page-heading stock-heading">

        <i class="fa-solid fa-plus stock-heading-icon"></i>

        <div>
          <h1>Add Kitchen Stock</h1>
          <p>Register a new ingredient in your kitchen inventory.</p>
        </div>

        <a class="stock-back-button" href="stock.php">
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
          Back to Stock
        </a>

      </div>

      <section class="panel stock-form-panel">

        <form method="post" action="save-stock.php" enctype="multipart/form-data">

          <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["chef_stock_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

          <div class="stock-form-grid">

            <div class="form-group">
              <label for="ingredient_name">Ingredient Name</label>

              <input
                type="text"
                id="ingredient_name"
                name="ingredient_name"
                maxlength="150"
                placeholder="e.g. Fresh Fish"
                required>
            </div>

            <div class="form-group">
              <label for="category">Category</label>

              <select id="category" name="category" required>
                <option value="">Select category</option>
                <option value="Meat">Meat</option>
                <option value="Vegetables">Vegetables</option>
                <option value="Dairy">Dairy</option>
                <option value="Dry Goods">Dry Goods</option>
                <option value="Cooking Supplies">Cooking Supplies</option>
                <option value="Fruits">Fruits</option>
                <option value="Other">Other</option>
              </select>
            </div>

            <div class="form-group">
              <label for="quantity">Current Quantity</label>

              <input
                type="number"
                id="quantity"
                name="quantity"
                min="0"
                step="0.01"
                placeholder="e.g. 10"
                required>
            </div>

            <div class="form-group">
              <label for="unit">Measurement Unit</label>

              <select id="unit" name="unit" required>
                <option value="">Select unit</option>
                <option value="kg">Kilograms (kg)</option>
                <option value="grams">Grams</option>
                <option value="litres">Litres</option>
                <option value="ml">Millilitres (ml)</option>
                <option value="pieces">Pieces</option>
                <option value="packets">Packets</option>
                <option value="bags">Bags</option>
                <option value="bottles">Bottles</option>
              </select>
            </div>

            <div class="form-group">
              <label for="unit_cost">Unit Cost (KSh)</label>

              <input
                type="number"
                id="unit_cost"
                name="unit_cost"
                min="0"
                step="0.01"
                placeholder="e.g. 150.00"
                required>

              <small>Enter the purchase cost of one measurement unit.</small>
            </div>

            <div class="form-group">
              <label for="minimum_quantity">Minimum Stock Level</label>

              <input
                type="number"
                id="minimum_quantity"
                name="minimum_quantity"
                min="0"
                step="0.01"
                placeholder="e.g. 5"
                required>
            </div>

            <div class="form-group">

              <label for="image">Choose Existing Image</label>

              <select id="image" name="image">

                <option value="">No image selected</option>

                <?php foreach ($stockImages as $filename => $label): ?>

                  <option value="<?php echo htmlspecialchars($filename, ENT_QUOTES, "UTF-8"); ?>">
                    <?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?>
                  </option>

                <?php endforeach; ?>

              </select>

            </div>

            <div class="form-group">

              <label for="custom_image">Or Upload Your Own Image</label>

              <input
                type="file"
                id="custom_image"
                name="custom_image"
                accept="image/jpeg,image/png,image/webp">

              <small>Accepted formats: JPG, PNG and WebP. Maximum size: 2 MB.</small>

            </div>

          </div>

          <div class="stock-form-actions">

            <a href="stock.php" class="stock-cancel-button">
              Cancel
            </a>

            <button type="submit" class="stock-add-button">
              <i class="fa-solid fa-floppy-disk"></i>
              Save Ingredient
            </button>

          </div>

        </form>

      </section>

    </main>

  </div>

</body>

</html>