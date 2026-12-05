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
$replyMessage = "";
$showCompose = isset($_GET["compose"]) && $_GET["compose"] === "1";
$composeError = "";
$newSubject = "";
$newMessageBody = "";
$newRecipientId = 0;
$adminRecipients = [];

if (isset($_GET["sent"]) && $_GET["sent"] === "1") {
  $replySuccess = "Your new conversation was sent successfully.";
} elseif (isset($_GET["replied"]) && $_GET["replied"] === "1") {
  $replySuccess = "Your reply was sent successfully.";
}

$messages = [];
$selectedMessage = null;
$selectedMessageId = null;
$conversationMessages = [];

if (
  $showCompose
  || ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["send_new_message"]))
) {
  $showCompose = true;
  $adminsStmt = $conn->prepare("
      SELECT id, fullname
      FROM users
      WHERE role = 'admin' AND status = 'active'
      ORDER BY fullname ASC
  ");

  if (!$adminsStmt) {
    error_log("Unable to prepare chef message recipients: " . $conn->error);
    http_response_code(500);
    exit("Unable to load administrators right now.");
  }

  if (!$adminsStmt->execute()) {
    error_log("Unable to load chef message recipients: " . $adminsStmt->error);
    $adminsStmt->close();
    http_response_code(500);
    exit("Unable to load administrators right now.");
  }

  $adminsResult = $adminsStmt->get_result();
  while ($admin = $adminsResult->fetch_assoc()) {
    $adminRecipients[] = $admin;
  }
  $adminsStmt->close();

  if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["send_new_message"])) {
    $csrfToken = $_POST["csrf_token"] ?? "";
    $subjectInput = $_POST["subject"] ?? "";
    $messageInput = $_POST["message"] ?? "";
    $recipientInput = $_POST["recipient_id"] ?? "";

    $newSubject = is_string($subjectInput) ? trim($subjectInput) : "";
    $newMessageBody = is_string($messageInput) ? trim($messageInput) : "";
    $newRecipientId = is_string($recipientInput)
      ? (filter_var($recipientInput, FILTER_VALIDATE_INT) ?: 0)
      : 0;

    if (
      !is_string($csrfToken)
      || !hash_equals($_SESSION["chef_reply_csrf_token"], $csrfToken)
    ) {
      $composeError = "Invalid form submission. Please refresh and try again.";
    } elseif (!$newRecipientId || $newRecipientId < 1) {
      $composeError = "Please select an administrator.";
    } elseif ($newSubject === "") {
      $composeError = "Please enter a subject.";
    } elseif (mb_strlen($newSubject) > 150) {
      $composeError = "Your subject must not exceed 150 characters.";
    } elseif ($newMessageBody === "") {
      $composeError = "Please enter a message.";
    } elseif (mb_strlen($newMessageBody) > 5000) {
      $composeError = "Your message must not exceed 5000 characters.";
    } else {
      $recipientIsActiveAdmin = false;
      foreach ($adminRecipients as $admin) {
        if ((int) $admin["id"] === $newRecipientId) {
          $recipientIsActiveAdmin = true;
          break;
        }
      }

      if (!$recipientIsActiveAdmin) {
        $composeError = "The selected administrator is unavailable. Please choose another recipient.";
      } else {
        $newMessageStmt = $conn->prepare("
            INSERT INTO staff_messages
                (sender_id, recipient_id, subject, message, is_read, created_at)
            VALUES (?, ?, ?, ?, 0, NOW())
        ");

        if (!$newMessageStmt) {
          error_log("Unable to prepare chef new conversation: " . $conn->error);
          $composeError = "Unable to send your message. Please try again.";
        } else {
          $newMessageStmt->bind_param(
            "iiss",
            $chefId,
            $newRecipientId,
            $newSubject,
            $newMessageBody
          );

          if ($newMessageStmt->execute()) {
            $newMessageId = (int) $newMessageStmt->insert_id;
            $newMessageStmt->close();
            header("Location: messages.php?id=" . $newMessageId . "&sent=1");
            exit;
          } else {
            error_log("Chef new conversation error: " . $newMessageStmt->error);
            $newMessageStmt->close();
            $composeError = "Unable to send your message. Please try again.";
          }
        }
      }
    }
  }
}

