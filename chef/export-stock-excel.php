<?php

// Start output buffering to prevent unwanted output
ob_start();

// Protect the chef's page and connect to the database
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

// Load Composer libraries
require_once __DIR__ . "/../vendor/autoload.php";

// Import PhpSpreadsheet classes
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

// Create a new Excel workbook
$spreadsheet = new Spreadsheet();

// ========================================
// WORKSHEET 1: STOCK SUMMARY
// ========================================

$summarySheet = $spreadsheet->getActiveSheet();
$summarySheet->setTitle("Stock Summary");

// Insert Starian Hotel logo
$logoPath = __DIR__ . "/../img/starianlogo.png";

if (file_exists($logoPath)) {

  $logo = new Drawing();

  $logo->setName("Starian Hotel Logo");
  $logo->setDescription("Starian Hotel Logo");
  $logo->setPath($logoPath);

  $logo->setHeight(65);
  $logo->setCoordinates("C1");

  $logo->setWorksheet($summarySheet);
}

// Hotel report heading
$summarySheet->mergeCells("A1:B1");
$summarySheet->setCellValue("A1", "STARIAN HOTEL");

$summarySheet->mergeCells("A2:B2");
$summarySheet->setCellValue("A2", "KITCHEN STOCK REPORT");

$summarySheet->mergeCells("A3:B3");
$summarySheet->setCellValue(
  "A3",
  "Generated on: " . date("d M Y, h:i A")
);

// Report column headings
$summarySheet->setCellValue("A5", "STOCK METRIC");
$summarySheet->setCellValue("B5", "VALUE");

// Fetch summary information
$totalIngredients = 0;
$lowStockItems = 0;
$totalStockIn = 0;
$totalStockOut = 0;

// Total active ingredients
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM kitchen_stock
    WHERE is_active = 1
");

if ($result) {
  $totalIngredients = (int) $result->fetch_assoc()["total"];
}

// Total low-stock ingredients
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM kitchen_stock
    WHERE is_active = 1
    AND quantity <= minimum_quantity
");

if ($result) {
  $lowStockItems = (int) $result->fetch_assoc()["total"];
}

// Total stock-in movements
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM kitchen_stock_transactions
    WHERE transaction_type = 'stock_in'
");

if ($result) {
  $totalStockIn = (int) $result->fetch_assoc()["total"];
}

// Total stock-out movements
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM kitchen_stock_transactions
    WHERE transaction_type = 'stock_out'
");

if ($result) {
  $totalStockOut = (int) $result->fetch_assoc()["total"];
}

// Calculate total current kitchen stock value
$totalStockValue = 0;

