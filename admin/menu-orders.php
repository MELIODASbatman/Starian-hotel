<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/../php/db.php";

// Get the logged-in admin's name
$adminName = $_SESSION["fullname"] ?? "Administrator";
$menuCategories = require __DIR__ . "/../php/menu_categories.php";

// Generate a CSRF token for menu archive and restore actions
if (empty($_SESSION["menu_delete_csrf_token"])) {
  $_SESSION["menu_delete_csrf_token"] = bin2hex(random_bytes(32));
}

// Display menu archive and restore feedback
$deleteMessage = "";
$deleteMessageType = "";

$deleteStatus = $_GET["delete_status"] ?? "";

switch ($deleteStatus) {
  case "archived":
    $deleteMessage = "Menu item archived successfully.";
    $deleteMessageType = "success";
    break;

  case "restored":
    $deleteMessage = "Menu item restored successfully.";
    $deleteMessageType = "success";
    break;

  case "unchanged":
    $deleteMessage = "The menu item was already in that archive state.";
    $deleteMessageType = "error";
    break;

  case "invalid":
    $deleteMessage = "Invalid menu item selection.";
    $deleteMessageType = "error";
    break;

  case "error":
    $deleteMessage = "Something went wrong. The menu item could not be updated.";
    $deleteMessageType = "error";
    break;
}

