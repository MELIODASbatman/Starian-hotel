<?php

// Protect the page so only administrators can access it
require_once __DIR__ . "/includes/auth.php";

// Connect to the Starian Hotel database
require_once __DIR__ . "/../php/db.php";

// ------------------------------------
// AUDIT FILTERS
// ------------------------------------

$staffSearch = trim($_GET["staff"] ?? "");
$ingredientSearch = trim($_GET["ingredient"] ?? "");

$activityFilter = $_GET["type"] ?? "all";

$allowedActivityTypes = [
  "all",
  "stock_in",
  "stock_out",
  "ingredient_edit"
];

if (!in_array($activityFilter, $allowedActivityTypes, true)) {
  $activityFilter = "all";
}

$dateFrom = $_GET["date_from"] ?? "";
$dateTo = $_GET["date_to"] ?? "";

// Validate date formats
if (
  !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) ||
  !strtotime($dateFrom)
) {
  $dateFrom = "";
}

if (
  !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) ||
  !strtotime($dateTo)
) {
  $dateTo = "";
}

// Prevent an invalid date range
if ($dateFrom !== "" && $dateTo !== "" && $dateFrom > $dateTo) {
  $dateFrom = "";
  $dateTo = "";
}

// Retrieve kitchen stock audit records
// ------------------------------------
// BUILD AUDIT FILTER QUERY
// ------------------------------------

$auditQuery = "
    SELECT *
    FROM (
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
            u.fullname AS staff_name,
            u.role AS staff_role,
            NULL AS field_name,
            NULL AS old_value,
            NULL AS new_value
        FROM kitchen_stock_transactions t
        INNER JOIN kitchen_stock s ON t.stock_id = s.id
        LEFT JOIN users u ON t.chef_id = u.id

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
            u.fullname AS staff_name,
            u.role AS staff_role,
            e.field_name,
            e.old_value,
            e.new_value
        FROM kitchen_stock_edit_logs e
        INNER JOIN kitchen_stock s ON e.stock_id = s.id
        LEFT JOIN users u ON e.chef_id = u.id

    ) AS audit_records

    WHERE 1=1
";

$filterTypes = "";
$filterValues = [];

// Staff filter
if ($staffSearch !== "") {
  $auditQuery .= " AND staff_name LIKE ?";
  $filterTypes .= "s";
  $filterValues[] = "%" . $staffSearch . "%";
}

// Ingredient filter
if ($ingredientSearch !== "") {
  $auditQuery .= " AND ingredient_name LIKE ?";
  $filterTypes .= "s";
  $filterValues[] = "%" . $ingredientSearch . "%";
}

// Activity type filter
if ($activityFilter === "stock_in") {
  $auditQuery .= " AND transaction_type = 'stock_in'";
} elseif ($activityFilter === "stock_out") {
  $auditQuery .= " AND transaction_type = 'stock_out'";
} elseif ($activityFilter === "ingredient_edit") {
  $auditQuery .= " AND activity_type = 'ingredient_edit'";
}

// Start date filter
if ($dateFrom !== "") {
  $auditQuery .= " AND created_at >= ?";
  $filterTypes .= "s";
  $filterValues[] = $dateFrom . " 00:00:00";
}

// End date filter
if ($dateTo !== "") {
  $auditQuery .= " AND created_at <= ?";
  $filterTypes .= "s";
  $filterValues[] = $dateTo . " 23:59:59";
}

$auditQuery .= "
    ORDER BY created_at DESC, activity_id DESC
    LIMIT 100
";

// Execute prepared query
$auditStmt = $conn->prepare($auditQuery);

$auditRecords = [];

if ($auditStmt) {

  if (!empty($filterValues)) {
    $auditStmt->bind_param($filterTypes, ...$filterValues);
  }

  if ($auditStmt->execute()) {
    $auditResult = $auditStmt->get_result();

    while ($row = $auditResult->fetch_assoc()) {
      $auditRecords[] = $row;
    }
  }
}

