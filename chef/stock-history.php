<?php

// Protect the chef's page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Store stock movement records
$stockHistory = [];
$search = isset($_GET["search"]) && is_string($_GET["search"])
  ? trim($_GET["search"])
  : "";

$movement = isset($_GET["movement"]) && is_string($_GET["movement"])
  ? $_GET["movement"]
  : "all";

$allowedMovements = ["all", "stock_in", "stock_out"];

if (!in_array($movement, $allowedMovements, true)) {
  $movement = "all";
}

// Get and validate the date filters
$fromDate = isset($_GET["from_date"]) && is_string($_GET["from_date"])
  ? $_GET["from_date"]
  : "";

$toDate = isset($_GET["to_date"]) && is_string($_GET["to_date"])
  ? $_GET["to_date"]
  : "";

// Validate the date format
if ($fromDate !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
  $fromDate = "";
}

if ($toDate !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
  $toDate = "";
}

// Validate that the dates actually exist
if ($fromDate !== "" && !checkdate(
  (int) substr($fromDate, 5, 2),
  (int) substr($fromDate, 8, 2),
  (int) substr($fromDate, 0, 4)
)) {
  $fromDate = "";
}

if ($toDate !== "" && !checkdate(
  (int) substr($toDate, 5, 2),
  (int) substr($toDate, 8, 2),
  (int) substr($toDate, 0, 4)
)) {
  $toDate = "";
}

