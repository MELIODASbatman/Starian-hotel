<?php

// Protect the chef dashboard
require_once __DIR__ . "/includes/auth.php";

// Connect to the hotel database
require_once __DIR__ . "/../php/db.php";

// ------------------------------------
// DYNAMIC CHEF DASHBOARD SUMMARY
// ------------------------------------

// Get actual kitchen order counts
$dashboardOrderQuery = $conn->query("
    SELECT
        COUNT(CASE
            WHEN order_status = 'confirmed'
            THEN 1
        END) AS new_orders,

        COUNT(CASE
            WHEN order_status = 'preparing'
            THEN 1
        END) AS preparing_orders,

        COUNT(CASE
            WHEN order_status = 'ready'
            THEN 1
        END) AS ready_orders

    FROM food_orders

    WHERE payment_status = 'paid'
       OR payment_method = 'pay_at_hotel'
");

if (!$dashboardOrderQuery) {
  die("Unable to fetch dashboard orders: " . $conn->error);
}

// ------------------------------------
// DASHBOARD KITCHEN STOCK
// ------------------------------------

$dashboardStockQuery = $conn->query("
    SELECT
        ingredient_name,
        image,
        quantity,
        unit,
        minimum_quantity
    FROM kitchen_stock
    WHERE is_active = 1
    ORDER BY
        CASE
            WHEN quantity <= minimum_quantity THEN 0
            ELSE 1
        END,
        ingredient_name ASC
    LIMIT 4
");

if (!$dashboardStockQuery) {
  die("Unable to fetch dashboard kitchen stock: " . $conn->error);
}

$dashboardOrderSummary = $dashboardOrderQuery->fetch_assoc();

$newOrders = (int) ($dashboardOrderSummary["new_orders"] ?? 0);
$preparingOrders = (int) ($dashboardOrderSummary["preparing_orders"] ?? 0);
$readyOrders = (int) ($dashboardOrderSummary["ready_orders"] ?? 0);


// Get actual low stock count
$lowStockQuery = $conn->query("
    SELECT COUNT(*) AS low_stock_count
    FROM kitchen_stock
    WHERE is_active = 1
      AND quantity <= minimum_quantity
");

if (!$lowStockQuery) {
  die("Unable to fetch low stock count: " . $conn->error);
}

$lowStockSummary = $lowStockQuery->fetch_assoc();

$lowStockCount = (int) ($lowStockSummary["low_stock_count"] ?? 0);

// ------------------------------------
// LOW STOCK ALERT DETAILS
// ------------------------------------

$lowStockItemsQuery = $conn->query("
    SELECT
        ingredient_name,
        quantity,
        unit,
        minimum_quantity
    FROM kitchen_stock
    WHERE is_active = 1
      AND quantity <= minimum_quantity
    ORDER BY quantity ASC
");

if (!$lowStockItemsQuery) {
  die("Unable to fetch low stock alerts: " . $conn->error);
}

// ------------------------------------
// TODAY'S KITCHEN ORDERS
// ------------------------------------

$dashboardOrdersQuery = $conn->query("
    SELECT
        fo.id,
        fo.order_status,
        fo.created_at,
        u.fullname,

        COALESCE(
            GROUP_CONCAT(
                DISTINCT fm.food_name
                ORDER BY fm.food_name
                SEPARATOR ', '
            ),
            'Food items'
        ) AS food_items,

        COALESCE(SUM(foi.quantity), 0) AS total_quantity

    FROM food_orders fo

    LEFT JOIN users u
        ON fo.user_id = u.id

    LEFT JOIN food_order_items foi
        ON fo.id = foi.order_id

    LEFT JOIN food_menu fm
        ON foi.food_id = fm.id

    WHERE (
        fo.payment_status = 'paid'
        OR fo.payment_method = 'pay_at_hotel'
    )

    AND fo.order_status IN (
        'confirmed',
        'preparing',
        'ready'
    )

    AND(
         fo.delivery_status IS NULL
         OR fo.delivery_status <> 'delivered'
    )

    AND DATE(fo.created_at) = CURDATE()

    GROUP BY
        fo.id,
        fo.order_status,
        fo.created_at,
        u.fullname

    ORDER BY fo.created_at DESC

    LIMIT 4
");

if (!$dashboardOrdersQuery) {
  die("Unable to fetch today's kitchen orders: " . $conn->error);
}

// ------------------------------------
// KITCHEN STOCK FINANCIAL OVERVIEW
// ------------------------------------

// Default dashboard values
$totalStockValue = 0;
$totalIngredients = 0;
$totalStockQuantity = 0;
$highestValueCategory = "N/A";
$mostValuableIngredient = "N/A";
$mostValuableIngredientValue = 0;

// Get total current stock value and ingredient count
$stockSummaryQuery = $conn->query("
    SELECT
        COALESCE(SUM(quantity * unit_cost), 0) AS total_value,
        COUNT(*) AS total_ingredients,
        COALESCE(SUM(quantity), 0) AS total_quantity
    FROM kitchen_stock
    WHERE is_active = 1
");

if ($stockSummaryQuery) {
  $stockSummary = $stockSummaryQuery->fetch_assoc();

  $totalStockValue = (float) $stockSummary["total_value"];
  $totalIngredients = (int) $stockSummary["total_ingredients"];
  $totalStockQuantity = (float) $stockSummary["total_quantity"];
}

// Get the category with the highest stock value
$highestCategoryQuery = $conn->query("
    SELECT
        category,
        SUM(quantity * unit_cost) AS category_value
    FROM kitchen_stock
    WHERE is_active = 1
    GROUP BY category
    ORDER BY category_value DESC
    LIMIT 1
");

if ($highestCategoryQuery && $highestCategoryQuery->num_rows > 0) {
  $highestCategory = $highestCategoryQuery->fetch_assoc();
  $highestValueCategory = $highestCategory["category"];
}

// Get the ingredient with the highest total stock value
$mostValuableQuery = $conn->query("
    SELECT
        ingredient_name,
        (quantity * unit_cost) AS stock_value
    FROM kitchen_stock
    WHERE is_active = 1
    ORDER BY stock_value DESC
    LIMIT 1
");

if ($mostValuableQuery && $mostValuableQuery->num_rows > 0) {
  $mostValuable = $mostValuableQuery->fetch_assoc();

  $mostValuableIngredient = $mostValuable["ingredient_name"];
  $mostValuableIngredientValue = (float) $mostValuable["stock_value"];
}

// ------------------------------------
// STOCK VALUATION CHART DATA
// ------------------------------------

// Category valuation chart data
$categoryChartLabels = [];
$categoryChartValues = [];

$categoryChartQuery = $conn->query("
    SELECT
        category,
        SUM(quantity * unit_cost) AS category_value
    FROM kitchen_stock
    WHERE is_active = 1
    GROUP BY category
    ORDER BY category_value DESC
");

if ($categoryChartQuery) {
  while ($row = $categoryChartQuery->fetch_assoc()) {
    $categoryChartLabels[] = $row["category"];
    $categoryChartValues[] = (float) $row["category_value"];
  }
}

// Top five most valuable ingredients chart data
$ingredientChartLabels = [];
$ingredientChartValues = [];

$ingredientChartQuery = $conn->query("
    SELECT
        ingredient_name,
        (quantity * unit_cost) AS stock_value
    FROM kitchen_stock
    WHERE is_active = 1
    ORDER BY stock_value DESC
    LIMIT 5
");

if ($ingredientChartQuery) {
  while ($row = $ingredientChartQuery->fetch_assoc()) {
    $ingredientChartLabels[] = $row["ingredient_name"];
    $ingredientChartValues[] = (float) $row["stock_value"];
  }
}

// ------------------------------------
// STOCK VALUE TREND DATA
// ------------------------------------

// Available reporting periods
$allowedPeriods = [7, 30, 90, 365];

// Get selected reporting period
$trendDays = isset($_GET["trend_days"])
  ? (int) $_GET["trend_days"]
  : 30;

// Validate reporting period
if (!in_array($trendDays, $allowedPeriods, true)) {
  $trendDays = 30;
}

// Generate reporting dates
$trendEndDate = new DateTimeImmutable("today");

$trendStartDate = $trendEndDate->modify(
  "-" . ($trendDays - 1) . " days"
);

$trendStartString = $trendStartDate->format("Y-m-d");

// Store current stock quantities and unit costs
$trendStockItems = [];

$trendStockQuery = $conn->query("
    SELECT
        id,
        quantity,
        unit_cost
    FROM kitchen_stock
    WHERE is_active = 1
");

if ($trendStockQuery) {
  while ($item = $trendStockQuery->fetch_assoc()) {
    $trendStockItems[(int) $item["id"]] = [
      "quantity" => (float) $item["quantity"],
      "unit_cost" => (float) $item["unit_cost"]
    ];
  }
}

// Store daily stock movements
$dailyStockMovements = [];

$trendMovementStmt = $conn->prepare("
    SELECT
        t.stock_id,
        DATE(t.created_at) AS movement_date,
        SUM(
            CASE
                WHEN t.transaction_type = 'stock_in'
                THEN t.quantity
                ELSE -t.quantity
            END
        ) AS net_quantity

    FROM kitchen_stock_transactions t

    INNER JOIN kitchen_stock s
        ON t.stock_id = s.id

    WHERE t.created_at >= ?
      AND s.is_active = 1

    GROUP BY t.stock_id, DATE(t.created_at)
");

if ($trendMovementStmt) {

  $trendMovementStmt->bind_param("s", $trendStartString);

  if ($trendMovementStmt->execute()) {

    $trendMovementResult = $trendMovementStmt->get_result();

    while ($movement = $trendMovementResult->fetch_assoc()) {

      $stockId = (int) $movement["stock_id"];
      $movementDate = $movement["movement_date"];

      $dailyStockMovements[$stockId][$movementDate] =
        (float) $movement["net_quantity"];
    }
  }

  $trendMovementStmt->close();
}

// Calculate estimated daily stock values
$stockTrendLabels = [];
$stockTrendValues = [];

$historicalQuantities = [];

// Reconstruct quantities at the beginning of the period
foreach ($trendStockItems as $stockId => $item) {

  $totalMovement = 0;

  foreach ($dailyStockMovements[$stockId] ?? [] as $movementQuantity) {
    $totalMovement += $movementQuantity;
  }

  $historicalQuantities[$stockId] =
    $item["quantity"] - $totalMovement;
}

// Calculate value for each day
for ($day = 0; $day < $trendDays; $day++) {

  $currentDate = $trendStartDate->modify("+$day days");

  $dateString = $currentDate->format("Y-m-d");

  $stockValueForDay = 0;

  foreach ($trendStockItems as $stockId => $item) {

    // Apply movements recorded on this date
    $historicalQuantities[$stockId] +=
      $dailyStockMovements[$stockId][$dateString] ?? 0;

    // Calculate estimated ingredient value
    $stockValueForDay +=
      $historicalQuantities[$stockId] * $item["unit_cost"];
  }

  $stockTrendLabels[] = $currentDate->format("d M");

  $stockTrendValues[] = round($stockValueForDay, 2);
}

// ------------------------------------
// FETCH RECENT KITCHEN ACTIVITIES
// ------------------------------------

$chefActivities = [];

$chefActivityStmt = $conn->prepare("
    SELECT
        t.id AS activity_id,
        'stock_movement' AS activity_type,
        t.transaction_type,
        t.quantity,
        t.previous_quantity,
        t.new_quantity,
        t.reason,
        t.created_at,
        s.ingredient_name,
        s.unit,
        NULL AS field_name,
        NULL AS old_value,
        NULL AS new_value
    FROM kitchen_stock_transactions t
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    WHERE t.chef_id = ?

    UNION ALL

    SELECT
        e.id AS activity_id,
        'ingredient_edit' AS activity_type,
        NULL AS transaction_type,
        NULL AS quantity,
        NULL AS previous_quantity,
        NULL AS new_quantity,
        NULL AS reason,
        e.created_at,
        s.ingredient_name,
        s.unit,
        e.field_name,
        e.old_value,
        e.new_value
    FROM kitchen_stock_edit_logs e
    INNER JOIN kitchen_stock s ON e.stock_id = s.id
    WHERE e.chef_id = ?

    ORDER BY created_at DESC
    LIMIT 8
");

if ($chefActivityStmt) {

  $chefId = (int) $_SESSION["user_id"];

  $chefActivityStmt->bind_param("ii", $chefId, $chefId);

  if ($chefActivityStmt->execute()) {

    $chefActivityResult = $chefActivityStmt->get_result();

    while ($activity = $chefActivityResult->fetch_assoc()) {
      $chefActivities[] = $activity;
    }
  }

  $chefActivityStmt->close();
}

?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta
    name="description"
    content="Starian Hotel chef dashboard for kitchen orders and stock." />
  <title>Chef Dashboard | Starian Hotel</title>
  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <link rel="stylesheet" href="css/chef.css?v=20261215-collapsible-activity" />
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
          <span class="account-avatar"><i class="fa-solid fa-user"></i></span>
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
        <a class="active" href="index.php" aria-current="page">
          <i class="fa-solid fa-house"></i><span>Dashboard</span>
        </a>
        <a href="orders.php"><i class="fa-solid fa-utensils"></i><span>Orders</span></a>
        <a href="stock.php"><i class="fa-solid fa-cube"></i><span>Stock</span></a>
        <a href="menu.php"><i class="fa-solid fa-bell-concierge"></i><span>Menu</span></a>
        <a href="messages.php"><i class="fa-solid fa-envelope"></i><span>Messages</span></a>
      </nav>
      <p class="sidebar-motto">Good Food<br />Great Stay<span>Better Moments</span></p>
    </aside>

    <main class="main-content">
      <div class="page-heading">
        <h1>Chef Dashboard</h1>
        <p>Manage kitchen orders and stock</p>
      </div>

      <section class="summary-grid" aria-label="Kitchen overview">
        <article class="summary-card">
          <span class="summary-icon orders-icon"><i class="fa-solid fa-utensils"></i></span>
          <div>
            <h2>New Orders</h2><strong><?php echo $newOrders; ?></strong>
          </div>
        </article>
        <article class="summary-card">
          <span class="summary-icon preparing-icon" aria-hidden="true">👨‍🍳</span>
          <div>
            <h2>Preparing</h2><strong><?php echo $preparingOrders; ?></strong>
          </div>
        </article>
        <article class="summary-card">
          <span class="summary-icon ready-icon"><i class="fa-solid fa-check"></i></span>
          <div>
            <h2>Ready</h2><strong><?php echo $readyOrders; ?></strong>
          </div>
        </article>
        <article class="summary-card">
          <span class="summary-icon low-stock-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
          <div>
            <h2>Low Stock</h2><strong><?php echo $lowStockCount; ?></strong>
          </div>
        </article>
      </section>

      <!-- Kitchen Financial Overview -->
      <section class="chef-financial-overview">

        <div class="section-heading">
          <h2>Kitchen Financial Overview</h2>
          <p>Current value and financial summary of kitchen inventory.</p>
        </div>

        <div class="financial-cards">

          <!-- Total Stock Value -->
          <div class="financial-card">
            <div class="financial-card-icon">
              <i class="fa-solid fa-sack-dollar"></i>
            </div>

            <div class="financial-card-info">
              <h3>Total Current Stock Value</h3>
              <p>
                KSh <?php echo number_format($totalStockValue, 2); ?>
              </p>
            </div>
          </div>

          <!-- Total Ingredients -->
          <div class="financial-card">
            <div class="financial-card-icon">
              <i class="fa-solid fa-boxes-stacked"></i>
            </div>

            <div class="financial-card-info">
              <h3>Active Ingredients</h3>
              <p>
                <?php echo number_format($totalIngredients); ?>
              </p>
            </div>
          </div>

          <!-- Highest Value Category -->
          <div class="financial-card">
            <div class="financial-card-icon">
              <i class="fa-solid fa-layer-group"></i>
            </div>

            <div class="financial-card-info">
              <h3>Highest Value Category</h3>
              <p>
                <?php echo htmlspecialchars($highestValueCategory); ?>
              </p>
            </div>
          </div>

          <!-- Most Valuable Ingredient -->
          <div class="financial-card">
            <div class="financial-card-icon">
              <i class="fa-solid fa-star"></i>
            </div>

            <div class="financial-card-info">
              <h3>Most Valuable Ingredient</h3>
              <p>
                <?php echo htmlspecialchars($mostValuableIngredient); ?>
              </p>

              <small>
                KSh <?php echo number_format($mostValuableIngredientValue, 2); ?>
              </small>
            </div>
          </div>

        </div>

      </section>

      <!-- Kitchen Stock Valuation Charts -->
      <section class="financial-charts-section">

        <div class="section-heading">
          <h2>Inventory Value Analysis</h2>
          <p>Visual breakdown of the current kitchen stock value.</p>
        </div>

        <div class="financial-charts-grid">

          <!-- Category Stock Value Chart -->
          <div class="financial-chart-card">
            <h3>
              <i class="fa-solid fa-chart-pie"></i>
              Stock Value by Category
            </h3>

            <div class="chart-container">
              <canvas id="categoryValueChart"></canvas>
            </div>
          </div>

          <!-- Most Valuable Ingredients Chart -->
          <div class="financial-chart-card">
            <h3>
              <i class="fa-solid fa-chart-column"></i>
              Top 5 Most Valuable Ingredients
            </h3>

            <div class="chart-container">
              <canvas id="ingredientValueChart"></canvas>
            </div>
          </div>

        </div>

      </section>

      <!-- Stock Value Trend -->
      <section class="stock-trend-section" id="stock-value-trend">

        <div class="section-heading">
          <h2>Kitchen Stock Value Trend</h2>
          <p>Estimated changes in kitchen inventory value over time.</p>
        </div>

        <div class="stock-trend-card">

          <div class="stock-trend-header">

            <div>
              <h3>
                <i class="fa-solid fa-chart-line"></i>
                Inventory Value History
              </h3>
              <p>Estimated stock value in Kenyan Shillings.</p>
            </div>

            <form method="GET" action="index.php" class="stock-trend-filter">

              <label for="trend_days">Reporting Period</label>

              <select name="trend_days" id="trend_days"
                onchange="window.location.href = 'index.php?trend_days=' + encodeURIComponent(this.value) + '#stock-value-trend'">

                <option value="7" <?php echo $trendDays === 7 ? "selected" : ""; ?>>
                  Last 7 Days
                </option>

                <option value="30" <?php echo $trendDays === 30 ? "selected" : ""; ?>>
                  Last 30 Days
                </option>

                <option value="90" <?php echo $trendDays === 90 ? "selected" : ""; ?>>
                  Last 90 Days
                </option>

                <option value="365" <?php echo $trendDays === 365 ? "selected" : ""; ?>>
                  Last 12 Months
                </option>

              </select>

            </form>

          </div>

          <div class="stock-trend-chart-container">
            <canvas id="stockValueTrendChart"></canvas>
          </div>

        </div>

      </section>

      <?php if ($lowStockCount > 0): ?>

        <section class="low-stock-alert-section">

          <div class="low-stock-alert-heading">
            <i class="fa-solid fa-triangle-exclamation"></i>

            <div>
              <h2>Kitchen Stock Alert</h2>
              <p>
                <?php echo $lowStockCount; ?>
                ingredient(s) require attention.
              </p>
            </div>
          </div>

          <div class="low-stock-alert-list">

            <?php while ($lowStockItem = $lowStockItemsQuery->fetch_assoc()): ?>

              <div class="low-stock-alert-item">

                <strong>
                  <?php echo htmlspecialchars(
                    $lowStockItem["ingredient_name"],
                    ENT_QUOTES,
                    "UTF-8"
                  ); ?>
                </strong>

                <span>
                  Current:
                  <?php echo htmlspecialchars((string) $lowStockItem["quantity"]); ?>
                  <?php echo htmlspecialchars($lowStockItem["unit"]); ?>
                </span>

                <span>
                  Minimum:
                  <?php echo htmlspecialchars((string) $lowStockItem["minimum_quantity"]); ?>
                  <?php echo htmlspecialchars($lowStockItem["unit"]); ?>
                </span>

              </div>

            <?php endwhile; ?>

          </div>

          <a href="stock.php" class="action-button">
            <i class="fa-solid fa-boxes-stacked"></i>
            Manage Kitchen Stock
          </a>

        </section>

      <?php endif; ?>

      <!-- Recent Kitchen Activity -->
      <details class="panel chef-activity-panel">

        <summary class="chef-activity-summary">

          <span>
            <i class="fa-solid fa-clock-rotate-left"></i>
            Recent Kitchen Activity

            <span class="chef-activity-count">
              <?php echo count($chefActivities); ?>
            </span>
          </span>

          <i class="fa-solid fa-chevron-down chef-activity-arrow"></i>

        </summary>

        <div class="chef-activity-list">

          <?php if (!empty($chefActivities)): ?>

            <?php foreach ($chefActivities as $activity): ?>

              <?php
              $isIngredientEdit = $activity["activity_type"] === "ingredient_edit";

              if ($isIngredientEdit) {
                $activityIcon = "fa-pen-to-square";
                $activityLabel = "Ingredient Updated";
                $activityClass = "activity-stock-edit";
              } else {
                $isStockIn = $activity["transaction_type"] === "stock_in";

                $activityIcon = $isStockIn
                  ? "fa-circle-plus"
                  : "fa-circle-minus";

                $activityLabel = $isStockIn
                  ? "Stock Added"
                  : "Stock Deducted";

                $activityClass = $isStockIn
                  ? "activity-stock-in"
                  : "activity-stock-out";
              }
              ?>

              <div class="chef-activity-item">

                <span class="chef-activity-icon <?php echo $activityClass; ?>">
                  <i class="fa-solid <?php echo $activityIcon; ?>"></i>
                </span>

                <div class="chef-activity-details">

                  <strong>
                    <?php echo htmlspecialchars($activityLabel, ENT_QUOTES, "UTF-8"); ?>
                    -
                    <?php echo htmlspecialchars($activity["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>
                  </strong>

                  <?php if ($isIngredientEdit): ?>

                    <p>
                      Field changed:
                      <?php echo htmlspecialchars(
                        ucwords(str_replace("_", " ", $activity["field_name"])),
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </p>

                    <small>
                      Previous:
                      <?php echo htmlspecialchars((string) $activity["old_value"], ENT_QUOTES, "UTF-8"); ?>

                      &nbsp;|&nbsp;

                      New:
                      <?php echo htmlspecialchars((string) $activity["new_value"], ENT_QUOTES, "UTF-8"); ?>
                    </small>

                  <?php else: ?>

                    <p>
                      Quantity:
                      <?php echo htmlspecialchars((string) $activity["quantity"], ENT_QUOTES, "UTF-8"); ?>
                      <?php echo htmlspecialchars($activity["unit"], ENT_QUOTES, "UTF-8"); ?>
                    </p>

                    <small>
                      Before:
                      <?php echo htmlspecialchars((string) $activity["previous_quantity"], ENT_QUOTES, "UTF-8"); ?>

                      &nbsp;|&nbsp;

                      After:
                      <?php echo htmlspecialchars((string) $activity["new_quantity"], ENT_QUOTES, "UTF-8"); ?>
                    </small>

                    <?php if (!empty($activity["reason"])): ?>
                      <small>
                        Reason:
                        <?php echo htmlspecialchars($activity["reason"], ENT_QUOTES, "UTF-8"); ?>
                      </small>
                    <?php endif; ?>

                  <?php endif; ?>

                </div>

                <time>
                  <?php echo htmlspecialchars(
                    date("d M Y, h:i A", strtotime($activity["created_at"])),
                    ENT_QUOTES,
                    "UTF-8"
                  ); ?>
                </time>

              </div>

            <?php endforeach; ?>

          <?php else: ?>

            <p class="chef-activity-empty">
              No kitchen activities recorded yet.
            </p>

          <?php endif; ?>

        </div>

      </details>



      <div class="data-grid">

        <section class="panel orders-panel" id="orders">
          <h2 class="panel-heading">
            <i class="fa-solid fa-utensils"></i> Today’s Kitchen Orders
          </h2>
          <div class="table-scroll">
            <table class="orders-table">
              <thead>
                <tr>
                  <th scope="col">Order #</th>
                  <th scope="col">Customer</th>
                  <th scope="col">Food Item</th>
                  <th scope="col">Qty</th>
                  <th scope="col">Status</th>
                  <th scope="col">Action</th>
                </tr>
              </thead>
              <tbody>

                <?php if ($dashboardOrdersQuery->num_rows > 0): ?>

                  <?php while ($order = $dashboardOrdersQuery->fetch_assoc()): ?>

                    <?php
                    $orderStatus = $order["order_status"];

                    $statusClass = "status-new";
                    $statusLabel = "New";

                    if ($orderStatus === "preparing") {
                      $statusClass = "status-preparing";
                      $statusLabel = "Preparing";
                    } elseif ($orderStatus === "ready") {
                      $statusClass = "status-ready";
                      $statusLabel = "Ready";
                    }
                    ?>

                    <tr>

                      <th scope="row">
                        #<?php echo (int) $order["id"]; ?>
                      </th>

                      <td>
                        <?php echo htmlspecialchars(
                          $order["fullname"] ?? "Unknown Customer",
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>
                      </td>

                      <td>
                        <?php echo htmlspecialchars(
                          $order["food_items"],
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>
                      </td>

                      <td>
                        <?php echo (int) $order["total_quantity"]; ?>
                      </td>

                      <td>
                        <span class="status <?php echo $statusClass; ?>">
                          <?php echo $statusLabel; ?>
                        </span>
                      </td>

                      <td>
                        <a
                          href="view-order.php?id=<?php echo (int) $order["id"]; ?>"
                          class="action-button">
                          View
                        </a>
                      </td>

                    </tr>

                  <?php endwhile; ?>

                <?php else: ?>

                  <tr>
                    <td colspan="6" style="text-align: center;">
                      No kitchen orders received today.
                    </td>
                  </tr>

                <?php endif; ?>

              </tbody>
            </table>
          </div>
        </section>

        <section class="panel stock-panel" id="stock">
          <h2 class="panel-heading">
            <i class="fa-solid fa-cube"></i> Kitchen Stock
          </h2>
          <div class="table-scroll">
            <table class="stock-table">
              <thead>
                <tr>
                  <th scope="col" colspan="2">Ingredient</th>
                  <th scope="col">Quantity</th>
                  <th scope="col">Status</th>
                </tr>
              </thead>
              <tbody>

                <?php if ($dashboardStockQuery->num_rows > 0): ?>

                  <?php while ($stock = $dashboardStockQuery->fetch_assoc()): ?>

                    <?php
                    $isLowStock = (float) $stock["quantity"] <=
                      (float) $stock["minimum_quantity"];

                    $stockStatusClass = $isLowStock ? "status-low" : "status-ok";
                    $stockStatusLabel = $isLowStock ? "Low Stock" : "OK";
                    ?>

                    <tr>

                      <td class="ingredient-icon">

                        <?php
                        $stockImage = basename($stock["image"] ?? "");
                        ?>

                        <?php if (!empty($stockImage)): ?>

                          <img
                            class="stock-table-image"
                            src="../img/stock/<?php echo htmlspecialchars($stockImage, ENT_QUOTES, "UTF-8"); ?>"
                            alt="<?php echo htmlspecialchars($stock["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>"
                            onerror="this.style.display='none';">

                        <?php else: ?>

                          <i class="fa-solid fa-box" aria-hidden="true"></i>

                        <?php endif; ?>

                      </td>

                      <td>
                        <?php echo htmlspecialchars(
                          $stock["ingredient_name"],
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>
                      </td>

                      <td>
                        <?php echo htmlspecialchars(
                          (string) $stock["quantity"],
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>

                        <?php echo htmlspecialchars(
                          $stock["unit"],
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>
                      </td>

                      <td>
                        <span class="status <?php echo $stockStatusClass; ?>">
                          <?php echo $stockStatusLabel; ?>
                        </span>
                      </td>

                    </tr>

                  <?php endwhile; ?>

                <?php else: ?>

                  <tr>
                    <td colspan="4" style="text-align: center;">
                      No active kitchen stock available.
                    </td>
                  </tr>

                <?php endif; ?>

              </tbody>
            </table>
          </div>
        </section>
      </div>
    </main>
  </div>

  <!-- Pass PHP chart data to JavaScript -->
  <script>
    window.chefStockChartData = {
      categoryLabels: <?php
                      echo json_encode($categoryChartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                      ?>,

      categoryValues: <?php echo json_encode($categoryChartValues); ?>,

      ingredientLabels: <?php
                        echo json_encode($ingredientChartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                        ?>,

      ingredientValues: <?php echo json_encode($ingredientChartValues); ?>,

      stockTrendLabels: <?php
                        echo json_encode($stockTrendLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                        ?>,

      stockTrendValues: <?php echo json_encode($stockTrendValues); ?>
    };
  </script>

  <!-- Chart.js Library -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

  <!-- External Chef Financial Charts -->
  <script src="javascript/financial-charts.js"></script>

  <!-- Automatic Dashboard Refresh -->
  <script src="javascript/dashboard-refresh.js"></script>

</body>

</html>