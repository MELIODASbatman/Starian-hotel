<?php

// Protect the chef's stock page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Generate a CSRF token for stock actions
if (empty($_SESSION["chef_stock_csrf_token"])) {
  $_SESSION["chef_stock_csrf_token"] = bin2hex(random_bytes(32));
}

// Fetch all kitchen stock records
$stockItems = [];

$stockStmt = $conn->prepare("
    SELECT
        id,
        ingredient_name,
        category,
        quantity,
        unit,
        minimum_quantity,
        image,
        is_active
    FROM kitchen_stock
    ORDER BY is_active DESC, category ASC, ingredient_name ASC
");

if ($stockStmt) {

  if ($stockStmt->execute()) {

    $stockResult = $stockStmt->get_result();

    while ($item = $stockResult->fetch_assoc()) {
      $stockItems[] = $item;
    }
  } else {
    error_log("Unable to fetch kitchen stock: " . $stockStmt->error);
  }

  $stockStmt->close();
} else {
  error_log("Unable to prepare kitchen stock query: " . $conn->error);
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta
    name="description"
    content="Starian Hotel chef kitchen stock." />
  <title>Kitchen Stock | Starian Hotel</title>
  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <link rel="stylesheet" href="css/chef.css?v=20261211-stock-restore" />
</head>

<body>
  <div class="dashboard">
    <input class="menu-checkbox" type="checkbox" id="chef-menu" />

    <header class="topbar">
      <a class="brand" href="index.php" aria-label="Starian Hotel home">
        <img src="../img/starianlogo.png" alt="" />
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
        <a href="index.php">
          <i class="fa-solid fa-house"></i><span>Dashboard</span>
        </a>
        <a href="orders.php">
          <i class="fa-solid fa-utensils"></i><span>Orders</span>
        </a>
        <a class="active" href="stock.php" aria-current="page">
          <i class="fa-solid fa-cube"></i><span>Stock</span>
        </a>
        <a href="menu.php"><i class="fa-solid fa-bell-concierge"></i><span>Menu</span></a>
        <a href="messages.php"><i class="fa-solid fa-envelope"></i><span>Messages</span></a>
      </nav>
      <p class="sidebar-motto">Good Food<br />Great Stay<span>Better Moments</span></p>
    </aside>

    <main class="main-content stock-page">
      <div class="page-heading stock-heading">
        <i class="fa-solid fa-cube stock-heading-icon" aria-hidden="true"></i>
        <div>
          <h1>Kitchen Stock</h1>
          <p>Check and update stock</p>
        </div>
      </div>

      <?php if (isset($_GET["added"]) && $_GET["added"] === "1"): ?>

        <div class="stock-success-message">
          <i class="fa-solid fa-circle-check"></i>
          <span>New ingredient added successfully!</span>
        </div>

      <?php elseif (isset($_GET["updated"]) && $_GET["updated"] === "1"): ?>

        <div class="stock-success-message">
          <i class="fa-solid fa-circle-check"></i>
          <span>Ingredient updated successfully!</span>
        </div>

      <?php elseif (isset($_GET["deleted"]) && $_GET["deleted"] === "1"): ?>

        <div class="stock-success-message">
          <i class="fa-solid fa-circle-check"></i>
          <span>Ingredient archived. It remains in the list and can be restored.</span>
        </div>

      <?php elseif (isset($_GET["restored"]) && $_GET["restored"] === "1"): ?>

        <div class="stock-success-message">
          <i class="fa-solid fa-circle-check"></i>
          <span>Ingredient restored to active stock successfully!</span>
        </div>

      <?php elseif (isset($_GET["error"])): ?>

        <div class="stock-error-message">
          <i class="fa-solid fa-triangle-exclamation"></i>

          <?php if ($_GET["error"] === "security"): ?>
            Your security token is invalid. Please try again.

          <?php elseif ($_GET["error"] === "invalid"): ?>
            Invalid ingredient selected.

          <?php elseif ($_GET["error"] === "restore"): ?>
            Unable to restore the ingredient. Please try again.

          <?php else: ?>
            Unable to remove the ingredient. Please try again.
          <?php endif; ?>

        </div>

      <?php endif; ?>

      <section class="panel stock-page-panel" aria-label="Kitchen stock">

        <div class="stock-toolbar">
          <div>
            <h2>Kitchen Ingredients</h2>
            <p>Manage active and archived ingredients.</p>
          </div>

          <div class="stock-toolbar-actions">

            <a href="stock-movement.php" class="stock-add-button">
              <i class="fa-solid fa-arrow-right-arrow-left"></i>
              Record Movement
            </a>

            <a href="stock-history.php" class="stock-add-button">
              <i class="fa-solid fa-clock-rotate-left"></i>
              Stock History
            </a>

            <a href="add-stock.php" class="stock-add-button">
              <i class="fa-solid fa-plus"></i>
              Add Stock
            </a>

            <a href="stock-reports.php" class="stock-add-button">
              <i class="fa-solid fa-chart-pie"></i>
              Stock Reports
            </a>

          </div>
        </div>

        <div class="table-scroll">
          <table class="stock-page-table">
            <thead>
              <tr>
                <th scope="col" colspan="2">Ingredient</th>
                <th scope="col">Quantity</th>
                <th scope="col">Status</th>
                <th scope="col">Action</th>
              </tr>
            </thead>
            <tbody>

              <?php if (!empty($stockItems)): ?>

                <?php foreach ($stockItems as $item): ?>

                  <?php
                  $quantity = (float) $item["quantity"];
                  $minimumQuantity = (float) $item["minimum_quantity"];
                  $isActive = (int) $item["is_active"] === 1;

                  $stockStatus = $quantity <= $minimumQuantity ? "low" : "ok";

                  $imageName = basename($item["image"] ?? "");
                  $imagePath = "../img/stock/" . $imageName;
                  ?>

                  <tr>

                    <td class="stock-image-cell">

                      <?php if ($imageName !== "" && file_exists(__DIR__ . "/../img/stock/" . $imageName)): ?>

                        <img
                          class="stock-image"
                          src="<?php echo htmlspecialchars($imagePath, ENT_QUOTES, "UTF-8"); ?>"
                          alt="<?php echo htmlspecialchars($item["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>">

                      <?php else: ?>

                        <span class="stock-image stock-image-placeholder">
                          <i class="fa-solid fa-box"></i>
                        </span>

                      <?php endif; ?>

                    </td>

                    <th scope="row">
                      <?php echo htmlspecialchars($item["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>
                    </th>

                    <td>
                      <?php echo number_format($quantity, 2); ?>
                      <?php echo htmlspecialchars($item["unit"], ENT_QUOTES, "UTF-8"); ?>
                    </td>

                    <td>

                      <?php if (!$isActive): ?>

                        <span class="status status-archived">Archived</span>

                      <?php elseif ($stockStatus === "low"): ?>

                        <span class="status status-low">Low Stock</span>

                      <?php else: ?>

                        <span class="status status-ok">OK</span>

                      <?php endif; ?>

                    </td>

                    <td class="stock-action-buttons">

                      <?php if ($isActive): ?>

                        <a
                          href="update-stock.php?id=<?php echo (int) $item['id']; ?>"
                          class="stock-update-button">

                          <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                          Update

                        </a>

                        <form
                          method="POST"
                          action="delete-stock.php"
                          onsubmit="return confirm('Archive this ingredient? You can restore it later.');">

                          <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION['chef_stock_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                          <input
                            type="hidden"
                            name="stock_id"
                            value="<?php echo (int) $item['id']; ?>">

                          <button type="submit" class="stock-delete-button">
                            <i class="fa-solid fa-box-archive" aria-hidden="true"></i>
                            Archive
                          </button>

                        </form>

                      <?php else: ?>

                        <form method="POST" action="restore-stock.php">
                          <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION['chef_stock_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                          <input
                            type="hidden"
                            name="stock_id"
                            value="<?php echo (int) $item['id']; ?>">
                          <button type="submit" class="stock-restore-button">
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                            Restore
                          </button>
                        </form>

                      <?php endif; ?>

                    </td>

                  </tr>

                <?php endforeach; ?>

              <?php else: ?>

                <tr>
                  <td colspan="5">No kitchen stock items found.</td>
                </tr>

              <?php endif; ?>

            </tbody>
          </table>
        </div>
      </section>
    </main>
  </div>
  <script>
    document.querySelectorAll(".success-message, .stock-success-message").forEach((message) => {
      window.setTimeout(() => {
        message.classList.add("success-message-dismissed");
        window.setTimeout(() => message.remove(), 350);
      }, 5000);
    });
  </script>
</body>

</html>