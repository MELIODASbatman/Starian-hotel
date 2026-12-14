<?php

// Protect the chef's reports page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Get stock report date filters
$reportFromDate = isset($_GET["from_date"]) && is_string($_GET["from_date"])
  ? $_GET["from_date"]
  : "";

$reportToDate = isset($_GET["to_date"]) && is_string($_GET["to_date"])
  ? $_GET["to_date"]
  : "";

// Validate date formats
if (
  $reportFromDate !== "" &&
  (
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $reportFromDate) ||
    !checkdate(
      (int) substr($reportFromDate, 5, 2),
      (int) substr($reportFromDate, 8, 2),
      (int) substr($reportFromDate, 0, 4)
    )
  )
) {
  $reportFromDate = "";
}

if (
  $reportToDate !== "" &&
  (
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $reportToDate) ||
    !checkdate(
      (int) substr($reportToDate, 5, 2),
      (int) substr($reportToDate, 8, 2),
      (int) substr($reportToDate, 0, 4)
    )
  )
) {
  $reportToDate = "";
}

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

// Store date-based stock movement reports
$dateMovementReports = [];

// Fetch stock movements within the selected date range
$dateMovementStmt = $conn->prepare("
    SELECT
        s.ingredient_name,
        s.unit,

        SUM(
            CASE
                WHEN t.transaction_type = 'stock_in'
                THEN t.quantity
                ELSE 0
            END
        ) AS total_received,

        SUM(
            CASE
                WHEN t.transaction_type = 'stock_out'
                THEN t.quantity
                ELSE 0
            END
        ) AS total_used,

        SUM(
            CASE
                WHEN t.transaction_type = 'stock_in'
                THEN 1
                ELSE 0
            END
        ) AS stock_in_count,

        SUM(
            CASE
                WHEN t.transaction_type = 'stock_out'
                THEN 1
                ELSE 0
            END
        ) AS stock_out_count

    FROM kitchen_stock_transactions AS t

    INNER JOIN kitchen_stock AS s
        ON t.stock_id = s.id

    WHERE (? = '' OR t.created_at >= ?)

    AND (? = '' OR t.created_at < DATE_ADD(?, INTERVAL 1 DAY))

    GROUP BY s.id, s.ingredient_name, s.unit

    ORDER BY total_used DESC, total_received DESC
");

if ($dateMovementStmt) {

  $dateMovementStmt->bind_param(
    "ssss",
    $reportFromDate,
    $reportFromDate,
    $reportToDate,
    $reportToDate
  );

  if ($dateMovementStmt->execute()) {

    $dateMovementResult = $dateMovementStmt->get_result();

    while ($row = $dateMovementResult->fetch_assoc()) {
      $dateMovementReports[] = $row;
    }
  } else {
    error_log("Unable to fetch date-based stock reports: " . $dateMovementStmt->error);
  }

  $dateMovementStmt->close();
} else {
  error_log("Unable to prepare date-based stock report: " . $conn->error);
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

// Calculate the total value of active kitchen stock
$totalStockValue = 0;

$stockValueStmt = $conn->prepare("
    SELECT
        COALESCE(SUM(quantity * unit_cost), 0) AS total_value
    FROM kitchen_stock
    WHERE is_active = 1
");

if ($stockValueStmt && $stockValueStmt->execute()) {

  $stockValueResult = $stockValueStmt->get_result();
  $stockValueData = $stockValueResult->fetch_assoc();

  $totalStockValue = (float) $stockValueData["total_value"];
}

if ($stockValueStmt) {
  $stockValueStmt->close();
}

// Store individual ingredient stock valuations
$stockValuations = [];

// Calculate the current value of each active ingredient
$valuationStmt = $conn->prepare("
    SELECT
        ingredient_name,
        category,
        quantity,
        unit,
        unit_cost,
        (quantity * unit_cost) AS total_value
    FROM kitchen_stock
    WHERE is_active = 1
    ORDER BY total_value DESC, ingredient_name ASC
");

if ($valuationStmt && $valuationStmt->execute()) {

  $valuationResult = $valuationStmt->get_result();

  while ($row = $valuationResult->fetch_assoc()) {
    $stockValuations[] = $row;
  }
}

if ($valuationStmt) {
  $valuationStmt->close();
}

// Store stock valuation grouped by category
$categoryStockValues = [];

// Calculate total stock value for each category
$categoryValueStmt = $conn->prepare("
    SELECT
        category,
        COUNT(*) AS ingredient_count,
        SUM(quantity * unit_cost) AS total_value
    FROM kitchen_stock
    WHERE is_active = 1
    GROUP BY category
    ORDER BY total_value DESC
");

if ($categoryValueStmt && $categoryValueStmt->execute()) {

  $categoryValueResult = $categoryValueStmt->get_result();

  while ($row = $categoryValueResult->fetch_assoc()) {
    $categoryStockValues[] = $row;
  }
}

if ($categoryValueStmt) {
  $categoryValueStmt->close();
}

// Store the 10 most valuable kitchen ingredients
$mostValuableIngredients = [];

// Fetch ingredients ranked by current total stock value
$mostValuableStmt = $conn->prepare("
    SELECT
        ingredient_name,
        category,
        quantity,
        unit,
        unit_cost,
        (quantity * unit_cost) AS total_value
    FROM kitchen_stock
    WHERE is_active = 1
    ORDER BY total_value DESC, ingredient_name ASC
    LIMIT 10
");

if ($mostValuableStmt && $mostValuableStmt->execute()) {

  $mostValuableResult = $mostValuableStmt->get_result();

  while ($row = $mostValuableResult->fetch_assoc()) {
    $mostValuableIngredients[] = $row;
  }
}

if ($mostValuableStmt) {
  $mostValuableStmt->close();
}

$reportPeriodLabel = "All available dates";

if ($reportFromDate !== "" && $reportToDate !== "") {
  $reportPeriodLabel = date("d M Y", strtotime($reportFromDate)) .
    " to " .
    date("d M Y", strtotime($reportToDate));
} elseif ($reportFromDate !== "") {
  $reportPeriodLabel = "From " . date("d M Y", strtotime($reportFromDate));
} elseif ($reportToDate !== "") {
  $reportPeriodLabel = "Through " . date("d M Y", strtotime($reportToDate));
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

  <link rel="stylesheet" href="css/chef.css?v=20261212-stock-report-action-spacing">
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
    <main class="main-content stock-page stock-reports-page">

      <div class="page-heading stock-reports-heading">

        <div>
          <h1>Kitchen Stock Reports</h1>
          <p>Monitor kitchen inventory and stock movements.</p>
        </div>

        <div class="stock-report-actions">
          <a href="stock.php" class="stock-add-button">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            Back to Stock
          </a>

          <button
            type="button"
            class="stock-add-button"
            onclick="window.print()">

            <i class="fa-solid fa-print"></i>
            Print Report

          </button>

          <a href="export-stock-reports.php" class="stock-add-button">
            <i class="fa-solid fa-file-excel"></i>
            Export to Excel
          </a>
          <a
            href="export-stock-excel.php?from_date=<?= urlencode($_GET['from_date'] ?? '') ?>&to_date=<?= urlencode($_GET['to_date'] ?? '') ?>"
            class="stock-add-button">

            <i class="fa-solid fa-file-excel"></i>
            Download Excel Workbook

          </a>
        </div>

      </div>

      <div class="stock-print-header">

        <img src="../img/starianlogo.png" alt="Starian Hotel Logo">

        <div>
          <h2>STARIAN HOTEL</h2>
          <h3>KITCHEN STOCK REPORT</h3>

          <p>
            Generated on:
            <?php echo date("d M Y, h:i A"); ?>
          </p>
          <p>
            Report period:
            <?php echo htmlspecialchars($reportPeriodLabel, ENT_QUOTES, "UTF-8"); ?>
          </p>
        </div>

      </div>
      <!-- Report Summary Cards -->
      <section class="stock-report-summary">

        <div class="stock-report-card">
          <div class="stock-report-icon">
            <i class="fa-solid fa-sack-dollar"></i>
          </div>

          <div>
            <span>Total Current Stock Value</span>
            <h2>
              KSh <?php echo number_format($totalStockValue, 2); ?>
            </h2>
          </div>
        </div>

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

      <!-- Ingredient Stock Valuation Report -->
      <section class="panel stock-valuation-panel">

        <div class="stock-toolbar">
          <div>
            <h2>Ingredient Stock Valuation</h2>
            <p>Current financial value of each kitchen ingredient.</p>
          </div>
        </div>

        <div class="table-scroll">

          <table class="stock-history-table">

            <thead>
              <tr>
                <th>#</th>
                <th>Ingredient</th>
                <th>Category</th>
                <th>Current Quantity</th>
                <th>Unit Cost</th>
                <th>Total Value</th>
              </tr>
            </thead>

            <tbody>

              <?php if (!empty($stockValuations)): ?>

                <?php $rank = 1; ?>

                <?php foreach ($stockValuations as $ingredient): ?>

                  <tr>

                    <td><?php echo $rank++; ?></td>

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
                      KSh <?php echo number_format(
                            (float) $ingredient["unit_cost"],
                            2
                          ); ?>
                    </td>

                    <td>
                      <strong>
                        KSh <?php echo number_format(
                              (float) $ingredient["total_value"],
                              2
                            ); ?>
                      </strong>
                    </td>

                  </tr>

                <?php endforeach; ?>

              <?php else: ?>

                <tr>
                  <td colspan="6">
                    No ingredient valuation records are available.
                  </td>
                </tr>

              <?php endif; ?>

            </tbody>

          </table>

        </div>

      </section>

      <!-- Stock Value by Category -->
      <section class="panel stock-category-valuation-panel">

        <div class="stock-toolbar">
          <div>
            <h2>Stock Value by Category</h2>
            <p>Financial breakdown of kitchen inventory by category.</p>
          </div>
        </div>

        <div class="table-scroll">

          <table class="stock-history-table">

            <thead>
              <tr>
                <th>#</th>
                <th>Category</th>
                <th>Number of Ingredients</th>
                <th>Total Stock Value</th>
              </tr>
            </thead>

            <tbody>

              <?php if (!empty($categoryStockValues)): ?>

                <?php $categoryRank = 1; ?>

                <?php foreach ($categoryStockValues as $category): ?>

                  <tr>

                    <td><?php echo $categoryRank++; ?></td>

                    <td>
                      <strong>
                        <?php echo htmlspecialchars(
                          $category["category"],
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>
                      </strong>
                    </td>

                    <td>
                      <?php echo number_format(
                        (int) $category["ingredient_count"]
                      ); ?>
                    </td>

                    <td>
                      <strong>
                        KSh <?php echo number_format(
                              (float) $category["total_value"],
                              2
                            ); ?>
                      </strong>
                    </td>

                  </tr>

                <?php endforeach; ?>

              <?php else: ?>

                <tr>
                  <td colspan="4">
                    No category valuation records are available.
                  </td>
                </tr>

              <?php endif; ?>

            </tbody>

          </table>

        </div>

      </section>

      <!-- Most Valuable Ingredients -->
      <section class="panel stock-most-valuable-panel">

        <div class="stock-toolbar">
          <div>
            <h2>Top 10 Most Valuable Ingredients</h2>
            <p>Ingredients ranked by their current total stock value.</p>
          </div>
        </div>

        <div class="table-scroll">

          <table class="stock-history-table">

            <thead>
              <tr>
                <th>Rank</th>
                <th>Ingredient</th>
                <th>Category</th>
                <th>Current Quantity</th>
                <th>Unit Cost</th>
                <th>Total Value</th>
              </tr>
            </thead>

            <tbody>

              <?php if (!empty($mostValuableIngredients)): ?>

                <?php $valueRank = 1; ?>

                <?php foreach ($mostValuableIngredients as $ingredient): ?>

                  <tr>

                    <td>
                      <?php echo $valueRank++; ?>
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
                      KSh <?php echo number_format(
                            (float) $ingredient["unit_cost"],
                            2
                          ); ?>
                    </td>

                    <td>
                      <strong>
                        KSh <?php echo number_format(
                              (float) $ingredient["total_value"],
                              2
                            ); ?>
                      </strong>
                    </td>

                  </tr>

                <?php endforeach; ?>

              <?php else: ?>

                <tr>
                  <td colspan="6">
                    No ingredient valuation records are available.
                  </td>
                </tr>

              <?php endif; ?>

            </tbody>

          </table>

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

      <!-- Date-Based Stock Movement Report -->
      <section class="panel stock-date-report-panel">

        <div class="stock-toolbar">
          <div>
            <h2>Stock Movement Report</h2>
            <p>Review stock received and used within a selected period.</p>
          </div>
        </div>

        <form method="get" action="stock-reports.php" class="stock-history-search-form">

          <div class="form-group">
            <label for="report-from-date">From Date</label>
            <input
              type="date"
              id="report-from-date"
              name="from_date"
              value="<?php echo htmlspecialchars($reportFromDate, ENT_QUOTES, "UTF-8"); ?>">
          </div>

          <div class="form-group">
            <label for="report-to-date">To Date</label>
            <input
              type="date"
              id="report-to-date"
              name="to_date"
              value="<?php echo htmlspecialchars($reportToDate, ENT_QUOTES, "UTF-8"); ?>">
          </div>

          <button type="submit" class="stock-add-button">
            <i class="fa-solid fa-filter"></i>
            Generate Report
          </button>

          <?php if ($reportFromDate !== "" || $reportToDate !== ""): ?>
            <a href="stock-reports.php" class="stock-history-clear-search">
              Clear Dates
            </a>
          <?php endif; ?>

        </form>

        <!-- Stock Movement Results -->
        <div class="table-scroll stock-date-results">

          <table class="stock-history-table">

            <thead>
              <tr>
                <th>Ingredient</th>
                <th>Total Received</th>
                <th>Total Used</th>
                <th>Stock In Movements</th>
                <th>Stock Out Movements</th>
              </tr>
            </thead>

            <tbody>

              <?php if (!empty($dateMovementReports)): ?>

                <?php foreach ($dateMovementReports as $report): ?>

                  <tr>

                    <td>
                      <strong>
                        <?php echo htmlspecialchars(
                          $report["ingredient_name"],
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>
                      </strong>
                    </td>

                    <td>
                      <?php echo number_format(
                        (float) $report["total_received"],
                        2
                      ); ?>

                      <?php echo htmlspecialchars(
                        $report["unit"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </td>

                    <td>
                      <?php echo number_format(
                        (float) $report["total_used"],
                        2
                      ); ?>

                      <?php echo htmlspecialchars(
                        $report["unit"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </td>

                    <td>
                      <?php echo number_format(
                        (int) $report["stock_in_count"]
                      ); ?>
                    </td>

                    <td>
                      <?php echo number_format(
                        (int) $report["stock_out_count"]
                      ); ?>
                    </td>

                  </tr>

                <?php endforeach; ?>

              <?php else: ?>

                <tr>
                  <td colspan="5">
                    No stock movements found for the selected period.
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