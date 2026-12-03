<?php
require_once __DIR__ . "/includes/auth.php";

// Get the logged-in chef's ID
$chefId = (int) $_SESSION["user_id"];
// Generate CSRF token for staff message replies
if (empty($_SESSION["chef_reply_csrf_token"])) {
  $_SESSION["chef_reply_csrf_token"] = bin2hex(random_bytes(32));
}

$replyError = "";
$replySuccess = "";

if (isset($_GET["replied"]) && $_GET["replied"] === "1") {
  $replySuccess = "Your reply was sent successfully.";
}

$messages = [];
$selectedMessage = null;
$selectedMessageId = null;
$conversationMessages = [];

// Handle chef reply submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["send_reply"])) {

  $originalMessageId = filter_var(
    $_POST["original_message_id"] ?? "",
    FILTER_VALIDATE_INT
  );

  $replyMessage = trim($_POST["reply_message"] ?? "");
  $csrfToken = $_POST["csrf_token"] ?? "";

  if (
    !is_string($csrfToken) ||
    !hash_equals($_SESSION["chef_reply_csrf_token"], $csrfToken)
  ) {
    $replyError = "Invalid form submission. Please refresh and try again.";
  } elseif (!$originalMessageId || $originalMessageId < 1) {
    $replyError = "Invalid original message.";
  } elseif ($replyMessage === "") {
    $replyError = "Please enter your reply.";
  } else {

    // Find the original message and its administrator
    $originalStmt = $conn->prepare("
            SELECT id, sender_id, subject
            FROM staff_messages
            WHERE id = ? AND recipient_id = ?
            LIMIT 1
        ");

    $originalStmt->bind_param("ii", $originalMessageId, $chefId);
    $originalStmt->execute();

    $original = $originalStmt->get_result()->fetch_assoc();
    $originalStmt->close();

    if (!$original) {
      $replyError = "Original message not found.";
    } else {

      $adminId = (int) $original["sender_id"];
      $subject = $original["subject"];

      $replyStmt = $conn->prepare("
                INSERT INTO staff_messages
                    (sender_id, recipient_id, parent_message_id, subject, message, is_read)
                VALUES (?, ?, ?, ?, ?, 0)
            ");

      $replyStmt->bind_param(
        "iiiss",
        $chefId,
        $adminId,
        $originalMessageId,
        $subject,
        $replyMessage
      );

      if ($replyStmt->execute()) {
        $replyStmt->close();

        header("Location: messages.php?id=" . $originalMessageId . "&replied=1");
        exit;
      } else {
        error_log("Chef reply error: " . $replyStmt->error);
        $replyError = "Unable to send your reply. Please try again.";
        $replyStmt->close();
      }
    }
  }
}

if (array_key_exists("id", $_GET)) {
  $selectedMessageId = filter_var($_GET["id"], FILTER_VALIDATE_INT);
  if (!$selectedMessageId || $selectedMessageId < 1) {
    http_response_code(400);
    exit("Invalid message.");
  }

  $selectedStmt = $conn->prepare("
      SELECT
          sm.id,
          sm.sender_id,
          sm.subject,
          sm.message,
          sm.is_read,
          sm.created_at,
          u.fullname AS sender_name
      FROM staff_messages sm
      INNER JOIN users u ON sm.sender_id = u.id
      WHERE sm.id = ? AND sm.recipient_id = ?
      LIMIT 1
  ");

  if (!$selectedStmt) {
    error_log("Unable to prepare chef message lookup: " . $conn->error);
    http_response_code(500);
    exit("Unable to load this message right now.");
  }

  $selectedStmt->bind_param("ii", $selectedMessageId, $chefId);
  if (!$selectedStmt->execute()) {
    error_log("Unable to load chef message: " . $selectedStmt->error);
    $selectedStmt->close();
    http_response_code(500);
    exit("Unable to load this message right now.");
  }

  $selectedMessage = $selectedStmt->get_result()->fetch_assoc();
  $selectedStmt->close();

  if (!$selectedMessage) {
    http_response_code(404);
    exit("Message not found.");
  }

  if ((int) $selectedMessage["is_read"] === 0) {
    $markReadStmt = $conn->prepare("
        UPDATE staff_messages
        SET is_read = 1
        WHERE id = ? AND recipient_id = ? AND is_read = 0
    ");

    if (!$markReadStmt) {
      error_log("Unable to prepare chef message read update: " . $conn->error);
      http_response_code(500);
      exit("Unable to update this message right now.");
    }

    $markReadStmt->bind_param("ii", $selectedMessageId, $chefId);
    if (!$markReadStmt->execute()) {
      error_log("Unable to mark chef message as read: " . $markReadStmt->error);
      $markReadStmt->close();
      http_response_code(500);
      exit("Unable to update this message right now.");
    }
    $markReadStmt->close();
    $selectedMessage["is_read"] = 1;
  }
  // Load the complete conversation
  $conversationStmt = $conn->prepare("
    SELECT
        sm.id,
        sm.sender_id,
        sm.recipient_id,
        sm.parent_message_id,
        sm.subject,
        sm.message,
        sm.created_at,
        u.fullname AS sender_name
    FROM staff_messages sm
    INNER JOIN users u ON sm.sender_id = u.id
    WHERE sm.id = ? OR sm.parent_message_id = ?
    ORDER BY sm.created_at ASC, sm.id ASC
");

  if (!$conversationStmt) {
    error_log("Unable to prepare chef conversation: " . $conn->error);
    http_response_code(500);
    exit("Unable to load conversation.");
  }

  $conversationStmt->bind_param(
    "ii",
    $selectedMessageId,
    $selectedMessageId
  );

  if (!$conversationStmt->execute()) {
    error_log("Unable to load chef conversation: " . $conversationStmt->error);
    $conversationStmt->close();
    http_response_code(500);
    exit("Unable to load conversation.");
  }

  $conversationResult = $conversationStmt->get_result();

  while ($conversationRow = $conversationResult->fetch_assoc()) {
    $conversationMessages[] = $conversationRow;
  }

  $conversationStmt->close();
}

$messagesStmt = $conn->prepare("
    SELECT
        sm.id,
        sm.subject,
        sm.message,
        sm.is_read,
        sm.created_at,
        u.fullname AS sender_name
    FROM staff_messages sm
    INNER JOIN users u ON sm.sender_id = u.id
    WHERE sm.recipient_id = ?
    ORDER BY sm.created_at DESC, sm.id DESC
");

if (!$messagesStmt) {
  error_log("Unable to prepare chef messages list: " . $conn->error);
  http_response_code(500);
  exit("Unable to load messages right now.");
}

$messagesStmt->bind_param("i", $chefId);
if (!$messagesStmt->execute()) {
  error_log("Unable to load chef messages: " . $messagesStmt->error);
  $messagesStmt->close();
  http_response_code(500);
  exit("Unable to load messages right now.");
}

$messagesResult = $messagesStmt->get_result();
while ($row = $messagesResult->fetch_assoc()) {
  $messages[] = $row;
}
$messagesStmt->close();
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title>Messages | Starian Hotel</title>

  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/chef.css?v=20261203-notifications">
</head>

<body>

  <div class="dashboard">

    <input class="menu-checkbox" type="checkbox" id="chef-menu">

    <header class="topbar">

      <a class="brand" href="index.php">
        <img src="../img/starianlogo.png" alt="">
        <span>Starian <strong>Hotel</strong></span>
      </a>

      <label class="menu-toggle" for="chef-menu">
        <i class="fa-solid fa-bars"></i>
      </label>

      <div class="topbar-actions">

        <?php require __DIR__ . "/includes/notification-widget.php"; ?>

        <button class="account-button" type="button">
          <span class="account-avatar">👨‍🍳</span>
          <span><?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?></span>
          <i class="fa-solid fa-chevron-down account-chevron"></i>
        </button>

        <a class="logout-button" href="../logout.php">
          <i class="fa-solid fa-right-from-bracket"></i>
          Logout
        </a>

      </div>

    </header>

    <aside class="sidebar">

      <div class="chef-profile">
        <span class="chef-avatar">👨‍🍳</span>

        <strong>
          <?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?>
        </strong>

        <span>Chef</span>
      </div>

      <nav class="side-nav" aria-label="Chef navigation">

        <a href="index.php">
          <i class="fa-solid fa-house"></i>
          <span>Dashboard</span>
        </a>

        <a href="orders.php">
          <i class="fa-solid fa-utensils"></i>
          <span>Orders</span>
        </a>

        <a href="stock.php">
          <i class="fa-solid fa-cube"></i>
          <span>Stock</span>
        </a>

        <a href="menu.php">
          <i class="fa-solid fa-bell-concierge"></i>
          <span>Menu</span>
        </a>

        <a class="active" href="messages.php" aria-current="page">
          <i class="fa-solid fa-envelope"></i>
          <span>Messages</span>
        </a>

      </nav>

      <p class="sidebar-motto">
        Good Food<br>
        Great Stay
        <span>Better Moments</span>
      </p>

    </aside>

    <main class="main-content">

      <div class="chef-menu-heading">

        <div class="chef-menu-title">
          <i class="fa-solid fa-envelope"></i>

          <div>
            <h1>Messages</h1>
            <p><?php echo $selectedMessage ? "Full message from hotel administration" : "Messages from hotel administration"; ?></p>
          </div>
        </div>
        <?php if ($selectedMessage): ?>
          <a class="chef-message-back" href="messages.php">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to all messages
          </a>
        <?php endif; ?>

      </div>

      <section class="chef-messages-section">

        <?php if ($selectedMessage): ?>

          <?php foreach ($conversationMessages as $conversationMessage): ?>

            <article class="chef-message-card">

              <div class="chef-message-header">
                <div>
                  <h2>
                    <?php echo htmlspecialchars($conversationMessage["subject"], ENT_QUOTES, "UTF-8"); ?>
                  </h2>

                  <span>
                    From:
                    <?php echo htmlspecialchars($conversationMessage["sender_name"], ENT_QUOTES, "UTF-8"); ?>
                  </span>
                </div>

                <?php if ((int) $conversationMessage["sender_id"] === $chefId): ?>
                  <span class="message-read-badge">Your Reply</span>
                <?php else: ?>
                  <span class="message-unread-badge">Administrator</span>
                <?php endif; ?>
              </div>

              <p class="chef-message-content">
                <?php echo nl2br(htmlspecialchars($conversationMessage["message"], ENT_QUOTES, "UTF-8")); ?>
              </p>

              <div class="chef-message-date">
                <i class="fa-regular fa-clock"></i>

                <?php echo htmlspecialchars(
                  date("d M Y, h:i A", strtotime($conversationMessage["created_at"])),
                  ENT_QUOTES,
                  "UTF-8"
                ); ?>
              </div>

            </article>

          <?php endforeach; ?>
        <?php elseif (empty($messages)): ?>

          <div class="empty-messages">
            <i class="fa-regular fa-envelope"></i>

            <h2>No Messages Yet</h2>

            <p>
              You don't have any messages from the administrator.
            </p>
          </div>

        <?php else: ?>

          <?php foreach ($messages as $message): ?>

            <article class="chef-message-card">

              <div class="chef-message-header">
                <div>
                  <h2><a href="messages.php?id=<?php echo (int) $message["id"]; ?>">
                      <?php echo htmlspecialchars($message["subject"], ENT_QUOTES, "UTF-8"); ?>
                    </a></h2>
                  <span>From: <?php echo htmlspecialchars($message["sender_name"], ENT_QUOTES, "UTF-8"); ?></span>
                </div>
                <?php if ((int) $message["is_read"] === 0): ?>
                  <span class="message-unread-badge">New</span>
                <?php else: ?>
                  <span class="message-read-badge">Read</span>
                <?php endif; ?>
              </div>
              <p class="chef-message-preview">
                <?php echo htmlspecialchars(mb_strimwidth(trim((string) $message["message"]), 0, 180, "..."), ENT_QUOTES, "UTF-8"); ?>
              </p>
              <div class="chef-message-date">
                <i class="fa-regular fa-clock"></i>
                <?php echo htmlspecialchars(date("d M Y, h:i A", strtotime($message["created_at"])), ENT_QUOTES, "UTF-8"); ?>
              </div>

            </article>

          <?php endforeach; ?>

        <?php endif; ?>

      </section>

    </main>

  </div>

</body>

</html>