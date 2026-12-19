<?php

// Protect the chef's page and connect to the database
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

// Get the logged-in chef's name
$chefName = $chefName ?? $_SESSION["fullname"] ?? "Chef";

// Get and validate the order ID
$orderId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
  die("Invalid order selection.");
}

// Mark the kitchen notification as read when the chef opens the order
$notificationId = filter_var(
  $_GET["notification"] ?? "",
  FILTER_VALIDATE_INT
);

if ($notificationId && $notificationId > 0) {

  $chefId = (int) $_SESSION["user_id"];

  $markNotificationStmt = $conn->prepare("
      UPDATE chef_order_notifications
      SET is_read = 1
      WHERE id = ?
      AND order_id = ?
      AND chef_id = ?
  ");

  if ($markNotificationStmt) {

    $markNotificationStmt->bind_param(
      "iii",
      $notificationId,
      $orderId,
      $chefId
    );

    if (!$markNotificationStmt->execute()) {
      error_log(
        "Unable to mark chef order notification as read: " .
          $markNotificationStmt->error
      );
    }

    $markNotificationStmt->close();
  }
}

// Fetch the order and customer details
$orderStmt = $conn->prepare("
    SELECT
        fo.id,
        fo.user_id,
        fo.total_amount,
        fo.order_status,
        fo.payment_status,
        fo.payment_method,
        fo.payment_reference,
        fo.created_at,
        u.fullname,
        u.email,
        u.phone
    FROM food_orders fo
    LEFT JOIN users u
        ON fo.user_id = u.id
    WHERE fo.id = ?
    AND fo.order_status IN ('confirmed', 'preparing', 'ready')
    AND (
        fo.payment_status = 'paid'
        OR fo.payment_method = 'pay_at_hotel'
    )
");

if (!$orderStmt) {
  die("Unable to prepare order query.");
}

$orderStmt->bind_param("i", $orderId);
$orderStmt->execute();

$orderResult = $orderStmt->get_result();
$order = $orderResult->fetch_assoc();

$orderStmt->close();

if (!$order) {
  die("Order not found.");
}

// Fetch the food items belonging to this order
$itemsStmt = $conn->prepare("
    SELECT
        foi.food_id,
        foi.quantity,
        foi.price,
        foi.subtotal,
        fm.food_name,
        fm.image
    FROM food_order_items foi
    LEFT JOIN food_menu fm
        ON foi.food_id = fm.id
    WHERE foi.order_id = ?
    ORDER BY foi.id ASC
");

if (!$itemsStmt) {
  die("Unable to prepare food items query.");
}

$itemsStmt->bind_param("i", $orderId);
$itemsStmt->execute();

$itemsResult = $itemsStmt->get_result();

?>


<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Starian Hotel kitchen order details.">

  <title>Order Details | Starian Hotel</title>

  <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="css/chef.css?v=20261205-secure-logout">
</head>

<body>

  <div class="dashboard">

    <input class="menu-checkbox" type="checkbox" id="chef-menu">

    <header class="topbar">

      <a class="brand" href="index.php" aria-label="Starian Hotel home">
        <img src="../img/starianlogo.png" alt="">
        <span>Starian <strong>Hotel</strong></span>
      </a>

      <label class="menu-toggle" for="chef-menu"
        aria-label="Toggle navigation">
        <i class="fa-solid fa-bars"></i>
      </label>

      <div class="topbar-actions">

        <?php require __DIR__ . "/includes/notification-widget.php"; ?>

        <button class="account-button" type="button">
          <span class="account-avatar" aria-hidden="true">👨‍🍳</span>

          <span>
            <?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?>
          </span>

        </button>

        <form class="chef-logout-form" method="post" action="../logout.php">
          <input type="hidden" name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
          <button class="logout-button" type="submit">
            <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Logout
          </button>
        </form>

      </div>

    </header>

    <aside class="sidebar">

      <div class="chef-profile">
        <span class="chef-avatar" aria-hidden="true">👨‍🍳</span>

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

        <a class="active" href="orders.php">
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

        <a href="messages.php">
          <i class="fa-solid fa-envelope"></i>
          <span>Messages</span>
        </a>

        <p class="sidebar-motto">
          Good Food<br>
          Great Stay
          <span>Better Moments</span>
        </p>

      </nav>

    </aside>

    <main class="main-content orders-page">

      <div class="page-heading">
        <i class="fa-solid fa-file-invoice"></i>

        <div>
          <h1>Order Details</h1>
          <p>View complete kitchen order information</p>
        </div>
      </div>


      <section class="panel order-details-panel">

        <div class="order-details-header">
          <h2>
            Order #<?php echo (int) $order["id"]; ?>
          </h2>

          <a href="orders.php" class="action-button">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Orders
          </a>
        </div>

        <div class="order-information-grid">

          <div class="order-information-item">
            <span>Customer Name</span>

            <strong>
              <?php echo htmlspecialchars(
                $order["fullname"] ?? "Unknown Customer",
                ENT_QUOTES,
                "UTF-8"
              ); ?>
            </strong>
          </div>

          <div class="order-information-item">
            <span>Email Address</span>

            <strong>
              <?php echo htmlspecialchars(
                $order["email"] ?? "Not available",
                ENT_QUOTES,
                "UTF-8"
              ); ?>
            </strong>
          </div>

          <div class="order-information-item">
            <span>Phone Number</span>

            <strong>
              <?php echo htmlspecialchars(
                $order["phone"] ?? "Not available",
                ENT_QUOTES,
                "UTF-8"
              ); ?>
            </strong>
          </div>

          <div class="order-information-item">
            <span>Order Date</span>

            <strong>
              <?php echo date(
                "d M Y, h:i A",
                strtotime($order["created_at"])
              ); ?>
            </strong>
          </div>

        </div>

      </section>


      <section class="panel order-food-panel">

        <h2>Ordered Food Items</h2>

        <div class="table-scroll">

          <table class="kitchen-orders-table">

            <thead>
              <tr>
                <th>Food Item</th>
                <th>Quantity</th>
                <th>Unit Price</th>
                <th>Subtotal</th>
              </tr>
            </thead>

            <tbody>

              <?php if ($itemsResult->num_rows > 0): ?>

                <?php while ($food = $itemsResult->fetch_assoc()): ?>

                  <tr>

                    <td>
                      <div class="kitchen-food-item">

                        <img
                          class="food-order-item-image"
                          src="../img/<?php echo htmlspecialchars(basename($food["image"] ?? ""), ENT_QUOTES, "UTF-8"); ?>"
                          alt="<?php echo htmlspecialchars($food["food_name"] ?? "Food item", ENT_QUOTES, "UTF-8"); ?>"
                          onerror="this.style.display='none';">

                        <strong>
                          <?php echo htmlspecialchars(
                            $food["food_name"] ?? "Deleted Menu Item",
                            ENT_QUOTES,
                            "UTF-8"
                          ); ?>
                        </strong>

                      </div>
                    </td>

                    <td>
                      <?php echo (int) $food["quantity"]; ?>
                    </td>

                    <td>
                      KSh <?php echo number_format((float) $food["price"], 2); ?>
                    </td>

                    <td>
                      KSh <?php echo number_format((float) $food["subtotal"], 2); ?>
                    </td>

                  </tr>

                <?php endwhile; ?>

              <?php else: ?>

                <tr>
                  <td colspan="4">No food items found for this order.</td>
                </tr>

              <?php endif; ?>

            </tbody>

          </table>

        </div>

      </section>


      <section class="panel order-payment-panel">

        <h2>Order Summary</h2>

        <div class="order-summary-details">

          <div>
            <span>Order Status</span>
            <strong>
              <?php echo htmlspecialchars(
                ucfirst($order["order_status"]),
                ENT_QUOTES,
                "UTF-8"
              ); ?>
            </strong>
          </div>

          <div>
            <span>Payment Method</span>
            <strong>
              <?php echo htmlspecialchars(
                ucfirst(str_replace("_", " ", $order["payment_method"] ?? "Not available")),
                ENT_QUOTES,
                "UTF-8"
              ); ?>
            </strong>
          </div>

          <div>
            <span>Payment Status</span>
            <strong>
              <?php echo htmlspecialchars(
                ucfirst($order["payment_status"] ?? "Pending"),
                ENT_QUOTES,
                "UTF-8"
              ); ?>
            </strong>
          </div>

          <div>
            <span>Payment Reference</span>
            <strong>
              <?php echo htmlspecialchars(
                $order["payment_reference"] ?? "Not available",
                ENT_QUOTES,
                "UTF-8"
              ); ?>
            </strong>
          </div>

        </div>

        <div class="order-grand-total">
          <span>Total Order Amount</span>
          <strong>
            KSh <?php echo number_format((float) $order["total_amount"], 2); ?>
          </strong>
        </div>

      </section>

    </main>

  </div>

</body>

</html>