// Handle chef reply submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["send_reply"])) {

  $originalMessageId = filter_var(
    $_POST["original_message_id"] ?? "",
    FILTER_VALIDATE_INT
  );

  $replyMessage = $_POST["reply_message"] ?? "";
  $replyMessage = is_string($replyMessage) ? trim($replyMessage) : "";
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
  } elseif (mb_strlen($replyMessage) > 5000) {
    $replyError = "Your reply must not exceed 5000 characters.";
  } else {

    // Resolve the original admin message so every reply stays in one thread.
    $originalStmt = $conn->prepare("
            SELECT
                root_message.id,
                root_message.sender_id,
                root_message.recipient_id,
                root_message.subject
            FROM staff_messages selected_message
            INNER JOIN staff_messages root_message
                ON root_message.id = COALESCE(
                    selected_message.parent_message_id,
                    selected_message.id
                )
            INNER JOIN users admin_user
                ON admin_user.id = CASE
                    WHEN root_message.sender_id = ? THEN root_message.recipient_id
                    ELSE root_message.sender_id
                END
                AND admin_user.role = 'admin'
            WHERE selected_message.id = ?
              AND (
                    selected_message.recipient_id = ?
                    OR selected_message.sender_id = ?
                )
              AND (
                    root_message.sender_id = ?
                    OR root_message.recipient_id = ?
                )
              AND root_message.parent_message_id IS NULL
            LIMIT 1
        ");

    $original = null;

    if (!$originalStmt) {
      error_log("Unable to prepare chef reply lookup: " . $conn->error);
      $replyError = "Unable to send your reply. Please try again.";
    } else {
      $originalStmt->bind_param(
        "iiiiii",
        $chefId,
        $originalMessageId,
        $chefId,
        $chefId,
        $chefId,
        $chefId
      );

      if (!$originalStmt->execute()) {
        error_log("Unable to load chef reply conversation: " . $originalStmt->error);
        $originalStmt->close();
        $replyError = "Unable to send your reply. Please try again.";
      } else {
        $original = $originalStmt->get_result()->fetch_assoc();
        $originalStmt->close();
      }
    }

    if ($replyError === "" && !$original) {
      $replyError = "Original message not found.";
    }

    if ($replyError === "" && $original) {
      $adminId = (int) $original["sender_id"] === $chefId
        ? (int) $original["recipient_id"]
        : (int) $original["sender_id"];
      $subject = $original["subject"];
      $conversationRootId = (int) $original["id"];

      $replyStmt = $conn->prepare("
                INSERT INTO staff_messages
                    (sender_id, recipient_id, parent_message_id, subject, message, is_read)
                VALUES (?, ?, ?, ?, ?, 0)
            ");

      if (!$replyStmt) {
        error_log("Unable to prepare chef reply: " . $conn->error);
        $replyError = "Unable to send your reply. Please try again.";
      } else {
        $replyStmt->bind_param(
          "iiiss",
          $chefId,
          $adminId,
          $conversationRootId,
          $subject,
          $replyMessage
        );

        if ($replyStmt->execute()) {
          $replyStmt->close();
          header("Location: messages.php?id=" . $conversationRootId . "&replied=1");
          exit;
        } else {
          error_log("Chef reply error: " . $replyStmt->error);
          $replyError = "Unable to send your reply. Please try again.";
          $replyStmt->close();
        }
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
          sm.parent_message_id,
          sm.subject,
          sm.message,
          sm.is_read,
          sm.created_at,
          u.fullname AS sender_name
      FROM staff_messages sm
      INNER JOIN users u ON sm.sender_id = u.id
      WHERE sm.id = ? AND (sm.recipient_id = ? OR sm.sender_id = ?)
      LIMIT 1
  ");

  if (!$selectedStmt) {
    error_log("Unable to prepare chef message lookup: " . $conn->error);
    http_response_code(500);
    exit("Unable to load this message right now.");
  }

  $selectedStmt->bind_param("iii", $selectedMessageId, $chefId, $chefId);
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

  $conversationRootId = $selectedMessage["parent_message_id"] !== null
    ? (int) $selectedMessage["parent_message_id"]
    : (int) $selectedMessage["id"];

  $markReadStmt = $conn->prepare("
      UPDATE staff_messages
      SET is_read = 1
      WHERE recipient_id = ?
        AND is_read = 0
        AND (id = ? OR parent_message_id = ?)
  ");

  if (!$markReadStmt) {
    error_log("Unable to prepare chef conversation read update: " . $conn->error);
    http_response_code(500);
    exit("Unable to update this conversation right now.");
  }

  $markReadStmt->bind_param("iii", $chefId, $conversationRootId, $conversationRootId);
  if (!$markReadStmt->execute()) {
    error_log("Unable to mark chef conversation as read: " . $markReadStmt->error);
    $markReadStmt->close();
    http_response_code(500);
    exit("Unable to update this conversation right now.");
  }
  $markReadStmt->close();
  $selectedMessage["is_read"] = 1;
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
    $conversationRootId,
    $conversationRootId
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
        sm.sender_id,
        sm.recipient_id,
        sm.subject,
        sm.message,
        sm.is_read,
        sm.created_at,
        u.fullname AS contact_name
    FROM staff_messages sm
    INNER JOIN users u
        ON u.id = CASE
            WHEN sm.sender_id = ? THEN sm.recipient_id
            ELSE sm.sender_id
        END
    WHERE sm.recipient_id = ?
       OR (sm.sender_id = ? AND sm.parent_message_id IS NULL)
    ORDER BY sm.created_at DESC, sm.id DESC
");

if (!$messagesStmt) {
  error_log("Unable to prepare chef messages list: " . $conn->error);
  http_response_code(500);
  exit("Unable to load messages right now.");
}

$messagesStmt->bind_param("iii", $chefId, $chefId, $chefId);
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

  <link rel="stylesheet" href="css/chef.css?v=<?php echo filemtime(__DIR__ . "/css/chef.css"); ?>">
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

        <form class="chef-logout-form" method="post" action="../logout.php">
          <input type="hidden" name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
          <button class="logout-button" type="submit">
            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
            Logout
          </button>
        </form>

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

      <div class="chef-menu-heading<?php echo ($selectedMessage || $showCompose) ? " is-message-detail" : ""; ?>">

        <div class="chef-menu-title">
          <i class="fa-solid fa-envelope"></i>

          <div>
            <h1>Messages</h1>
            <p>
              <?php
              echo $showCompose
                ? "Start a new conversation with hotel administration."
                : "Messages with hotel administration.";
              ?>
            </p>
          </div>
        </div>
        <?php if ($selectedMessage): ?>
          <div class="chef-message-heading-actions">
            <a class="chef-message-back" href="messages.php">
              <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to all messages
            </a>
            <a class="chef-new-conversation" href="messages.php?compose=1">
              <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>New Conversation
            </a>
          </div>
        <?php elseif ($showCompose): ?>
          <a class="chef-message-back" href="messages.php">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to messages
          </a>
        <?php else: ?>
          <a class="chef-new-conversation" href="messages.php?compose=1">
            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>New Conversation
          </a>
        <?php endif; ?>

      </div>

      <section class="chef-messages-section<?php echo $selectedMessage ? " is-conversation" : ""; ?>">

        <?php if ($showCompose): ?>

          <section class="chef-reply-section chef-compose-section" aria-labelledby="chef-compose-title">
            <div class="chef-reply-heading">
              <span class="chef-reply-icon">
                <i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i>
              </span>
              <div>
                <h2 id="chef-compose-title">New Conversation</h2>
                <p>Send a message directly to an administrator.</p>
              </div>
            </div>

            <?php if ($composeError !== ""): ?>
              <div class="chef-reply-feedback error" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <?php echo htmlspecialchars($composeError, ENT_QUOTES, "UTF-8"); ?>
              </div>
            <?php endif; ?>

            <?php if (empty($adminRecipients)): ?>
              <div class="chef-reply-feedback error" role="status">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                No active administrators are available right now.
              </div>
            <?php else: ?>
              <form class="chef-compose-form" method="post" action="messages.php?compose=1">
                <input
                  type="hidden"
                  name="csrf_token"
                  value="<?php echo htmlspecialchars($_SESSION["chef_reply_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">

                <div class="chef-compose-field">
                  <label for="recipient_id">Send to</label>
                  <select id="recipient_id" name="recipient_id" required>
                    <option value="">Choose an administrator</option>
                    <?php foreach ($adminRecipients as $admin): ?>
                      <option
                        value="<?php echo (int) $admin["id"]; ?>"
                        <?php echo $newRecipientId === (int) $admin["id"] ? "selected" : ""; ?>>
                        <?php echo htmlspecialchars($admin["fullname"], ENT_QUOTES, "UTF-8"); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="chef-compose-field">
                  <label for="subject">Subject</label>
                  <input
                    id="subject"
                    name="subject"
                    type="text"
                    maxlength="150"
                    value="<?php echo htmlspecialchars($newSubject, ENT_QUOTES, "UTF-8"); ?>"
                    placeholder="What would you like to discuss?"
                    required>
                </div>

                <div class="chef-compose-field">
                  <label for="message">Message</label>
                  <textarea
                    id="message"
                    name="message"
                    rows="6"
                    maxlength="5000"
                    placeholder="Write your message to the administrator..."
                    required><?php echo htmlspecialchars($newMessageBody, ENT_QUOTES, "UTF-8"); ?></textarea>
                </div>

                <div class="chef-reply-actions">
                  <small>Subject up to 150 characters; message up to 5,000 characters.</small>
                  <button class="chef-form-submit" type="submit" name="send_new_message">
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                    Send Message
                  </button>
                </div>
              </form>
            <?php endif; ?>
          </section>

        <?php elseif ($selectedMessage): ?>

          <?php foreach ($conversationMessages as $conversationMessage): ?>

            <article class="chef-message-card <?php echo (int) $conversationMessage["sender_id"] === $chefId ? "is-chef" : "is-admin"; ?>">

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

          <section class="chef-reply-section" aria-labelledby="chef-reply-title">
            <div class="chef-reply-heading">
              <span class="chef-reply-icon">
                <i class="fa-solid fa-reply" aria-hidden="true"></i>
              </span>
              <div>
                <h2 id="chef-reply-title">Reply to Administration</h2>
                <p>Your reply will be added to this conversation.</p>
              </div>
            </div>

            <?php if ($replySuccess !== ""): ?>
              <div class="chef-reply-feedback success" role="status">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <?php echo htmlspecialchars($replySuccess, ENT_QUOTES, "UTF-8"); ?>
              </div>
            <?php endif; ?>

            <?php if ($replyError !== ""): ?>
              <div class="chef-reply-feedback error" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <?php echo htmlspecialchars($replyError, ENT_QUOTES, "UTF-8"); ?>
              </div>
            <?php endif; ?>

            <form
              class="chef-reply-form"
              method="post"
              action="messages.php?id=<?php echo (int) $conversationRootId; ?>">
              <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION["chef_reply_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
              <input
                type="hidden"
                name="original_message_id"
                value="<?php echo (int) $conversationRootId; ?>">

              <label for="reply_message">Your message</label>
              <textarea
                id="reply_message"
                name="reply_message"
                rows="5"
                maxlength="5000"
                placeholder="Write a reply to the administration..."
                required><?php echo htmlspecialchars($replyMessage, ENT_QUOTES, "UTF-8"); ?></textarea>

              <div class="chef-reply-actions">
                <small>Maximum 5,000 characters</small>
                <button class="chef-form-submit" type="submit" name="send_reply">
                  <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                  Send Reply
                </button>
              </div>
            </form>
          </section>

        <?php elseif (empty($messages)): ?>

          <div class="empty-messages">
            <i class="fa-regular fa-envelope"></i>

            <h2>No Messages Yet</h2>

            <p>
              Start a new conversation with the administration to get in touch.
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
                  <span>
                    <?php echo (int) $message["sender_id"] === $chefId ? "To: " : "From: "; ?>
                    <?php echo htmlspecialchars($message["contact_name"], ENT_QUOTES, "UTF-8"); ?>
                  </span>
                </div>
                <?php if ((int) $message["sender_id"] === $chefId): ?>
                  <span class="message-sent-badge">Sent</span>
                <?php elseif ((int) $message["is_read"] === 0): ?>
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