// ------------------------------------
// LARGE STOCK DEDUCTION REVIEW
// ------------------------------------

$largeDeductionQuery = "
    SELECT
        t.id,
        t.quantity,
        t.previous_quantity,
        t.new_quantity,
        t.reason,
        t.created_at,
        s.ingredient_name,
        s.unit,
        u.fullname AS staff_name,
        u.role AS staff_role
    FROM kitchen_stock_transactions t
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    LEFT JOIN users u ON t.chef_id = u.id
    WHERE t.transaction_type = 'stock_out'
    AND t.quantity >= 10
";

$largeDeductionTypes = "";
$largeDeductionValues = [];

// Filter by staff member
if ($staffSearch !== "") {
  $largeDeductionQuery .= " AND u.fullname LIKE ?";
  $largeDeductionTypes .= "s";
  $largeDeductionValues[] = "%" . $staffSearch . "%";
}

// Filter by ingredient
if ($ingredientSearch !== "") {
  $largeDeductionQuery .= " AND s.ingredient_name LIKE ?";
  $largeDeductionTypes .= "s";
  $largeDeductionValues[] = "%" . $ingredientSearch . "%";
}

// Filter by start date
if ($dateFrom !== "") {
  $largeDeductionQuery .= " AND t.created_at >= ?";
  $largeDeductionTypes .= "s";
  $largeDeductionValues[] = $dateFrom . " 00:00:00";
}

// Filter by end date
if ($dateTo !== "") {
  $largeDeductionQuery .= " AND t.created_at <= ?";
  $largeDeductionTypes .= "s";
  $largeDeductionValues[] = $dateTo . " 23:59:59";
}

$largeDeductionQuery .= "
    ORDER BY t.created_at DESC
    LIMIT 20
";

$largeDeductionStmt = $conn->prepare($largeDeductionQuery);

$largeDeductions = [];

if ($largeDeductionStmt) {

  if (!empty($largeDeductionValues)) {
    $largeDeductionStmt->bind_param(
      $largeDeductionTypes,
      ...$largeDeductionValues
    );
  }

  if ($largeDeductionStmt->execute()) {

    $largeDeductionResult = $largeDeductionStmt->get_result();

    while ($row = $largeDeductionResult->fetch_assoc()) {
      $largeDeductions[] = $row;
    }
  }
}

$auditSummary = [
  "total_movements" => 0,
  "stock_additions" => 0,
  "stock_deductions" => 0,
  "ingredient_edits" => 0
];

$summaryQuery = "
  SELECT
    (SELECT COUNT(*) FROM kitchen_stock_transactions) +
      (SELECT COUNT(*) FROM kitchen_stock_edit_logs) AS total_movements,
    (SELECT COUNT(*) FROM kitchen_stock_transactions WHERE transaction_type = 'stock_in') AS stock_additions,
    (SELECT COUNT(*) FROM kitchen_stock_transactions WHERE transaction_type = 'stock_out') AS stock_deductions,
    (SELECT COUNT(*) FROM kitchen_stock_edit_logs) AS ingredient_edits
";

