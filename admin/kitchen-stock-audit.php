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

// ------------------------------------
// REPEATED LARGE DEDUCTIONS
// ------------------------------------

$repeatedDeductionQuery = "
    SELECT
        t.chef_id,
        u.fullname AS staff_name,
        DATE(t.created_at) AS activity_date,
        COUNT(t.id) AS deduction_count,
        SUM(t.quantity) AS total_deducted
    FROM kitchen_stock_transactions t
    LEFT JOIN users u ON t.chef_id = u.id
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    WHERE t.transaction_type = 'stock_out'
    AND t.quantity >= 10
";

$repeatedDeductionTypes = "";
$repeatedDeductionValues = [];

// Staff filter
if ($staffSearch !== "") {
  $repeatedDeductionQuery .= " AND u.fullname LIKE ?";
  $repeatedDeductionTypes .= "s";
  $repeatedDeductionValues[] = "%" . $staffSearch . "%";
}

// Ingredient filter
if ($ingredientSearch !== "") {
  $repeatedDeductionQuery .= " AND s.ingredient_name LIKE ?";
  $repeatedDeductionTypes .= "s";
  $repeatedDeductionValues[] = "%" . $ingredientSearch . "%";
}

// Date filters
if ($dateFrom !== "") {
  $repeatedDeductionQuery .= " AND t.created_at >= ?";
  $repeatedDeductionTypes .= "s";
  $repeatedDeductionValues[] = $dateFrom . " 00:00:00";
}

if ($dateTo !== "") {
  $repeatedDeductionQuery .= " AND t.created_at <= ?";
  $repeatedDeductionTypes .= "s";
  $repeatedDeductionValues[] = $dateTo . " 23:59:59";
}

$repeatedDeductionQuery .= "
    GROUP BY t.chef_id, u.fullname, DATE(t.created_at)
    HAVING COUNT(t.id) >= 2
    ORDER BY deduction_count DESC
    LIMIT 20
";

$repeatedDeductionStmt = $conn->prepare($repeatedDeductionQuery);

$repeatedLargeDeductions = [];

if ($repeatedDeductionStmt) {

  if (!empty($repeatedDeductionValues)) {
    $repeatedDeductionStmt->bind_param(
      $repeatedDeductionTypes,
      ...$repeatedDeductionValues
    );
  }

  if ($repeatedDeductionStmt->execute()) {

    $repeatedDeductionResult = $repeatedDeductionStmt->get_result();

    while ($row = $repeatedDeductionResult->fetch_assoc()) {
      $repeatedLargeDeductions[] = $row;
    }
  }
}

// ------------------------------------
// REPEATED INGREDIENT DEDUCTIONS
// ------------------------------------

$repeatedIngredientQuery = "
    SELECT
        t.chef_id,
        u.fullname AS staff_name,
        s.ingredient_name,
        s.unit,
        DATE(t.created_at) AS activity_date,
        HOUR(t.created_at) AS activity_hour,
        COUNT(t.id) AS deduction_count,
        SUM(t.quantity) AS total_deducted
    FROM kitchen_stock_transactions t
    LEFT JOIN users u ON t.chef_id = u.id
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    WHERE t.transaction_type = 'stock_out'
";

$repeatedIngredientTypes = "";
$repeatedIngredientValues = [];

// Staff filter
if ($staffSearch !== "") {
  $repeatedIngredientQuery .= " AND u.fullname LIKE ?";
  $repeatedIngredientTypes .= "s";
  $repeatedIngredientValues[] = "%" . $staffSearch . "%";
}

// Ingredient filter
if ($ingredientSearch !== "") {
  $repeatedIngredientQuery .= " AND s.ingredient_name LIKE ?";
  $repeatedIngredientTypes .= "s";
  $repeatedIngredientValues[] = "%" . $ingredientSearch . "%";
}

// Date filters
if ($dateFrom !== "") {
  $repeatedIngredientQuery .= " AND t.created_at >= ?";
  $repeatedIngredientTypes .= "s";
  $repeatedIngredientValues[] = $dateFrom . " 00:00:00";
}

if ($dateTo !== "") {
  $repeatedIngredientQuery .= " AND t.created_at <= ?";
  $repeatedIngredientTypes .= "s";
  $repeatedIngredientValues[] = $dateTo . " 23:59:59";
}

$repeatedIngredientQuery .= "
    GROUP BY
        t.chef_id,
        u.fullname,
        s.id,
        s.ingredient_name,
        s.unit,
        DATE(t.created_at),
        HOUR(t.created_at)

    HAVING COUNT(t.id) >= 3

    ORDER BY deduction_count DESC

    LIMIT 20
";

$repeatedIngredientStmt = $conn->prepare($repeatedIngredientQuery);

$repeatedIngredientAlerts = [];

if ($repeatedIngredientStmt) {

  if (!empty($repeatedIngredientValues)) {
    $repeatedIngredientStmt->bind_param(
      $repeatedIngredientTypes,
      ...$repeatedIngredientValues
    );
  }

  if ($repeatedIngredientStmt->execute()) {

    $repeatedIngredientResult = $repeatedIngredientStmt->get_result();

    while ($row = $repeatedIngredientResult->fetch_assoc()) {
      $repeatedIngredientAlerts[] = $row;
    }
  }
}

// ------------------------------------
// STOCK DEDUCTIONS WITHOUT REASONS
// ------------------------------------

$missingReasonQuery = "
    SELECT
        t.id,
        t.chef_id,
        u.fullname AS staff_name,
        s.ingredient_name,
        s.unit,
        t.quantity,
        t.previous_quantity,
        t.new_quantity,
        t.created_at
    FROM kitchen_stock_transactions t
    LEFT JOIN users u ON t.chef_id = u.id
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    WHERE t.transaction_type = 'stock_out'
    AND (
        t.reason IS NULL
        OR TRIM(t.reason) = ''
    )
";

$missingReasonTypes = "";
$missingReasonValues = [];

// Staff filter
if ($staffSearch !== "") {
  $missingReasonQuery .= " AND u.fullname LIKE ?";
  $missingReasonTypes .= "s";
  $missingReasonValues[] = "%" . $staffSearch . "%";
}

