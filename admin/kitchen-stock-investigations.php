<?php

// Protect the page so only administrators can access it
require_once __DIR__ . "/includes/auth.php";

// Connect to the Starian Hotel database
require_once __DIR__ . "/../php/db.php";

// INVESTIGATION FILTERS

$staffSearch = trim($_GET["staff"] ?? "");

$alertType = trim($_GET["alert_type"] ?? "");

$statusFilter = $_GET["status"] ?? "all";

$allowedStatuses = [
  "all",
  "open",
  "under_review",
  "resolved"
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
  $statusFilter = "all";
}

$dateFrom = $_GET["date_from"] ?? "";
$dateTo = $_GET["date_to"] ?? "";

// Validate dates
if (
  $dateFrom !== "" &&
  (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) ||
    !strtotime($dateFrom))
) {
  $dateFrom = "";
}

if (
  $dateTo !== "" &&
  (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) ||
    !strtotime($dateTo))
) {
  $dateTo = "";
}

if ($dateFrom !== "" && $dateTo !== "" && $dateFrom > $dateTo) {
  $dateFrom = "";
  $dateTo = "";
}

// ------------------------------------
// FETCH FILTERED INVESTIGATION RECORDS
// ------------------------------------

$investigations = [];

$investigationQuery = "
    SELECT
        i.*,
        creator.fullname AS created_by_name,
        investigator.fullname AS investigated_by_name
    FROM kitchen_stock_audit_investigations i
    LEFT JOIN users creator ON i.created_by = creator.id
    LEFT JOIN users investigator ON i.investigated_by = investigator.id
    WHERE 1=1
";

$filterTypes = "";
$filterValues = [];

// Search by staff member
if ($staffSearch !== "") {
  $investigationQuery .= "
        AND (
            creator.fullname LIKE ?
            OR investigator.fullname LIKE ?
        )
    ";

  $searchValue = "%" . $staffSearch . "%";

  $filterTypes .= "ss";
  $filterValues[] = $searchValue;
  $filterValues[] = $searchValue;
}

// Filter by alert type
if ($alertType !== "") {
  $investigationQuery .= " AND i.alert_type = ?";

  $filterTypes .= "s";
  $filterValues[] = $alertType;
}

// Filter by status
if ($statusFilter !== "all") {
  $investigationQuery .= " AND i.status = ?";

  $filterTypes .= "s";
  $filterValues[] = $statusFilter;
}

// Filter by start date
if ($dateFrom !== "") {
  $investigationQuery .= " AND DATE(i.created_at) >= ?";

  $filterTypes .= "s";
  $filterValues[] = $dateFrom;
}

// Filter by end date
if ($dateTo !== "") {
  $investigationQuery .= " AND DATE(i.created_at) <= ?";

  $filterTypes .= "s";
  $filterValues[] = $dateTo;
}

$investigationQuery .= "
    ORDER BY
        CASE
            WHEN i.status = 'open' THEN 1
            WHEN i.status = 'under_review' THEN 2
            WHEN i.status = 'resolved' THEN 3
        END,
        i.created_at DESC
";

$investigationStmt = $conn->prepare($investigationQuery);

if ($investigationStmt) {

  if (!empty($filterValues)) {
    $investigationStmt->bind_param(
      $filterTypes,
      ...$filterValues
    );
  }

  $investigationStmt->execute();

  $investigationResult = $investigationStmt->get_result();

  while ($row = $investigationResult->fetch_assoc()) {
    $investigations[] = $row;
  }

  $investigationStmt->close();
}

// ------------------------------------
// INVESTIGATION SUMMARY
// ------------------------------------

$totalInvestigations = count($investigations);

$openInvestigations = 0;
$underReviewInvestigations = 0;
$resolvedInvestigations = 0;