$summaryResult = $conn->query($summaryQuery);
if ($summaryResult && $summaryRow = $summaryResult->fetch_assoc()) {
  $auditSummary = $summaryRow;
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <meta name="description" content="Starian Hotel Kitchen Stock Audit">

  <title>Kitchen Stock Audit | Starian Hotel Admin</title>

  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link
    rel="stylesheet"
    href="css/admin.css?v=<?php echo filemtime(__DIR__ . '/css/admin.css'); ?>">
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
          <strong><?php echo htmlspecialchars($adminName); ?></strong>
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

        <a href="menu-orders.php">
          <i class="fa-solid fa-utensils"></i>Menu / Orders
        </a>

        <a href="bookings.php">
          <i class="fa-regular fa-calendar-check"></i>Bookings
        </a>

        <a href="customers.php">
          <i class="fa-solid fa-users"></i>Customers
        </a>

        <a href="staff.php">
          <i class="fa-solid fa-user-group"></i>Staff
        </a>

        <a href="staff-conversations.php">
          <i class="fa-solid fa-comments"></i>Staff Conversations
        </a>

        <a href="former-staff.php">
          <i class="fa-solid fa-user-clock"></i>Former Staff
        </a>

        <a href="kitchen-stock-audit.php" class="active" aria-current="page">
          <i class="fa-solid fa-clipboard-check"></i>Kitchen Stock Audit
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

        <label class="menu-toggle" for="admin-menu">
          <i class="fa-solid fa-bars"></i>
        </label>

        <span class="topbar-spacer"></span>

        <?php require __DIR__ . "/includes/notification-widget.php"; ?>

        <div class="top-admin">
          <span class="admin-avatar">
            <i class="fa-solid fa-user-shield"></i>
          </span>

          <span>
            <strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong>
            <small>Administrator</small>
          </span>
        </div>

        <form class="admin-logout-form" method="post" action="../logout.php">

          <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

          <button class="logout-link" type="submit">
            <i class="fa-solid fa-right-from-bracket"></i>
            Log out
          </button>

        </form>

      </header>

      <main class="page-content audit-page">

        <div class="page-heading">
          <div>
            <h1>Kitchen Stock Audit</h1>
            <p>
              Monitor kitchen inventory activities, staff actions and stock changes.
            </p>
          </div>

          <span class="date-chip">
            <i class="fa-regular fa-calendar"></i>
            <?php echo date("d M Y"); ?>
          </span>
        </div>

        <!-- Audit Summary Cards -->

        <section class="stat-grid" aria-label="Kitchen stock audit summary">

          <article class="stat-card">
            <span class="stat-icon">
              <i class="fa-solid fa-clipboard-list"></i>
            </span>

            <div>
              <span class="stat-label">Total Movements</span>
              <strong class="stat-value">
                <?php echo number_format((int)$auditSummary["total_movements"]); ?>
              </strong>
              <span class="stat-foot">All recorded stock movements</span>
            </div>
          </article>

          <article class="stat-card">
            <span class="stat-icon green">
              <i class="fa-solid fa-circle-arrow-down"></i>
            </span>

            <div>
              <span class="stat-label">Stock Additions</span>
              <strong class="stat-value">
                <?php echo number_format((int)$auditSummary["stock_additions"]); ?>
              </strong>
              <span class="stat-foot">Ingredients added</span>
            </div>
          </article>

          <article class="stat-card">
            <span class="stat-icon orange">
              <i class="fa-solid fa-circle-arrow-up"></i>
            </span>

            <div>
              <span class="stat-label">Stock Deductions</span>
              <strong class="stat-value">
                <?php echo number_format((int)$auditSummary["stock_deductions"]); ?>
              </strong>
              <span class="stat-foot">Ingredients deducted</span>
            </div>
          </article>

          <article class="stat-card">
            <span class="stat-icon purple">
              <i class="fa-solid fa-pen-to-square"></i>
            </span>

            <div>
              <span class="stat-label">Ingredient Edits</span>
              <strong class="stat-value">
                <?php echo number_format((int)$auditSummary["ingredient_edits"]); ?>
              </strong>
              <span class="stat-foot">Recorded ingredient changes</span>
            </div>
          </article>

        </section>

        <!-- Audit Filters -->

        <section class="panel">

          <div class="panel-heading">
            <h2>
              <i class="fa-solid fa-filter"></i>
              Filter Audit Records
            </h2>
          </div>

          <form method="GET" action="kitchen-stock-audit.php" class="filter-form">

            <div class="form-group">
              <label for="staff">Staff Member</label>

              <input
                type="text"
                id="staff"
                name="staff"
                placeholder="Search staff name"
                value="<?php echo htmlspecialchars($staffSearch); ?>">
            </div>

            <div class="form-group">
              <label for="ingredient">Ingredient</label>

              <input
                type="text"
                id="ingredient"
                name="ingredient"
                placeholder="Search ingredient"
                value="<?php echo htmlspecialchars($ingredientSearch); ?>">
            </div>

            <div class="form-group">
              <label for="type">Activity Type</label>

              <select id="type" name="type">

                <option value="all" <?php echo $activityFilter === "all" ? "selected" : ""; ?>>
                  All Activities
                </option>

                <option value="stock_in" <?php echo $activityFilter === "stock_in" ? "selected" : ""; ?>>
                  Stock Additions
                </option>

                <option value="stock_out" <?php echo $activityFilter === "stock_out" ? "selected" : ""; ?>>
                  Stock Deductions
                </option>

                <option value="ingredient_edit" <?php echo $activityFilter === "ingredient_edit" ? "selected" : ""; ?>>
                  Ingredient Edits
                </option>

              </select>
            </div>

            <div class="form-group">
              <label for="date_from">Date From</label>

              <input
                type="date"
                id="date_from"
                name="date_from"
                value="<?php echo htmlspecialchars($dateFrom); ?>">
            </div>

            <div class="form-group">
              <label for="date_to">Date To</label>

              <input
                type="date"
                id="date_to"
                name="date_to"
                value="<?php echo htmlspecialchars($dateTo); ?>">
            </div>

            <div class="filter-actions">

              <button type="submit" class="primary-button">
                <i class="fa-solid fa-filter"></i>
                Apply Filters
              </button>

              <a href="kitchen-stock-audit.php" class="secondary-button">
                <i class="fa-solid fa-rotate-left"></i>
                Clear Filters
              </a>

            </div>

          </form>

        </section>

        <!-- Large Stock Deduction Review -->

        <section class="panel audit-review-panel">

          <div class="panel-heading">

            <h2>
              <i class="fa-solid fa-triangle-exclamation"></i>
              Large Stock Deductions Requiring Review
            </h2>

            <span class="date-chip">
              <?php echo count($largeDeductions); ?> Records
            </span>

          </div>

          <?php if (!empty($largeDeductions)): ?>

            <div class="table-responsive">

              <table class="data-table audit-table">

                <thead>
                  <tr>
                    <th>Date</th>
                    <th>Staff Member</th>
                    <th>Ingredient</th>
                    <th>Quantity Deducted</th>
                    <th>Remaining Stock</th>
                    <th>Reason</th>
                  </tr>
                </thead>

                <tbody>

                  <?php foreach ($largeDeductions as $deduction): ?>

                    <tr>

                      <td>
                        <?php
                        echo date(
                          "d M Y, H:i",
                          strtotime($deduction["created_at"])
                        );
                        ?>
                      </td>

                      <td>
                        <strong>
                          <?php echo htmlspecialchars($deduction["staff_name"] ?? "Unknown Staff"); ?>
                        </strong>

                        <small>
                          <?php echo htmlspecialchars(ucfirst($deduction["staff_role"] ?? "Unknown Role")); ?>
                        </small>
                      </td>

                      <td>
                        <?php echo htmlspecialchars($deduction["ingredient_name"]); ?>
                      </td>

                      <td>
                        <span class="status-badge audit-large-deduction">
                          <i class="fa-solid fa-arrow-down"></i>
                          <?php echo number_format((float)$deduction["quantity"], 2); ?>
                          <?php echo htmlspecialchars($deduction["unit"]); ?>
                        </span>
                      </td>

                      <td>
                        <?php echo number_format((float)$deduction["new_quantity"], 2); ?>
                        <?php echo htmlspecialchars($deduction["unit"]); ?>
                      </td>

                      <td>
                        <?php echo htmlspecialchars($deduction["reason"] ?? "No reason provided"); ?>
                      </td>

                    </tr>

                  <?php endforeach; ?>

                </tbody>

              </table>

            </div>

          <?php else: ?>

            <p class="empty-state">
              <i class="fa-solid fa-circle-check"></i>
              No large stock deductions found for the selected filters.
            </p>

          <?php endif; ?>

        </section>

        <!-- Kitchen Stock Audit Records -->

        <section class="panel">

          <div class="panel-heading">
            <h2>
              <i class="fa-solid fa-clock-rotate-left"></i>
              Recent Kitchen Activities
            </h2>

            <span class="date-chip">
              Latest 100 records
            </span>
          </div>

          <div class="table-responsive">

            <table class="data-table audit-table">

              <thead>
                <tr>
                  <th>Date</th>
                  <th>Staff Member</th>
                  <th>Ingredient</th>
                  <th>Activity</th>
                  <th>Details</th>
                </tr>
              </thead>

              <tbody>

                <?php if (!empty($auditRecords)): ?>

                  <?php foreach ($auditRecords as $record): ?>

                    <tr>

                      <td>
                        <?php
                        echo date(
                          "d M Y, H:i",
                          strtotime($record["created_at"])
                        );
                        ?>
                      </td>

                      <td>
                        <strong>
                          <?php echo htmlspecialchars($record["staff_name"] ?? "Unknown Staff"); ?>
                        </strong>

                        <small>
                          <?php echo htmlspecialchars(ucfirst($record["staff_role"] ?? "Unknown Role")); ?>
                        </small>
                      </td>

                      <td>
                        <strong>
                          <?php echo htmlspecialchars($record["ingredient_name"]); ?>
                        </strong>
                      </td>

                      <td>

                        <?php if ($record["activity_type"] === "stock_movement"): ?>

                          <?php if ($record["transaction_type"] === "stock_in"): ?>

                            <span class="status-badge audit-added">
                              <i class="fa-solid fa-circle-plus"></i>
                              Stock Added
                            </span>

                          <?php elseif ($record["transaction_type"] === "stock_out"): ?>

                            <?php if ((float)$record["quantity"] >= 10): ?>

                              <span class="status-badge audit-large-deduction">
                                <i class="fa-solid fa-triangle-exclamation"></i>
                                Large Deduction
                              </span>

                            <?php else: ?>

                              <span class="status-badge audit-deducted">
                                <i class="fa-solid fa-circle-minus"></i>
                                Stock Deducted
                              </span>

                            <?php endif; ?>

                          <?php endif; ?>

                        <?php else: ?>

                          <span class="status-badge audit-edited">
                            <i class="fa-solid fa-pen-to-square"></i>
                            Ingredient Edited
                          </span>

                        <?php endif; ?>

                      </td>

                      <td>

                        <?php if ($record["activity_type"] === "stock_movement"): ?>

                          <strong>
                            <?php echo number_format((float)$record["quantity"], 2); ?>
                            <?php echo htmlspecialchars($record["unit"]); ?>
                          </strong>

                          <small>
                            Before:
                            <?php echo number_format((float)$record["previous_quantity"], 2); ?>
                            |
                            After:
                            <?php echo number_format((float)$record["new_quantity"], 2); ?>
                          </small>

                          <small>
                            Reason:
                            <?php echo htmlspecialchars($record["reason"]); ?>
                          </small>

                        <?php else: ?>

                          <strong>
                            <?php echo htmlspecialchars(ucwords(str_replace("_", " ", $record["field_name"]))); ?>
                          </strong>

                          <small>
                            Old:
                            <?php echo htmlspecialchars($record["old_value"] ?? "N/A"); ?>
                          </small>

                          <small>
                            New:
                            <?php echo htmlspecialchars($record["new_value"] ?? "N/A"); ?>
                          </small>

                        <?php endif; ?>

                      </td>

                    </tr>

                  <?php endforeach; ?>

                <?php else: ?>

                  <tr>
                    <td colspan="5">
                      No kitchen stock audit records found.
                    </td>
                  </tr>

                <?php endif; ?>

              </tbody>

            </table>

          </div>

        </section>

      </main>

    </div>

  </div>

</body>

</html>