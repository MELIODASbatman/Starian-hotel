<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

$notificationId = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT);
if (!$notificationId || $notificationId < 1) {
  http_response_code(400);
  exit("Invalid notification.");
}

$notificationStmt = $conn->prepare("
    SELECT id, title, message, notification_type, related_id, created_at
    FROM admin_notifications
    WHERE id = ?
    LIMIT 1
");

if (!$notificationStmt) {
  error_log("Unable to prepare notification lookup: " . $conn->error);
  http_response_code(500);
  exit("Unable to load this notification right now.");
}

$notificationStmt->bind_param("i", $notificationId);
if (!$notificationStmt->execute()) {
  error_log("Unable to load notification: " . $notificationStmt->error);
  $notificationStmt->close();
  http_response_code(500);
  exit("Unable to load this notification right now.");
}
$notification = $notificationStmt->get_result()->fetch_assoc();
$notificationStmt->close();

if (!$notification) {
  http_response_code(404);
  exit("Notification not found.");
}

$foodItem = null;
if (
  in_array($notification["notification_type"], ["menu_added", "menu_updated"], true) &&
  (int) $notification["related_id"] > 0
) {
  $foodStmt = $conn->prepare("
      SELECT id, food_name, description, category, price, image, is_available
      FROM food_menu
      WHERE id = ?
      LIMIT 1
  ");

  if (!$foodStmt) {
    error_log("Unable to prepare notification food lookup: " . $conn->error);
    http_response_code(500);
    exit("Unable to load the menu item right now.");
  }

  $relatedFoodId = (int) $notification["related_id"];
  $foodStmt->bind_param("i", $relatedFoodId);
  if (!$foodStmt->execute()) {
    error_log("Unable to load notification menu item: " . $foodStmt->error);
    $foodStmt->close();
    http_response_code(500);
    exit("Unable to load the menu item right now.");
  }

  $foodItem = $foodStmt->get_result()->fetch_assoc();
  $foodStmt->close();
}

$deliveryOrder = null;
if (
  $notification["notification_type"] === "food_delivered" &&
  (int) $notification["related_id"] > 0
) {
  $deliveryOrderStmt = $conn->prepare("
      SELECT id, delivery_status
      FROM food_orders
      WHERE id = ?
      LIMIT 1
  ");

  if (!$deliveryOrderStmt) {
    error_log("Unable to prepare delivery notification order lookup: " . $conn->error);
    http_response_code(500);
    exit("Unable to load the related order right now.");
  }

  $relatedOrderId = (int) $notification["related_id"];
  $deliveryOrderStmt->bind_param("i", $relatedOrderId);
  if (!$deliveryOrderStmt->execute()) {
    error_log("Unable to load delivery notification order: " . $deliveryOrderStmt->error);
    $deliveryOrderStmt->close();
    http_response_code(500);
    exit("Unable to load the related order right now.");
  }

  $deliveryOrder = $deliveryOrderStmt->get_result()->fetch_assoc();
  $deliveryOrderStmt->close();
}

$markReadStmt = $conn->prepare("
    UPDATE admin_notifications
    SET is_read = 1
    WHERE id = ?
");

if (!$markReadStmt) {
  error_log("Unable to prepare notification read update: " . $conn->error);
  http_response_code(500);
  exit("Unable to update this notification right now.");
}

$markReadStmt->bind_param("i", $notificationId);
if (!$markReadStmt->execute()) {
  error_log("Unable to mark notification as read: " . $markReadStmt->error);
  $markReadStmt->close();
  http_response_code(500);
  exit("Unable to update this notification right now.");
}
$markReadStmt->close();

$adminName = $_SESSION["fullname"] ?? "Administrator";
$isMenuNotification = in_array($notification["notification_type"], ["menu_added", "menu_updated"], true);
$isDeliveryNotification = $notification["notification_type"] === "food_delivered";
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="View a Starian Hotel admin notification">
  <title>Notification | Starian Hotel Admin</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="css/admin.css?v=<?php echo filemtime(__DIR__ . "/css/admin.css"); ?>">
</head>

<body>
  <div class="admin-shell">
    <input class="menu-checkbox" type="checkbox" id="admin-menu">
    <aside class="sidebar">
      <a class="brand" href="index.php"><img src="../img/starianlogo.png" alt=""><span class="brand-name">Starian <span>Hotel</span></span></a>
      <div class="admin-identity">
        <span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span>
        <span><strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong><small>Administrator</small></span>
      </div>
      <nav class="side-nav" aria-label="Admin navigation">
        <a href="index.php"><i class="fa-solid fa-house"></i>Dashboard</a>
        <a href="rooms.php"><i class="fa-solid fa-bed"></i>Rooms</a>
        <a class="active" href="menu-orders.php"><i class="fa-solid fa-utensils"></i>Menu</a>
        <a href="recent-orders.php"><i class="fa-solid fa-clock-rotate-left"></i>Recent Orders</a>
        <a href="bookings.php"><i class="fa-regular fa-calendar-check"></i>Bookings</a>
        <a href="customers.php"><i class="fa-solid fa-users"></i>Customers</a>
        <a href="staff.php"><i class="fa-solid fa-user-group"></i>Staff</a>
        <a href="staff-conversations.php"><i class="fa-solid fa-comments"></i>Staff Conversations</a>
        <a href="former-staff.php"><i class="fa-solid fa-user-clock"></i>Former Staff</a>
                <a href="kitchen-stock-audit.php">
          <i class="fa-solid fa-clipboard-check"></i>
          Kitchen Stock Audit
        </a>
                <a href="kitchen-stock-investigations.php">
                  <i class="fa-solid fa-shield-halved"></i>
                  Stock Investigations
                </a>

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
        <div class="top-admin">
          <span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span>
          <span><strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong><small>Administrator</small></span>
        </div>
        <form class="admin-logout-form" method="post" action="../logout.php">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
          <button class="logout-link" type="submit"><i class="fa-solid fa-right-from-bracket"></i>Log out</button>
        </form>
      </header>

      <main class="page-content">
        <div class="page-heading">
          <div>
            <h1>Notification</h1>
            <p>Full details from your hotel notification inbox.</p>
          </div>
          <a class="button-secondary" href="menu-orders.php">
            <i class="fa-solid fa-arrow-left"></i>Back to Menu
          </a>
        </div>

        <section class="panel notification-detail-panel">
          <div class="notification-detail-heading">
            <span class="notification-detail-icon">
              <i class="<?php echo $isMenuNotification ? "fa-solid fa-utensils" : ($isDeliveryNotification ? "fa-solid fa-truck" : "fa-regular fa-bell"); ?>" aria-hidden="true"></i>
            </span>
            <div>
              <h2><?php echo htmlspecialchars($notification["title"], ENT_QUOTES, "UTF-8"); ?></h2>
              <time datetime="<?php echo htmlspecialchars($notification["created_at"], ENT_QUOTES, "UTF-8"); ?>">
                <?php echo htmlspecialchars(date("d M Y, h:i A", strtotime($notification["created_at"])), ENT_QUOTES, "UTF-8"); ?>
              </time>
            </div>
          </div>
          <p class="notification-detail-message"><?php echo nl2br(htmlspecialchars($notification["message"], ENT_QUOTES, "UTF-8")); ?></p>

          <?php if ($isMenuNotification): ?>
            <?php if ($foodItem): ?>
              <div class="notification-food-detail">
                <img
                  src="../img/<?php echo rawurlencode(basename((string) $foodItem["image"])); ?>"
                  alt="<?php echo htmlspecialchars($foodItem["food_name"], ENT_QUOTES, "UTF-8"); ?>">
                <div class="notification-food-copy">
                  <span class="badge blue"><?php echo htmlspecialchars($foodItem["category"], ENT_QUOTES, "UTF-8"); ?></span>
                  <h3><?php echo htmlspecialchars($foodItem["food_name"], ENT_QUOTES, "UTF-8"); ?></h3>
                  <p><?php echo nl2br(htmlspecialchars($foodItem["description"], ENT_QUOTES, "UTF-8")); ?></p>
                  <div class="notification-food-meta">
                    <strong>Price: <?php echo number_format((float) $foodItem["price"], 2); ?></strong>
                    <span class="badge <?php echo (int) $foodItem["is_available"] === 1 ? "" : "danger"; ?>">
                      <?php echo (int) $foodItem["is_available"] === 1 ? "Available" : "Unavailable"; ?>
                    </span>
                  </div>
                  <a class="button-secondary" href="edit-menu-item.php?id=<?php echo (int) $foodItem["id"]; ?>">
                    <i class="fa-solid fa-pen"></i>Edit Menu Item
                  </a>
                </div>
              </div>
            <?php else: ?>
              <p class="notification-food-missing">The related menu item is no longer available.</p>
            <?php endif; ?>
          <?php endif; ?>

          <?php if ($isDeliveryNotification): ?>
            <?php if ($deliveryOrder): ?>
              <a class="button-secondary" href="view-food-order.php?id=<?php echo (int) $deliveryOrder["id"]; ?>">
                <i class="fa-solid fa-eye" aria-hidden="true"></i> Review Delivered Order
              </a>
            <?php else: ?>
              <p class="notification-food-missing">The order is no longer available; this delivery confirmation remains recorded.</p>
            <?php endif; ?>
          <?php endif; ?>
        </section>
      </main>
    </div>
  </div>
</body>

</html>
