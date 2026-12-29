<?php

// Protect this page - administrators only
require_once __DIR__ . "/includes/auth.php";

// Connect to the database
require_once __DIR__ . "/../php/db.php";

// Get the logged-in administrator's ID
$adminId = (int) $_SESSION["user_id"];

// Count unread messages from employees
$unreadStaffMessages = 0;

$stmt = $conn->prepare("
    SELECT COUNT(*) AS unread_count
    FROM staff_messages
    WHERE recipient_id = ?
      AND is_read = 0
");

if ($stmt) {
  $stmt->bind_param("i", $adminId);
  $stmt->execute();

  $result = $stmt->get_result();
  $unreadStaffMessages = (int) $result->fetch_assoc()["unread_count"];

  $stmt->close();
}

$conversations = [];

// Get conversations involving this administrator
$stmt = $conn->prepare("
    SELECT
        sm.id,
        sm.subject,
        sm.message,
        sm.created_at,
        u.fullname AS recipient_name,
        u.role AS recipient_role,
        (
            SELECT COUNT(*)
            FROM staff_messages replies
            WHERE replies.parent_message_id = sm.id
        ) AS reply_count
    FROM staff_messages sm
    INNER JOIN users u
        ON u.id = CASE
            WHEN sm.sender_id = ? THEN sm.recipient_id
            ELSE sm.sender_id
        END
    WHERE (sm.sender_id = ? OR sm.recipient_id = ?)
      AND sm.parent_message_id IS NULL
    ORDER BY sm.created_at DESC, sm.id DESC
");

if (!$stmt) {
  error_log("Unable to prepare staff conversations: " . $conn->error);
  exit("Unable to load conversations.");
}

$stmt->bind_param("iii", $adminId, $adminId, $adminId);

if (!$stmt->execute()) {
  error_log("Unable to load staff conversations: " . $stmt->error);
  $stmt->close();
  exit("Unable to load conversations.");
}

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
  $conversations[] = $row;
}

$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>Staff Conversations | Starian Hotel</title>

  <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet"
    href="css/admin.css?v=<?php echo filemtime(__DIR__ . "/css/admin.css"); ?>">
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
          <strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong>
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

        <a class="active" href="staff-conversations.php">
          <i class="fa-solid fa-comments"></i>
          Staff Conversations

          <?php if ($unreadStaffMessages > 0): ?>
            <span class="notification-badge">
              <?php echo $unreadStaffMessages > 99 ? "99+" : $unreadStaffMessages; ?>
            </span>
          <?php endif; ?>
        </a>
        <a href="former-staff.php">
          <i class="fa-solid fa-user-clock"></i>Former Staff
        </a>

                <a href="kitchen-stock-audit.php">
          <i class="fa-solid fa-clipboard-check"></i>
          Kitchen Stock Audit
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

          <input type="hidden" name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

          <button class="logout-link" type="submit">
            <i class="fa-solid fa-right-from-bracket"></i>Log out
          </button>

        </form>

      </header>

      <main class="page-content">

        <div class="page-heading">
          <div>
            <h1>Staff Conversations</h1>
            <p>View and manage conversations with your employees.</p>
          </div>

          <a class="button-primary" href="messages.php">
            <i class="fa-solid fa-paper-plane"></i>
            Compose Message
          </a>
        </div>

        <section class="staff-conversations-section">

          <?php if (empty($conversations)): ?>

            <div class="empty-messages">
              <i class="fa-regular fa-comments"></i>

              <h2>No Conversations Yet</h2>

              <p>
                Conversations with your employees will appear here
                after you send them a message.
              </p>
            </div>

          <?php else: ?>

            <?php foreach ($conversations as $conversation): ?>

              <article class="staff-conversation-card">

                <div class="staff-conversation-header">

                  <div>
                    <h2>
                      <?php echo htmlspecialchars(
                        $conversation["subject"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </h2>

                    <span>
                      With:
                      <?php echo htmlspecialchars(
                        $conversation["recipient_name"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                      (<?php echo htmlspecialchars(
                          ucfirst($conversation["recipient_role"]),
                          ENT_QUOTES,
                          "UTF-8"
                        ); ?>)
                    </span>
                  </div>

                  <span class="message-read-badge">
                    <?php echo (int) $conversation["reply_count"]; ?>
                    Replies
                  </span>

                </div>

                <p class="staff-conversation-preview">
                  <?php echo htmlspecialchars(
                    mb_strimwidth(
                      trim((string) $conversation["message"]),
                      0,
                      180,
                      "..."
                    ),
                    ENT_QUOTES,
                    "UTF-8"
                  ); ?>
                </p>

                <div class="staff-conversation-footer">

                  <span>
                    <i class="fa-regular fa-clock"></i>

                    <?php echo htmlspecialchars(
                      date(
                        "d M Y, h:i A",
                        strtotime($conversation["created_at"])
                      ),
                      ENT_QUOTES,
                      "UTF-8"
                    ); ?>
                  </span>

                  <a href="view-staff-conversation.php?id=<?php echo (int) $conversation["id"]; ?>">
                    View Conversation
                    <i class="fa-solid fa-arrow-right"></i>
                  </a>

                </div>

              </article>

            <?php endforeach; ?>

          <?php endif; ?>

        </section>

      </main>

    </div>

  </div>

</body>

</html>