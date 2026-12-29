<?php
// Protect this page - administrators only
require_once __DIR__ . "/includes/auth.php";

// Connect to the database
require_once __DIR__ . "/../php/db.php";

// Get the logged-in administrator's ID
$adminId = (int) $_SESSION["user_id"];

// Generate a CSRF token for replies
if (empty($_SESSION["staff_conversation_csrf_token"])) {
  $_SESSION["staff_conversation_csrf_token"] = bin2hex(random_bytes(32));
}

// Get the conversation ID
$conversationId = filter_var(
  $_GET["id"] ?? "",
  FILTER_VALIDATE_INT
);

// Check that the conversation ID is valid
if (!$conversationId || $conversationId < 1) {
  header("Location: staff-conversations.php");
  exit;
}

// Feedback messages
$replyError = "";
$replySuccess = "";

if (isset($_GET["replied"]) && $_GET["replied"] === "1") {
  $replySuccess = "Your reply was sent successfully.";
}

// Handle administrator reply submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["send_reply"])) {

  $csrfToken = $_POST["csrf_token"] ?? "";
  $replyMessage = trim($_POST["reply_message"] ?? "");

  if (
    !hash_equals(
      $_SESSION["staff_conversation_csrf_token"],
      $csrfToken
    )
  ) {
    $replyError = "Invalid request. Please refresh the page and try again.";
  } elseif ($replyMessage === "") {
    $replyError = "Please enter your reply.";
  } elseif (mb_strlen($replyMessage) > 5000) {
    $replyError = "Your reply must not exceed 5000 characters.";
  } else {

    // Find the root message and verify the administrator is a participant.
    $checkStmt = $conn->prepare("
            SELECT id, sender_id, recipient_id, subject
            FROM staff_messages
            WHERE id = ?
              AND parent_message_id IS NULL
              AND (sender_id = ? OR recipient_id = ?)
            LIMIT 1
        ");

    $original = null;

    if (!$checkStmt) {
      $replyError = "Unable to process your reply.";
    } else {

      $checkStmt->bind_param("iii", $conversationId, $adminId, $adminId);

      if (!$checkStmt->execute()) {
        error_log("Unable to load staff conversation for reply: " . $checkStmt->error);
        $checkStmt->close();
        $replyError = "Unable to process your reply.";
      } else {
        $originalResult = $checkStmt->get_result();
        $original = $originalResult->fetch_assoc();
        $checkStmt->close();
      }

      if ($replyError === "" && !$original) {
        $replyError = "This conversation could not be found.";
      }

      if ($replyError === "" && $original) {

        $recipientId = (int) $original["sender_id"] === $adminId
          ? (int) $original["recipient_id"]
          : (int) $original["sender_id"];
        $subject = $original["subject"];

        $replyStmt = $conn->prepare("
                    INSERT INTO staff_messages
                        (
                            sender_id,
                            recipient_id,
                            parent_message_id,
                            subject,
                            message,
                            is_read,
                            created_at
                        )
                    VALUES (?, ?, ?, ?, ?, 0, NOW())
                ");

        if (!$replyStmt) {
          $replyError = "Unable to send your reply.";
        } else {

          $replyStmt->bind_param(
            "iiiss",
            $adminId,
            $recipientId,
            $conversationId,
            $subject,
            $replyMessage
          );

          if ($replyStmt->execute()) {

            $replyStmt->close();

            header(
              "Location: view-staff-conversation.php?id="
                . $conversationId
                . "&replied=1"
            );

            exit;
          } else {
            error_log("Staff reply error: " . $replyStmt->error);
            $replyError = "Your reply could not be sent.";
            $replyStmt->close();
          }
        }
      }
    }
  }
}

// Load the original message
$stmt = $conn->prepare("
    SELECT
        sm.id,
        sm.sender_id,
        sm.recipient_id,
        sm.subject,
        sm.message,
        sm.created_at,
        u.fullname AS recipient_name,
        u.role AS recipient_role
    FROM staff_messages sm
    INNER JOIN users u
        ON u.id = CASE
            WHEN sm.sender_id = ? THEN sm.recipient_id
            ELSE sm.sender_id
        END
    WHERE sm.id = ?
      AND sm.parent_message_id IS NULL
      AND (sm.sender_id = ? OR sm.recipient_id = ?)
    LIMIT 1
");

if (!$stmt) {
  error_log("Unable to prepare conversation query: " . $conn->error);
  exit("Unable to load this conversation.");
}

$stmt->bind_param("iiii", $adminId, $conversationId, $adminId, $adminId);
$stmt->execute();

$result = $stmt->get_result();
$originalMessage = $result->fetch_assoc();

$stmt->close();

// Make sure this conversation belongs to the logged-in administrator
if (!$originalMessage) {
  header("Location: staff-conversations.php");
  exit;
}

// Mark messages addressed to this administrator as read.
$stmt = $conn->prepare("
    UPDATE staff_messages
    SET is_read = 1
    WHERE (id = ? OR parent_message_id = ?)
      AND recipient_id = ?
      AND is_read = 0
");

if ($stmt) {
  $stmt->bind_param("iii", $conversationId, $conversationId, $adminId);
  $stmt->execute();
  $stmt->close();
}

// Load the original message and all its replies
$conversationMessages = [];

$stmt = $conn->prepare("
    SELECT
        sm.id,
        sm.sender_id,
        sm.recipient_id,
        sm.parent_message_id,
        sm.subject,
        sm.message,
        sm.created_at,
        u.fullname AS sender_name,
        u.role AS sender_role
    FROM staff_messages sm
    INNER JOIN users u ON sm.sender_id = u.id
    WHERE sm.id = ?
       OR sm.parent_message_id = ?
    ORDER BY sm.created_at ASC, sm.id ASC
");

if (!$stmt) {
  error_log("Unable to prepare conversation messages: " . $conn->error);
  exit("Unable to load conversation messages.");
}

$stmt->bind_param("ii", $conversationId, $conversationId);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
  $conversationMessages[] = $row;
}

$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>View Conversation | Starian Hotel</title>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/admin.css?v=<?php echo filemtime(__DIR__ . "/css/admin.css"); ?>">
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
          <i class="fa-solid fa-comments"></i>Staff Conversations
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
        Better Service
        <span>Better Stays</span>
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
            <h1>Conversation</h1>
            <p>Read and respond to your employee's messages.</p>
          </div>

          <a class="button-primary" href="staff-conversations.php">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Conversations
          </a>

        </div>

        <section class="staff-conversation-details">

          <div class="staff-conversation-info">

            <div>
              <h2>
                <?php echo htmlspecialchars(
                  $originalMessage["subject"],
                  ENT_QUOTES,
                  "UTF-8"
                ); ?>
              </h2>

              <p>
                Conversation with
                <strong>
                  <?php echo htmlspecialchars(
                    $originalMessage["recipient_name"],
                    ENT_QUOTES,
                    "UTF-8"
                  ); ?>
                </strong>

                (<?php echo htmlspecialchars(
                    ucfirst($originalMessage["recipient_role"]),
                    ENT_QUOTES,
                    "UTF-8"
                  ); ?>)
              </p>
            </div>

          </div>

          <div class="staff-conversation-thread">

            <?php foreach ($conversationMessages as $conversationMessage): ?>

              <article class="staff-message-card <?php echo (int) $conversationMessage["sender_id"] === $adminId ? "is-admin" : "is-employee"; ?>">

                <div class="staff-message-header">

                  <div>
                    <strong>
                      <?php echo htmlspecialchars(
                        $conversationMessage["sender_name"],
                        ENT_QUOTES,
                        "UTF-8"
                      ); ?>
                    </strong>

                    <span>
                      <?php
                      if ((int) $conversationMessage["sender_id"] === $adminId) {
                        echo "Administrator";
                      } else {
                        echo htmlspecialchars(
                          ucfirst($conversationMessage["sender_role"]),
                          ENT_QUOTES,
                          "UTF-8"
                        );
                      }
                      ?>
                    </span>
                  </div>

                  <small>
                    <?php echo htmlspecialchars(
                      date(
                        "d M Y, h:i A",
                        strtotime($conversationMessage["created_at"])
                      ),
                      ENT_QUOTES,
                      "UTF-8"
                    ); ?>
                  </small>

                </div>

                <div class="staff-message-content">
                  <?php echo nl2br(htmlspecialchars(
                    $conversationMessage["message"],
                    ENT_QUOTES,
                    "UTF-8"
                  )); ?>
                </div>

              </article>

            <?php endforeach; ?>

          </div>

          <!-- Administrator Reply Form -->

          <div class="staff-reply-section">

            <h3>Reply to Employee</h3>

            <?php if ($replySuccess !== ""): ?>
              <div class="room-form-alert success">
                <?php echo htmlspecialchars($replySuccess, ENT_QUOTES, "UTF-8"); ?>
              </div>
            <?php endif; ?>

            <?php if ($replyError !== ""): ?>
              <div class="room-form-alert">
                <?php echo htmlspecialchars($replyError, ENT_QUOTES, "UTF-8"); ?>
              </div>
            <?php endif; ?>

            <form method="post" action="view-staff-conversation.php?id=<?php echo (int) $conversationId; ?>">

              <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION["staff_conversation_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

              <div class="form-group">
                <label for="reply_message">Your Message</label>

                <textarea
                  id="reply_message"
                  name="reply_message"
                  rows="5"
                  maxlength="5000"
                  placeholder="Write your reply to the employee..."
                  required></textarea>
              </div>

              <button type="submit" name="send_reply" class="button-primary">
                <i class="fa-solid fa-paper-plane"></i>
                Send Reply
              </button>

            </form>

          </div>

        </section>

      </main>

    </div>

  </div>

</body>

</html>