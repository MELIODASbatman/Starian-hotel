<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

$adminName = $_SESSION["fullname"] ?? "Administrator";

if (isset($_GET["notification_id"])) {
  $notificationId = filter_var($_GET["notification_id"], FILTER_VALIDATE_INT);
  if (!$notificationId || $notificationId < 1) {
    http_response_code(400);
    exit("Invalid notification.");
  }

  $markNotificationRead = $conn->prepare("
      UPDATE admin_notifications
      SET is_read = 1
      WHERE id = ?
        AND notification_type = 'food_delivered'
  ");

  if (!$markNotificationRead) {
    error_log("Unable to prepare order notification read update: " . $conn->error);
    http_response_code(500);
    exit("Unable to update this notification right now.");
  }

  $markNotificationRead->bind_param("i", $notificationId);
  if (!$markNotificationRead->execute()) {
    error_log("Unable to mark order notification as read: " . $markNotificationRead->error);
    $markNotificationRead->close();
    http_response_code(500);
    exit("Unable to update this notification right now.");
  }
  $markNotificationRead->close();
}

$ordersResult = $conn->query("
    SELECT
        fo.id,
        fo.total_amount,
        fo.order_status,
        fo.payment_status,
        fo.created_at,
        u.fullname,
        COALESCE(SUM(foi.quantity), 0) AS total_items
    FROM food_orders fo
    LEFT JOIN users u ON fo.user_id = u.id
    LEFT JOIN food_order_items foi ON fo.id = foi.order_id
    GROUP BY
        fo.id,
        fo.total_amount,
        fo.order_status,
        fo.payment_status,
        fo.created_at,
        u.fullname
    ORDER BY fo.created_at DESC, fo.id DESC
");

if (!$ordersResult) {
  error_log("Unable to load recent food orders: " . $conn->error);
  http_response_code(500);
  exit("Unable to load recent food orders right now.");
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Review the latest customer food orders">
  <title>Recent Orders | Starian Hotel Admin</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="css/admin.css?v=<?php echo filemtime(__DIR__ . "/css/admin.css"); ?>">
</head>

<body>
  <div class="admin-shell">
    <input class="menu-checkbox" type="checkbox" id="admin-menu">
    <aside class="sidebar">
      <a class="brand" href="index.php"><img src="../img/starianlogo.png" alt=""><span class="brand-name">Starian <span>Hotel</span></span></a>
      <div class="admin-identity"><span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span><span><strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong><small>Administrator</small></span></div>
      <nav class="side-nav" aria-label="Admin navigation">
        <a href="index.php"><i class="fa-solid fa-house"></i>Dashboard</a>
        <a href="rooms.php"><i class="fa-solid fa-bed"></i>Rooms</a>
        <a href="menu-orders.php"><i class="fa-solid fa-utensils"></i>Menu</a>
        <a class="active" href="recent-orders.php" aria-current="page"><i class="fa-solid fa-clock-rotate-left"></i>Recent Orders</a>
        <a href="orders.php"><i class="fa-solid fa-receipt"></i>Orders</a>
        <a href="bookings.php"><i class="fa-regular fa-calendar-check"></i>Bookings</a>
        <a href="customers.php"><i class="fa-solid fa-users"></i>Customers</a>
        <a href="staff.php"><i class="fa-solid fa-user-group"></i>Staff</a>
        <a href="staff-conversations.php"><i class="fa-solid fa-comments"></i>Staff Conversations</a>
        <a href="former-staff.php"><i class="fa-solid fa-user-clock"></i>Former Staff</a>
        <a href="kitchen-stock-audit.php"><i class="fa-solid fa-clipboard-check"></i>Kitchen Stock Audit</a>
        <a href="kitchen-stock-investigations.php"><i class="fa-solid fa-shield-halved"></i>Stock Investigations</a>
        <a href="reports.php"><i class="fa-solid fa-chart-column"></i>Reports</a>
        <a href="contact-messages.php"><i class="fa-regular fa-envelope"></i>Contact Messages</a>
      </nav>
      <p class="sidebar-motto">Better Service<span>Better Stays</span></p>
    </aside>
    <div class="workspace">
      <header class="topbar">
        <label class="menu-toggle" for="admin-menu" aria-label="Toggle admin menu"><i class="fa-solid fa-bars"></i></label>
        <span class="topbar-spacer"></span>
        <?php require __DIR__ . "/includes/notification-widget.php"; ?>
        <div class="top-admin"><span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span><span><strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong><small>Administrator</small></span></div>
        <form class="admin-logout-form" method="post" action="../logout.php">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
          <button class="logout-link" type="submit"><i class="fa-solid fa-right-from-bracket"></i>Log out</button>
        </form>
      </header>

      <main class="page-content">
        <div class="page-heading">
          <div>
            <h1>Recent Orders</h1>
            <p>Browse customer food orders, newest first. Select an order to view its details.</p>
          </div>
          <div class="heading-actions">
            <a href="index.php" class="button-secondary"><i class="fa-solid fa-arrow-left"></i>Back to Dashboard</a>
            <a href="orders.php" class="button-primary"><i class="fa-solid fa-list"></i>Manage All Orders</a>
          </div>
        </div>

        <section class="panel">
          <div class="panel-heading">
            <h2>All Recent Orders</h2>
            <span>Total Orders: <?php echo $ordersResult->num_rows; ?></span>
          </div>
          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr id="order-<?php echo (int) $order["id"]; ?>">
                  <th>Order ID</th>
                  <th>Customer</th>
                  <th>Items</th>
                  <th>Total (KSh)</th>
                  <th>Payment Status</th>
                  <th>Order Status</th>
                  <th>Date</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php if ($ordersResult->num_rows > 0): ?>
                  <?php while ($order = $ordersResult->fetch_assoc()): ?>
                    <tr>
                      <td><a href="view-food-order.php?id=<?php echo (int) $order["id"]; ?>">#<?php echo (int) $order["id"]; ?></a></td>
                      <td><?php echo htmlspecialchars($order["fullname"] ?? "Unknown Customer", ENT_QUOTES, "UTF-8"); ?></td>
                      <td>
                        <?php
                        $itemCount = (int) $order["total_items"];
                        echo $itemCount . ($itemCount === 1 ? " item" : " items");
                        ?>
                      </td>
                      <td>KSh <?php echo number_format((float) $order["total_amount"], 2); ?></td>
                      <td><?php echo htmlspecialchars(ucfirst(str_replace("_", " ", $order["payment_status"] ?? "Unknown")), ENT_QUOTES, "UTF-8"); ?></td>
                      <td><?php echo htmlspecialchars(ucfirst(str_replace("_", " ", $order["order_status"] ?? "Unknown")), ENT_QUOTES, "UTF-8"); ?></td>
                      <td><?php echo htmlspecialchars($order["created_at"] ?? "", ENT_QUOTES, "UTF-8"); ?></td>
                      <td>
                        <a class="icon-button" title="View order details" aria-label="View order #<?php echo (int) $order["id"]; ?>"
                          href="view-food-order.php?id=<?php echo (int) $order["id"]; ?>">
                          <i class="fa-solid fa-eye"></i>
                        </a>
                      </td>
                    </tr>
                  <?php endwhile; ?>
                <?php else: ?>
                  <tr><td colspan="8">No food orders have been placed yet.</td></tr>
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