// Fetch active menu items
$menuItemsResult = $conn->query("
    SELECT id, food_name, category, price, image, is_available
    FROM food_menu
    WHERE is_archived = 0
    ORDER BY id DESC
");

if (!$menuItemsResult) {
  error_log("Error fetching active menu items: " . $conn->error);
  http_response_code(500);
  exit("Unable to load menu items right now.");
}

$archivedItemsResult = $conn->query("
    SELECT id, food_name, category, price, image, is_available
    FROM food_menu
    WHERE is_archived = 1
    ORDER BY id DESC
");

if (!$archivedItemsResult) {
  error_log("Error fetching archived menu items: " . $conn->error);
  http_response_code(500);
  exit("Unable to load archived menu items right now.");
}

// Fetch the five most recent food orders
$recentOrdersResult = $conn->query("
    SELECT
        fo.id,
        fo.total_amount,
        fo.order_status,
        fo.payment_status,
        fo.created_at,
        u.fullname,
        COALESCE(SUM(foi.quantity), 0) AS total_items
    FROM food_orders fo
    LEFT JOIN users u
        ON fo.user_id = u.id
    LEFT JOIN food_order_items foi
        ON fo.id = foi.order_id
    GROUP BY
        fo.id,
        fo.total_amount,
        fo.order_status,
        fo.payment_status,
        fo.created_at,
        u.fullname
    ORDER BY fo.created_at DESC, fo.id DESC
    LIMIT 5
");

if (!$recentOrdersResult) {
  error_log("Error fetching recent food orders: " . $conn->error);
  http_response_code(500);
  exit("Unable to load recent food orders right now.");
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Manage the hotel menu and food orders">
  <title>Menu &amp; Orders | Starian Hotel Admin</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="css/admin.css?v=<?php echo filemtime(__DIR__ . "/css/admin.css"); ?>">
  <script src="javascript/admin-search.js?v=20261118-menu-category-filter" defer></script>
</head>

<body>
  <div class="admin-shell">
    <input class="menu-checkbox" type="checkbox" id="admin-menu">
    <aside class="sidebar">
      <a class="brand" href="index.php"><img src="../img/starianlogo.png" alt=""><span class="brand-name">Starian <span>Hotel</span></span></a>
      <div class="admin-identity"><span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span><span><strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong><small>Administrator</small></span></div>
      <nav class="side-nav" aria-label="Admin navigation">
        <a href="index.php"><i class="fa-solid fa-house"></i>Dashboard</a>
        <a href="rooms.php"><i class="fa-solid fa-bed"></i>Rooms</a>
        <a class="active" href="menu-orders.php" aria-current="page"><i class="fa-solid fa-utensils"></i>Menu / Orders</a>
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
      <header class="topbar"><label class="menu-toggle" for="admin-menu" aria-label="Toggle admin menu"><i class="fa-solid fa-bars"></i></label><span class="topbar-spacer"></span><?php require __DIR__ . "/includes/notification-widget.php"; ?>
        <div class="top-admin"><span class="admin-avatar"><i class="fa-solid fa-user-shield"></i></span><span><strong><?php echo htmlspecialchars($adminName, ENT_QUOTES, "UTF-8"); ?></strong><small>Administrator</small></span></div>
        <form class="admin-logout-form" method="post" action="../logout.php"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["profile_csrf_token"], ENT_QUOTES, "UTF-8"); ?>" /><button class="logout-link" type="submit"><i class="fa-solid fa-right-from-bracket"></i>Log out</button></form>
      </header>
      <main class="page-content">
        <div class="page-heading">
          <div>
            <h1>Food Menu &amp; Orders</h1>
            <p>Manage menu items and customer orders.</p>
          </div>
          <div class="heading-actions">
            <form class="search-box" role="search" data-table-search="menu-items-table">
              <button type="submit" aria-label="Search menu items"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
              <input type="search" name="search" placeholder="Search menu items..." aria-label="Search menu items">
            </form>
            <a href="add-menu-item.php" class="button-primary">
              <i class="fas fa-plus"></i>
              Add Menu Item
            </a>
          </div>
        </div>

        <?php if ($deleteMessage !== ""): ?>
          <div class="form-message <?php echo htmlspecialchars($deleteMessageType, ENT_QUOTES, 'UTF-8'); ?>">
            <?php echo htmlspecialchars($deleteMessage, ENT_QUOTES, 'UTF-8'); ?>
          </div>
        <?php endif; ?>

        <nav class="filter-row" aria-label="Filter menu items" data-category-filter-list="menu-items-table">
          <button type="button" class="filter-pill active" data-category-filter="all" aria-pressed="true">All</button>
          <?php foreach ($menuCategories as $category): ?>
            <button type="button" class="filter-pill" data-category-filter="<?= htmlspecialchars(strtolower($category), ENT_QUOTES, "UTF-8") ?>" aria-pressed="false">
              <?= htmlspecialchars($category, ENT_QUOTES, "UTF-8") ?>
            </button>
          <?php endforeach; ?>
        </nav>

        <div class="menu-layout">
          <section class="panel">
            <nav class="tab-row" aria-label="Menu sections"><a class="tab active" href="#menu-items">Menu Items</a></nav>
            <div class="table-wrap" id="menu-items">
              <table class="data-table" id="menu-items-table">
                <thead>
                  <tr>
                    <th>Image</th>
                    <th>Item</th>
                    <th>Category</th>
                    <th>Price (KSh)</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php while ($item = $menuItemsResult->fetch_assoc()): ?>

                    <tr data-search-row data-category="<?= htmlspecialchars(strtolower((string) $item["category"]), ENT_QUOTES, "UTF-8") ?>">
                      <td>
                        <div class="food-item-cell">
                          <img
                            src="../img/<?php echo htmlspecialchars(basename($item['image'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                            alt="<?php echo htmlspecialchars($item['food_name'], ENT_QUOTES, 'UTF-8'); ?>"
                            class="food-thumbnail">

                          <span>
                            <?php echo htmlspecialchars($item['food_name'], ENT_QUOTES, 'UTF-8'); ?>
                          </span>
                        </div>
                      </td>

                      <td>
                        <?php echo htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8'); ?>
                      </td>

                      <td>
                        KSh <?php echo number_format((float) $item['price'], 2); ?>
                      </td>

                      <td>
                        <?php if ((int) $item['is_available'] === 1): ?>
                          <span class="badge">Available</span>
                        <?php else: ?>
                          <span class="badge">Unavailable</span>
                        <?php endif; ?>
                      </td>

                      <td class="actions">
                        <a class="icon-button"
                          href="edit-menu-item.php?id=<?php echo (int) $item['id']; ?>"
                          title="Edit"
                          aria-label="Edit <?php echo htmlspecialchars($item['food_name'], ENT_QUOTES, 'UTF-8'); ?>">
                          <i class="fas fa-edit"></i>
                        </a>

                        <form
                          method="POST"
                          action="delete-menu-item.php"
                          onsubmit="return confirm('Archive this menu item? It will no longer be offered for new orders.');"
                          style="display: inline;">
                          <input
                            type="hidden"
                            name="id"
                            value="<?php echo (int) $item['id']; ?>">

                          <input
                            type="hidden"
                            name="action"
                            value="archive">

                          <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars(
                                      $_SESSION['menu_delete_csrf_token'],
                                      ENT_QUOTES,
                                      'UTF-8'
                                    ); ?>">

                          <button
                            type="submit"
                            class="icon-button danger-action"
                            title="Archive"
                            aria-label="Archive <?php echo htmlspecialchars($item['food_name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-box-archive"></i>
                          </button>
                        </form>
                      </td>
                    </tr>

                  <?php endwhile; ?>
                </tbody>
              </table>
            </div>
            <div class="panel-heading">
              <h2>Archived Items</h2>
            </div>
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Image</th>
                    <th>Item</th>
                    <th>Category</th>
                    <th>Price (KSh)</th>
                    <th>Availability before archive</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($archivedItemsResult->num_rows === 0): ?>
                    <tr>
                      <td colspan="6">No archived menu items.</td>
                    </tr>
                  <?php else: ?>
                    <?php while ($item = $archivedItemsResult->fetch_assoc()): ?>
                      <tr>
                        <td>
                          <img src="../img/<?php echo htmlspecialchars(basename($item["image"] ?? ""), ENT_QUOTES, "UTF-8"); ?>"
                            alt="" class="food-thumbnail">
                        </td>
                        <td><?php echo htmlspecialchars($item["food_name"], ENT_QUOTES, "UTF-8"); ?></td>
                        <td><?php echo htmlspecialchars($item["category"], ENT_QUOTES, "UTF-8"); ?></td>
                        <td>KSh <?php echo number_format((float) $item["price"], 2); ?></td>
                        <td><?php echo (int) $item["is_available"] === 1 ? "Available" : "Unavailable"; ?></td>
                        <td class="actions">
                          <form method="POST" action="delete-menu-item.php"
                            onsubmit="return confirm('Restore this menu item with its current details and availability?');">
                            <input type="hidden" name="id" value="<?php echo (int) $item["id"]; ?>">
                            <input type="hidden" name="action" value="restore">
                            <input type="hidden" name="csrf_token"
                              value="<?php echo htmlspecialchars($_SESSION["menu_delete_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
                            <button type="submit" class="icon-button"
                              title="Restore"
                              aria-label="Restore <?php echo htmlspecialchars($item["food_name"], ENT_QUOTES, "UTF-8"); ?>">
                              <i class="fas fa-rotate-left"></i>
                            </button>
                          </form>
                        </td>
                      </tr>
                    <?php endwhile; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </section>
          <section class="panel" id="orders">
            <div class="panel-heading">
              <h2>Recent Orders</h2><a href="orders.php">View all <i class="fa-solid fa-chevron-right"></i></a>
            </div>

            <div class="mini-orders">

              <?php if ($recentOrdersResult->num_rows > 0): ?>

                <?php while ($order = $recentOrdersResult->fetch_assoc()): ?>

                  <div class="mini-order">

                    <strong>
                      <i class="fa-solid fa-user"></i>
                      <?php
                      echo htmlspecialchars(
                        $order["fullname"] ?? "Unknown Customer",
                        ENT_QUOTES,
                        "UTF-8"
                      );
                      ?>
                    </strong>

                    <span>
                      <?php
                      $itemCount = (int) $order["total_items"];
                      echo $itemCount . ($itemCount === 1 ? " item" : " items");
                      ?>
                    </span>

                    <strong>
                      KSh <?php echo number_format((float) $order["total_amount"], 2); ?>
                    </strong>

                    <span class="badge">
                      <?php
                      echo htmlspecialchars(
                        ucfirst(str_replace("_", " ", $order["order_status"])),
                        ENT_QUOTES,
                        "UTF-8"
                      );
                      ?>
                    </span>

                    <small>
                      Payment:
                      <?php
                      echo htmlspecialchars(
                        ucfirst(str_replace("_", " ", $order["payment_status"])),
                        ENT_QUOTES,
                        "UTF-8"
                      );
                      ?>
                    </small>

                  </div>

                <?php endwhile; ?>

              <?php else: ?>

                <p>No food orders have been placed yet.</p>

              <?php endif; ?>

            </div>

          </section>
        </div>
      </main>
    </div>
  </div>
</body>

</html>