// Ingredient filter
if ($ingredientSearch !== "") {
  $missingReasonQuery .= " AND s.ingredient_name LIKE ?";
  $missingReasonTypes .= "s";
  $missingReasonValues[] = "%" . $ingredientSearch . "%";
}

// Date filters
if ($dateFrom !== "") {
  $missingReasonQuery .= " AND t.created_at >= ?";
  $missingReasonTypes .= "s";
  $missingReasonValues[] = $dateFrom . " 00:00:00";
}

if ($dateTo !== "") {
  $missingReasonQuery .= " AND t.created_at <= ?";
  $missingReasonTypes .= "s";
  $missingReasonValues[] = $dateTo . " 23:59:59";
}

$missingReasonQuery .= "
    ORDER BY t.created_at DESC
    LIMIT 20
";

$missingReasonStmt = $conn->prepare($missingReasonQuery);

$missingReasonAlerts = [];

if ($missingReasonStmt) {

  if (!empty($missingReasonValues)) {
    $missingReasonStmt->bind_param(
      $missingReasonTypes,
      ...$missingReasonValues
    );
  }

  if ($missingReasonStmt->execute()) {

    $missingReasonResult = $missingReasonStmt->get_result();

    while ($row = $missingReasonResult->fetch_assoc()) {
      $missingReasonAlerts[] = $row;
    }
  }
}

// ------------------------------------
// FREQUENT DAILY STOCK DEDUCTIONS
// ------------------------------------

$frequentDeductionQuery = "
    SELECT
        t.chef_id,
        u.fullname AS staff_name,
        DATE(t.created_at) AS activity_date,
        COUNT(t.id) AS deduction_count,
        SUM(t.quantity) AS total_deducted
    FROM kitchen_stock_transactions t
    LEFT JOIN users u ON t.chef_id = u.id
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    WHERE t.transaction_type = 'stock_out'
";

$frequentDeductionTypes = "";
$frequentDeductionValues = [];

// Staff filter
if ($staffSearch !== "") {
  $frequentDeductionQuery .= " AND u.fullname LIKE ?";
  $frequentDeductionTypes .= "s";
  $frequentDeductionValues[] = "%" . $staffSearch . "%";
}

// Ingredient filter
if ($ingredientSearch !== "") {
  $frequentDeductionQuery .= " AND s.ingredient_name LIKE ?";
  $frequentDeductionTypes .= "s";
  $frequentDeductionValues[] = "%" . $ingredientSearch . "%";
}

// Date filters
if ($dateFrom !== "") {
  $frequentDeductionQuery .= " AND t.created_at >= ?";
  $frequentDeductionTypes .= "s";
  $frequentDeductionValues[] = $dateFrom . " 00:00:00";
}

if ($dateTo !== "") {
  $frequentDeductionQuery .= " AND t.created_at <= ?";
  $frequentDeductionTypes .= "s";
  $frequentDeductionValues[] = $dateTo . " 23:59:59";
}

$frequentDeductionQuery .= "
    GROUP BY t.chef_id, u.fullname, DATE(t.created_at)
    HAVING COUNT(t.id) >= 5
    ORDER BY deduction_count DESC
    LIMIT 20
";

$frequentDeductionStmt = $conn->prepare($frequentDeductionQuery);

$frequentDeductionAlerts = [];

if ($frequentDeductionStmt) {

  if (!empty($frequentDeductionValues)) {
    $frequentDeductionStmt->bind_param(
      $frequentDeductionTypes,
      ...$frequentDeductionValues
    );
  }

  if ($frequentDeductionStmt->execute()) {

    $frequentDeductionResult = $frequentDeductionStmt->get_result();

    while ($row = $frequentDeductionResult->fetch_assoc()) {
      $frequentDeductionAlerts[] = $row;
    }
  }
}

// ------------------------------------
// SAVE DETECTED ALERTS FOR INVESTIGATION
// ------------------------------------

