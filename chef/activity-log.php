<?php

// Protect the chef's activity history page
require_once __DIR__ . "/includes/auth.php";

// Connect to the hotel database
require_once __DIR__ . "/../php/db.php";

// ------------------------------------
// ACTIVITY HISTORY FILTERS
// ------------------------------------

// Search by ingredient name
$search = trim($_GET["search"] ?? "");

// Activity type filter
$activityType = $_GET["type"] ?? "all";

$allowedTypes = [
  "all",
  "stock_in",
  "stock_out",
  "ingredient_edit"
];

if (!in_array($activityType, $allowedTypes, true)) {
  $activityType = "all";
}

// Date filters
$dateFrom = $_GET["date_from"] ?? "";
$dateTo = $_GET["date_to"] ?? "";

// Validate date format
if (
  $dateFrom !== "" &&
  !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)
) {
  $dateFrom = "";
}

if (
  $dateTo !== "" &&
  !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)
) {
  $dateTo = "";
}

// Pagination
$recordsPerPage = 10;

$currentPage = filter_var(
  $_GET["page"] ?? 1,
  FILTER_VALIDATE_INT
);

if (!$currentPage || $currentPage < 1) {
  $currentPage = 1;
}

$offset = ($currentPage - 1) * $recordsPerPage;

// ------------------------------------
// BUILD ACTIVITY HISTORY QUERY
// ------------------------------------

$chefId = (int) $_SESSION["user_id"];

$activityQuery = "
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
    ) AS activities
    WHERE 1 = 1
";

// Prepare query parameters
$bindTypes = "ii";
$bindValues = [$chefId, $chefId];

// Search by ingredient name
if ($search !== "") {
  $activityQuery .= " AND ingredient_name LIKE ?";
  $bindTypes .= "s";
  $bindValues[] = "%" . $search . "%";
}

// Filter by activity type
if ($activityType === "stock_in") {
  $activityQuery .= " AND transaction_type = ?";
  $bindTypes .= "s";
  $bindValues[] = "stock_in";
} elseif ($activityType === "stock_out") {
  $activityQuery .= " AND transaction_type = ?";
  $bindTypes .= "s";
  $bindValues[] = "stock_out";
} elseif ($activityType === "ingredient_edit") {
  $activityQuery .= " AND activity_type = ?";
  $bindTypes .= "s";
  $bindValues[] = "ingredient_edit";
}

// Filter by starting date
if ($dateFrom !== "") {
  $activityQuery .= " AND created_at >= ?";
  $bindTypes .= "s";
  $bindValues[] = $dateFrom . " 00:00:00";
}

// Filter by ending date
if ($dateTo !== "") {
  $activityQuery .= " AND created_at <= ?";
  $bindTypes .= "s";
  $bindValues[] = $dateTo . " 23:59:59";
}

// Sort newest activities first
$activityQuery .= " ORDER BY created_at DESC, activity_id DESC";

// ------------------------------------
// EXPORT ACTIVITY HISTORY TO EXCEL
// ------------------------------------

