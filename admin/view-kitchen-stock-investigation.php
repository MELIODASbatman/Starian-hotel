<?php

// Protect the page so only administrators can access it
require_once __DIR__ . "/includes/auth.php";

// Connect to the database
require_once __DIR__ . "/../php/db.php";

// ------------------------------------
// VALIDATE INVESTIGATION ID
// ------------------------------------

$investigationId = filter_input(
  INPUT_GET,
  "id",
  FILTER_VALIDATE_INT
);

if (!$investigationId || $investigationId < 1) {
  header("Location: kitchen-stock-investigations.php");
  exit;
}

// ------------------------------------
// FETCH INVESTIGATION DETAILS
// ------------------------------------

$investigationStmt = $conn->prepare("
    SELECT
        i.*,
        creator.fullname AS created_by_name,
        investigator.fullname AS investigated_by_name

    FROM kitchen_stock_audit_investigations i

    LEFT JOIN users creator
        ON i.created_by = creator.id

    LEFT JOIN users investigator
        ON i.investigated_by = investigator.id

    WHERE i.id = ?
    LIMIT 1
");

$investigationStmt->bind_param("i", $investigationId);

$investigationStmt->execute();

$investigationResult = $investigationStmt->get_result();

$investigation = $investigationResult->fetch_assoc();

$investigationStmt->close();

// Return to investigations if record does not exist
if (!$investigation) {
  header("Location: kitchen-stock-investigations.php");
  exit;
}

// ------------------------------------
// FETCH INVESTIGATION HISTORY
// ------------------------------------

$history = [];

$historyStmt = $conn->prepare("
    SELECT
        l.*,
        u.fullname AS staff_name

    FROM kitchen_stock_audit_investigation_logs l

    LEFT JOIN users u
        ON l.performed_by = u.id

    WHERE l.investigation_id = ?

    ORDER BY l.created_at DESC, l.id DESC
");

$historyStmt->bind_param("i", $investigationId);

$historyStmt->execute();

$historyResult = $historyStmt->get_result();

while ($row = $historyResult->fetch_assoc()) {
  $history[] = $row;
}

$historyStmt->close();

// ------------------------------------
// GENERATE CSRF TOKEN
// ------------------------------------

if (empty($_SESSION["kitchen_stock_investigation_csrf_token"])) {

  $_SESSION["kitchen_stock_investigation_csrf_token"] =
    bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

  <meta charset="UTF-8">

  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title>Investigation Details | Starian Hotel Admin</title>

  <link rel="stylesheet"
    href="css/admin.css?v=<?php echo filemtime(__DIR__ . '/css/admin.css'); ?>">

  <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

</head>

<body class="stock-investigations-page">

  <div class="admin-shell">

    <main class="workspace investigation-detail">

      <header class="topbar">

        <div>
          <h1>Investigation Details</h1>
          <p>Review suspicious kitchen stock activity.</p>
        </div>

        <a href="kitchen-stock-investigations.php" class="btn btn-primary">
          <i class="fa-solid fa-arrow-left"></i>
          Back to Investigations
        </a>

      </header>

      <!-- Investigation Information -->

      <section class="panel investigation-information">

        <div class="panel-heading">

          <h2>
            <i class="fa-solid fa-shield-halved"></i>
            Alert Information
          </h2>

        </div>

        <div class="audit-details">

          <p>
            <strong>Alert Type:</strong>
            <?php echo htmlspecialchars($investigation["alert_type"]); ?>
          </p>

          <p>
            <strong>Description:</strong>
            <?php echo htmlspecialchars($investigation["alert_description"]); ?>
          </p>

          <p>
            <strong>Current Status:</strong>
            <span class="investigation-status status-<?php echo htmlspecialchars($investigation["status"]); ?>">
              <?php echo htmlspecialchars(
                ucwords(str_replace("_", " ", $investigation["status"]))
              ); ?>
            </span>
          </p>

          <p>
            <strong>Created:</strong>
            <?php echo date(
              "d M Y, H:i",
              strtotime($investigation["created_at"])
            ); ?>
          </p>

          <p>
            <strong>Last Investigated By:</strong>
            <?php echo htmlspecialchars(
              $investigation["investigated_by_name"] ?? "Not yet assigned"
            ); ?>
          </p>

        </div>

      </section>

      <!-- Investigation Notes -->

      <section class="panel investigation-notes">

        <div class="panel-heading">

          <h2>
            <i class="fa-solid fa-clipboard-list"></i>
            Investigation Notes
          </h2>

        </div>

        <p>
          <?php
          echo !empty($investigation["investigation_notes"])
            ? nl2br(htmlspecialchars($investigation["investigation_notes"]))
            : "No investigation notes have been recorded yet.";
          ?>
        </p>

      </section>

      <!-- Update Investigation -->

      <section class="panel investigation-update">

        <div class="panel-heading">

          <h2>
            <i class="fa-solid fa-pen-to-square"></i>
            Update Investigation
          </h2>

        </div>

        <form
          class="investigation-update-form"
          action="update-kitchen-stock-investigation.php"
          method="POST">

          <input
            type="hidden"
            name="investigation_id"
            value="<?php echo (int)$investigation['id']; ?>">

          <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION['kitchen_stock_investigation_csrf_token']); ?>">

          <div class="form-group">

            <label for="status">Investigation Status</label>

            <select name="status" id="status" required>

              <option value="open"
                <?php echo $investigation["status"] === "open" ? "selected" : ""; ?>>
                Open
              </option>

              <option value="under_review"
                <?php echo $investigation["status"] === "under_review" ? "selected" : ""; ?>>
                Under Review
              </option>

              <option value="resolved"
                <?php echo $investigation["status"] === "resolved" ? "selected" : ""; ?>>
                Resolved
              </option>

            </select>

          </div>

          <div class="form-group">

            <label for="notes">Investigation Notes</label>

            <textarea
              name="notes"
              id="notes"
              rows="5"
              maxlength="10000"
              placeholder="Record your investigation findings here..."></textarea>

          </div>

          <button type="submit" class="btn btn-primary">

            <i class="fa-solid fa-floppy-disk"></i>
            Save Investigation

          </button>

        </form>

      </section>

      <!-- Investigation History -->

      <section class="panel investigation-history">

        <div class="panel-heading">

          <h2>
            <i class="fa-solid fa-clock-rotate-left"></i>
            Investigation History
          </h2>

          <span class="date-chip">
            <?php echo count($history); ?> Records
          </span>

        </div>

        <?php if (!empty($history)): ?>

          <div class="table-responsive">

            <table class="data-table investigation-table">

              <thead>
                <tr>
                  <th>Date</th>
                  <th>Action</th>
                  <th>Previous Status</th>
                  <th>New Status</th>
                  <th>Staff Member</th>
                  <th>Notes</th>
                </tr>
              </thead>

              <tbody>

                <?php foreach ($history as $record): ?>

                  <tr>

                    <td>
                      <?php echo date(
                        "d M Y, H:i",
                        strtotime($record["created_at"])
                      ); ?>
                    </td>

                    <td>
                      <?php echo htmlspecialchars($record["action_type"]); ?>
                    </td>

                    <td>
                      <?php echo htmlspecialchars(
                        $record["old_status"] ?? "-"
                      ); ?>
                    </td>

                    <td>
                      <?php echo htmlspecialchars(
                        $record["new_status"] ?? "-"
                      ); ?>
                    </td>

                    <td>
                      <?php echo htmlspecialchars(
                        $record["staff_name"] ?? "Unknown"
                      ); ?>
                    </td>

                    <td>
                      <?php echo htmlspecialchars(
                        $record["notes"] ?? "-"
                      ); ?>
                    </td>

                  </tr>

                <?php endforeach; ?>

              </tbody>

            </table>

          </div>

        <?php else: ?>

          <p class="empty-state investigation-empty-state">
            No investigation actions have been recorded yet.
          </p>

        <?php endif; ?>

      </section>

    </main>

  </div>

</body>

</html>