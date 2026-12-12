<?php

// Protect the chef's page and connect to the database
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

// Set the download filename
$filename = "Starian_Hotel_Stock_Report_" . date("Y-m-d") . ".csv";

// Tell the browser to download the file
header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

// Open the CSV output stream
$output = fopen("php://output", "w");

// Add UTF-8 BOM so Excel displays characters correctly
fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

// Report title
fputcsv($output, ["STARIAN HOTEL"]);
fputcsv($output, ["KITCHEN STOCK REPORT"]);
fputcsv($output, ["Generated on: " . date("d M Y, h:i A")]);

// Leave a blank row
fputcsv($output, []);

// ======================================
// MOST FREQUENTLY USED INGREDIENTS
// ======================================

fputcsv($output, ["MOST FREQUENTLY USED INGREDIENTS"]);

fputcsv($output, [
  "Rank",
  "Ingredient",
  "Total Quantity Used",
  "Number of Movements"
]);

$mostUsedStmt = $conn->prepare("
    SELECT
        s.ingredient_name,
        s.unit,
        SUM(t.quantity) AS total_used,
        COUNT(t.id) AS usage_count
    FROM kitchen_stock_transactions t
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    WHERE t.transaction_type = 'stock_out'
    GROUP BY s.id, s.ingredient_name, s.unit
    ORDER BY total_used DESC
    LIMIT 10
");

if ($mostUsedStmt && $mostUsedStmt->execute()) {

  $mostUsedResult = $mostUsedStmt->get_result();

  $rank = 1;

  while ($row = $mostUsedResult->fetch_assoc()) {

    fputcsv($output, [
      $rank,
      $row["ingredient_name"],
      number_format((float) $row["total_used"], 2) . " " . $row["unit"],
      $row["usage_count"]
    ]);

    $rank++;
  }

  $mostUsedStmt->close();
}

fputcsv($output, []);

// ======================================
// LOW STOCK INGREDIENTS
// ======================================

fputcsv($output, ["LOW STOCK INGREDIENTS"]);

fputcsv($output, [
  "Ingredient",
  "Category",
  "Current Quantity",
  "Unit",
  "Minimum Required",
  "Shortage",
  "Status"
]);

$lowStockStmt = $conn->prepare("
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
    ORDER BY shortage DESC
");

if ($lowStockStmt && $lowStockStmt->execute()) {

  $lowStockResult = $lowStockStmt->get_result();

  while ($row = $lowStockResult->fetch_assoc()) {

    fputcsv($output, [
      $row["ingredient_name"],
      $row["category"],
      number_format((float) $row["quantity"], 2),
      $row["unit"],
      number_format((float) $row["minimum_quantity"], 2),
      number_format((float) $row["shortage"], 2),
      "Low Stock"
    ]);
  }

  $lowStockStmt->close();
}

fputcsv($output, []);

// ======================================
// STOCK MOVEMENT REPORT
// ======================================

fputcsv($output, ["STOCK MOVEMENT REPORT"]);

fputcsv($output, [
  "Ingredient",
  "Unit",
  "Total Received",
  "Total Used",
  "Stock In Movements",
  "Stock Out Movements"
]);

// Get optional date filters
$fromDate = $_GET["from_date"] ?? "";
$toDate = $_GET["to_date"] ?? "";

// Validate the dates
if (
  !is_string($fromDate) ||
  !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate) ||
  !checkdate(
    (int) substr($fromDate, 5, 2),
    (int) substr($fromDate, 8, 2),
    (int) substr($fromDate, 0, 4)
  )
) {
  $fromDate = "";
}

if (
  !is_string($toDate) ||
  !preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate) ||
  !checkdate(
    (int) substr($toDate, 5, 2),
    (int) substr($toDate, 8, 2),
    (int) substr($toDate, 0, 4)
  )
) {
  $toDate = "";
}

$movementStmt = $conn->prepare("
    SELECT
        s.ingredient_name,
        s.unit,

        SUM(
            CASE
                WHEN t.transaction_type = 'stock_in'
                THEN t.quantity ELSE 0
            END
        ) AS total_received,

        SUM(
            CASE
                WHEN t.transaction_type = 'stock_out'
                THEN t.quantity ELSE 0
            END
        ) AS total_used,

        SUM(
            CASE
                WHEN t.transaction_type = 'stock_in'
                THEN 1 ELSE 0
            END
        ) AS stock_in_count,

        SUM(
            CASE
                WHEN t.transaction_type = 'stock_out'
                THEN 1 ELSE 0
            END
        ) AS stock_out_count

    FROM kitchen_stock_transactions t

    INNER JOIN kitchen_stock s
        ON t.stock_id = s.id

    WHERE (? = '' OR t.created_at >= ?)

    AND (
        ? = ''
        OR t.created_at < DATE_ADD(?, INTERVAL 1 DAY)
    )

    GROUP BY
        s.id,
        s.ingredient_name,
        s.unit

    ORDER BY
        total_used DESC,
        total_received DESC
");

if ($movementStmt) {

  $movementStmt->bind_param(
    "ssss",
    $fromDate,
    $fromDate,
    $toDate,
    $toDate
  );

  if ($movementStmt->execute()) {

    $movementResult = $movementStmt->get_result();

    while ($row = $movementResult->fetch_assoc()) {

      fputcsv($output, [
        $row["ingredient_name"],
        $row["unit"],
        number_format((float) $row["total_received"], 2),
        number_format((float) $row["total_used"], 2),
        $row["stock_in_count"],
        $row["stock_out_count"]
      ]);
    }
  }

  $movementStmt->close();
}

// ======================================
// STOCK SUMMARY
// ======================================

fputcsv($output, ["STOCK SUMMARY"]);
fputcsv($output, ["Metric", "Total"]);

// Total active ingredients
$totalIngredientsResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM kitchen_stock
    WHERE is_active = 1
");

$totalIngredients = (int) $totalIngredientsResult->fetch_assoc()["total"];

// Total low-stock ingredients
$lowStockResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM kitchen_stock
    WHERE is_active = 1
    AND quantity <= minimum_quantity
");

$lowStockItems = (int) $lowStockResult->fetch_assoc()["total"];

// Total stock-in transactions
$stockInResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM kitchen_stock_transactions
    WHERE transaction_type = 'stock_in'
");

$totalStockIn = (int) $stockInResult->fetch_assoc()["total"];

// Total stock-out transactions
$stockOutResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM kitchen_stock_transactions
    WHERE transaction_type = 'stock_out'
");

$totalStockOut = (int) $stockOutResult->fetch_assoc()["total"];

// Export summary figures
fputcsv($output, ["Total Ingredients", $totalIngredients]);
fputcsv($output, ["Low Stock Items", $lowStockItems]);
fputcsv($output, ["Stock In Transactions", $totalStockIn]);
fputcsv($output, ["Stock Out Transactions", $totalStockOut]);

// Leave a blank row
fputcsv($output, []);
// Close the output stream
fclose($output);

exit;