foreach ($investigations as $investigation) {

  if ($investigation["status"] === "open") {
    $openInvestigations++;
  }

  if ($investigation["status"] === "under_review") {
    $underReviewInvestigations++;
  }

  if ($investigation["status"] === "resolved") {
    $resolvedInvestigations++;
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

  <meta charset="UTF-8">

  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title>Kitchen Stock Investigations | Starian Hotel Admin</title>

  <link rel="stylesheet"
    href="css/admin.css?v=<?php echo filemtime(__DIR__ . '/css/admin.css'); ?>">

  <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

</head>

<body class="stock-investigations-page">

  <div class="admin-shell">

    <input class="menu-checkbox" type="checkbox" id="admin-menu">

    <aside class="sidebar">
      <a class="brand" href="index.php">
        <img src="../img/starianlogo.png" alt="">
        <span class="brand-name">Starian <span>Hotel</span></span>
      </a>

      <div class="admin-identity">
        <span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span>
        <span>
          <strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong>
          <small>Administrator</small>
        </span>
      </div>

      <nav class="side-nav" aria-label="Admin navigation">
        <a href="index.php"><i class="fa-solid fa-house"></i>Dashboard</a>
        <a href="rooms.php"><i class="fa-solid fa-bed"></i>Rooms</a>
        <a href="menu-orders.php"><i class="fa-solid fa-utensils"></i>Menu</a>
        <a href="recent-orders.php"><i class="fa-solid fa-clock-rotate-left"></i>Recent Orders</a>
        <a href="orders.php"><i class="fa-solid fa-receipt"></i>Orders</a>
        <a href="bookings.php"><i class="fa-regular fa-calendar-check"></i>Bookings</a>
        <a href="customers.php"><i class="fa-solid fa-users"></i>Customers</a>
        <a href="staff.php"><i class="fa-solid fa-user-group"></i>Staff</a>
        <a href="staff-conversations.php"><i class="fa-solid fa-comments"></i>Staff Conversations</a>
        <a href="former-staff.php"><i class="fa-solid fa-user-clock"></i>Former Staff</a>
        <a href="kitchen-stock-audit.php"><i class="fa-solid fa-clipboard-check"></i>Kitchen Stock Audit</a>
        <a class="active" href="kitchen-stock-investigations.php" aria-current="page"><i class="fa-solid fa-shield-halved"></i>Stock Investigations</a>
        <a href="reports.php"><i class="fa-solid fa-chart-column"></i>Reports</a>
        <a href="contact-messages.php"><i class="fa-regular fa-envelope"></i>Contact Messages</a>
      </nav>

      <p class="sidebar-motto">Better Service<span>Better Stays</span></p>
    </aside>

    <main class="workspace investigations-overview">

      <header class="topbar">

        <label class="menu-toggle" for="admin-menu" aria-label="Toggle admin menu">
          <i class="fa-solid fa-bars"></i>
        </label>

        <div>
          <h1>Kitchen Stock Investigations</h1>
          <p>Review and manage suspicious kitchen stock activities.</p>
        </div>

        <a href="kitchen-stock-audit.php" class="btn btn-primary">
          <i class="fa-solid fa-arrow-left"></i>
          Back to Stock Audit
        </a>

      </header>

      <section class="summary-grid investigation-summary">

        <div class="summary-card">
          <div class="summary-icon blue">
            <i class="fa-solid fa-folder-open"></i>
          </div>

          <div>
            <p>Total Investigations</p>
            <h3><?php echo $totalInvestigations; ?></h3>
          </div>
        </div>

        <div class="summary-card">
          <div class="summary-icon red">
            <i class="fa-solid fa-exclamation-circle"></i>
          </div>

          <div>
            <p>Open</p>
            <h3><?php echo $openInvestigations; ?></h3>
          </div>
        </div>

        <div class="summary-card">
          <div class="summary-icon orange">
            <i class="fa-solid fa-magnifying-glass"></i>
          </div>

          <div>
            <p>Under Review</p>
            <h3><?php echo $underReviewInvestigations; ?></h3>
          </div>
        </div>

        <div class="summary-card">
          <div class="summary-icon green">
            <i class="fa-solid fa-circle-check"></i>
          </div>

          <div>
            <p>Resolved</p>
            <h3><?php echo $resolvedInvestigations; ?></h3>
          </div>
        </div>

      </section>

      <section class="panel">

        <div class="panel-heading">

          <h2>
            <i class="fa-solid fa-clipboard-list"></i>
            Investigation Records
          </h2>

        </div>

        <!-- INVESTIGATION FILTERS -->

        <form method="GET" class="audit-filters">

          <div class="form-group">
            <label for="staff">Staff Member</label>

            <input
              type="text"
              name="staff"
              id="staff"
              placeholder="Search staff name..."
              value="<?php echo htmlspecialchars($staffSearch); ?>">
          </div>

          <div class="form-group">
            <label for="alert_type">Alert Type</label>

            <select name="alert_type" id="alert_type">

              <option value="">All Alert Types</option>

              <?php
              $alertTypes = [
                "Repeated Large Deductions",
                "Repeated Ingredient Deductions",
                "Missing Deduction Reason",
                "Frequent Daily Deductions"
              ];
              ?>

              <?php foreach ($alertTypes as $type): ?>

                <option
                  value="<?php echo htmlspecialchars($type); ?>"
                  <?php echo $alertType === $type ? "selected" : ""; ?>>
                  <?php echo htmlspecialchars($type); ?>
                </option>

              <?php endforeach; ?>

            </select>
          </div>

          <div class="form-group">
            <label for="status">Investigation Status</label>

            <select name="status" id="status">

              <option value="all" <?php echo $statusFilter === "all" ? "selected" : ""; ?>>
                All Statuses
              </option>

              <option value="open" <?php echo $statusFilter === "open" ? "selected" : ""; ?>>
                Open
              </option>

              <option value="under_review" <?php echo $statusFilter === "under_review" ? "selected" : ""; ?>>
                Under Review
              </option>

              <option value="resolved" <?php echo $statusFilter === "resolved" ? "selected" : ""; ?>>
                Resolved
              </option>

            </select>
          </div>

          <div class="form-group">
            <label for="date_from">Date From</label>

            <input
              type="date"
              name="date_from"
              id="date_from"
              value="<?php echo htmlspecialchars($dateFrom); ?>">
          </div>

          <div class="form-group">
            <label for="date_to">Date To</label>

            <input
              type="date"
              name="date_to"
              id="date_to"
              value="<?php echo htmlspecialchars($dateTo); ?>">
          </div>

          <div class="filter-actions">

            <button type="submit" class="btn btn-primary">
              <i class="fa-solid fa-filter"></i>
              Apply Filters
            </button>

            <a href="kitchen-stock-investigations.php" class="btn">
              <i class="fa-solid fa-rotate-left"></i>
              Reset
            </a>

          </div>

        </form>

        <?php if (!empty($investigations)): ?>

          <div class="table-responsive">

            <table class="data-table">

              <thead>
                <tr>
                  <th>Alert Type</th>
                  <th>Description</th>
                  <th>Status</th>
                  <th>Created</th>
                  <th>Action</th>
                </tr>
              </thead>

              <tbody>

                <?php foreach ($investigations as $investigation): ?>

                  <tr>

                    <td>
                      <strong>
                        <?php echo htmlspecialchars($investigation["alert_type"]); ?>
                      </strong>
                    </td>

                    <td>
                      <?php echo htmlspecialchars($investigation["alert_description"]); ?>
                    </td>

                    <td>
                      <span class="investigation-status status-<?php echo htmlspecialchars($investigation["status"]); ?>">
                        <?php echo htmlspecialchars(ucwords(str_replace("_", " ", $investigation["status"]))); ?>
                      </span>
                    </td>

                    <td>
                      <?php echo date("d M Y, H:i", strtotime($investigation["created_at"])); ?>
                    </td>

                    <td>
                      <a
                        href="view-kitchen-stock-investigation.php?id=<?php echo (int)$investigation['id']; ?>"
                        class="btn btn-primary">
                        <i class="fa-solid fa-eye"></i>
                        View Investigation
                      </a>
                    </td>

                  </tr>

                <?php endforeach; ?>

              </tbody>

            </table>

          </div>

        <?php else: ?>

          <div class="empty-state investigation-empty-state">

            <i class="fa-solid fa-shield-halved"></i>

            <h3>No Investigations Yet</h3>

            <p>
              No suspicious stock activity has been detected.
              New alerts will appear here automatically when detected.
            </p>

          </div>

        <?php endif; ?>

      </section>

    </main>

  </div>

</body>

</html>