if (isset($_GET["export"]) && $_GET["export"] === "excel") {

  require_once __DIR__ . "/../vendor/autoload.php";

  $exportStmt = $conn->prepare($activityQuery);

  if (!$exportStmt) {
    error_log("Excel export preparation failed: " . $conn->error);
    die("Unable to export activity history.");
  }

  // Bind the existing filter parameters
  $exportParams = [$bindTypes];

  foreach ($bindValues as $key => $value) {
    $exportParams[] = &$bindValues[$key];
  }

  call_user_func_array(
    [$exportStmt, "bind_param"],
    $exportParams
  );

  if (!$exportStmt->execute()) {
    error_log("Excel export failed: " . $exportStmt->error);
    die("Unable to export activity history.");
  }

  $exportResult = $exportStmt->get_result();

  $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

  $sheet = $spreadsheet->getActiveSheet();
  $sheet->setTitle("Kitchen Activity");

  // Excel headings
  $headers = [
    "Date",
    "Ingredient",
    "Activity",
    "Quantity",
    "Unit",
    "Previous Quantity",
    "New Quantity",
    "Field Changed",
    "Previous Value",
    "New Value",
    "Reason"
  ];

  $sheet->fromArray($headers, null, "A1");

  $rowNumber = 2;

  while ($activity = $exportResult->fetch_assoc()) {

    $isMovement = $activity["activity_type"] === "stock_movement";

    $activityName = $isMovement
      ? ($activity["transaction_type"] === "stock_in"
        ? "Stock Added"
        : "Stock Deducted")
      : "Ingredient Updated";

    $rowData = [
      $activity["created_at"],
      $activity["ingredient_name"],
      $activityName,
      $isMovement ? $activity["quantity"] : "",
      $activity["unit"],
      $isMovement ? $activity["previous_quantity"] : "",
      $isMovement ? $activity["new_quantity"] : "",
      $activity["field_name"] ?? "",
      $activity["old_value"] ?? "",
      $activity["new_value"] ?? "",
      $activity["reason"] ?? ""
    ];

    foreach ($rowData as $columnIndex => $value) {

      $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
        $columnIndex + 1
      );

      $sheet->setCellValueExplicit(
        $cell . $rowNumber,
        (string) $value,
        \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
      );
    }

    $rowNumber++;
  }

  $exportStmt->close();

  // Format column headings
  $sheet->getStyle("A1:K1")->getFont()->setBold(true);

  $sheet->getStyle("A1:K1")->getAlignment()
    ->setHorizontal(
      \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
    );

  // Automatically adjust column widths
  foreach (range("A", "K") as $column) {
    $sheet->getColumnDimension($column)->setAutoSize(true);
  }

  // Download Excel file
  $filename = "Kitchen_Activity_History_" . date("Y-m-d") . ".xlsx";

  if (ob_get_length()) {
    ob_end_clean();
  }

  header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
  header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
  header("Cache-Control: max-age=0");

  $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
  $writer->save("php://output");

  $spreadsheet->disconnectWorksheets();
  exit;
}

// ------------------------------------
// EXPORT ACTIVITY HISTORY TO PDF
// ------------------------------------

if (isset($_GET["export"]) && $_GET["export"] === "pdf") {

  require_once __DIR__ . "/../vendor/autoload.php";

  // Prepare the filtered activity query
  $pdfStmt = $conn->prepare($activityQuery);

  if (!$pdfStmt) {
    error_log("PDF export preparation failed: " . $conn->error);
    die("Unable to export activity history.");
  }

  // Bind existing filter parameters
  $pdfParams = [$bindTypes];

  foreach ($bindValues as $key => $value) {
    $pdfParams[] = &$bindValues[$key];
  }

  call_user_func_array(
    [$pdfStmt, "bind_param"],
    $pdfParams
  );

  if (!$pdfStmt->execute()) {
    error_log("PDF export failed: " . $pdfStmt->error);
    die("Unable to export activity history.");
  }

  $pdfResult = $pdfStmt->get_result();

  // Begin PDF HTML
  $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">

        <style>
            body {
                font-family: DejaVu Sans, sans-serif;
                font-size: 9px;
                color: #263247;
            }

            .header {
                text-align: center;
                border-bottom: 3px solid #f28c28;
                padding-bottom: 12px;
                margin-bottom: 20px;
            }

            .header h1 {
                color: #172b4d;
                font-size: 22px;
                margin-bottom: 5px;
            }

            .header p {
                margin: 3px;
                color: #666;
            }

            .report-info {
                margin-bottom: 15px;
                line-height: 1.7;
            }

            table {
                width: 100%;
                border-collapse: collapse;
            }

            th {
                background: #172b4d;
                color: white;
                padding: 7px 4px;
                font-size: 8px;
            }

            td {
                border: 1px solid #ddd;
                padding: 6px 4px;
                font-size: 8px;
            }

            tr:nth-child(even) {
                background: #f5f7fa;
            }

            .footer {
                margin-top: 20px;
                text-align: center;
                color: #777;
                font-size: 8px;
            }
        </style>
    </head>

    <body>

        <div class="header">
            <h1>STARIAN HOTEL</h1>
            <p>Kitchen Activity History Report</p>
            <p>Relax • Dine • Enjoy</p>
        </div>

        <div class="report-info">
            <strong>Generated:</strong> ' . date("d M Y, h:i A") . '<br>
            <strong>Activity Type:</strong> ' . htmlspecialchars($activityType) . '<br>
            <strong>Ingredient Search:</strong> ' . htmlspecialchars($search ?: "All Ingredients") . '<br>
            <strong>Date From:</strong> ' . htmlspecialchars($dateFrom ?: "Any") . '<br>
            <strong>Date To:</strong> ' . htmlspecialchars($dateTo ?: "Any") . '
        </div>

        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Ingredient</th>
                    <th>Activity</th>
                    <th>Quantity</th>
                    <th>Unit</th>
                    <th>Previous Qty</th>
                    <th>New Qty</th>
                    <th>Field</th>
                    <th>Previous Value</th>
                    <th>New Value</th>
                    <th>Reason</th>
                </tr>
            </thead>

            <tbody>
    ';

  while ($activity = $pdfResult->fetch_assoc()) {

    $isMovement = $activity["activity_type"] === "stock_movement";

    $activityName = $isMovement
      ? ($activity["transaction_type"] === "stock_in"
        ? "Stock Added"
        : "Stock Deducted")
      : "Ingredient Updated";

    $rowData = [
      $activity["created_at"],
      $activity["ingredient_name"],
      $activityName,
      $isMovement ? $activity["quantity"] : "",
      $activity["unit"],
      $isMovement ? $activity["previous_quantity"] : "",
      $isMovement ? $activity["new_quantity"] : "",
      $activity["field_name"] ?? "",
      $activity["old_value"] ?? "",
      $activity["new_value"] ?? "",
      $activity["reason"] ?? ""
    ];

    $html .= "<tr>";

    foreach ($rowData as $value) {
      $html .= "<td>" .
        htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8") .
        "</td>";
    }

    $html .= "</tr>";
  }

  $html .= '
            </tbody>
        </table>

        <div class="footer">
            Starian Hotel | Kitchen Management System
        </div>

    </body>
    </html>
    ';

  $pdfStmt->close();

  // Generate PDF
  $options = new \Dompdf\Options();
  $options->set("isRemoteEnabled", false);

  $dompdf = new \Dompdf\Dompdf($options);

  $dompdf->loadHtml($html);
  $dompdf->setPaper("A4", "landscape");
  $dompdf->render();

  // Add page numbers
  $canvas = $dompdf->getCanvas();

  $canvas->page_text(
    750,
    570,
    "Page {PAGE_NUM} of {PAGE_COUNT}",
    null,
    8,
    [0.3, 0.3, 0.3]
  );

  // Download PDF
  $filename = "Kitchen_Activity_History_" . date("Y-m-d") . ".pdf";

  if (ob_get_length()) {
    ob_end_clean();
  }

  $dompdf->stream($filename, [
    "Attachment" => true
  ]);

  exit;
}

