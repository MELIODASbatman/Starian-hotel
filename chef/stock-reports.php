<?php

// Protect the chef's reports page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Store stock report statistics
$totalIngredients = 0;
$lowStockItems = 0;
$totalStockIn = 0;
$totalStockOut = 0;

// Count active ingredients
$ingredientStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM kitchen_stock
    WHERE is_active = 1
");

if ($ingredientStmt && $ingredientStmt->execute()) {
  $ingredientResult = $ingredientStmt->get_result();
  $ingredientData = $ingredientResult->fetch_assoc();

  $totalIngredients = (int) $ingredientData["total"];
}

if ($ingredientStmt) {
  $ingredientStmt->close();
}

// Count ingredients that have reached or fallen below minimum stock
$lowStockStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM kitchen_stock
    WHERE is_active = 1
    AND quantity <= minimum_quantity
");

if ($lowStockStmt && $lowStockStmt->execute()) {
  $lowStockResult = $lowStockStmt->get_result();
  $lowStockData = $lowStockResult->fetch_assoc();

  $lowStockItems = (int) $lowStockData["total"];
}

if ($lowStockStmt) {
  $lowStockStmt->close();
}

// Count Stock In transactions
$stockInStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM kitchen_stock_transactions
    WHERE transaction_type = 'stock_in'
");

if ($stockInStmt && $stockInStmt->execute()) {
  $stockInResult = $stockInStmt->get_result();
  $stockInData = $stockInResult->fetch_assoc();

  $totalStockIn = (int) $stockInData["total"];
}

if ($stockInStmt) {
  $stockInStmt->close();
}

// Store ingredients that need replenishment
$lowStockIngredients = [];

