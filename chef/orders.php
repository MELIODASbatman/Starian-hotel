<?php

// Protect the chef's page and connect to the database
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

// Get the logged-in chef's name
$chefName = $chefName ?? $_SESSION["fullname"] ?? "Chef";

// Generate a CSRF token
if (empty($_SESSION["chef_food_order_csrf_token"])) {
  $_SESSION["chef_food_order_csrf_token"] = bin2hex(random_bytes(32));
}

// Handle kitchen order updates
if ($_SERVER["REQUEST_METHOD"] === "POST") {

  $submittedToken = $_POST["csrf_token"] ?? "";
  $sessionToken = $_SESSION["chef_food_order_csrf_token"];

  if (
    !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)
  ) {
    die("Invalid request. Please refresh the page and try again.");
  }

  $orderId = filter_var(
    $_POST["order_id"] ?? "",
    FILTER_VALIDATE_INT
  );

  $action = $_POST["action"] ?? "";

  if (!$orderId || $orderId < 1) {
    die("Invalid order selection.");
  }

  // Only allow the correct kitchen transitions
  if ($action === "start") {
    $currentStatus = "confirmed";
    $newStatus = "preparing";
  } elseif ($action === "ready") {
    $currentStatus = "preparing";
    $newStatus = "ready";
  } else {
    die("Invalid order action.");
  }

  // Update only if the order is currently in the expected status
  $updateStmt = $conn->prepare("
        UPDATE food_orders
        SET order_status = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
        AND order_status = ?
        AND (
            payment_status = 'paid'
            OR payment_method = 'pay_at_hotel'
        )
    ");

  if (!$updateStmt) {
    die("Unable to prepare order update.");
  }

  $updateStmt->bind_param(
    "sis",
    $newStatus,
    $orderId,
    $currentStatus
  );

  if ($updateStmt->execute() && $updateStmt->affected_rows === 1) {
    $updateStmt->close();

    header("Location: orders.php?updated=1");
    exit;
  }

  $updateStmt->close();

  die("The order could not be updated. Please refresh the page.");
}

// Get the selected order status filter
$statusFilter = $_GET["status"] ?? "all";

// Allow only valid filter values
$allowedFilters = ["all", "confirmed", "preparing", "ready"];

if (!in_array($statusFilter, $allowedFilters, true)) {
  $statusFilter = "all";
}

// Build the order status condition
$statusCondition = "";

if ($statusFilter !== "all") {
  $statusCondition = " AND fo.order_status = '" .
    $conn->real_escape_string($statusFilter) . "'";
}

