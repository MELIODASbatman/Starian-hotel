<?php

// Protect the chef's stock page and connect to the database
require_once __DIR__ . "/includes/auth.php";

// Fetch all kitchen stock records
$stockItems = [];

$stockStmt = $conn->prepare("
    SELECT
        id,
        ingredient_name,
        category,
        quantity,
        unit,
        minimum_quantity,
        image
    FROM kitchen_stock
    ORDER BY category ASC, ingredient_name ASC
");

if ($stockStmt) {

  if ($stockStmt->execute()) {

    $stockResult = $stockStmt->get_result();

    while ($item = $stockResult->fetch_assoc()) {
      $stockItems[] = $item;
    }
  } else {
    error_log("Unable to fetch kitchen stock: " . $stockStmt->error);
  }

  $stockStmt->close();
} else {
  error_log("Unable to prepare kitchen stock query: " . $conn->error);
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta
    name="description"
    content="Starian Hotel chef kitchen stock." />
  <title>Kitchen Stock | Starian Hotel</title>
  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <link rel="stylesheet" href="css/chef.css?v=20261211-stock-success" />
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
          <span class="account-avatar" aria-hidden="true">👨‍🍳</span>
          <span>Chef Daniel</span>
          <i class="fa-solid fa-chevron-down account-chevron"></i>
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
        <strong>Chef Daniel</strong>
        <span>Chef</span>
      </div>
      <nav class="side-nav" aria-label="Chef navigation">
        <a href="index.php">
          <i class="fa-solid fa-house"></i><span>Dashboard</span>
        </a>
        <a href="orders.php">
          <i class="fa-solid fa-utensils"></i><span>Orders</span>
        </a>
        <a class="active" href="stock.php" aria-current="page">
          <i class="fa-solid fa-cube"></i><span>Stock</span>
        </a>
        <a href="menu.php"><i class="fa-solid fa-bell-concierge"></i><span>Menu</span></a>
        <a href="messages.php"><i class="fa-solid fa-envelope"></i><span>Messages</span></a>
      </nav>
      <p class="sidebar-motto">Good Food<br />Great Stay<span>Better Moments</span></p>
    </aside>

    <main class="main-content stock-page">
      <div class="page-heading stock-heading">
        <i class="fa-solid fa-cube stock-heading-icon" aria-hidden="true"></i>
        <div>
          <h1>Kitchen Stock</h1>
          <p>Check and update stock</p>
        </div>
      </div>

      <?php if (isset($_GET["added"]) && $_GET["added"] === "1"): ?>

        <div class="stock-success-message" role="status" aria-live="polite">
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          <span>New ingredient added successfully!</span>
        </div>

      <?php elseif (isset($_GET["updated"]) && $_GET["updated"] === "1"): ?>

        <div class="stock-success-message" role="status" aria-live="polite">
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          <span>Ingredient updated successfully!</span>
        </div>

      <?php endif; ?>

      <section class="panel stock-page-panel" aria-label="Kitchen stock">

        <div class="stock-toolbar">
          <div>
            <h2>Available Ingredients</h2>
            <p>Manage your kitchen ingredients and quantities.</p>
          </div>

          <a href="add-stock.php" class="stock-add-button">
            <i class="fa-solid fa-plus"></i>
            Add Stock
          </a>
        </div>

        <div class="table-scroll">
          <table class="stock-page-table">
            <thead>
              <tr>
                <th scope="col" colspan="2">Ingredient</th>
                <th scope="col">Quantity</th>
                <th scope="col">Status</th>
                <th scope="col">Action</th>
              </tr>
            </thead>
            <tbody>

              <?php if (!empty($stockItems)): ?>

                <?php foreach ($stockItems as $item): ?>

                  <?php
                  $quantity = (float) $item["quantity"];
                  $minimumQuantity = (float) $item["minimum_quantity"];

                  $stockStatus = $quantity <= $minimumQuantity ? "low" : "ok";

                  $imageName = basename($item["image"] ?? "");
                  $imagePath = "../img/stock/" . $imageName;
                  ?>

                  <tr>

                    <td class="stock-image-cell">

                      <?php if ($imageName !== "" && file_exists(__DIR__ . "/../img/stock/" . $imageName)): ?>

                        <img
                          class="stock-image"
                          src="<?php echo htmlspecialchars($imagePath, ENT_QUOTES, "UTF-8"); ?>"
                          alt="<?php echo htmlspecialchars($item["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>">

                      <?php else: ?>

                        <span class="stock-image stock-image-placeholder">
                          <i class="fa-solid fa-box"></i>
                        </span>

                      <?php endif; ?>

                    </td>

                    <th scope="row">
                      <?php echo htmlspecialchars($item["ingredient_name"], ENT_QUOTES, "UTF-8"); ?>
                    </th>

                    <td>
                      <?php echo number_format($quantity, 2); ?>
                      <?php echo htmlspecialchars($item["unit"], ENT_QUOTES, "UTF-8"); ?>
                    </td>

                    <td>

                      <?php if ($stockStatus === "low"): ?>

                        <span class="status status-low">Low Stock</span>

                      <?php else: ?>

                        <span class="status status-ok">OK</span>

                      <?php endif; ?>

                    </td>

                    <td>
                      <a
                        href="update-stock.php?id=<?php echo (int) $item['id']; ?>"
                        class="stock-update-button">

                        <i class="fa-solid fa-pen-to-square"></i>
                        Update

                      </a>
                    </td>

                  </tr>

                <?php endforeach; ?>

              <?php else: ?>

                <tr>
                  <td colspan="5">No kitchen stock items found.</td>
                </tr>

              <?php endif; ?>

            </tbody>
          </table>
        </div>
      </section>
    </main>
  </div>
  <script>
    document.querySelectorAll(".success-message, .stock-success-message").forEach((message) => {
      window.setTimeout(() => {
        message.classList.add("success-message-dismissed");
        window.setTimeout(() => message.remove(), 350);
      }, 5000);
    });
  </script>
</body>

</html>