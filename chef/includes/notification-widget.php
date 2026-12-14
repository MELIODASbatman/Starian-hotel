<?php
$chefNotificationCount = 0;
$chefNotifications = [];
$chefNotificationError = false;
$chefOrderNotificationCount = 0;
$chefId = (int) $_SESSION["user_id"];

// Count active ingredients requiring stock attention
$chefLowStockCount = 0;

$chefLowStockStmt = $conn->query("
    SELECT COUNT(*) AS low_stock_count
    FROM kitchen_stock
    WHERE is_active = 1
      AND quantity <= minimum_quantity
");

if ($chefLowStockStmt) {

  $chefLowStockCount = (int)
  $chefLowStockStmt->fetch_assoc()["low_stock_count"];
} else {

  error_log(
    "Unable to count chef low stock notifications: " .
      $conn->error
  );

  $chefNotificationError = true;
}

$chefNotificationCountStmt = $conn->prepare("
    SELECT COUNT(*) AS unread_count
    FROM staff_messages
    WHERE recipient_id = ? AND is_read = 0
");

if ($chefNotificationCountStmt) {
  $chefNotificationCountStmt->bind_param("i", $chefId);
  if ($chefNotificationCountStmt->execute()) {
    $chefNotificationCount = (int) $chefNotificationCountStmt->get_result()->fetch_assoc()["unread_count"];
  } else {
    error_log("Unable to count chef message notifications: " . $chefNotificationCountStmt->error);
    $chefNotificationError = true;
  }
  $chefNotificationCountStmt->close();
} else {
  error_log("Unable to prepare chef message notification count: " . $conn->error);
  $chefNotificationError = true;
}

// Count unread kitchen order notifications
$chefOrderCountStmt = $conn->prepare("
    SELECT COUNT(*) AS unread_count
    FROM chef_order_notifications
    WHERE chef_id = ? AND is_read = 0
");

if ($chefOrderCountStmt) {

  $chefOrderCountStmt->bind_param("i", $chefId);

  if ($chefOrderCountStmt->execute()) {

    $chefOrderNotificationCount = (int)
    $chefOrderCountStmt->get_result()->fetch_assoc()["unread_count"];
  } else {

    error_log(
      "Unable to count chef order notifications: " .
        $chefOrderCountStmt->error
    );

    $chefNotificationError = true;
  }

  $chefOrderCountStmt->close();
} else {

  error_log(
    "Unable to prepare chef order notification count: " .
      $conn->error
  );

  $chefNotificationError = true;
}

// Combine all chef notifications
$chefNotificationCount += $chefOrderNotificationCount;
$chefNotificationCount += $chefLowStockCount;

// Get ingredients requiring stock attention
$chefLowStockNotifications = [];

$chefLowStockListStmt = $conn->query("
    SELECT
        id,
        ingredient_name,
        quantity,
        unit,
        minimum_quantity
    FROM kitchen_stock
    WHERE is_active = 1
      AND quantity <= minimum_quantity
    ORDER BY quantity ASC
    LIMIT 5
");

if ($chefLowStockListStmt) {

  while ($notification = $chefLowStockListStmt->fetch_assoc()) {
    $chefLowStockNotifications[] = $notification;
  }
} else {

  error_log(
    "Unable to load chef low stock notifications: " .
      $conn->error
  );

  $chefNotificationError = true;
}

// Get unread kitchen order notifications
$chefOrderNotifications = [];

$chefOrderListStmt = $conn->prepare("
    SELECT
        con.id,
        con.order_id,
        con.created_at
    FROM chef_order_notifications con
    WHERE con.chef_id = ? AND con.is_read = 0
    ORDER BY con.created_at DESC, con.id DESC
    LIMIT 5
");

if ($chefOrderListStmt) {

  $chefOrderListStmt->bind_param("i", $chefId);

  if ($chefOrderListStmt->execute()) {

    $chefOrderResult = $chefOrderListStmt->get_result();

    while ($notification = $chefOrderResult->fetch_assoc()) {
      $chefOrderNotifications[] = $notification;
    }
  } else {

    error_log(
      "Unable to load chef order notifications: " .
        $chefOrderListStmt->error
    );

    $chefNotificationError = true;
  }

  $chefOrderListStmt->close();
} else {

  error_log(
    "Unable to prepare chef order notification list: " .
      $conn->error
  );

  $chefNotificationError = true;
}

$chefNotificationListStmt = $conn->prepare("
    SELECT sm.id, sm.subject, sm.created_at, u.fullname AS sender_name
    FROM staff_messages sm
    INNER JOIN users u ON sm.sender_id = u.id
    WHERE sm.recipient_id = ? AND sm.is_read = 0
    ORDER BY sm.created_at DESC, sm.id DESC
    LIMIT 5
");

if ($chefNotificationListStmt) {
  $chefNotificationListStmt->bind_param("i", $chefId);
  if ($chefNotificationListStmt->execute()) {
    $chefNotificationResult = $chefNotificationListStmt->get_result();
    while ($notification = $chefNotificationResult->fetch_assoc()) {
      $chefNotifications[] = $notification;
    }
  } else {
    error_log("Unable to load chef message notifications: " . $chefNotificationListStmt->error);
    $chefNotificationError = true;
  }
  $chefNotificationListStmt->close();
} else {
  error_log("Unable to prepare chef message notification list: " . $conn->error);
  $chefNotificationError = true;
}
?>
<details class="chef-notification-wrapper">
  <summary
    class="notification-button"
    aria-label="Notifications<?php echo $chefNotificationCount > 0 ? ", " . $chefNotificationCount . " unread" : ""; ?>">
    <i class="fa-solid fa-bell" aria-hidden="true"></i>
    <?php if ($chefNotificationCount > 0): ?>
      <span><?php echo $chefNotificationCount > 99 ? "99+" : $chefNotificationCount; ?></span>
    <?php endif; ?>
  </summary>
  <div class="chef-notification-dropdown">
    <div class="chef-notification-heading">
      <strong><i class="fa-solid fa-bell" aria-hidden="true"></i> Notifications</strong>
      <span><?php echo $chefNotificationCount; ?> unread</span>
    </div>
    <div class="chef-notification-list">

      <?php if ($chefLowStockNotifications): ?>

        <div class="chef-notification-section chef-notification-low-stock">

          <strong>
            <i class="fa-solid fa-triangle-exclamation"></i>
            Low Stock Alerts
          </strong>

          <?php foreach ($chefLowStockNotifications as $notification): ?>

            <a
              class="chef-notification-item chef-notification-item-low-stock"
              href="stock.php">

              <span class="chef-notification-type-icon" aria-hidden="true">
                <i class="fa-solid fa-box-open"></i>
              </span>

              <span class="chef-notification-copy">
                <strong>
                  <?php echo htmlspecialchars(
                    $notification["ingredient_name"],
                    ENT_QUOTES,
                    "UTF-8"
                  ); ?>
                </strong>

                <small>
                  Current:
                  <?php echo htmlspecialchars((string) $notification["quantity"]); ?>
                  <?php echo htmlspecialchars($notification["unit"]); ?>

                  | Minimum:
                  <?php echo htmlspecialchars((string) $notification["minimum_quantity"]); ?>
                  <?php echo htmlspecialchars($notification["unit"]); ?>
                </small>
              </span>

            </a>

          <?php endforeach; ?>

          <a class="chef-notification-view-all" href="stock.php">
            Manage Kitchen Stock
          </a>

        </div>

      <?php endif; ?>

      <?php if ($chefOrderNotifications): ?>

        <div class="chef-notification-section chef-notification-orders">
          <strong>
            <i class="fa-solid fa-utensils" aria-hidden="true"></i>
            Kitchen Orders
          </strong>

          <?php foreach ($chefOrderNotifications as $notification): ?>

            <a
              class="chef-notification-item chef-notification-item-order"
              href="view-order.php?id=<?php echo (int) $notification["order_id"]; ?>&notification=<?php echo (int) $notification["id"]; ?>">

              <span class="chef-notification-type-icon" aria-hidden="true">
                <i class="fa-solid fa-bell-concierge"></i>
              </span>

              <span class="chef-notification-copy">
                <strong>
                  New Food Order #<?php echo (int) $notification["order_id"]; ?>
                </strong>

                <small>
                  Confirmed by administrator |
                  <?php echo htmlspecialchars(
                    date("d M Y, h:i A", strtotime($notification["created_at"])),
                    ENT_QUOTES,
                    "UTF-8"
                  ); ?>
                </small>
              </span>

            </a>

          <?php endforeach; ?>

        </div>

      <?php endif; ?>
      <?php if ($chefNotificationError): ?>
        <p class="chef-notification-empty" role="alert">Notifications could not be loaded.</p>
      <?php elseif ($chefNotifications): ?>
        <?php foreach ($chefNotifications as $notification): ?>
          <a class="chef-notification-item chef-notification-item-message" href="messages.php?id=<?php echo (int) $notification["id"]; ?>">
            <span class="chef-notification-type-icon" aria-hidden="true">
              <i class="fa-solid fa-envelope"></i>
            </span>

            <span class="chef-notification-copy">
              <strong><?php echo htmlspecialchars($notification["subject"], ENT_QUOTES, "UTF-8"); ?></strong>
              <small>
                From <?php echo htmlspecialchars($notification["sender_name"], ENT_QUOTES, "UTF-8"); ?>
                | <?php echo htmlspecialchars(date("d M Y, h:i A", strtotime($notification["created_at"])), ENT_QUOTES, "UTF-8"); ?>
              </small>
            </span>
          </a>
        <?php endforeach; ?>
      <?php else: ?>
        <p class="chef-notification-empty">You're all caught up!</p>
      <?php endif; ?>
    </div>
    <a class="chef-notification-view-all" href="messages.php">View all messages</a>
  </div>
</details>