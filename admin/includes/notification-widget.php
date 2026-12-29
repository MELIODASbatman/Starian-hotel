<?php

require_once __DIR__ . "/../../php/db.php";

$notificationUnreadCount = 0;
$notificationMessages = [];
$notificationLoadFailed = false;
$notificationReturnTo = basename($_SERVER["SCRIPT_NAME"] ?? "index.php");

// Count unread contact messages and admin notifications
$notificationCountResult = $conn->query("
    SELECT
        (
            SELECT COUNT(*)
            FROM contact_messages
            WHERE message_status = 'unread'
        )
        +
        (
            SELECT COUNT(*)
            FROM admin_notifications
            WHERE is_read = 0
        ) AS unread_count
");

if ($notificationCountResult) {
  $notificationUnreadCount = (int) $notificationCountResult->fetch_assoc()["unread_count"];
} else {
  error_log("Unable to count notifications: " . $conn->error);
  $notificationLoadFailed = true;
}

// Retrieve the latest five notifications from both tables
$notificationListResult = $conn->query("
    SELECT *
    FROM (
        SELECT
            id,
            CONCAT('New message from ', name) AS title,
            message,
            'contact' AS notification_type,
            NULL AS related_id,
            created_at
        FROM contact_messages
        WHERE message_status = 'unread'

        UNION ALL

        SELECT
            id,
            title,
            message,
            notification_type,
            related_id,
            created_at
        FROM admin_notifications
        WHERE is_read = 0
    ) AS all_notifications
    ORDER BY created_at DESC, id DESC
    LIMIT 5
");

if ($notificationListResult) {
  while ($notification = $notificationListResult->fetch_assoc()) {
    $notificationMessages[] = $notification;
  }
} else {
  error_log("Unable to load notifications: " . $conn->error);
  $notificationLoadFailed = true;
}

?>
<div class="notification-wrapper">
  <button
    class="topbar-icon notification-button"
    type="button"
    id="notificationButton"
    aria-label="Notifications<?php echo $notificationUnreadCount > 0 ? ", " . $notificationUnreadCount . " unread" : ""; ?>"
    aria-expanded="false"
    aria-controls="notificationDropdown">
    <i class="fa-regular fa-bell" aria-hidden="true"></i>
    <?php if ($notificationUnreadCount > 0): ?>
      <span class="notification-dot">
        <?php echo $notificationUnreadCount > 99 ? "99+" : $notificationUnreadCount; ?>
      </span>
    <?php endif; ?>
  </button>

  <div
    class="notification-dropdown"
    id="notificationDropdown"
    aria-label="Notifications"
    hidden>
    <div class="notification-dropdown-header">
      <strong>Notifications</strong>
      <span><?php echo $notificationUnreadCount; ?> unread</span>
    </div>

    <div class="notification-dropdown-body">
      <?php if ($notificationLoadFailed): ?>
        <p class="notification-empty" role="alert">
          Notifications could not be loaded. Please try again later.
        </p>
      <?php elseif ($notificationMessages): ?>
        <?php foreach ($notificationMessages as $notification): ?>
          <a
            class="notification-item"
            href="<?php
                  if ($notification["notification_type"] === "contact") {
                    echo "contact-messages.php";
                  } elseif ($notification["notification_type"] === "food_delivered") {
                    echo "recent-orders.php?notification_id=" . (int) $notification["id"]
                      . "#order-" . (int) $notification["related_id"];
                  } else {
                    echo "view-notification.php?id=" . (int) $notification["id"];
                  }
                  ?>">
            <span class="notification-item-icon">
              <i
                class="<?php
                        echo $notification["notification_type"] === "contact"
                          ? "fa-regular fa-envelope"
                          : ($notification["notification_type"] === "food_delivered"
                            ? "fa-solid fa-truck"
                            : "fa-solid fa-utensils");
                        ?>"
                aria-hidden="true"></i>
            </span>

            <span class="notification-item-content">
              <strong>
                <?php
                echo htmlspecialchars(
                  $notification["title"],
                  ENT_QUOTES,
                  "UTF-8"
                );
                ?>
              </strong>

              <small>
                <?php
                echo htmlspecialchars(
                  mb_strimwidth(
                    trim((string) $notification["message"]),
                    0,
                    75,
                    "..."
                  ),
                  ENT_QUOTES,
                  "UTF-8"
                );
                ?>
              </small>
            </span>
          </a>
        <?php endforeach; ?>
      <?php else: ?>
        <p class="notification-empty">You're all caught up!</p>
      <?php endif; ?>
    </div>

    <?php if ($notificationUnreadCount > 0): ?>
      <form class="notification-mark-all-form" action="mark-notifications-read.php" method="post" data-mark-all-notifications>
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
        <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($notificationReturnTo, ENT_QUOTES, "UTF-8"); ?>">
        <button class="notification-view-all notification-mark-all" type="submit">
          Mark all as read
        </button>
        <p class="notification-action-message" id="notificationActionMessage" role="status" aria-live="polite"></p>
      </form>
    <?php endif; ?>

    <a class="notification-view-all" href="contact-messages.php">
      View all messages
      <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
    </a>
  </div>
</div>
<script src="javascript/admin.js?v=<?php echo filemtime(__DIR__ . "/../javascript/admin.js"); ?>" defer></script>