// ------------------------------------
// COUNT FILTERED ACTIVITY RECORDS
// ------------------------------------

$countQuery = "
    SELECT COUNT(*) AS total_records
    FROM (" . $activityQuery . ") AS filtered_activities
";

$countStmt = $conn->prepare($countQuery);

if (!$countStmt) {
  error_log("Unable to prepare activity count query: " . $conn->error);
  die("Unable to load activity history.");
}

// Bind parameters dynamically
$countParams = [$bindTypes];

foreach ($bindValues as $key => $value) {
  $countParams[] = &$bindValues[$key];
}

call_user_func_array(
  [$countStmt, "bind_param"],
  $countParams
);

$countStmt->execute();

$countResult = $countStmt->get_result();
$countData = $countResult->fetch_assoc();

$totalRecords = (int) ($countData["total_records"] ?? 0);

$countStmt->close();

// Calculate total pages
$totalPages = (int) ceil($totalRecords / $recordsPerPage);

// ------------------------------------
// FETCH PAGINATED ACTIVITY RECORDS
// ------------------------------------

$activityQuery .= " LIMIT ? OFFSET ?";

$bindTypes .= "ii";
$bindValues[] = $recordsPerPage;
$bindValues[] = $offset;

$activityStmt = $conn->prepare($activityQuery);

if (!$activityStmt) {
  error_log("Unable to prepare activity history query: " . $conn->error);
  die("Unable to load activity history.");
}

// Bind all parameters dynamically
$activityParams = [$bindTypes];

foreach ($bindValues as $key => $value) {
  $activityParams[] = &$bindValues[$key];
}

call_user_func_array(
  [$activityStmt, "bind_param"],
  $activityParams
);

if (!$activityStmt->execute()) {
  error_log("Unable to retrieve activity history: " . $activityStmt->error);
  die("Unable to load activity history.");
}

$activityResult = $activityStmt->get_result();

$activities = [];

