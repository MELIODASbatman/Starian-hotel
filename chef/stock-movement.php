<?php

// Protect the chef's page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Store active stock ingredients
$stockItems = [];

// Fetch active ingredients
$stockStmt = $conn->prepare("
    SELECT
        id,
        ingredient_name,
        quantity,
        unit
    FROM kitchen_stock
    WHERE is_active = 1
    ORDER BY ingredient_name ASC
");

if ($stockStmt) {

  if ($stockStmt->execute()) {

    $stockResult = $stockStmt->get_result();

    while ($item = $stockResult->fetch_assoc()) {
      $stockItems[] = $item;
    }
  } else {
    error_log("Unable to fetch stock items: " . $stockStmt->error);
  }

  $stockStmt->close();
} else {
  error_log("Unable to prepare stock query: " . $conn->error);
}

// Generate CSRF token
if (empty($_SESSION["chef_stock_movement_csrf_token"])) {
  $_SESSION["chef_stock_movement_csrf_token"] = bin2hex(random_bytes(32));
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>Stock Movement | Starian Hotel</title>

  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/chef.css?v=20261212-stock-movement-back">
</head>

<body>

  <div class="dashboard">

    <input class="menu-checkbox" type="checkbox" id="chef-menu">

    <!-- Topbar -->
    <header class="topbar">

      <a class="brand" href="index.php">
        <img src="../img/starianlogo.png" alt="">
        <span>Starian <strong>Hotel</strong></span>
      </a>

      <label class="menu-toggle" for="chef-menu">
        <i class="fa-solid fa-bars"></i>
      </label>

      <div class="topbar-actions">

        <?php require __DIR__ . "/includes/notification-widget.php"; ?>

        <button class="account-button" type="button">
          <span class="account-avatar">👨‍🍳</span>
          <span><?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?></span>
          <i class="fa-solid fa-chevron-down account-chevron"></i>
        </button>

      </div>

    </header>

    <!-- Sidebar -->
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

    <!-- Main Content -->
    <main class="main-content stock-movement-page">

      <div class="page-heading stock-movement-heading">

        <i class="fa-solid fa-arrow-right-arrow-left stock-movement-heading-icon" aria-hidden="true"></i>

        <div>
          <h1>Stock Movement</h1>
          <p>Record ingredients received or used in the kitchen.</p>
        </div>

        <a class="stock-movement-back-button" href="stock.php">
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
          Back to Stock
        </a>

      </div>

      <?php if (isset($_GET["success"]) && $_GET["success"] === "1"): ?>

        <div class="stock-success-message" role="status">
          <i class="fa-solid fa-circle-check"></i>
          Stock movement recorded successfully!
        </div>

      <?php elseif (isset($_GET["error"])): ?>

        <div class="stock-error-message" role="alert">

          <i class="fa-solid fa-triangle-exclamation"></i>

          <?php if ($_GET["error"] === "security"): ?>

            Security verification failed. Please refresh and try again.

          <?php elseif ($_GET["error"] === "quantity"): ?>

            Please enter a valid quantity greater than zero.

          <?php elseif ($_GET["error"] === "reason"): ?>

            Please provide a valid reason for this stock movement.

          <?php elseif ($_GET["error"] === "insufficient"): ?>

            Insufficient stock! You cannot record more ingredients than are available.

          <?php elseif ($_GET["error"] === "invalid"): ?>

            The selected ingredient is invalid or no longer active.

          <?php else: ?>

            Unable to record stock movement. Please try again.

          <?php endif; ?>

        </div>

      <?php endif; ?>

      <section class="panel stock-movement-panel" aria-label="Record stock movement">

        <div class="stock-movement-panel-heading">
          <h2>Record Stock Movement</h2>

          <p>
            Select an ingredient and record the quantity received
            or used.
          </p>
        </div>

        <form class="stock-movement-form" method="POST" action="record-stock-movement.php">

          <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["chef_stock_movement_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

          <!-- Transaction Type -->
          <div class="form-group">

            <label for="transaction_type">
              Transaction Type
            </label>

            <select id="transaction_type" name="transaction_type" required>

              <option value="">Select transaction type</option>

              <option value="stock_in">Stock In (Received)</option>

              <option value="stock_out">Stock Out (Used)</option>

            </select>

          </div>

          <!-- Ingredient -->
          <div class="form-group">

            <label for="stock_id">
              Select Ingredient
            </label>

            <select id="stock_id" name="stock_id" required>

              <option value="">Choose an ingredient</option>

              <?php foreach ($stockItems as $item): ?>

                <option value="<?php echo (int) $item["id"]; ?>">

                  <?php echo htmlspecialchars($item["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>

                  (Available:
                  <?php echo number_format((float) $item["quantity"], 2); ?>

                  <?php echo htmlspecialchars($item["unit"], ENT_QUOTES, "UTF-8"); ?>)

                </option>

              <?php endforeach; ?>

            </select>

          </div>

          <!-- Quantity -->
          <div class="form-group">

            <label for="quantity">
              Quantity
            </label>

            <input
              type="number"
              id="quantity"
              name="quantity"
              min="0.01"
              step="0.01"
              placeholder="Enter quantity"
              required>

          </div>

          <!-- Reason -->
          <div class="form-group stock-movement-reason">

            <label for="reason">
              Reason / Description
            </label>

            <textarea
              id="reason"
              name="reason"
              rows="4"
              maxlength="255"
              placeholder="E.g. Purchased new rice or used rice for lunch preparation"
              required></textarea>

          </div>

          <button type="submit" class="stock-add-button stock-movement-submit">

            <i class="fa-solid fa-floppy-disk"></i>

            Record Movement

          </button>

        </form>

      </section>

    </main>

  </div>

</body>

</html>