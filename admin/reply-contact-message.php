<?php

// Protect this page - only administrators can access it
require_once __DIR__ . "/includes/auth.php";

// Connect to the database
require_once __DIR__ . "/../php/db.php";

// Generate CSRF token
if (empty($_SESSION["contact_messages_csrf_token"])) {
  $_SESSION["contact_messages_csrf_token"] = bin2hex(random_bytes(32));
}

// Generate one-time reply submission token
if (empty($_SESSION["reply_submission_token"])) {
  $_SESSION["reply_submission_token"] = bin2hex(random_bytes(32));
}

// Get the contact message ID
$messageId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$messageId || $messageId <= 0) {
  header("Location: contact-messages.php");
  exit;
}

// Fetch the original customer message
$stmt = $conn->prepare("
    SELECT id, name, email, phone, message, created_at
    FROM contact_messages
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $messageId);
$stmt->execute();

$result = $stmt->get_result();
$contactMessage = $result->fetch_assoc();

$stmt->close();

// Check whether the message exists
if (!$contactMessage) {
  header("Location: contact-messages.php");
  exit;
}

// Fetch previous replies
$replyStmt = $conn->prepare("
    SELECT recipient_email, reply_message, email_status, sent_at, created_at
    FROM contact_message_replies
    WHERE contact_message_id = ?
    ORDER BY id DESC
");

$replyStmt->bind_param("i", $messageId);
$replyStmt->execute();

$replyResult = $replyStmt->get_result();

$previousReplies = [];

while ($reply = $replyResult->fetch_assoc()) {
  $previousReplies[] = $reply;
}

$replyStmt->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <title>Reply to Message | Starian Hotel</title>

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
          <strong>
            <?php echo htmlspecialchars($_SESSION["fullname"] ?? "Administrator", ENT_QUOTES, "UTF-8"); ?>
          </strong>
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

        <a href="staff-conversations.php"><i class="fa-solid fa-comments"></i>Staff Conversations</a>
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

        <a class="active" href="contact-messages.php">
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
            <strong>
              <?php echo htmlspecialchars($_SESSION["fullname"] ?? "Administrator", ENT_QUOTES, "UTF-8"); ?>
            </strong>
            <small>Administrator</small>
          </span>
        </div>

        <form class="admin-logout-form" method="post" action="../logout.php">

          <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

          <button class="logout-link" type="submit">
            <i class="fa-solid fa-right-from-bracket"></i>
            Log out
          </button>

        </form>

      </header>

      <main class="page-content">

        <div class="page-heading">

          <div>
            <h1>Reply to Customer</h1>

            <?php if (isset($_GET["success"]) && $_GET["success"] === "sent"): ?>

              <div class="room-form-alert success staff-toast" role="status" aria-live="polite">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <span class="staff-toast-message">Email reply sent successfully!</span>
                <button class="staff-toast-dismiss" type="button" aria-label="Dismiss notification">
                  <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
              </div>

            <?php elseif (isset($_GET["error"]) && $_GET["error"] === "send_failed"): ?>

              <div class="room-form-alert staff-toast" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span class="staff-toast-message">Email could not be sent. Your reply has been saved. Please try again.</span>
                <button class="staff-toast-dismiss" type="button" aria-label="Dismiss notification">
                  <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
              </div>

            <?php elseif (isset($_GET["error"]) && $_GET["error"] === "save_failed"): ?>

              <div class="room-form-alert staff-toast" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span class="staff-toast-message">Your reply could not be saved. Please try again.</span>
                <button class="staff-toast-dismiss" type="button" aria-label="Dismiss notification">
                  <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
              </div>

            <?php elseif (isset($_GET["error"]) && $_GET["error"] === "invalid_email"): ?>

              <div class="room-form-alert staff-toast" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span class="staff-toast-message">The customer's email address is invalid.</span>
                <button class="staff-toast-dismiss" type="button" aria-label="Dismiss notification">
                  <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
              </div>

            <?php endif; ?>

            <p>Respond to the customer's contact enquiry.</p>
          </div>

          <a class="button-secondary" href="contact-messages.php">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Messages
          </a>

        </div>

        <!-- Original customer message -->
        <section class="panel">

          <div class="panel-heading">
            <h2>Original Message</h2>
          </div>

          <div class="contact-message-content">

            <p>
              <strong>Customer:</strong>
              <?php echo htmlspecialchars($contactMessage["name"], ENT_QUOTES, "UTF-8"); ?>
            </p>

            <p>
              <strong>Email:</strong>
              <?php echo htmlspecialchars($contactMessage["email"], ENT_QUOTES, "UTF-8"); ?>
            </p>

            <p>
              <strong>Phone:</strong>
              <?php echo htmlspecialchars($contactMessage["phone"] ?? "Not provided", ENT_QUOTES, "UTF-8"); ?>
            </p>

            <p>
              <strong>Date:</strong>
              <?php echo htmlspecialchars($contactMessage["created_at"], ENT_QUOTES, "UTF-8"); ?>
            </p>

            <hr>

            <p>
              <?php echo nl2br(htmlspecialchars($contactMessage["message"], ENT_QUOTES, "UTF-8")); ?>
            </p>

          </div>

        </section>

        <!-- Reply form -->
        <section class="panel">

          <div class="panel-heading">
            <h2>Write Your Reply</h2>
          </div>

          <form class="contact-reply-form"
            action="send-contact-reply.php"
            method="POST">

            <input
              type="hidden"
              name="csrf_token"
              value="<?php echo htmlspecialchars($_SESSION["contact_messages_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

            <input
              type="hidden"
              name="submission_token"
              value="<?php echo htmlspecialchars($_SESSION["reply_submission_token"], ENT_QUOTES, "UTF-8"); ?>">

            <input
              type="hidden"
              name="message_id"
              value="<?php echo (int) $contactMessage["id"]; ?>">

            <div class="form-group">

              <label>Recipient Email</label>

              <input
                type="email"
                value="<?php echo htmlspecialchars($contactMessage["email"], ENT_QUOTES, "UTF-8"); ?>"
                readonly>

            </div>

            <div class="form-group">

              <label for="reply_message">Your Reply</label>

              <textarea
                id="reply_message"
                name="reply_message"
                rows="8"
                placeholder="Write your response to the customer..."
                required></textarea>

            </div>

            <button class="button-primary" type="submit">
              <i class="fa-solid fa-paper-plane"></i>
              Send Reply
            </button>

          </form>

        </section>

        <!-- Previous replies -->
        <section class="panel">

          <div class="panel-heading">
            <h2>Previous Replies</h2>
            <small><?php echo count($previousReplies); ?> replies</small>
          </div>


          <?php if ($previousReplies): ?>

            <?php foreach ($previousReplies as $reply): ?>

              <?php
              $statusClass = "status-pending";

              if ($reply["email_status"] === "sent") {
                $statusClass = "status-sent";
              } elseif ($reply["email_status"] === "failed") {
                $statusClass = "status-failed";
              }
              ?>

              <div class="contact-message-content reply-history-item">

                <div class="reply-history-header">

                  <div>
                    <strong>Reply to:</strong>

                    <?php echo htmlspecialchars(
                      $reply["recipient_email"],
                      ENT_QUOTES,
                      "UTF-8"
                    ); ?>
                  </div>

                  <span class="reply-status <?php echo $statusClass; ?>">
                    <?php echo htmlspecialchars(
                      ucfirst($reply["email_status"]),
                      ENT_QUOTES,
                      "UTF-8"
                    ); ?>
                  </span>

                </div>

                <p>
                  <strong>Reply date:</strong>

                  <?php echo htmlspecialchars(
                    $reply["created_at"],
                    ENT_QUOTES,
                    "UTF-8"
                  ); ?>
                </p>

                <?php if (!empty($reply["sent_at"])): ?>

                  <p>
                    <strong>Sent at:</strong>

                    <?php echo htmlspecialchars(
                      $reply["sent_at"],
                      ENT_QUOTES,
                      "UTF-8"
                    ); ?>
                  </p>

                <?php endif; ?>

                <div class="reply-history-message">
                  <?php echo nl2br(htmlspecialchars(
                    $reply["reply_message"],
                    ENT_QUOTES,
                    "UTF-8"
                  )); ?>
                </div>

              </div>

            <?php endforeach; ?>

          <?php else: ?>

            <p>No replies have been sent to this customer yet.</p>

          <?php endif; ?>


        </section>

      </main>

    </div>

  </div>

</body>

</html>