// Fetch confirmed, preparing and ready orders
$ordersResult = $conn->query("
    SELECT
        fo.id,
        fo.total_amount,
        fo.order_status,
        fo.created_at,
        u.fullname,
        COALESCE(SUM(foi.quantity), 0) AS total_items
    FROM food_orders fo
    LEFT JOIN users u
        ON fo.user_id = u.id
    LEFT JOIN food_order_items foi
        ON fo.id = foi.order_id
    WHERE fo.order_status IN ('confirmed', 'preparing', 'ready')
      AND (
        fo.payment_status = 'paid'
        OR fo.payment_method = 'pay_at_hotel'
      )
      $statusCondition
    GROUP BY
        fo.id,
        fo.total_amount,
        fo.order_status,
        fo.created_at,
        u.fullname
    ORDER BY fo.created_at DESC, fo.id DESC
");

if (!$ordersResult) {
  die("Unable to fetch kitchen orders: " . $conn->error);
}

// Get the actual kitchen order summary counts
$summaryResult = $conn->query("
    SELECT
        SUM(fo.order_status = 'confirmed') AS new_orders,
        SUM(fo.order_status = 'preparing') AS preparing_orders,
        SUM(fo.order_status = 'ready') AS ready_orders
    FROM food_orders fo
    WHERE (
        fo.payment_status = 'paid'
        OR fo.payment_method = 'pay_at_hotel'
    )
      $statusCondition
");

if (!$summaryResult) {
  die("Unable to fetch order summary: " . $conn->error);
}

$summary = $summaryResult->fetch_assoc();

$newOrders = (int) ($summary["new_orders"] ?? 0);
$preparingOrders = (int) ($summary["preparing_orders"] ?? 0);
$readyOrders = (int) ($summary["ready_orders"] ?? 0);

// Prepare a query to fetch food items and their images
$itemsStmt = $conn->prepare("
    SELECT
        foi.food_id,
        foi.quantity,
        foi.price,
        foi.subtotal,
        fm.food_name,
        fm.image
    FROM food_order_items foi
    LEFT JOIN food_menu fm
        ON foi.food_id = fm.id
    WHERE foi.order_id = ?
    ORDER BY foi.id ASC
");

if (!$itemsStmt) {
  die("Unable to prepare food items query: " . $conn->error);
}

?>


<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta
    name="description"
    content="Starian Hotel chef kitchen orders." />
  <title>Kitchen Orders | Starian Hotel</title>
  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <link rel="stylesheet" href="css/chef.css?v=20261205-secure-logout" />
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
          <span>
            <?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?>
          </span>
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
        <strong>
          <?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?>
        </strong>
        <span>Chef</span>
      </div>
      <nav class="side-nav" aria-label="Chef navigation">
        <a href="index.php">
          <i class="fa-solid fa-house"></i><span>Dashboard</span>
        </a>
        <a class="active" href="orders.php" aria-current="page">
          <i class="fa-solid fa-utensils"></i><span>Orders</span>
        </a>
        <a href="stock.php"><i class="fa-solid fa-cube"></i><span>Stock</span></a>
        <a href="menu.php"><i class="fa-solid fa-bell-concierge"></i><span>Menu</span></a>
        <a href="messages.php"><i class="fa-solid fa-envelope"></i><span>Messages</span></a>
        <p class="sidebar-motto">
          Good Food<br />
          Great Stay
          <span>Better Moments</span>
        </p>
      </nav>
    </aside>

    <main class="main-content orders-page">
      <div class="page-heading orders-heading">
        <i class="fa-solid fa-bell-concierge orders-heading-icon" aria-hidden="true"></i>
        <div>
          <h1>Kitchen Orders</h1>
          <p>Manage food orders</p>
        </div>
      </div>

      <?php if (isset($_GET["updated"]) && $_GET["updated"] === "1"): ?>

        <div class="order-success-message" role="status">
          <i class="fa-solid fa-circle-check"></i>
          Order status updated successfully!
        </div>

      <?php endif; ?>

      <section class="summary-grid orders-summary-grid" aria-label="Order overview">
        <article class="summary-card">
          <span class="summary-icon new-order-icon"><i class="fa-solid fa-bell-concierge"></i></span>
          <div>
            <h2>New Orders</h2><strong><?php echo $newOrders; ?></strong>
          </div>
        </article>
        <article class="summary-card">
          <span class="summary-icon preparing-order-icon"><i class="fa-solid fa-fire"></i></span>
          <div>
            <h2>Preparing</h2><strong><?php echo $preparingOrders; ?></strong>
          </div>
        </article>
        <article class="summary-card">
          <span class="summary-icon ready-icon"><i class="fa-solid fa-check"></i></span>
          <div>
            <h2>Ready</h2><strong><?php echo $readyOrders; ?></strong>
          </div>
        </article>
      </section>

      <div class="order-filter-buttons">

        <a href="orders.php?status=all"
          class="<?php echo $statusFilter === 'all' ? 'active' : ''; ?>">
          All Orders
        </a>

        <a href="orders.php?status=confirmed"
          class="<?php echo $statusFilter === 'confirmed' ? 'active' : ''; ?>">
          Confirmed
        </a>

        <a href="orders.php?status=preparing"
          class="<?php echo $statusFilter === 'preparing' ? 'active' : ''; ?>">
          Preparing
        </a>

        <a href="orders.php?status=ready"
          class="<?php echo $statusFilter === 'ready' ? 'active' : ''; ?>">
          Ready
        </a>

      </div>

      <section class="panel kitchen-orders-panel" aria-label="Kitchen orders">
        <div class="table-scroll">
          <table class="kitchen-orders-table">
            <thead>
              <tr>
                <th scope="col">Order #</th>
                <th scope="col">Customer</th>
                <th scope="col">Order Time</th>
                <th scope="col">Food Items</th>
                <th scope="col">Status</th>
                <th scope="col">Action</th>
              </tr>
            </thead>

            <tbody>
              <?php if ($ordersResult->num_rows > 0): ?>

                <?php while ($order = $ordersResult->fetch_assoc()): ?>

                  <?php
                  // Fetch the food items belonging to this order
                  $itemsStmt->bind_param("i", $order["id"]);
                  $itemsStmt->execute();
                  $itemsResult = $itemsStmt->get_result();
                  ?>

                  <tr>
                    <th scope="row">
                      #<?php echo (int) $order["id"]; ?>
                    </th>

                    <td>
                      <?php
                      echo htmlspecialchars(
                        $order["fullname"] ?? "Unknown Customer",
                        ENT_QUOTES,
                        "UTF-8"
                      );
                      ?>
                    </td>

                    <td>
                      <?php
                      echo date(
                        "d M Y, h:i A",
                        strtotime($order["created_at"])
                      );
                      ?>
                    </td>

                    <td>
                      <div class="kitchen-food-items">

                        <?php while ($food = $itemsResult->fetch_assoc()): ?>

                          <small class="total-order-items">
                            Total items: <?php echo (int) $order["total_items"]; ?>
                          </small>

                          <div class="kitchen-food-item">

                            <img
                              class="food-order-item-image"
                              src="../img/<?php echo htmlspecialchars(basename($food["image"] ?? ""), ENT_QUOTES, "UTF-8"); ?>"
                              alt="<?php echo htmlspecialchars($food["food_name"] ?? "Food item", ENT_QUOTES, "UTF-8"); ?>"
                              onerror="this.style.display='none';">

                            <div>
                              <strong>
                                <?php
                                echo htmlspecialchars(
                                  $food["food_name"] ?? "Deleted Menu Item",
                                  ENT_QUOTES,
                                  "UTF-8"
                                );
                                ?>
                              </strong>

                              <small>
                                Quantity: <?php echo (int) $food["quantity"]; ?>
                              </small>
                            </div>

                          </div>

                        <?php endwhile; ?>

                      </div>
                    </td>

                    <td>
                      <?php if ($order["order_status"] === "confirmed"): ?>
                        <span class="status status-new">Confirmed</span>

                      <?php elseif ($order["order_status"] === "preparing"): ?>
                        <span class="status status-preparing">Preparing</span>

                      <?php else: ?>
                        <span class="status status-ready">Ready</span>
                      <?php endif; ?>
                    </td>

                    <td>

                      <?php if ($order["order_status"] === "confirmed"): ?>

                        <form method="POST" action="orders.php">
                          <input type="hidden" name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION["chef_food_order_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

                          <input type="hidden" name="order_id"
                            value="<?php echo (int) $order["id"]; ?>">

                          <input type="hidden" name="action" value="start">

                          <button class="action-button" type="submit">
                            Start
                          </button>
                        </form>

                      <?php elseif ($order["order_status"] === "preparing"): ?>

                        <form method="POST" action="orders.php">
                          <input type="hidden" name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION["chef_food_order_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

                          <input type="hidden" name="order_id"
                            value="<?php echo (int) $order["id"]; ?>">

                          <input type="hidden" name="action" value="ready">

                          <button class="action-button" type="submit">
                            Mark Ready
                          </button>
                        </form>

                      <?php else: ?>

                        <button class="action-button done-button" type="button" disabled>
                          Done
                        </button>

                      <?php endif; ?>

                      <a
                        href="view-order.php?id=<?php echo (int) $order['id']; ?>"
                        class="action-button view-order-button">
                        <i class="fa-solid fa-eye"></i> View Details
                      </a>

                    </td>
                  </tr>

                <?php endwhile; ?>

              <?php else: ?>

                <tr>
                  <td colspan="6">No kitchen orders available.</td>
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