// Fetch the latest stock movements, optionally filtered by ingredient
$historyStmt = $conn->prepare("
    SELECT
        t.id,
        t.transaction_type,
        t.quantity,
        t.previous_quantity,
        t.new_quantity,
        t.reason,
        t.created_at,
        s.ingredient_name,
        s.unit,
        u.fullname AS chef_name
    FROM kitchen_stock_transactions AS t
    INNER JOIN kitchen_stock AS s ON t.stock_id = s.id
    INNER JOIN users AS u ON t.chef_id = u.id
    WHERE s.ingredient_name LIKE ?
    AND (? = 'all' OR t.transaction_type = ?)
    AND (? = '' OR t.created_at >= ?)
    AND (? = '' OR t.created_at < DATE_ADD(?, INTERVAL 1 DAY))
    ORDER BY t.created_at DESC, t.id DESC
    LIMIT 100
");

$searchTerm = "%" . $search . "%";

if ($historyStmt) {

  if ($historyStmt->bind_param(
    "sssssss",
    $searchTerm,
    $movement,
    $movement,
    $fromDate,
    $fromDate,
    $toDate,
    $toDate
  )) {

    if ($historyStmt->execute()) {

      $historyResult = $historyStmt->get_result();

      while ($row = $historyResult->fetch_assoc()) {
        $stockHistory[] = $row;
      }
    } else {
      error_log("Unable to fetch stock history: " . $historyStmt->error);
    }
  } else {
    error_log("Unable to bind stock history search: " . $historyStmt->error);
  }

  $historyStmt->close();
} else {
  error_log("Unable to prepare stock history query: " . $conn->error);
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>Stock History | Starian Hotel</title>

  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/chef.css?v=20261212-stock-history-clear-button">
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

      <div class="page-heading stock-history-heading">

        <i class="fa-solid fa-clock-rotate-left stock-history-heading-icon" aria-hidden="true"></i>

        <div>
          <h1>Stock History</h1>
          <p>Track ingredients received and used in the kitchen.</p>
        </div>

        <a class="stock-history-back-button" href="stock.php">
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
          Go Back
        </a>

      </div>

      <section class="panel stock-history-panel" aria-label="Recent stock movements">

        <div class="stock-toolbar stock-history-toolbar">

          <div>
            <h2>Recent Stock Movements</h2>
            <p>
              <?php echo $search !== "" ? "Filtered by ingredient name." : "Showing the latest stock transactions."; ?>
            </p>
          </div>

          <div class="stock-history-toolbar-actions">
            <form class="stock-history-search-form" method="get" action="stock-history.php" role="search">
              <label class="sr-only" for="stock-history-search">Search by ingredient</label>
              <input
                type="search"
                id="stock-history-search"
                name="search"
                maxlength="150"
                value="<?php echo htmlspecialchars($search, ENT_QUOTES, "UTF-8"); ?>"
                placeholder="Search ingredient">

              <select name="movement" id="stock-history-movement">
                <option value="all" <?php echo $movement === "all" ? "selected" : ""; ?>>
                  All Movements
                </option>

                <option value="stock_in" <?php echo $movement === "stock_in" ? "selected" : ""; ?>>
                  Stock In
                </option>

                <option value="stock_out" <?php echo $movement === "stock_out" ? "selected" : ""; ?>>
                  Stock Out
                </option>
              </select>

              <label class="sr-only" for="stock-history-from">From date</label>
              <input
                type="date"
                id="stock-history-from"
                name="from_date"
                value="<?php echo htmlspecialchars($fromDate, ENT_QUOTES, "UTF-8"); ?>">

              <label class="sr-only" for="stock-history-to">To date</label>
              <input
                type="date"
                id="stock-history-to"
                name="to_date"
                value="<?php echo htmlspecialchars($toDate, ENT_QUOTES, "UTF-8"); ?>">

              <button type="submit" aria-label="Search stock history">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                Search
              </button>
              <?php if ($search !== "" || $movement !== "all" || $fromDate !== "" || $toDate !== ""): ?>
                <a href="stock-history.php" class="stock-history-clear-search">
                  Clear Filters
                </a>
              <?php endif; ?>
            </form>

            <a href="stock-movement.php" class="stock-add-button">
              <i class="fa-solid fa-plus" aria-hidden="true"></i>
              Record Movement
            </a>
          </div>

        </div>

        <div class="table-scroll">

          <table class="stock-history-table">

            <thead>
              <tr>
                <th>Date</th>
                <th>Ingredient</th>
                <th>Movement</th>
                <th>Quantity</th>
                <th>Previous Stock</th>
                <th>New Stock</th>
                <th>Reason</th>
                <th>Recorded By</th>
              </tr>
            </thead>

            <tbody>

              <?php if (!empty($stockHistory)): ?>

                <?php foreach ($stockHistory as $record): ?>

                  <?php
                  $isStockIn = $record["transaction_type"] === "stock_in";
                  ?>

                  <tr>

                    <td>
                      <?php
                      echo htmlspecialchars(
                        date("d M Y, H:i", strtotime($record["created_at"])),
                        ENT_QUOTES,
                        "UTF-8"
                      );
                      ?>
                    </td>

                    <td>
                      <strong>
                        <?php echo htmlspecialchars($record["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>
                      </strong>
                    </td>

                    <td>

                      <?php if ($isStockIn): ?>

                        <span class="stock-history-in">
                          <i class="fa-solid fa-arrow-down" aria-hidden="true"></i>
                          Stock In
                        </span>

                      <?php else: ?>

                        <span class="stock-history-out">
                          <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
                          Stock Out
                        </span>

                      <?php endif; ?>

                    </td>

                    <td>
                      <?php echo number_format((float) $record["quantity"], 2); ?>
                      <?php echo htmlspecialchars($record["unit"], ENT_QUOTES, "UTF-8"); ?>
                    </td>

                    <td>
                      <?php echo number_format((float) $record["previous_quantity"], 2); ?>
                    </td>

                    <td>
                      <strong>
                        <?php echo number_format((float) $record["new_quantity"], 2); ?>
                      </strong>
                    </td>

                    <td>
                      <?php echo htmlspecialchars($record["reason"], ENT_QUOTES, "UTF-8"); ?>
                    </td>

                    <td>
                      <?php echo htmlspecialchars($record["chef_name"], ENT_QUOTES, "UTF-8"); ?>
                    </td>

                  </tr>

                <?php endforeach; ?>

              <?php else: ?>

                <tr>
                  <td colspan="8">
                    <?php echo $search !== ""
                      ? "No stock movements found for that ingredient."
                      : "No stock movements have been recorded yet."; ?>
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