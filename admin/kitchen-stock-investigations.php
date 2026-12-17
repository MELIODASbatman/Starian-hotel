<?php

// Protect the page so only administrators can access it
require_once __DIR__ . "/includes/auth.php";

// Connect to the Starian Hotel database
require_once __DIR__ . "/../php/db.php";

// ------------------------------------
// FETCH INVESTIGATION RECORDS
// ------------------------------------

$investigations = [];

$investigationQuery = "
    SELECT
        i.*,
        creator.fullname AS created_by_name,
        investigator.fullname AS investigated_by_name
    FROM kitchen_stock_audit_investigations i

    LEFT JOIN users creator
        ON i.created_by = creator.id

    LEFT JOIN users investigator
        ON i.investigated_by = investigator.id

    ORDER BY
        CASE
            WHEN i.status = 'open' THEN 1
            WHEN i.status = 'under_review' THEN 2
            WHEN i.status = 'resolved' THEN 3
        END,
        i.created_at DESC
";

$investigationResult = $conn->query($investigationQuery);

if ($investigationResult) {

  while ($row = $investigationResult->fetch_assoc()) {
    $investigations[] = $row;
  }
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

    <main class="workspace investigations-overview">

      <header class="topbar">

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