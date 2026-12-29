<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

if (empty($_SESSION["staff_messages_csrf_token"])) {
  $_SESSION["staff_messages_csrf_token"] = bin2hex(random_bytes(32));
}

$errorMessage = "";
$subject = "";
$messageBody = "";
$recipientId = 0;

$staffResult = $conn->query("
    SELECT id, fullname, role
    FROM users
    WHERE role NOT IN ('admin', 'customer')
      AND status = 'active'
      AND (employment_status IS NULL OR employment_status = 'active')
    ORDER BY FIELD(
      role,
      'receptionist',
      'chef',
      'finance',
      'waiter',
      'housekeeping',
      'maintenance',
      'security',
      'laundry',
      'groundskeeper'
    ), fullname ASC
");

if (!$staffResult) {
  error_log("Unable to load staff message recipients: " . $conn->error);
  http_response_code(500);
  exit("Unable to load staff members right now.");
}

$staffMembers = [];
while ($staff = $staffResult->fetch_assoc()) {
  $staffMembers[] = $staff;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $subjectInput = $_POST["subject"] ?? "";
  $messageInput = $_POST["message"] ?? "";
  $recipientInput = $_POST["recipient_id"] ?? "";
  $subject = is_string($subjectInput) ? trim($subjectInput) : "";
  $messageBody = is_string($messageInput) ? trim($messageInput) : "";
  $recipientId = is_string($recipientInput)
    ? (filter_var($recipientInput, FILTER_VALIDATE_INT) ?: 0)
    : 0;
  $csrfToken = $_POST["csrf_token"] ?? null;
  $subjectLength = function_exists("mb_strlen")
    ? mb_strlen($subject, "UTF-8")
    : strlen($subject);
  $messageLength = function_exists("mb_strlen")
    ? mb_strlen($messageBody, "UTF-8")
    : strlen($messageBody);

  if (!is_string($csrfToken) || !hash_equals($_SESSION["staff_messages_csrf_token"], $csrfToken)) {
    $errorMessage = "This form has expired. Please refresh the page and try again.";
  } elseif ($recipientId < 1) {
    $errorMessage = "Please select a staff member.";
  } elseif ($subject === "") {
    $errorMessage = "Please enter a subject.";
  } elseif ($subjectLength > 150) {
    $errorMessage = "Please keep the subject to 150 characters or fewer.";
  } elseif ($messageBody === "") {
    $errorMessage = "Please enter a message.";
  } elseif ($messageLength > 5000) {
    $errorMessage = "Please keep the message to 5,000 characters or fewer.";
  } else {
    $recipientIsActive = false;
    foreach ($staffMembers as $staff) {
      if ((int) $staff["id"] === $recipientId) {
        $recipientIsActive = true;
        break;
      }
    }

    if (!$recipientIsActive) {
      $errorMessage = "The selected staff member is unavailable. Please choose another recipient.";
    } else {
      $senderId = (int) $_SESSION["user_id"];
      $stmt = $conn->prepare("
          INSERT INTO staff_messages
            (sender_id, recipient_id, subject, message, is_read, created_at)
          VALUES (?, ?, ?, ?, 0, NOW())
      ");

      if (!$stmt) {
        error_log("Unable to prepare staff message: " . $conn->error);
        $errorMessage = "Unable to send the message right now. Please try again.";
      } else {
        $stmt->bind_param("iiss", $senderId, $recipientId, $subject, $messageBody);

        if ($stmt->execute()) {
          $stmt->close();
          header("Location: messages.php?sent=1");
          exit;
        }

        error_log("Unable to save staff message: " . $stmt->error);
        $stmt->close();
        $errorMessage = "Unable to send the message right now. Please try again.";
      }
    }
  }
}

$successMessage = isset($_GET["sent"]) && $_GET["sent"] === "1"
  ? "Your message was sent to the staff member."
  : "";
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Send messages to Starian Hotel staff">
  <title>Staff Messages | Starian Hotel Admin</title>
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
        <span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span>
        <span>
          <strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong>
          <small>Administrator</small>
        </span>
      </div>
      <nav class="side-nav" aria-label="Admin navigation">
        <a href="index.php"><i class="fa-solid fa-house"></i>Dashboard</a>
        <a href="rooms.php"><i class="fa-solid fa-bed"></i>Rooms</a>
        <a href="menu-orders.php"><i class="fa-solid fa-utensils"></i>Menu</a>
        <a href="recent-orders.php"><i class="fa-solid fa-clock-rotate-left"></i>Recent Orders</a>
        <a href="bookings.php"><i class="fa-regular fa-calendar-check"></i>Bookings</a>
        <a href="customers.php"><i class="fa-solid fa-users"></i>Customers</a>
        <a href="staff.php"><i class="fa-solid fa-user-group"></i>Staff</a>
        <a class="active" href="messages.php" aria-current="page"><i class="fa-regular fa-paper-plane"></i>Staff Messages</a>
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
        <label class="menu-toggle" for="admin-menu" aria-label="Toggle admin menu">
          <i class="fa-solid fa-bars"></i>
        </label>
        <span class="topbar-spacer"></span>
        <?php require __DIR__ . "/includes/notification-widget.php"; ?>
        <div class="top-admin">
          <span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span>
          <span>
            <strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong>
            <small>Administrator</small>
          </span>
        </div>
        <form class="admin-logout-form" method="post" action="../logout.php">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
          <button class="logout-link" type="submit">
            <i class="fa-solid fa-right-from-bracket"></i>Log out
          </button>
        </form>
      </header>

      <main class="page-content">
        <div class="page-heading">
          <div>
            <h1>Staff Messages</h1>
            <p>Send a private message to an active member of your team.</p>
          </div>
          <a class="button-secondary" href="staff.php">
            <i class="fa-solid fa-users"></i>View Staff
          </a>
        </div>

        <?php if ($successMessage !== ""): ?>
          <div class="room-form-alert success" role="status" aria-live="polite">
            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            <?php echo htmlspecialchars($successMessage, ENT_QUOTES, "UTF-8"); ?>
          </div>
        <?php endif; ?>

        <?php if ($errorMessage !== ""): ?>
          <div class="room-form-alert" role="alert">
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <?php echo htmlspecialchars($errorMessage, ENT_QUOTES, "UTF-8"); ?>
          </div>
        <?php endif; ?>

        <section class="room-form-panel staff-message-panel" aria-labelledby="staff-message-title">
          <div class="room-form-intro">
            <span class="room-form-icon"><i class="fa-regular fa-paper-plane"></i></span>
            <div>
              <h2 id="staff-message-title">Compose a message</h2>
              <p>Only active staff members can be selected as recipients.</p>
            </div>
          </div>

          <form method="post" action="messages.php">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["staff_messages_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
            <div class="room-form-grid staff-message-grid">
              <div class="form-group">
                <label for="recipient_id">Send to <span>*</span></label>
                <select id="recipient_id" name="recipient_id" required>
                  <option value="">Select a staff member</option>
                  <?php foreach ($staffMembers as $staff): ?>
                    <option value="<?php echo (int) $staff["id"]; ?>" <?php echo $recipientId === (int) $staff["id"] ? "selected" : ""; ?>>
                      <?php echo htmlspecialchars($staff["fullname"] . " - " . ucfirst($staff["role"]), ENT_QUOTES, "UTF-8"); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <?php if (!$staffMembers): ?>
                  <small>There are no active staff members available to message.</small>
                <?php endif; ?>
              </div>

              <div class="form-group">
                <label for="subject">Subject <span>*</span></label>
                <input
                  type="text"
                  id="subject"
                  name="subject"
                  maxlength="150"
                  value="<?php echo htmlspecialchars($subject, ENT_QUOTES, "UTF-8"); ?>"
                  placeholder="Add a subject"
                  required>
              </div>

              <div class="form-group">
                <label for="message">Message <span>*</span></label>
                <textarea
                  id="message"
                  name="message"
                  maxlength="5000"
                  placeholder="Write your message to the staff member..."
                  required><?php echo htmlspecialchars($messageBody, ENT_QUOTES, "UTF-8"); ?></textarea>
                <small>Maximum 5,000 characters.</small>
              </div>
            </div>
            <div class="room-form-actions">
              <button class="button-primary" type="submit" <?php echo !$staffMembers ? "disabled" : ""; ?>>
                <i class="fa-solid fa-paper-plane"></i>Send Message
              </button>
            </div>
          </form>
        </section>
      </main>
    </div>
  </div>
</body>

</html>