// Fetch active ingredients at or below minimum stock
$lowStockDetailsStmt = $conn->prepare("
    SELECT
        ingredient_name,
        category,
        quantity,
        unit,
        minimum_quantity,
        (minimum_quantity - quantity) AS shortage
    FROM kitchen_stock
    WHERE is_active = 1
    AND quantity <= minimum_quantity
    ORDER BY shortage DESC, ingredient_name ASC
");

if ($lowStockDetailsStmt && $lowStockDetailsStmt->execute()) {

  $lowStockDetailsResult = $lowStockDetailsStmt->get_result();

  while ($row = $lowStockDetailsResult->fetch_assoc()) {
    $lowStockIngredients[] = $row;
  }
}

if ($lowStockDetailsStmt) {
  $lowStockDetailsStmt->close();
}

// Count Stock Out transactions
$stockOutStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM kitchen_stock_transactions
    WHERE transaction_type = 'stock_out'
");

if ($stockOutStmt && $stockOutStmt->execute()) {
  $stockOutResult = $stockOutStmt->get_result();
  $stockOutData = $stockOutResult->fetch_assoc();

  $totalStockOut = (int) $stockOutData["total"];
}

if ($stockOutStmt) {
  $stockOutStmt->close();
}

// Store the most frequently used ingredients
$mostUsedIngredients = [];

// Calculate total quantity used for each ingredient
$mostUsedStmt = $conn->prepare("
    SELECT
        s.ingredient_name,
        s.unit,
        SUM(t.quantity) AS total_used,
        COUNT(t.id) AS usage_count
    FROM kitchen_stock_transactions AS t
    INNER JOIN kitchen_stock AS s ON t.stock_id = s.id
    WHERE t.transaction_type = 'stock_out'
    GROUP BY s.id, s.ingredient_name, s.unit
    ORDER BY total_used DESC
    LIMIT 10
");

if ($mostUsedStmt && $mostUsedStmt->execute()) {

  $mostUsedResult = $mostUsedStmt->get_result();

  while ($row = $mostUsedResult->fetch_assoc()) {
    $mostUsedIngredients[] = $row;
  }
}

if ($mostUsedStmt) {
  $mostUsedStmt->close();
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>Stock Reports | Starian Hotel</title>

  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/chef.css?v=20261212-stock-report-cards">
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
    <main class="main-content stock-page">

      <div class="page-heading">

        <div>
          <h1>Kitchen Stock Reports</h1>
          <p>Monitor kitchen inventory and stock movements.</p>
        </div>

      </div>

      <!-- Report Summary Cards -->
      <section class="stock-report-summary">

        <div class="stock-report-card">
          <div class="stock-report-icon">
            <i class="fa-solid fa-boxes-stacked"></i>
          </div>

          <div>
            <span>Total Ingredients</span>
            <h2><?php echo number_format($totalIngredients); ?></h2>
          </div>
        </div>

        <div class="stock-report-card">
          <div class="stock-report-icon">
            <i class="fa-solid fa-triangle-exclamation"></i>
          </div>

          <div>
            <span>Low Stock Items</span>
            <h2><?php echo number_format($lowStockItems); ?></h2>
          </div>
        </div>

        <div class="stock-report-card">
          <div class="stock-report-icon">
            <i class="fa-solid fa-arrow-down"></i>
          </div>

          <div>
            <span>Stock In Transactions</span>
            <h2><?php echo number_format($totalStockIn); ?></h2>
          </div>
        </div>

        <div class="stock-report-card">
          <div class="stock-report-icon">
            <i class="fa-solid fa-arrow-up"></i>
          </div>

          <div>
            <span>Stock Out Transactions</span>
            <h2><?php echo number_format($totalStockOut); ?></h2>
          </div>
        </div>

      </section>

      <!-- Most Frequently Used Ingredients -->
      <section class="panel stock-most-used-panel">

        <div class="stock-toolbar">
          <div>
            <h2>Most Frequently Used Ingredients</h2>
            <p>Top 10 ingredients ranked by total quantity used.</p>
          </div>
        </div>

        <div class="table-scroll">

          <table class="stock-history-table">

            <thead>
              <tr>
                <th>#</th>
                <th>Ingredient</th>
                <th>Total Quantity Used</th>
                <th>Number of Movements</th>
              </tr>
            </thead>

            <tbody>

              <?php if (!empty($mostUsedIngredients)): ?>

                <?php $rank = 1; ?>

                <?php foreach ($mostUsedIngredients as $ingredient): ?>

                  <tr>

                    <td>
                      <?php echo $rank++; ?>
                    </td>

                    <td>
                      <strong>
                        <?php echo htmlspecialchars(
                          $ingredient["ingredient_name"],
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>
                      </strong>
                    </td>

                    <td>
                      <?php echo number_format(
                        (float) $ingredient["total_used"],
                        2
                      ); ?>

                      <?php echo htmlspecialchars(
                        $ingredient["unit"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </td>

                    <td>
                      <?php echo number_format(
                        (int) $ingredient["usage_count"]
                      ); ?>
                    </td>

                  </tr>

                <?php endforeach; ?>

              <?php else: ?>

                <tr>
                  <td colspan="4">
                    No stock usage records are available yet.
                  </td>
                </tr>

              <?php endif; ?>

            </tbody>

          </table>

        </div>

      </section>

      <!-- Low Stock Ingredients Report -->
      <section class="panel stock-low-report-panel">

        <div class="stock-toolbar">
          <div>
            <h2>Low Stock Ingredients</h2>
            <p>Ingredients that need replenishment.</p>
          </div>
        </div>

        <div class="table-scroll">

          <table class="stock-history-table">

            <thead>
              <tr>
                <th>Ingredient</th>
                <th>Category</th>
                <th>Current Quantity</th>
                <th>Minimum Required</th>
                <th>Shortage</th>
                <th>Status</th>
              </tr>
            </thead>

            <tbody>

              <?php if (!empty($lowStockIngredients)): ?>

                <?php foreach ($lowStockIngredients as $ingredient): ?>

                  <tr>

                    <td>
                      <strong>
                        <?php echo htmlspecialchars(
                          $ingredient["ingredient_name"],
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>
                      </strong>
                    </td>

                    <td>
                      <?php echo htmlspecialchars(
                        $ingredient["category"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </td>

                    <td>
                      <?php echo number_format(
                        (float) $ingredient["quantity"],
                        2
                      ); ?>

                      <?php echo htmlspecialchars(
                        $ingredient["unit"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </td>

                    <td>
                      <?php echo number_format(
                        (float) $ingredient["minimum_quantity"],
                        2
                      ); ?>

                      <?php echo htmlspecialchars(
                        $ingredient["unit"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </td>

                    <td>
                      <?php echo number_format(
                        max(0, (float) $ingredient["shortage"]),
                        2
                      ); ?>

                      <?php echo htmlspecialchars(
                        $ingredient["unit"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </td>

                    <td>
                      <span class="stock-history-out">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        Low Stock
                      </span>
                    </td>

                  </tr>

                <?php endforeach; ?>

              <?php else: ?>

                <tr>
                  <td colspan="6">
                    All ingredients have sufficient stock.
                  </td>
                </tr>

              <?php endif; ?>

            </tbody>

          </table>

        </div>

      </section>

    </main>

  </div>

</body>

</html>