$investigationInsertStmt = $conn->prepare("
    INSERT INTO kitchen_stock_audit_investigations
    (
        alert_key,
        alert_type,
        alert_description
    )
    VALUES (?, ?, ?)

    ON DUPLICATE KEY UPDATE
        alert_type = VALUES(alert_type),
        alert_description = VALUES(alert_description)
");

if ($investigationInsertStmt) {

  $saveAuditAlert = function ($key, $type, $description) use ($investigationInsertStmt) {

    $investigationInsertStmt->bind_param(
      "sss",
      $key,
      $type,
      $description
    );

    $investigationInsertStmt->execute();
  };

  // 1. Repeated large deductions
  foreach ($repeatedLargeDeductions as $alert) {

    $key = "repeated_large:"
      . ($alert["chef_id"] ?? "unknown")
      . ":"
      . $alert["activity_date"];

    $description = ($alert["staff_name"] ?? "Unknown Staff")
      . " recorded "
      . $alert["deduction_count"]
      . " large deductions on "
      . $alert["activity_date"]
      . ", totalling "
      . number_format((float)$alert["total_deducted"], 2)
      . " units.";

    $saveAuditAlert(
      $key,
      "Repeated Large Deductions",
      $description
    );
  }

  // 2. Repeated ingredient deductions
  foreach ($repeatedIngredientAlerts as $alert) {

    $ingredientHash = hash(
      "sha256",
      $alert["ingredient_name"]
        . "|"
        . $alert["activity_date"]
        . "|"
        . $alert["activity_hour"]
    );

    $key = "repeated_ingredient:"
      . ($alert["chef_id"] ?? "unknown")
      . ":"
      . $ingredientHash;

    $description = ($alert["staff_name"] ?? "Unknown Staff")
      . " deducted "
      . $alert["ingredient_name"]
      . " "
      . $alert["deduction_count"]
      . " times within one hour on "
      . $alert["activity_date"]
      . ".";

    $saveAuditAlert(
      $key,
      "Repeated Ingredient Deductions",
      $description
    );
  }

  // 3. Deductions without reasons
  foreach ($missingReasonAlerts as $alert) {

    $key = "missing_reason:" . $alert["id"];

    $description = ($alert["staff_name"] ?? "Unknown Staff")
      . " deducted "
      . $alert["quantity"]
      . " "
      . $alert["unit"]
      . " of "
      . $alert["ingredient_name"]
      . " without recording a reason.";

    $saveAuditAlert(
      $key,
      "Missing Deduction Reason",
      $description
    );
  }

  // 4. Frequent daily deductions
  foreach ($frequentDeductionAlerts as $alert) {

    $key = "frequent_deductions:"
      . ($alert["chef_id"] ?? "unknown")
      . ":"
      . $alert["activity_date"];

    $description = ($alert["staff_name"] ?? "Unknown Staff")
      . " recorded "
      . $alert["deduction_count"]
      . " stock deductions on "
      . $alert["activity_date"]
      . ", totalling "
      . number_format((float)$alert["total_deducted"], 2)
      . " units.";

    $saveAuditAlert(
      $key,
      "Frequent Daily Deductions",
      $description
    );
  }

  $investigationInsertStmt->close();
}

// ------------------------------------
// AUDIT ALERT SUMMARY
// ------------------------------------

$auditAlertSummary = [
  "repeated_large" => count($repeatedLargeDeductions),
  "repeated_ingredient" => count($repeatedIngredientAlerts),
  "missing_reasons" => count($missingReasonAlerts),
  "frequent_deductions" => count($frequentDeductionAlerts)
];

$auditAlertSummary["total_alerts"] = array_sum($auditAlertSummary);

// ------------------------------------
// TOP 5 MOST DEDUCTED INGREDIENTS
// ------------------------------------

$topIngredientsQuery = "
    SELECT
        s.ingredient_name,
        s.unit,
        COUNT(t.id) AS deduction_count,
        SUM(t.quantity) AS total_deducted
    FROM kitchen_stock_transactions t
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    LEFT JOIN users u ON t.chef_id = u.id
    WHERE t.transaction_type = 'stock_out'
";

$topIngredientTypes = "";
$topIngredientValues = [];

// Staff filter
if ($staffSearch !== "") {
  $topIngredientsQuery .= " AND u.fullname LIKE ?";
  $topIngredientTypes .= "s";
  $topIngredientValues[] = "%" . $staffSearch . "%";
}

// Ingredient filter
if ($ingredientSearch !== "") {
  $topIngredientsQuery .= " AND s.ingredient_name LIKE ?";
  $topIngredientTypes .= "s";
  $topIngredientValues[] = "%" . $ingredientSearch . "%";
}

// Date filters
if ($dateFrom !== "") {
  $topIngredientsQuery .= " AND t.created_at >= ?";
  $topIngredientTypes .= "s";
  $topIngredientValues[] = $dateFrom . " 00:00:00";
}

if ($dateTo !== "") {
  $topIngredientsQuery .= " AND t.created_at <= ?";
  $topIngredientTypes .= "s";
  $topIngredientValues[] = $dateTo . " 23:59:59";
}

$topIngredientsQuery .= "
    GROUP BY s.id, s.ingredient_name, s.unit
    ORDER BY total_deducted DESC
    LIMIT 5
";

$topIngredientsStmt = $conn->prepare($topIngredientsQuery);

$topIngredients = [];

if ($topIngredientsStmt) {

  if (!empty($topIngredientValues)) {
    $topIngredientsStmt->bind_param(
      $topIngredientTypes,
      ...$topIngredientValues
    );
  }

  if ($topIngredientsStmt->execute()) {

    $topIngredientsResult = $topIngredientsStmt->get_result();

    while ($row = $topIngredientsResult->fetch_assoc()) {
      $topIngredients[] = $row;
    }
  }
}

// ------------------------------------
// TOP 5 STAFF BY STOCK ACTIVITY
// ------------------------------------

$staffActivityQuery = "
    SELECT
        u.fullname,
        COUNT(t.id) AS total_transactions,
        SUM(CASE
            WHEN t.transaction_type = 'stock_in' THEN 1
            ELSE 0
        END) AS stock_additions,
        SUM(CASE
            WHEN t.transaction_type = 'stock_out' THEN 1
            ELSE 0
        END) AS stock_deductions
    FROM kitchen_stock_transactions t
    LEFT JOIN users u ON t.chef_id = u.id
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    WHERE 1=1
";

$staffActivityTypes = "";
$staffActivityValues = [];

// Staff filter
if ($staffSearch !== "") {
  $staffActivityQuery .= " AND u.fullname LIKE ?";
  $staffActivityTypes .= "s";
  $staffActivityValues[] = "%" . $staffSearch . "%";
}

// Ingredient filter
if ($ingredientSearch !== "") {
  $staffActivityQuery .= " AND s.ingredient_name LIKE ?";
  $staffActivityTypes .= "s";
  $staffActivityValues[] = "%" . $ingredientSearch . "%";
}

// Date filters
if ($dateFrom !== "") {
  $staffActivityQuery .= " AND t.created_at >= ?";
  $staffActivityTypes .= "s";
  $staffActivityValues[] = $dateFrom . " 00:00:00";
}

if ($dateTo !== "") {
  $staffActivityQuery .= " AND t.created_at <= ?";
  $staffActivityTypes .= "s";
  $staffActivityValues[] = $dateTo . " 23:59:59";
}

$staffActivityQuery .= "
    GROUP BY t.chef_id, u.fullname
    ORDER BY total_transactions DESC
    LIMIT 5
";

$staffActivityStmt = $conn->prepare($staffActivityQuery);

$staffActivities = [];

if ($staffActivityStmt) {

  if (!empty($staffActivityValues)) {
    $staffActivityStmt->bind_param(
      $staffActivityTypes,
      ...$staffActivityValues
    );
  }

  if ($staffActivityStmt->execute()) {

    $staffActivityResult = $staffActivityStmt->get_result();

    while ($row = $staffActivityResult->fetch_assoc()) {
      $staffActivities[] = $row;
    }
  }
}

// ------------------------------------
// DAILY STOCK DEDUCTION TRENDS
// ------------------------------------

$deductionTrendQuery = "
    SELECT
        DATE(t.created_at) AS deduction_date,
        SUM(t.quantity) AS total_deducted,
        COUNT(t.id) AS deduction_count
    FROM kitchen_stock_transactions t
    INNER JOIN kitchen_stock s ON t.stock_id = s.id
    LEFT JOIN users u ON t.chef_id = u.id
    WHERE t.transaction_type = 'stock_out'
";

$trendTypes = "";
$trendValues = [];

// Staff filter
if ($staffSearch !== "") {
  $deductionTrendQuery .= " AND u.fullname LIKE ?";
  $trendTypes .= "s";
  $trendValues[] = "%" . $staffSearch . "%";
}

// Ingredient filter
if ($ingredientSearch !== "") {
  $deductionTrendQuery .= " AND s.ingredient_name LIKE ?";
  $trendTypes .= "s";
  $trendValues[] = "%" . $ingredientSearch . "%";
}

// Date filters
if ($dateFrom !== "") {
  $deductionTrendQuery .= " AND t.created_at >= ?";
  $trendTypes .= "s";
  $trendValues[] = $dateFrom . " 00:00:00";
} elseif ($dateTo === "") {
  $deductionTrendQuery .= " AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)";
}

if ($dateTo !== "") {
  $deductionTrendQuery .= " AND t.created_at <= ?";
  $trendTypes .= "s";
  $trendValues[] = $dateTo . " 23:59:59";
}

$deductionTrendQuery .= "
    GROUP BY DATE(t.created_at)
    ORDER BY deduction_date ASC
";

$deductionTrendStmt = $conn->prepare($deductionTrendQuery);

$deductionTrends = [];

if ($deductionTrendStmt) {

  if (!empty($trendValues)) {
    $deductionTrendStmt->bind_param(
      $trendTypes,
      ...$trendValues
    );
  }

  if ($deductionTrendStmt->execute()) {

    $deductionTrendResult = $deductionTrendStmt->get_result();

    while ($row = $deductionTrendResult->fetch_assoc()) {
      $deductionTrends[] = $row;
    }
  }
}

$auditSummary = [
  "total_movements" => 0,
  "stock_additions" => 0,
  "stock_deductions" => 0,
  "ingredient_edits" => 0,
  "large_deductions" => 0,
  "staff_involved" => 0
];

$summaryQuery = "
  SELECT
    (
      (SELECT COUNT(*) FROM kitchen_stock_transactions) +
      (SELECT COUNT(*) FROM kitchen_stock_edit_logs)
    ) AS total_movements,

    (
      SELECT COUNT(*)
      FROM kitchen_stock_transactions
      WHERE transaction_type = 'stock_in'
    ) AS stock_additions,

    (
      SELECT COUNT(*)
      FROM kitchen_stock_transactions
      WHERE transaction_type = 'stock_out'
    ) AS stock_deductions,

    (
      SELECT COUNT(*)
      FROM kitchen_stock_edit_logs
    ) AS ingredient_edits,

    (
      SELECT COUNT(*)
      FROM kitchen_stock_transactions
      WHERE transaction_type = 'stock_out'
      AND quantity >= 10
    ) AS large_deductions,

    (
      SELECT COUNT(DISTINCT chef_id)
      FROM kitchen_stock_transactions
      WHERE chef_id IS NOT NULL
    ) AS staff_involved
";

$summaryResult = $conn->query($summaryQuery);

if ($summaryResult && $summaryRow = $summaryResult->fetch_assoc()) {
  $auditSummary = $summaryRow;
}

// ------------------------------------
// EXCEL AUDIT REPORT EXPORT
// ------------------------------------

if (isset($_GET["export"]) && $_GET["export"] === "excel") {

  require_once __DIR__ . "/../vendor/autoload.php";

  $exportQuery = preg_replace(
    '/\s+LIMIT 100\s*$/',
    '',
    $auditQuery
  );

  $exportStmt = $conn->prepare($exportQuery);

  if (!$exportStmt) {
    die("Unable to prepare Excel export.");
  }

  if (!empty($filterValues)) {
    $exportStmt->bind_param($filterTypes, ...$filterValues);
  }

  if (!$exportStmt->execute()) {
    die("Unable to retrieve audit records.");
  }

  $exportResult = $exportStmt->get_result();

  $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

  $sheet = $spreadsheet->getActiveSheet();
  $sheet->setTitle("Kitchen Stock Audit");

  $headers = [
    "Date",
    "Staff Member",
    "Staff Role",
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

  $sheet->fromArray($headers, NULL, "A1");

  $rowNumber = 2;

  while ($record = $exportResult->fetch_assoc()) {

    if ($record["activity_type"] === "ingredient_edit") {
      $activity = "Ingredient Edited";
    } elseif ($record["transaction_type"] === "stock_in") {
      $activity = "Stock Added";
    } else {
      $activity = "Stock Deducted";
    }

    $sheet->fromArray([
      $record["created_at"],
      $record["staff_name"] ?? "Unknown Staff",
      $record["staff_role"] ?? "Unknown Role",
      $record["ingredient_name"],
      $activity,
      $record["quantity"],
      $record["unit"],
      $record["previous_quantity"],
      $record["new_quantity"],
      $record["field_name"],
      $record["old_value"],
      $record["new_value"],
      $record["reason"]
    ], NULL, "A" . $rowNumber);

    $rowNumber++;
  }

  // Style the header
  $sheet->getStyle("A1:M1")->getFont()->setBold(true);
  $sheet->getStyle("A1:M1")->getAlignment()
    ->setHorizontal(
      \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
    );

  $sheet->getStyle("A1:M1")->getFill()
    ->setFillType(
      \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID
    )
    ->getStartColor()->setRGB("DCE6F1");

  // Automatically adjust column widths
  foreach (range("A", "M") as $column) {
    $sheet->getColumnDimension($column)->setAutoSize(true);
  }

  $filename = "Kitchen_Stock_Audit_" . date("Y-m-d") . ".xlsx";

  if (ob_get_length()) {
    ob_end_clean();
  }

  header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
  header('Content-Disposition: attachment; filename="' . $filename . '"');
  header("Cache-Control: max-age=0");

  $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
  $writer->save("php://output");

  exit;
}

// ------------------------------------
// PDF AUDIT REPORT EXPORT
// ------------------------------------

if (isset($_GET["export"]) && $_GET["export"] === "pdf") {

  require_once __DIR__ . "/../vendor/autoload.php";

  $exportQuery = preg_replace(
    '/\s+LIMIT 100\s*$/',
    '',
    $auditQuery
  );

  $exportStmt = $conn->prepare($exportQuery);

  if (!$exportStmt) {
    die("Unable to prepare PDF export.");
  }

  if (!empty($filterValues)) {
    $exportStmt->bind_param($filterTypes, ...$filterValues);
  }

  if (!$exportStmt->execute()) {
    die("Unable to retrieve audit records.");
  }

  $exportResult = $exportStmt->get_result();

  $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">

        <style>
            @page {
                margin: 30px 25px 45px 25px;
            }

            body {
                font-family: DejaVu Sans, sans-serif;
                font-size: 9px;
                color: #263445;
            }

            .header {
                text-align: center;
                border-bottom: 3px solid #e88b25;
                padding-bottom: 12px;
                margin-bottom: 18px;
            }

            .header h1 {
                color: #142d4e;
                font-size: 21px;
                margin: 0 0 5px;
            }

            .header p {
                margin: 3px 0;
                color: #64748b;
            }

            .report-title {
                text-align: center;
                margin-bottom: 15px;
            }

            .report-title h2 {
                color: #142d4e;
                font-size: 15px;
                margin-bottom: 5px;
            }

            .filters {
                background: #f1f5f9;
                padding: 9px;
                margin-bottom: 15px;
                line-height: 1.7;
            }

            table {
                width: 100%;
                border-collapse: collapse;
            }

            th {
                background: #142d4e;
                color: white;
                padding: 7px 5px;
                font-size: 8px;
                text-align: left;
            }

            td {
                border: 1px solid #dbe2ea;
                padding: 6px 5px;
                vertical-align: top;
            }

            tr:nth-child(even) {
                background: #f8fafc;
            }

            .added {
                color: #15803d;
                font-weight: bold;
            }

            .deducted {
                color: #c2410c;
                font-weight: bold;
            }

            .large {
                color: #b91c1c;
                font-weight: bold;
            }

            .edited {
                color: #7e22ce;
                font-weight: bold;
            }

            .footer {
                margin-top: 15px;
                text-align: center;
                color: #64748b;
                font-size: 8px;
            }
        </style>
    </head>

    <body>

        <div class="header">
            <h1>STARIAN HOTEL</h1>
            <p>Relax • Dine • Enjoy</p>
            <p>Kitchen Inventory Management</p>
        </div>

        <div class="report-title">
            <h2>KITCHEN STOCK AUDIT REPORT</h2>
            <p>Staff Accountability and Inventory Activity Report</p>
        </div>

        <div class="filters">
            <strong>Report Filters</strong><br>
            Staff Member: ' . htmlspecialchars($staffSearch ?: "All Staff") . '<br>
            Ingredient: ' . htmlspecialchars($ingredientSearch ?: "All Ingredients") . '<br>
            Activity: ' . htmlspecialchars(ucwords(str_replace("_", " ", $activityFilter))) . '<br>
            Date From: ' . htmlspecialchars($dateFrom ?: "Not specified") . '<br>
            Date To: ' . htmlspecialchars($dateTo ?: "Not specified") . '<br>
            Generated: ' . date("d M Y, H:i") . '
        </div>

        <table>

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Staff Member</th>
                    <th>Ingredient</th>
                    <th>Activity</th>
                    <th>Quantity</th>
                    <th>Before</th>
                    <th>After</th>
                    <th>Change Details / Reason</th>
                </tr>
            </thead>

            <tbody>
    ';

  $recordCount = 0;

  while ($record = $exportResult->fetch_assoc()) {

    $recordCount++;

    if ($record["activity_type"] === "ingredient_edit") {

      $activity = "Ingredient Edited";
      $activityClass = "edited";

      $details = htmlspecialchars($record["field_name"] ?? "N/A")
        . "<br>Old: " . htmlspecialchars($record["old_value"] ?? "N/A")
        . "<br>New: " . htmlspecialchars($record["new_value"] ?? "N/A");

      $quantity = "-";
      $before = "-";
      $after = "-";
    } else {

      if ($record["transaction_type"] === "stock_in") {

        $activity = "Stock Added";
        $activityClass = "added";
      } else {

        $activity = "Stock Deducted";

        $activityClass = (float)$record["quantity"] >= 10
          ? "large"
          : "deducted";
      }

      $quantity = number_format((float)$record["quantity"], 2)
        . " " . htmlspecialchars($record["unit"] ?? "");

      $before = number_format((float)$record["previous_quantity"], 2);
      $after = number_format((float)$record["new_quantity"], 2);

      $details = htmlspecialchars($record["reason"] ?? "No reason provided");
    }

    $html .= '
            <tr>
                <td>' . date("d M Y, H:i", strtotime($record["created_at"])) . '</td>

                <td>' . htmlspecialchars($record["staff_name"] ?? "Unknown Staff") . '</td>

                <td>' . htmlspecialchars($record["ingredient_name"] ?? "Unknown Ingredient") . '</td>

                <td class="' . $activityClass . '">' . $activity . '</td>

                <td>' . $quantity . '</td>

                <td>' . $before . '</td>

                <td>' . $after . '</td>

                <td>' . $details . '</td>
            </tr>
        ';
  }

  if ($recordCount === 0) {

    $html .= '
            <tr>
                <td colspan="8" style="text-align:center;">
                    No audit records found.
                </td>
            </tr>
        ';
  }

  $html .= '
            </tbody>
        </table>

        <div class="footer">
            Total Records: ' . $recordCount . '<br>
            Confidential Management Report - Starian Hotel
        </div>

    </body>
    </html>
    ';

  $options = new \Dompdf\Options();
  $options->set("isRemoteEnabled", false);

  $dompdf = new \Dompdf\Dompdf($options);

  $dompdf->loadHtml($html);

  $dompdf->setPaper("A4", "landscape");

  $dompdf->render();

  // Add page numbers
  $canvas = $dompdf->getCanvas();

  $canvas->page_text(
    730,
    570,
    "Page {PAGE_NUM} of {PAGE_COUNT}",
    null,
    8,
    [80, 80, 80]
  );

  $filename = "Kitchen_Stock_Audit_" . date("Y-m-d") . ".pdf";

  $dompdf->stream($filename, [
    "Attachment" => true
  ]);

  exit;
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

  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
          <i class="fa-solid fa-utensils"></i>Menu
        </a>
        <a href="recent-orders.php"><i class="fa-solid fa-clock-rotate-left"></i>Recent Orders</a>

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
        <a href="kitchen-stock-investigations.php">
          <i class="fa-solid fa-shield-halved"></i>
          Stock Investigations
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

          <article class="stat-card">

            <span class="stat-icon" style="background:#fee2e2;color:#b91c1c;">
              <i class="fa-solid fa-triangle-exclamation"></i>
            </span>

            <div>
              <span class="stat-label">Large Deductions</span>

              <strong class="stat-value">
                <?php echo number_format((int)$auditSummary["large_deductions"]); ?>
              </strong>

              <span class="stat-foot">
                Deductions of 10 units or more
              </span>
            </div>

          </article>

          <article class="stat-card">

            <span class="stat-icon" style="background:#dbeafe;color:#1d4ed8;">
              <i class="fa-solid fa-user-group"></i>
            </span>

            <div>
              <span class="stat-label">Staff Involved</span>

              <strong class="stat-value">
                <?php echo number_format((int)$auditSummary["staff_involved"]); ?>
              </strong>

              <span class="stat-foot">
                Staff members recording stock movements
              </span>
            </div>

          </article>

        </section>

        <!-- Audit Alert Summary -->

        <section class="audit-alert-summary">

          <div class="audit-alert-heading">
            <h2>
              <i class="fa-solid fa-shield-halved"></i>
              Suspicious Activity Overview
            </h2>

            <span>
              <?php echo $auditAlertSummary["total_alerts"]; ?> Total Alerts
            </span>
          </div>

          <div class="summary-grid">

            <div class="summary-card">
              <div class="summary-icon red">
                <i class="fa-solid fa-triangle-exclamation"></i>
              </div>

              <div>
                <p>Total Alerts</p>
                <h3><?php echo $auditAlertSummary["total_alerts"]; ?></h3>
                <small>All detected patterns</small>
              </div>
            </div>

            <div class="summary-card">
              <div class="summary-icon orange">
                <i class="fa-solid fa-boxes-stacked"></i>
              </div>

              <div>
                <p>Repeated Large Deductions</p>
                <h3><?php echo $auditAlertSummary["repeated_large"]; ?></h3>
                <small>Multiple large deductions</small>
              </div>
            </div>

            <div class="summary-card">
              <div class="summary-icon purple">
                <i class="fa-solid fa-repeat"></i>
              </div>

              <div>
                <p>Repeated Ingredients</p>
                <h3><?php echo $auditAlertSummary["repeated_ingredient"]; ?></h3>
                <small>3+ deductions within an hour</small>
              </div>
            </div>

            <div class="summary-card">
              <div class="summary-icon red">
                <i class="fa-solid fa-file-circle-exclamation"></i>
              </div>

              <div>
                <p>Missing Reasons</p>
                <h3><?php echo $auditAlertSummary["missing_reasons"]; ?></h3>
                <small>Deductions without explanations</small>
              </div>
            </div>

            <div class="summary-card">
              <div class="summary-icon blue">
                <i class="fa-solid fa-chart-line"></i>
              </div>

              <div>
                <p>Frequent Daily Deductions</p>
                <h3><?php echo $auditAlertSummary["frequent_deductions"]; ?></h3>
                <small>5+ deductions per day</small>
              </div>
            </div>

          </div>

        </section>

        <!-- Most Deducted Ingredients Chart -->

        <section class="panel audit-chart-panel">

          <div class="panel-heading">
            <h2>
              <i class="fa-solid fa-chart-column"></i>
              Most Frequently Deducted Ingredients
            </h2>

            <span class="date-chip">Top 5 Ingredients</span>
          </div>

          <?php if (!empty($topIngredients)): ?>

            <div class="audit-chart-container">
              <canvas id="topIngredientsChart"></canvas>
            </div>

          <?php else: ?>

            <p class="empty-state">
              No stock deduction records available for this chart.
            </p>

          <?php endif; ?>

        </section>

        <!-- Staff Stock Activity Chart -->

        <section class="panel audit-chart-panel">

          <div class="panel-heading">
            <h2>
              <i class="fa-solid fa-users"></i>
              Most Active Kitchen Staff
            </h2>

            <span class="date-chip">Top 5 Staff</span>
          </div>

          <?php if (!empty($staffActivities)): ?>

            <div class="audit-chart-container">
              <canvas id="staffActivityChart"></canvas>
            </div>

          <?php else: ?>

            <p class="empty-state">
              No staff stock activity records available.
            </p>

          <?php endif; ?>

        </section>

        <!-- Kitchen Stock Deduction Trends Chart -->
        <section class="panel audit-chart-panel">

          <div class="panel-heading">
            <h2>
              <i class="fa-solid fa-chart-line"></i>
              Kitchen Stock Deduction Trends
            </h2>

            <span class="date-chip">Daily Trends</span>
          </div>

          <?php if (!empty($deductionTrends)): ?>

            <div class="audit-chart-container">
              <canvas id="deductionTrendChart"></canvas>
            </div>

          <?php else: ?>

            <p class="empty-state">
              No stock deduction records available for this period.
            </p>

          <?php endif; ?>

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

        <!-- Suspicious Activity: Repeated Large Deductions -->

        <section class="panel audit-review-panel">

          <div class="panel-heading">

            <h2>
              <i class="fa-solid fa-shield-halved"></i>
              Repeated Large Deduction Alerts
            </h2>

            <span class="date-chip">
              <?php echo count($repeatedLargeDeductions); ?> Alerts
            </span>

          </div>

          <?php if (!empty($repeatedLargeDeductions)): ?>

            <div class="table-responsive">

              <table class="data-table audit-table">

                <thead>
                  <tr>
                    <th>Staff Member</th>
                    <th>Date</th>
                    <th>Large Deductions</th>
                    <th>Total Quantity Deducted</th>
                    <th>Review Status</th>
                  </tr>
                </thead>

                <tbody>

                  <?php foreach ($repeatedLargeDeductions as $alert): ?>

                    <tr>

                      <td>
                        <strong>
                          <?php echo htmlspecialchars($alert["staff_name"] ?? "Unknown Staff"); ?>
                        </strong>
                      </td>

                      <td>
                        <?php
                        echo date(
                          "d M Y",
                          strtotime($alert["activity_date"])
                        );
                        ?>
                      </td>

                      <td>
                        <?php echo (int)$alert["deduction_count"]; ?> times
                      </td>

                      <td>
                        <strong>
                          <?php echo number_format((float)$alert["total_deducted"], 2); ?>
                        </strong>
                      </td>

                      <td>
                        <span class="status-badge audit-large-deduction">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          Requires Review
                        </span>
                      </td>

                    </tr>

                  <?php endforeach; ?>

                </tbody>

              </table>

            </div>

          <?php else: ?>

            <p class="empty-state">
              <i class="fa-solid fa-circle-check"></i>
              No repeated large deductions detected for the selected filters.
            </p>

          <?php endif; ?>

        </section>

        <!-- Suspicious Activity: Repeated Ingredient Deductions -->

        <section class="panel audit-review-panel">

          <div class="panel-heading">

            <h2>
              <i class="fa-solid fa-repeat"></i>
              Repeated Ingredient Deduction Alerts
            </h2>

            <span class="date-chip">
              <?php echo count($repeatedIngredientAlerts); ?> Alerts
            </span>

          </div>

          <?php if (!empty($repeatedIngredientAlerts)): ?>

            <div class="table-responsive">

              <table class="data-table audit-table">

                <thead>
                  <tr>
                    <th>Staff Member</th>
                    <th>Ingredient</th>
                    <th>Date</th>
                    <th>Hour</th>
                    <th>Number of Deductions</th>
                    <th>Total Deducted</th>
                  </tr>
                </thead>

                <tbody>

                  <?php foreach ($repeatedIngredientAlerts as $alert): ?>

                    <tr>

                      <td>
                        <strong>
                          <?php echo htmlspecialchars($alert["staff_name"] ?? "Unknown Staff"); ?>
                        </strong>
                      </td>

                      <td>
                        <?php echo htmlspecialchars($alert["ingredient_name"]); ?>
                      </td>

                      <td>
                        <?php echo date("d M Y", strtotime($alert["activity_date"])); ?>
                      </td>

                      <td>
                        <?php
                        echo sprintf(
                          "%02d:00 - %02d:59",
                          $alert["activity_hour"],
                          $alert["activity_hour"]
                        );
                        ?>
                      </td>

                      <td>
                        <span class="status-badge audit-large-deduction">
                          <?php echo (int)$alert["deduction_count"]; ?> times
                        </span>
                      </td>

                      <td>
                        <strong>
                          <?php echo number_format((float)$alert["total_deducted"], 2); ?>
                          <?php echo htmlspecialchars($alert["unit"]); ?>
                        </strong>
                      </td>

                    </tr>

                  <?php endforeach; ?>

                </tbody>

              </table>

            </div>

          <?php else: ?>

            <p class="empty-state">
              <i class="fa-solid fa-circle-check"></i>
              No repeated ingredient deductions detected for the selected filters.
            </p>

          <?php endif; ?>

        </section>

        <!-- Suspicious Activity: Missing Deduction Reasons -->

        <section class="panel audit-review-panel">

          <div class="panel-heading">

            <h2>
              <i class="fa-solid fa-file-circle-exclamation"></i>
              Stock Deductions Without Recorded Reasons
            </h2>

            <span class="date-chip">
              <?php echo count($missingReasonAlerts); ?> Alerts
            </span>

          </div>

          <?php if (!empty($missingReasonAlerts)): ?>

            <div class="table-responsive">

              <table class="data-table audit-table">

                <thead>
                  <tr>
                    <th>Date</th>
                    <th>Staff Member</th>
                    <th>Ingredient</th>
                    <th>Quantity Deducted</th>
                    <th>Remaining Stock</th>
                    <th>Review Status</th>
                  </tr>
                </thead>

                <tbody>

                  <?php foreach ($missingReasonAlerts as $alert): ?>

                    <tr>

                      <td>
                        <?php echo date("d M Y, H:i", strtotime($alert["created_at"])); ?>
                      </td>

                      <td>
                        <strong>
                          <?php echo htmlspecialchars($alert["staff_name"] ?? "Unknown Staff"); ?>
                        </strong>
                      </td>

                      <td>
                        <?php echo htmlspecialchars($alert["ingredient_name"]); ?>
                      </td>

                      <td>
                        <?php echo number_format((float)$alert["quantity"], 2); ?>
                        <?php echo htmlspecialchars($alert["unit"]); ?>
                      </td>

                      <td>
                        <?php echo number_format((float)$alert["new_quantity"], 2); ?>
                        <?php echo htmlspecialchars($alert["unit"]); ?>
                      </td>

                      <td>
                        <span class="status-badge audit-large-deduction">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          Missing Reason
                        </span>
                      </td>

                    </tr>

                  <?php endforeach; ?>

                </tbody>

              </table>

            </div>

          <?php else: ?>

            <p class="empty-state">
              <i class="fa-solid fa-circle-check"></i>
              All recorded stock deductions have reasons.
            </p>

          <?php endif; ?>

        </section>

        <!-- Suspicious Activity: Frequent Daily Deductions -->

        <section class="panel audit-review-panel">

          <div class="panel-heading">

            <h2>
              <i class="fa-solid fa-chart-line"></i>
              Unusually Frequent Daily Stock Deductions
            </h2>

            <span class="date-chip">
              <?php echo count($frequentDeductionAlerts); ?> Alerts
            </span>

          </div>

          <?php if (!empty($frequentDeductionAlerts)): ?>

            <div class="table-responsive">

              <table class="data-table audit-table">

                <thead>
                  <tr>
                    <th>Staff Member</th>
                    <th>Date</th>
                    <th>Number of Deductions</th>
                    <th>Total Quantity Deducted</th>
                    <th>Review Status</th>
                  </tr>
                </thead>

                <tbody>

                  <?php foreach ($frequentDeductionAlerts as $alert): ?>

                    <tr>

                      <td>
                        <strong>
                          <?php echo htmlspecialchars($alert["staff_name"] ?? "Unknown Staff"); ?>
                        </strong>
                      </td>

                      <td>
                        <?php echo date("d M Y", strtotime($alert["activity_date"])); ?>
                      </td>

                      <td>
                        <span class="status-badge audit-large-deduction">
                          <?php echo (int)$alert["deduction_count"]; ?> deductions
                        </span>
                      </td>

                      <td>
                        <strong>
                          <?php echo number_format((float)$alert["total_deducted"], 2); ?>
                        </strong>
                      </td>

                      <td>
                        <span class="status-badge audit-large-deduction">
                          <i class="fa-solid fa-triangle-exclamation"></i>
                          Requires Review
                        </span>
                      </td>

                    </tr>

                  <?php endforeach; ?>

                </tbody>

              </table>

            </div>

          <?php else: ?>

            <p class="empty-state">
              <i class="fa-solid fa-circle-check"></i>
              No unusually frequent daily deductions detected.
            </p>

          <?php endif; ?>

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

            <div class="audit-export-actions">

              <span class="date-chip">
                Latest 100 records
              </span>

              <a
                href="?<?php
                        echo htmlspecialchars(
                          http_build_query(
                            array_merge($_GET, ["export" => "excel"])
                          )
                        );
                        ?>"
                class="primary-button">

                <i class="fa-solid fa-file-excel"></i>
                Export Excel

              </a>

              <a
                href="?<?php
                        echo htmlspecialchars(
                          http_build_query(
                            array_merge($_GET, ["export" => "pdf"])
                          )
                        );
                        ?>"
                class="secondary-button">

                <i class="fa-solid fa-file-pdf"></i>
                Download PDF

              </a>

            </div>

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

  <?php if (!empty($topIngredients)): ?>

    <script>
      document.addEventListener("DOMContentLoaded", function() {

        const ingredientLabels = <?php
                                  echo json_encode(
                                    array_column($topIngredients, "ingredient_name"),
                                    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
                                  );
                                  ?>;

        const deductedQuantities = <?php
                                    echo json_encode(
                                      array_map(
                                        "floatval",
                                        array_column($topIngredients, "total_deducted")
                                      )
                                    );
                                    ?>;

        const deductionCounts = <?php
                                echo json_encode(
                                  array_map(
                                    "intval",
                                    array_column($topIngredients, "deduction_count")
                                  )
                                );
                                ?>;

        const canvas = document.getElementById("topIngredientsChart");

        if (!canvas) return;

        new Chart(canvas, {
          type: "bar",

          data: {
            labels: ingredientLabels,

            datasets: [{
              label: "Total Quantity Deducted",

              data: deductedQuantities,

              borderWidth: 1,

              borderRadius: 6
            }]
          },

          options: {
            responsive: true,
            maintainAspectRatio: false,

            plugins: {
              legend: {
                display: true
              },

              tooltip: {
                callbacks: {
                  afterLabel: function(context) {
                    return "Deduction transactions: " +
                      deductionCounts[context.dataIndex];
                  }
                }
              }
            },

            scales: {
              y: {
                beginAtZero: true,
                title: {
                  display: true,
                  text: "Total Quantity Deducted"
                }
              },

              x: {
                title: {
                  display: true,
                  text: "Ingredients"
                }
              }
            }
          }
        });

      });
    </script>

  <?php endif; ?>

  <?php if (!empty($staffActivities)): ?>

    <script>
      document.addEventListener("DOMContentLoaded", function() {

        const staffLabels = <?php
                            echo json_encode(
                              array_column($staffActivities, "fullname"),
                              JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
                            );
                            ?>;

        const additions = <?php
                          echo json_encode(
                            array_map("intval", array_column($staffActivities, "stock_additions"))
                          );
                          ?>;

        const deductions = <?php
                            echo json_encode(
                              array_map("intval", array_column($staffActivities, "stock_deductions"))
                            );
                            ?>;

        const canvas = document.getElementById("staffActivityChart");

        if (!canvas) return;

        new Chart(canvas, {

          type: "bar",

          data: {
            labels: staffLabels,

            datasets: [{
                label: "Stock Additions",
                data: additions,
                borderWidth: 1,
                borderRadius: 5
              },
              {
                label: "Stock Deductions",
                data: deductions,
                borderWidth: 1,
                borderRadius: 5
              }
            ]
          },

          options: {
            responsive: true,
            maintainAspectRatio: false,

            plugins: {
              legend: {
                position: "top"
              }
            },

            scales: {
              y: {
                beginAtZero: true,
                ticks: {
                  precision: 0
                },
                title: {
                  display: true,
                  text: "Number of Transactions"
                }
              },

              x: {
                title: {
                  display: true,
                  text: "Staff Members"
                }
              }
            }
          }

        });

      });
    </script>

  <?php endif; ?>

  <?php if (!empty($deductionTrends)): ?>
    <script>
      document.addEventListener("DOMContentLoaded", function() {

        const trendLabels = <?php echo json_encode(
                              array_column($deductionTrends, "deduction_date")
                            ); ?>;

        const deductedQuantities = <?php echo json_encode(
                                      array_map("floatval", array_column($deductionTrends, "total_deducted"))
                                    ); ?>;

        const deductionCounts = <?php echo json_encode(
                                  array_map("intval", array_column($deductionTrends, "deduction_count"))
                                ); ?>;

        const canvas = document.getElementById("deductionTrendChart");

        if (!canvas) return;

        new Chart(canvas, {
          type: "line",

          data: {
            labels: trendLabels,

            datasets: [{
              label: "Total Stock Deducted",
              data: deductedQuantities,
              borderWidth: 3,
              tension: 0.35,
              fill: false,
              pointRadius: 5,
              pointHoverRadius: 8
            }]
          },

          options: {
            responsive: true,
            maintainAspectRatio: false,

            plugins: {
              legend: {
                position: "top"
              },

              tooltip: {
                callbacks: {
                  afterLabel: function(context) {
                    return "Deduction transactions: " +
                      deductionCounts[context.dataIndex];
                  }
                }
              }
            },

            scales: {
              y: {
                beginAtZero: true,

                title: {
                  display: true,
                  text: "Quantity Deducted"
                }
              },

              x: {
                title: {
                  display: true,
                  text: "Date"
                }
              }
            }
          }
        });

      });
    </script>
  <?php endif; ?>
</body>

</html>