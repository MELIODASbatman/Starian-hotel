<?php

// Protect the page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Get the ingredient ID
$stockId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$stockId || $stockId < 1) {
  header("Location: stock.php");
  exit;
}

// Fetch the selected ingredient
$stockStmt = $conn->prepare("
    SELECT
        id,
        ingredient_name,
        category,
        quantity,
        unit,
        unit_cost,
        minimum_quantity,
        image
    FROM kitchen_stock
    WHERE id = ?
    LIMIT 1
");

if (!$stockStmt) {
  error_log("Unable to prepare stock update query: " . $conn->error);
  die("Unable to load this ingredient.");
}

$stockStmt->bind_param("i", $stockId);
$stockStmt->execute();

$stockResult = $stockStmt->get_result();
$stockItem = $stockResult->fetch_assoc();

$stockStmt->close();

// Return to stock page if ingredient does not exist
if (!$stockItem) {
  header("Location: stock.php");
  exit;
}

// Generate CSRF token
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

// Available categories
$categories = [
  "Meat",
  "Vegetables",
  "Dairy",
  "Dry Goods",
  "Cooking Supplies",
  "Fruits",
  "Other"
];

// Available units
$units = [
  "kg",
  "grams",
  "litres",
  "ml",
  "pieces",
  "packets",
  "bags",
  "bottles"
];

$currentImage = $stockItem["image"] ?? "";

?>

<!doctype html>
<html lang="en">

<head>

  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>Update Kitchen Stock | Starian Hotel</title>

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

        <strong>
          <?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?>
        </strong>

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

      <div class="page-heading stock-heading">

        <i class="fa-solid fa-pen-to-square stock-heading-icon"></i>

        <div>
          <h1>Update Kitchen Stock</h1>
          <p>Edit ingredient information and available quantities.</p>
        </div>

      </div>

      <section class="panel stock-form-panel">
        <?php if (isset($_GET["error"])): ?>

          <?php if ($_GET["error"] === "invalid"): ?>
            <div class="stock-error-message">
              <i class="fa-solid fa-circle-exclamation"></i>
              Please check your entries. Some information is invalid.
            </div>

          <?php elseif ($_GET["error"] === "image"): ?>
            <div class="stock-error-message">
              <i class="fa-solid fa-image"></i>
              The selected image is invalid.
            </div>

          <?php elseif ($_GET["error"] === "upload"): ?>
            <div class="stock-error-message">
              <i class="fa-solid fa-upload"></i>
              The image could not be uploaded. Check its format and size.
            </div>

          <?php elseif ($_GET["error"] === "save"): ?>
            <div class="stock-error-message">
              <i class="fa-solid fa-triangle-exclamation"></i>
              Unable to update the ingredient. Please try again.
            </div>
          <?php endif; ?>

        <?php endif; ?>

        <form
          method="post"
          action="update-stock-handler.php"
          enctype="multipart/form-data">

          <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["chef_stock_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

          <input
            type="hidden"
            name="stock_id"
            value="<?php echo (int) $stockItem["id"]; ?>">

          <div class="stock-form-grid">

            <div class="form-group">

              <label for="ingredient_name">Ingredient Name</label>

              <input
                type="text"
                id="ingredient_name"
                name="ingredient_name"
                maxlength="150"
                value="<?php echo htmlspecialchars($stockItem["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>"
                required>

            </div>

            <div class="form-group">

              <label for="category">Category</label>

              <select id="category" name="category" required>

                <?php foreach ($categories as $category): ?>

                  <option
                    value="<?php echo htmlspecialchars($category, ENT_QUOTES, "UTF-8"); ?>"
                    <?php echo $stockItem["category"] === $category ? "selected" : ""; ?>>

                    <?php echo htmlspecialchars($category, ENT_QUOTES, "UTF-8"); ?>

                  </option>

                <?php endforeach; ?>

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
                value="<?php echo htmlspecialchars((string) $stockItem["quantity"], ENT_QUOTES, "UTF-8"); ?>"
                required>

            </div>

            <div class="form-group">

              <label for="unit">Measurement Unit</label>

              <select id="unit" name="unit" required>

                <?php foreach ($units as $unit): ?>

                  <option
                    value="<?php echo htmlspecialchars($unit, ENT_QUOTES, "UTF-8"); ?>"
                    <?php echo $stockItem["unit"] === $unit ? "selected" : ""; ?>>

                    <?php echo htmlspecialchars($unit, ENT_QUOTES, "UTF-8"); ?>

                  </option>

                <?php endforeach; ?>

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
                value="<?php echo htmlspecialchars((string) $stockItem["unit_cost"], ENT_QUOTES, "UTF-8"); ?>"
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
                value="<?php echo htmlspecialchars((string) $stockItem["minimum_quantity"], ENT_QUOTES, "UTF-8"); ?>"
                required>

            </div>

            <div class="form-group">

              <label for="image">Choose Another Existing Image</label>

              <select id="image" name="image">

                <option value="">Keep current image</option>

                <?php foreach ($stockImages as $filename => $label): ?>

                  <option value="<?php echo htmlspecialchars($filename, ENT_QUOTES, "UTF-8"); ?>">
                    <?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?>
                  </option>

                <?php endforeach; ?>

              </select>

            </div>

            <div class="form-group">

              <label>Current Ingredient Image</label>

              <?php if (
                $currentImage !== "" &&
                is_file(__DIR__ . "/../img/stock/" . basename($currentImage))
              ): ?>

                <img
                  src="../img/stock/<?php echo rawurlencode(basename($currentImage)); ?>"
                  alt="Current ingredient image"
                  class="stock-image">

              <?php else: ?>

                <span class="stock-image stock-image-placeholder">
                  <i class="fa-solid fa-box"></i>
                </span>

              <?php endif; ?>

            </div>

            <div class="form-group">

              <label for="custom_image">Or Upload a New Image</label>

              <input
                type="file"
                id="custom_image"
                name="custom_image"
                accept="image/jpeg,image/png,image/webp">

              <small>
                JPG, PNG or WebP. Maximum size: 2 MB.
                Leave empty to keep the current image.
              </small>

            </div>

          </div>

          <div class="stock-form-actions">

            <a href="stock.php" class="stock-cancel-button">
              Cancel
            </a>

            <button type="submit" class="stock-add-button">
              <i class="fa-solid fa-floppy-disk"></i>
              Save Changes
            </button>

          </div>

        </form>

      </section>

    </main>

  </div>

</body>

</html>