while ($row = $activityResult->fetch_assoc()) {
  $activities[] = $row;
}

$activityStmt->close();
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>Kitchen Activity History | Starian Hotel</title>

  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/chef.css?v=20261215-activity-log">
</head>

<body>

  <div class="dashboard">

    <input class="menu-checkbox" type="checkbox" id="chef-menu">

    <!-- TOPBAR -->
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
          <span class="account-avatar">
            <i class="fa-solid fa-user"></i>
          </span>

          <span>
            <?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?>
          </span>
        </button>

        <form class="chef-logout-form" method="post" action="../logout.php">

          <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

          <button class="logout-button" type="submit">
            <i class="fa-solid fa-right-from-bracket"></i>
            Logout
          </button>

        </form>

      </div>

    </header>

    <!-- SIDEBAR -->
    <aside class="sidebar">

      <div class="chef-profile">
        <span class="chef-avatar">👨‍🍳</span>

        <strong>
          <?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?>
        </strong>

        <span>Chef</span>
      </div>

      <nav class="side-nav" aria-label="Chef navigation">

        <a href="index.php">
          <i class="fa-solid fa-house"></i>
          <span>Dashboard</span>
        </a>

        <a href="orders.php">
          <i class="fa-solid fa-utensils"></i>
          <span>Orders</span>
        </a>

        <a href="stock.php">
          <i class="fa-solid fa-cube"></i>
          <span>Stock</span>
        </a>

        <a href="activity-log.php" class="active" aria-current="page">
          <i class="fa-solid fa-clock-rotate-left"></i>
          <span>Activity History</span>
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

    <!-- MAIN CONTENT -->
    <main class="main-content">

      <div class="page-heading">

        <h1>Kitchen Activity History</h1>

        <p>
          Monitor kitchen stock movements and ingredient updates.
        </p>

      </div>

      <!-- Activity Filters -->
      <section class="panel activity-filter-panel">

        <h2 class="panel-heading">
          <i class="fa-solid fa-filter"></i>
          Filter Activity
        </h2>

        <form method="GET" action="activity-log.php" class="activity-filter-form">

          <div class="form-group">
            <label for="search">Search Ingredient</label>
            <input
              type="text"
              id="search"
              name="search"
              placeholder="Enter ingredient name..."
              value="<?php echo htmlspecialchars($search, ENT_QUOTES, "UTF-8"); ?>">
          </div>

          <div class="form-group">
            <label for="type">Activity Type</label>
            <select id="type" name="type">
              <option value="all" <?php echo $activityType === "all" ? "selected" : ""; ?>>
                All Activities
              </option>
              <option value="stock_in" <?php echo $activityType === "stock_in" ? "selected" : ""; ?>>
                Stock Added
              </option>
              <option value="stock_out" <?php echo $activityType === "stock_out" ? "selected" : ""; ?>>
                Stock Deducted
              </option>
              <option value="ingredient_edit" <?php echo $activityType === "ingredient_edit" ? "selected" : ""; ?>>
                Ingredient Updates
              </option>
            </select>
          </div>

          <div class="form-group">
            <label for="date_from">From Date</label>
            <input
              type="date"
              id="date_from"
              name="date_from"
              value="<?php echo htmlspecialchars($dateFrom, ENT_QUOTES, "UTF-8"); ?>">
          </div>

          <div class="form-group">
            <label for="date_to">To Date</label>
            <input
              type="date"
              id="date_to"
              name="date_to"
              value="<?php echo htmlspecialchars($dateTo, ENT_QUOTES, "UTF-8"); ?>">
          </div>

          <div class="activity-filter-buttons">
            <button type="submit" class="primary-button">
              <i class="fa-solid fa-filter"></i> Apply Filters
            </button>

            <a href="activity-log.php" class="secondary-button">
              <i class="fa-solid fa-rotate-left"></i> Clear
            </a>

            <a
              href="?<?php echo htmlspecialchars(
                        http_build_query(array_merge($_GET, ["export" => "excel"])),
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>"
              class="secondary-button">

              <i class="fa-solid fa-file-excel"></i>
              Export to Excel

            </a>

            <a
              href="?<?php echo htmlspecialchars(
                        http_build_query(array_merge($_GET, ["export" => "pdf"])),
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>"
              class="secondary-button">

              <i class="fa-solid fa-file-pdf"></i>
              Export to PDF

            </a>
          </div>

        </form>

      </section>

      <!-- Activity Records -->
      <section class="panel activity-records-panel">

        <div class="panel-heading">
          <h2>
            <i class="fa-solid fa-clock-rotate-left"></i>
            Activity Records
          </h2>

          <span class="activity-count">
            <?php echo number_format($totalRecords); ?> Records
          </span>
        </div>

        <?php if (empty($activities)): ?>

          <div class="empty-state">
            <i class="fa-solid fa-clock"></i>
            <h3>No Activity Found</h3>
            <p>There are no kitchen activities matching your filters.</p>
          </div>

        <?php else: ?>

          <div class="activity-list">

            <?php foreach ($activities as $activity): ?>

              <?php if ($activity["activity_type"] === "stock_movement"): ?>

                <div class="activity-item">

                  <div class="activity-icon <?php echo $activity["transaction_type"] === "stock_in" ? "stock-in" : "stock-out"; ?>">
                    <i class="fa-solid <?php echo $activity["transaction_type"] === "stock_in" ? "fa-arrow-down" : "fa-arrow-up"; ?>"></i>
                  </div>

                  <div class="activity-details">

                    <h3>
                      <?php echo htmlspecialchars($activity["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>
                    </h3>

                    <p>
                      <?php echo $activity["transaction_type"] === "stock_in" ? "Stock Added" : "Stock Deducted"; ?>
                    </p>

                    <span>
                      Quantity:
                      <strong>
                        <?php echo number_format((float)$activity["quantity"], 2); ?>
                        <?php echo htmlspecialchars($activity["unit"], ENT_QUOTES, "UTF-8"); ?>
                      </strong>
                    </span>

                    <span>
                      Previous:
                      <?php echo number_format((float)$activity["previous_quantity"], 2); ?>
                      |
                      New:
                      <?php echo number_format((float)$activity["new_quantity"], 2); ?>
                    </span>

                    <?php if (!empty($activity["reason"])): ?>
                      <p class="activity-reason">
                        Reason: <?php echo htmlspecialchars($activity["reason"], ENT_QUOTES, "UTF-8"); ?>
                      </p>
                    <?php endif; ?>

                  </div>

                  <div class="activity-date">
                    <?php echo date("d M Y, h:i A", strtotime($activity["created_at"])); ?>
                  </div>

                </div>

              <?php else: ?>

                <div class="activity-item">

                  <div class="activity-icon ingredient-edit">
                    <i class="fa-solid fa-pen-to-square"></i>
                  </div>

                  <div class="activity-details">

                    <h3>
                      <?php echo htmlspecialchars($activity["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>
                    </h3>

                    <p>Ingredient Updated</p>

                    <span>
                      Field:
                      <strong>
                        <?php echo htmlspecialchars(ucwords(str_replace("_", " ", $activity["field_name"])), ENT_QUOTES, "UTF-8"); ?>
                      </strong>
                    </span>

                    <span>
                      Previous:
                      <?php echo htmlspecialchars($activity["old_value"] ?? "Empty", ENT_QUOTES, "UTF-8"); ?>
                    </span>

                    <span>
                      New:
                      <?php echo htmlspecialchars($activity["new_value"] ?? "Empty", ENT_QUOTES, "UTF-8"); ?>
                    </span>

                  </div>

                  <div class="activity-date">
                    <?php echo date("d M Y, h:i A", strtotime($activity["created_at"])); ?>
                  </div>

                </div>

              <?php endif; ?>

            <?php endforeach; ?>

          </div>

        <?php endif; ?>

      </section>

      <!-- Activity Pagination -->
      <?php if ($totalPages > 1): ?>

        <div class="activity-pagination">

          <?php if ($currentPage > 1): ?>
            <a href="?<?php echo http_build_query(array_merge($_GET, ["page" => $currentPage - 1])); ?>">
              <i class="fa-solid fa-chevron-left"></i>
              Previous
            </a>
          <?php endif; ?>

          <span>
            Page <?php echo $currentPage; ?>
            of <?php echo $totalPages; ?>
          </span>

          <?php if ($currentPage < $totalPages): ?>
            <a href="?<?php echo http_build_query(array_merge($_GET, ["page" => $currentPage + 1])); ?>">
              Next
              <i class="fa-solid fa-chevron-right"></i>
            </a>
          <?php endif; ?>

        </div>

      <?php endif; ?>

    </main>

  </div>

</body>

</html>