$result = $conn->query("
    SELECT COALESCE(SUM(quantity * unit_cost), 0) AS total_value
    FROM kitchen_stock
    WHERE is_active = 1
");

if ($result) {
  $totalStockValue = (float) $result->fetch_assoc()["total_value"];
}

// Add summary information to Excel
$summaryData = [
  ["Total Active Ingredients", $totalIngredients],
  ["Low Stock Ingredients", $lowStockItems],
  ["Total Stock-In Movements", $totalStockIn],
  ["Total Stock-Out Movements", $totalStockOut],
  ["Total Current Stock Value", "KSh " . number_format($totalStockValue, 2)]
];

$row = 6;

foreach ($summaryData as $item) {
  $summarySheet->setCellValue("A" . $row, $item[0]);
  $summarySheet->setCellValue("B" . $row, $item[1]);

  $row++;
}

// Format the hotel heading
$summarySheet->getStyle("A1:B1")->applyFromArray([
  "font" => [
    "bold" => true,
    "size" => 20,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format report subtitle
$summarySheet->getStyle("A2:B2")->applyFromArray([
  "font" => [
    "bold" => true,
    "size" => 14,
    "color" => ["rgb" => "F4A62A"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format column headings
$summarySheet->getStyle("A5:B5")->applyFromArray([
  "font" => [
    "bold" => true,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format summary data
$summarySheet->getStyle("A6:B10")->applyFromArray([
  "borders" => [
    "allBorders" => [
      "borderStyle" => Border::BORDER_THIN,
      "color" => ["rgb" => "D9E1F2"]
    ]
  ]
]);

$summarySheet->getStyle("A6:A10")->getFont()->setBold(true);

$summarySheet->getStyle("B6:B10")->applyFromArray([
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Set column widths
$summarySheet->getColumnDimension("A")->setWidth(32);
$summarySheet->getColumnDimension("B")->setWidth(20);

// Adjust row heights
$summarySheet->getRowDimension(1)->setRowHeight(32);
$summarySheet->getRowDimension(2)->setRowHeight(25);

// Configure printing
$summarySheet->getPageSetup()
  ->setOrientation(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_PORTRAIT
  );

$summarySheet->getPageSetup()
  ->setPaperSize(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
  );

$summarySheet->getPageSetup()
  ->setFitToWidth(1);

$summarySheet->getPageSetup()
  ->setFitToHeight(1);

$summarySheet->getPageSetup()
  ->setFitToPage(true);

// Center report horizontally when printing
$summarySheet->getPageMargins()
  ->setLeft(0.3)
  ->setRight(0.3);

$summarySheet->getPageMargins()
  ->setTop(0.3)
  ->setBottom(0.3);

$summarySheet->getPageSetup()
  ->setHorizontalCentered(true);


// ========================================
// WORKSHEET 2: MOST USED INGREDIENTS
// ========================================

$mostUsedSheet = $spreadsheet->createSheet();
$mostUsedSheet->setTitle("Most Used Ingredients");

// Insert Starian Hotel logo
$logo = new Drawing();

$logo->setName("Starian Hotel Logo");
$logo->setDescription("Starian Hotel Logo");
$logo->setPath($logoPath);

$logo->setHeight(65);
$logo->setCoordinates("E1");

$logo->setWorksheet($mostUsedSheet);

// Report heading
$mostUsedSheet->mergeCells("A1:D1");
$mostUsedSheet->setCellValue("A1", "MOST USED KITCHEN INGREDIENTS");

$mostUsedSheet->mergeCells("A2:D2");
$mostUsedSheet->setCellValue(
  "A2",
  "Top 10 Ingredients Based on Stock-Out Movements"
);

// Column headings
$mostUsedSheet->setCellValue("A4", "RANK");
$mostUsedSheet->setCellValue("B4", "INGREDIENT NAME");
$mostUsedSheet->setCellValue("C4", "TOTAL QUANTITY USED");
$mostUsedSheet->setCellValue("D4", "NUMBER OF MOVEMENTS");

// Fetch the 10 most frequently used ingredients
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

$mostUsedStmt->execute();

$mostUsedResult = $mostUsedStmt->get_result();

$row = 5;
$rank = 1;

while ($ingredient = $mostUsedResult->fetch_assoc()) {

  $mostUsedSheet->setCellValue("A" . $row, $rank);

  $mostUsedSheet->setCellValue(
    "B" . $row,
    $ingredient["ingredient_name"]
  );

  $mostUsedSheet->setCellValue(
    "C" . $row,
    $ingredient["total_used"] . " " . $ingredient["unit"]
  );

  $mostUsedSheet->setCellValue(
    "D" . $row,
    $ingredient["usage_count"]
  );

  $row++;
  $rank++;
}

$mostUsedStmt->close();

// Format report heading
$mostUsedSheet->getStyle("A1:D1")->applyFromArray([
  "font" => [
    "bold" => true,
    "size" => 18,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format subtitle
$mostUsedSheet->getStyle("A2:D2")->applyFromArray([
  "font" => [
    "italic" => true,
    "size" => 11,
    "color" => ["rgb" => "666666"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format column headings
$mostUsedSheet->getStyle("A4:D4")->applyFromArray([
  "font" => [
    "bold" => true,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format table borders
if ($row > 5) {
  $mostUsedSheet->getStyle("A5:D" . ($row - 1))
    ->applyFromArray([
      "borders" => [
        "allBorders" => [
          "borderStyle" => Border::BORDER_THIN,
          "color" => ["rgb" => "D9E1F2"]
        ]
      ]
    ]);
}

// Center numerical columns
$mostUsedSheet->getStyle("A5:A" . max(5, $row - 1))
  ->getAlignment()
  ->setHorizontal(Alignment::HORIZONTAL_CENTER);

$mostUsedSheet->getStyle("D5:D" . max(5, $row - 1))
  ->getAlignment()
  ->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Set column widths
$mostUsedSheet->getColumnDimension("A")->setWidth(12);
$mostUsedSheet->getColumnDimension("B")->setWidth(30);
$mostUsedSheet->getColumnDimension("C")->setWidth(25);
$mostUsedSheet->getColumnDimension("D")->setWidth(25);

// Row heights
$mostUsedSheet->getRowDimension(1)->setRowHeight(32);
$mostUsedSheet->getRowDimension(2)->setRowHeight(24);

// Configure printing
$mostUsedSheet->getPageSetup()
  ->setOrientation(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
  );

$mostUsedSheet->getPageSetup()
  ->setPaperSize(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
  );

$mostUsedSheet->getPageSetup()
  ->setFitToWidth(1);

$mostUsedSheet->getPageSetup()
  ->setFitToHeight(1);

$mostUsedSheet->getPageSetup()
  ->setFitToPage(true);

$mostUsedSheet->getPageMargins()
  ->setLeft(0.3)
  ->setRight(0.3);

$mostUsedSheet->getPageMargins()
  ->setTop(0.5)
  ->setBottom(0.5);

$mostUsedSheet->getPageSetup()
  ->setHorizontalCentered(true);

// ========================================
// WORKSHEET 3: LOW STOCK INGREDIENTS
// ========================================

$lowStockSheet = $spreadsheet->createSheet();
$lowStockSheet->setTitle("Low Stock");

// Insert Starian Hotel logo
$logo = new Drawing();

$logo->setName("Starian Hotel Logo");
$logo->setDescription("Starian Hotel Logo");
$logo->setPath($logoPath);

$logo->setHeight(65);
$logo->setCoordinates("H1");

$logo->setWorksheet($lowStockSheet);

// Report heading
$lowStockSheet->mergeCells("A1:G1");
$lowStockSheet->setCellValue("A1", "KITCHEN LOW STOCK REPORT");

$lowStockSheet->mergeCells("A2:G2");
$lowStockSheet->setCellValue(
  "A2",
  "Ingredients Requiring Restocking"
);

// Column headings
$lowStockSheet->fromArray([
  [
    "INGREDIENT",
    "CATEGORY",
    "CURRENT QUANTITY",
    "UNIT",
    "MINIMUM REQUIRED",
    "SHORTAGE",
    "STATUS"
  ]
], NULL, "A4");

// Fetch low-stock ingredients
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

$lowStockStmt->execute();

$lowStockResult = $lowStockStmt->get_result();

$row = 5;

while ($ingredient = $lowStockResult->fetch_assoc()) {

  $lowStockSheet->setCellValue("A" . $row, $ingredient["ingredient_name"]);

  $lowStockSheet->setCellValue("B" . $row, $ingredient["category"]);

  $lowStockSheet->setCellValue("C" . $row, (float) $ingredient["quantity"]);

  $lowStockSheet->setCellValue("D" . $row, $ingredient["unit"]);

  $lowStockSheet->setCellValue("E" . $row, (float) $ingredient["minimum_quantity"]);

  $lowStockSheet->setCellValue("F" . $row, (float) $ingredient["shortage"]);

  $lowStockSheet->setCellValue("G" . $row, "LOW STOCK");

  $row++;
}

$lowStockStmt->close();

// Format main heading
$lowStockSheet->getStyle("A1:G1")->applyFromArray([
  "font" => [
    "bold" => true,
    "size" => 18,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format subtitle
$lowStockSheet->getStyle("A2:G2")->applyFromArray([
  "font" => [
    "italic" => true,
    "size" => 11,
    "color" => ["rgb" => "666666"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format table headings
$lowStockSheet->getStyle("A4:G4")->applyFromArray([
  "font" => [
    "bold" => true,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER,
    "vertical" => Alignment::VERTICAL_CENTER,
    "wrapText" => true
  ]
]);

// Format table borders
if ($row > 5) {

  $lowStockSheet->getStyle("A5:G" . ($row - 1))
    ->applyFromArray([
      "borders" => [
        "allBorders" => [
          "borderStyle" => Border::BORDER_THIN,
          "color" => ["rgb" => "D9E1F2"]
        ]
      ]
    ]);

  // Highlight low-stock status
  $lowStockSheet->getStyle("G5:G" . ($row - 1))
    ->applyFromArray([
      "font" => [
        "bold" => true,
        "color" => ["rgb" => "C00000"]
      ],
      "fill" => [
        "fillType" => Fill::FILL_SOLID,
        "startColor" => ["rgb" => "FCE4D6"]
      ],
      "alignment" => [
        "horizontal" => Alignment::HORIZONTAL_CENTER
      ]
    ]);
}

// Set column widths
$lowStockSheet->getColumnDimension("A")->setWidth(25);
$lowStockSheet->getColumnDimension("B")->setWidth(20);
$lowStockSheet->getColumnDimension("C")->setWidth(20);
$lowStockSheet->getColumnDimension("D")->setWidth(12);
$lowStockSheet->getColumnDimension("E")->setWidth(20);
$lowStockSheet->getColumnDimension("F")->setWidth(15);
$lowStockSheet->getColumnDimension("G")->setWidth(18);

// Set row heights
$lowStockSheet->getRowDimension(1)->setRowHeight(32);
$lowStockSheet->getRowDimension(2)->setRowHeight(24);
$lowStockSheet->getRowDimension(4)->setRowHeight(35);

// Freeze heading rows
$lowStockSheet->freezePane("A5");

// Configure printing
$lowStockSheet->getPageSetup()
  ->setOrientation(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
  );

$lowStockSheet->getPageSetup()
  ->setPaperSize(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
  );

$lowStockSheet->getPageSetup()
  ->setFitToWidth(1);

$lowStockSheet->getPageSetup()
  ->setFitToHeight(0);

$lowStockSheet->getPageSetup()
  ->setFitToPage(true);

$lowStockSheet->getPageMargins()
  ->setLeft(0.3)
  ->setRight(0.3);

$lowStockSheet->getPageMargins()
  ->setTop(0.5)
  ->setBottom(0.5);

$lowStockSheet->getPageSetup()
  ->setHorizontalCentered(true);

// Repeat column headings on every printed page
$lowStockSheet->getPageSetup()
  ->setRowsToRepeatAtTopByStartAndEnd(4, 4);

// ========================================
// WORKSHEET 4: STOCK MOVEMENT REPORT
// ========================================

$movementSheet = $spreadsheet->createSheet();
$movementSheet->setTitle("Movement Report");

// Insert Starian Hotel logo
$logo = new Drawing();

$logo->setName("Starian Hotel Logo");
$logo->setDescription("Starian Hotel Logo");
$logo->setPath($logoPath);

$logo->setHeight(65);
$logo->setCoordinates("G1");

$logo->setWorksheet($movementSheet);

// Read date filters
$dateFrom = $_GET["from_date"] ?? "";
$dateTo = $_GET["to_date"] ?? "";

// Validate dates
if (
  !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) ||
  !checkdate(
    (int) substr($dateFrom, 5, 2),
    (int) substr($dateFrom, 8, 2),
    (int) substr($dateFrom, 0, 4)
  )
) {
  $dateFrom = "";
}

if (
  !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) ||
  !checkdate(
    (int) substr($dateTo, 5, 2),
    (int) substr($dateTo, 8, 2),
    (int) substr($dateTo, 0, 4)
  )
) {
  $dateTo = "";
}

// Report heading
$movementSheet->mergeCells("A1:F1");
$movementSheet->setCellValue(
  "A1",
  "KITCHEN STOCK MOVEMENT REPORT"
);

$movementSheet->mergeCells("A2:F2");
$movementSheet->setCellValue(
  "A2",
  "Generated on: " . date("d M Y, h:i A")
);

$movementSheet->mergeCells("A3:F3");
$movementSheet->setCellValue(
  "A3",
  "Period: " .
    ($dateFrom ?: "Beginning") .
    " to " .
    ($dateTo ?: "Present")
);

// Column headings
$movementSheet->fromArray([
  [
    "INGREDIENT",
    "UNIT",
    "TOTAL RECEIVED",
    "TOTAL USED",
    "STOCK-IN MOVEMENTS",
    "STOCK-OUT MOVEMENTS"
  ]
], NULL, "A5");

// Fetch movement information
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

    AND (? = '' OR t.created_at < DATE_ADD(?, INTERVAL 1 DAY))

    GROUP BY s.id, s.ingredient_name, s.unit

    ORDER BY total_used DESC, total_received DESC
");

$movementStmt->bind_param(
  "ssss",
  $dateFrom,
  $dateFrom,
  $dateTo,
  $dateTo
);

$movementStmt->execute();

$movementResult = $movementStmt->get_result();

$row = 6;

while ($movement = $movementResult->fetch_assoc()) {

  $movementSheet->setCellValue(
    "A" . $row,
    $movement["ingredient_name"]
  );

  $movementSheet->setCellValue(
    "B" . $row,
    $movement["unit"]
  );

  $movementSheet->setCellValue(
    "C" . $row,
    (float) $movement["total_received"]
  );

  $movementSheet->setCellValue(
    "D" . $row,
    (float) $movement["total_used"]
  );

  $movementSheet->setCellValue(
    "E" . $row,
    (int) $movement["stock_in_count"]
  );

  $movementSheet->setCellValue(
    "F" . $row,
    (int) $movement["stock_out_count"]
  );

  $row++;
}

$movementStmt->close();

// Format main heading
$movementSheet->getStyle("A1:F1")->applyFromArray([
  "font" => [
    "bold" => true,
    "size" => 18,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format subtitles
$movementSheet->getStyle("A2:F3")->applyFromArray([
  "font" => [
    "italic" => true,
    "size" => 11,
    "color" => ["rgb" => "666666"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format column headings
$movementSheet->getStyle("A5:F5")->applyFromArray([
  "font" => [
    "bold" => true,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER,
    "vertical" => Alignment::VERTICAL_CENTER,
    "wrapText" => true
  ]
]);

// Format table borders
if ($row > 6) {

  $movementSheet->getStyle("A6:F" . ($row - 1))
    ->applyFromArray([
      "borders" => [
        "allBorders" => [
          "borderStyle" => Border::BORDER_THIN,
          "color" => ["rgb" => "D9E1F2"]
        ]
      ]
    ]);
}

// Set column widths
$movementSheet->getColumnDimension("A")->setWidth(25);
$movementSheet->getColumnDimension("B")->setWidth(12);
$movementSheet->getColumnDimension("C")->setWidth(20);
$movementSheet->getColumnDimension("D")->setWidth(20);
$movementSheet->getColumnDimension("E")->setWidth(25);
$movementSheet->getColumnDimension("F")->setWidth(25);

// Set row heights
$movementSheet->getRowDimension(1)->setRowHeight(32);
$movementSheet->getRowDimension(5)->setRowHeight(40);

// Freeze heading rows
$movementSheet->freezePane("A6");

// Configure printing
$movementSheet->getPageSetup()
  ->setOrientation(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
  );

$movementSheet->getPageSetup()
  ->setPaperSize(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
  );

$movementSheet->getPageSetup()
  ->setFitToWidth(1);

$movementSheet->getPageSetup()
  ->setFitToHeight(0);

$movementSheet->getPageSetup()
  ->setFitToPage(true);

$movementSheet->getPageMargins()
  ->setLeft(0.3)
  ->setRight(0.3);

$movementSheet->getPageMargins()
  ->setTop(0.5)
  ->setBottom(0.5);

$movementSheet->getPageSetup()
  ->setHorizontalCentered(true);

// Repeat column headings on every printed page
$movementSheet->getPageSetup()
  ->setRowsToRepeatAtTopByStartAndEnd(5, 5);

// ========================================
// WORKSHEET 5: STOCK VALUATION
// ========================================

$valuationSheet = $spreadsheet->createSheet();
$valuationSheet->setTitle("Stock Valuation");

// Insert Starian Hotel logo
$logo = new Drawing();

$logo->setName("Starian Hotel Logo");
$logo->setDescription("Starian Hotel Logo");
$logo->setPath($logoPath);

$logo->setHeight(65);
$logo->setCoordinates("G1");

$logo->setWorksheet($valuationSheet);

// Report heading
$valuationSheet->mergeCells("A1:F1");
$valuationSheet->setCellValue("A1", "KITCHEN STOCK VALUATION");

$valuationSheet->mergeCells("A2:F2");
$valuationSheet->setCellValue(
  "A2",
  "Current Financial Value of Kitchen Ingredients"
);

$valuationSheet->mergeCells("A3:F3");
$valuationSheet->setCellValue(
  "A3",
  "Generated on: " . date("d M Y, h:i A")
);

// Column headings
$valuationSheet->fromArray([
  [
    "INGREDIENT",
    "CATEGORY",
    "CURRENT QUANTITY",
    "UNIT",
    "UNIT COST (KSh)",
    "TOTAL VALUE (KSh)"
  ]
], NULL, "A5");

// Fetch ingredient valuation information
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

$valuationStmt->execute();

$valuationResult = $valuationStmt->get_result();

$row = 6;

while ($ingredient = $valuationResult->fetch_assoc()) {

  $valuationSheet->setCellValue(
    "A" . $row,
    $ingredient["ingredient_name"]
  );

  $valuationSheet->setCellValue(
    "B" . $row,
    $ingredient["category"]
  );

  $valuationSheet->setCellValue(
    "C" . $row,
    (float) $ingredient["quantity"]
  );

  $valuationSheet->setCellValue(
    "D" . $row,
    $ingredient["unit"]
  );

  $valuationSheet->setCellValue(
    "E" . $row,
    (float) $ingredient["unit_cost"]
  );

  $valuationSheet->setCellValue(
    "F" . $row,
    (float) $ingredient["total_value"]
  );

  $row++;
}

$valuationStmt->close();

// Format main heading
$valuationSheet->getStyle("A1:F1")->applyFromArray([
  "font" => [
    "bold" => true,
    "size" => 18,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format subtitles
$valuationSheet->getStyle("A2:F3")->applyFromArray([
  "font" => [
    "italic" => true,
    "size" => 11,
    "color" => ["rgb" => "666666"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format column headings
$valuationSheet->getStyle("A5:F5")->applyFromArray([
  "font" => [
    "bold" => true,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER,
    "vertical" => Alignment::VERTICAL_CENTER,
    "wrapText" => true
  ]
]);

// Format table borders and financial values
if ($row > 6) {

  $valuationSheet->getStyle("A6:F" . ($row - 1))
    ->applyFromArray([
      "borders" => [
        "allBorders" => [
          "borderStyle" => Border::BORDER_THIN,
          "color" => ["rgb" => "D9E1F2"]
        ]
      ]
    ]);

  // Format unit cost and total value as Kenyan currency
  $valuationSheet->getStyle("E6:F" . ($row - 1))
    ->getNumberFormat()
    ->setFormatCode('"KSh " #,##0.00');

  // Highlight total stock value
  $valuationSheet->getStyle("F6:F" . ($row - 1))
    ->getFont()
    ->setBold(true);
}

// Set column widths
$valuationSheet->getColumnDimension("A")->setWidth(27);
$valuationSheet->getColumnDimension("B")->setWidth(20);
$valuationSheet->getColumnDimension("C")->setWidth(20);
$valuationSheet->getColumnDimension("D")->setWidth(12);
$valuationSheet->getColumnDimension("E")->setWidth(20);
$valuationSheet->getColumnDimension("F")->setWidth(23);

// Set row heights
$valuationSheet->getRowDimension(1)->setRowHeight(32);
$valuationSheet->getRowDimension(2)->setRowHeight(24);
$valuationSheet->getRowDimension(5)->setRowHeight(35);

// Freeze heading rows
$valuationSheet->freezePane("A6");

// Configure printing
$valuationSheet->getPageSetup()
  ->setOrientation(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
  );

$valuationSheet->getPageSetup()
  ->setPaperSize(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
  );

$valuationSheet->getPageSetup()
  ->setFitToWidth(1);

$valuationSheet->getPageSetup()
  ->setFitToHeight(0);

$valuationSheet->getPageSetup()
  ->setFitToPage(true);

$valuationSheet->getPageMargins()
  ->setLeft(0.3)
  ->setRight(0.3);

$valuationSheet->getPageMargins()
  ->setTop(0.5)
  ->setBottom(0.5);

$valuationSheet->getPageSetup()
  ->setHorizontalCentered(true);

// Repeat column headings on every printed page
$valuationSheet->getPageSetup()
  ->setRowsToRepeatAtTopByStartAndEnd(5, 5);

// ========================================
// WORKSHEET 6: CATEGORY VALUATION
// ========================================

$categorySheet = $spreadsheet->createSheet();
$categorySheet->setTitle("Category Valuation");

// Insert Starian Hotel logo
$logo = new Drawing();

$logo->setName("Starian Hotel Logo");
$logo->setDescription("Starian Hotel Logo");
$logo->setPath($logoPath);

$logo->setHeight(65);
$logo->setCoordinates("E1");

$logo->setWorksheet($categorySheet);

// Report heading
$categorySheet->mergeCells("A1:D1");
$categorySheet->setCellValue("A1", "KITCHEN STOCK VALUE BY CATEGORY");

$categorySheet->mergeCells("A2:D2");
$categorySheet->setCellValue(
  "A2",
  "Financial Breakdown of Kitchen Inventory"
);

$categorySheet->mergeCells("A3:D3");
$categorySheet->setCellValue(
  "A3",
  "Generated on: " . date("d M Y, h:i A")
);

// Column headings
$categorySheet->fromArray([
  [
    "RANK",
    "CATEGORY",
    "NUMBER OF INGREDIENTS",
    "TOTAL STOCK VALUE (KSh)"
  ]
], NULL, "A5");

// Fetch stock value grouped by category
$categoryStmt = $conn->prepare("
    SELECT
        category,
        COUNT(*) AS ingredient_count,
        SUM(quantity * unit_cost) AS total_value
    FROM kitchen_stock
    WHERE is_active = 1
    GROUP BY category
    ORDER BY total_value DESC
");

$categoryStmt->execute();

$categoryResult = $categoryStmt->get_result();

$row = 6;
$rank = 1;

while ($category = $categoryResult->fetch_assoc()) {

  $categorySheet->setCellValue("A" . $row, $rank);

  $categorySheet->setCellValue(
    "B" . $row,
    $category["category"]
  );

  $categorySheet->setCellValue(
    "C" . $row,
    (int) $category["ingredient_count"]
  );

  $categorySheet->setCellValue(
    "D" . $row,
    (float) $category["total_value"]
  );

  $row++;
  $rank++;
}

$categoryStmt->close();

// Format main heading
$categorySheet->getStyle("A1:D1")->applyFromArray([
  "font" => [
    "bold" => true,
    "size" => 18,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format subtitles
$categorySheet->getStyle("A2:D3")->applyFromArray([
  "font" => [
    "italic" => true,
    "size" => 11,
    "color" => ["rgb" => "666666"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format column headings
$categorySheet->getStyle("A5:D5")->applyFromArray([
  "font" => [
    "bold" => true,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER,
    "vertical" => Alignment::VERTICAL_CENTER,
    "wrapText" => true
  ]
]);

// Format table borders and financial values
if ($row > 6) {

  $categorySheet->getStyle("A6:D" . ($row - 1))
    ->applyFromArray([
      "borders" => [
        "allBorders" => [
          "borderStyle" => Border::BORDER_THIN,
          "color" => ["rgb" => "D9E1F2"]
        ]
      ]
    ]);

  // Format category stock values as Kenyan currency
  $categorySheet->getStyle("D6:D" . ($row - 1))
    ->getNumberFormat()
    ->setFormatCode('"KSh " #,##0.00');

  // Bold category stock values
  $categorySheet->getStyle("D6:D" . ($row - 1))
    ->getFont()
    ->setBold(true);

  // Center rank and ingredient count
  $categorySheet->getStyle("A6:A" . ($row - 1))
    ->getAlignment()
    ->setHorizontal(Alignment::HORIZONTAL_CENTER);

  $categorySheet->getStyle("C6:C" . ($row - 1))
    ->getAlignment()
    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
}

// Set column widths
$categorySheet->getColumnDimension("A")->setWidth(12);
$categorySheet->getColumnDimension("B")->setWidth(25);
$categorySheet->getColumnDimension("C")->setWidth(25);
$categorySheet->getColumnDimension("D")->setWidth(28);

// Set row heights
$categorySheet->getRowDimension(1)->setRowHeight(32);
$categorySheet->getRowDimension(2)->setRowHeight(24);
$categorySheet->getRowDimension(5)->setRowHeight(35);

// Freeze heading rows
$categorySheet->freezePane("A6");

// Configure printing
$categorySheet->getPageSetup()
  ->setOrientation(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
  );

$categorySheet->getPageSetup()
  ->setPaperSize(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
  );

$categorySheet->getPageSetup()
  ->setFitToWidth(1);

$categorySheet->getPageSetup()
  ->setFitToHeight(1);

$categorySheet->getPageSetup()
  ->setFitToPage(true);

$categorySheet->getPageMargins()
  ->setLeft(0.3)
  ->setRight(0.3);

$categorySheet->getPageMargins()
  ->setTop(0.5)
  ->setBottom(0.5);

$categorySheet->getPageSetup()
  ->setHorizontalCentered(true);

// ========================================
// WORKSHEET 7: MOST VALUABLE INGREDIENTS
// ========================================

$valuableSheet = $spreadsheet->createSheet();
$valuableSheet->setTitle("Most Valuable Items");

// Insert Starian Hotel logo
$logo = new Drawing();

$logo->setName("Starian Hotel Logo");
$logo->setDescription("Starian Hotel Logo");
$logo->setPath($logoPath);

$logo->setHeight(65);
$logo->setCoordinates("G1");

$logo->setWorksheet($valuableSheet);

// Report heading
$valuableSheet->mergeCells("A1:F1");
$valuableSheet->setCellValue("A1", "MOST VALUABLE KITCHEN INGREDIENTS");

$valuableSheet->mergeCells("A2:F2");
$valuableSheet->setCellValue(
  "A2",
  "Top 10 Ingredients by Current Stock Value"
);

$valuableSheet->mergeCells("A3:F3");
$valuableSheet->setCellValue(
  "A3",
  "Generated on: " . date("d M Y, h:i A")
);

// Column headings
$valuableSheet->fromArray([
  [
    "RANK",
    "INGREDIENT",
    "CATEGORY",
    "CURRENT QUANTITY",
    "UNIT COST (KSh)",
    "TOTAL VALUE (KSh)"
  ]
], NULL, "A5");

// Fetch the 10 most valuable ingredients
$valuableStmt = $conn->prepare("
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

$valuableStmt->execute();

$valuableResult = $valuableStmt->get_result();

$row = 6;
$rank = 1;

while ($ingredient = $valuableResult->fetch_assoc()) {

  $valuableSheet->setCellValue("A" . $row, $rank);

  $valuableSheet->setCellValue(
    "B" . $row,
    $ingredient["ingredient_name"]
  );

  $valuableSheet->setCellValue(
    "C" . $row,
    $ingredient["category"]
  );

  $valuableSheet->setCellValue(
    "D" . $row,
    (float) $ingredient["quantity"] . " " . $ingredient["unit"]
  );

  $valuableSheet->setCellValue(
    "E" . $row,
    (float) $ingredient["unit_cost"]
  );

  $valuableSheet->setCellValue(
    "F" . $row,
    (float) $ingredient["total_value"]
  );

  $row++;
  $rank++;
}

$valuableStmt->close();

// Format main heading
$valuableSheet->getStyle("A1:F1")->applyFromArray([
  "font" => [
    "bold" => true,
    "size" => 18,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format subtitles
$valuableSheet->getStyle("A2:F3")->applyFromArray([
  "font" => [
    "italic" => true,
    "size" => 11,
    "color" => ["rgb" => "666666"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER
  ]
]);

// Format column headings
$valuableSheet->getStyle("A5:F5")->applyFromArray([
  "font" => [
    "bold" => true,
    "color" => ["rgb" => "FFFFFF"]
  ],
  "fill" => [
    "fillType" => Fill::FILL_SOLID,
    "startColor" => ["rgb" => "142B49"]
  ],
  "alignment" => [
    "horizontal" => Alignment::HORIZONTAL_CENTER,
    "vertical" => Alignment::VERTICAL_CENTER,
    "wrapText" => true
  ]
]);

// Format table borders and financial values
if ($row > 6) {

  $valuableSheet->getStyle("A6:F" . ($row - 1))
    ->applyFromArray([
      "borders" => [
        "allBorders" => [
          "borderStyle" => Border::BORDER_THIN,
          "color" => ["rgb" => "D9E1F2"]
        ]
      ]
    ]);

  // Format unit cost and total value as Kenyan currency
  $valuableSheet->getStyle("E6:F" . ($row - 1))
    ->getNumberFormat()
    ->setFormatCode('"KSh " #,##0.00');

  // Highlight total value
  $valuableSheet->getStyle("F6:F" . ($row - 1))
    ->getFont()
    ->setBold(true);

  // Center rank
  $valuableSheet->getStyle("A6:A" . ($row - 1))
    ->getAlignment()
    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
}

// Set column widths
$valuableSheet->getColumnDimension("A")->setWidth(12);
$valuableSheet->getColumnDimension("B")->setWidth(27);
$valuableSheet->getColumnDimension("C")->setWidth(20);
$valuableSheet->getColumnDimension("D")->setWidth(22);
$valuableSheet->getColumnDimension("E")->setWidth(20);
$valuableSheet->getColumnDimension("F")->setWidth(23);

// Set row heights
$valuableSheet->getRowDimension(1)->setRowHeight(32);
$valuableSheet->getRowDimension(2)->setRowHeight(24);
$valuableSheet->getRowDimension(5)->setRowHeight(35);

// Freeze heading rows
$valuableSheet->freezePane("A6");

// Configure printing
$valuableSheet->getPageSetup()
  ->setOrientation(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
  );

$valuableSheet->getPageSetup()
  ->setPaperSize(
    \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
  );

$valuableSheet->getPageSetup()
  ->setFitToWidth(1);

$valuableSheet->getPageSetup()
  ->setFitToHeight(1);

$valuableSheet->getPageSetup()
  ->setFitToPage(true);

$valuableSheet->getPageMargins()
  ->setLeft(0.3)
  ->setRight(0.3);

$valuableSheet->getPageMargins()
  ->setTop(0.5)
  ->setBottom(0.5);

$valuableSheet->getPageSetup()
  ->setHorizontalCentered(true);

// Set the first worksheet as the active worksheet when Excel opens
$spreadsheet->setActiveSheetIndex(0);

// Set workbook properties
$spreadsheet->getProperties()
  ->setCreator("Starian Hotel")
  ->setTitle("Kitchen Stock Report")
  ->setSubject("Kitchen Stock Management Report")
  ->setDescription("Kitchen stock summary, usage, low stock, movement reports and inventory valuation.");

// Prepare download filename
$filename = "Starian_Hotel_Stock_Report_" . date("Y-m-d") . ".xlsx";

// Clear unwanted output before sending the Excel file
ob_end_clean();

// Set headers for Excel download
header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
header("Cache-Control: max-age=0");
header("Pragma: public");

// Create and output Excel workbook
$writer = new Xlsx($spreadsheet);
$writer->save("php://output");

exit;
