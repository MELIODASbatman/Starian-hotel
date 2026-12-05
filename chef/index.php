<?php
require_once __DIR__ . "/includes/auth.php";
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta
    name="description"
    content="Starian Hotel chef dashboard for kitchen orders and stock." />
  <title>Chef Dashboard | Starian Hotel</title>
  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <link rel="stylesheet" href="css/chef.css?v=20261205-secure-logout" />
</head>

<body>
  <div class="dashboard">
    <input class="menu-checkbox" type="checkbox" id="chef-menu" />

    <header class="topbar">
      <a class="brand" href="index.php" aria-label="Starian Hotel home">
        <img src="../img/starianlogo.png" alt="" />
        <span>Starian <strong>Hotel</strong></span>
      </a>
      <label class="menu-toggle" for="chef-menu" aria-label="Toggle navigation">
        <i class="fa-solid fa-bars"></i>
      </label>
      <div class="topbar-actions">
        <?php require __DIR__ . "/includes/notification-widget.php"; ?>
        <button class="account-button" type="button">
          <span class="account-avatar"><i class="fa-solid fa-user"></i></span>
          <span><?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?></span>
          <i class="fa-solid fa-chevron-down account-chevron"></i>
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
        <strong><?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?></strong>
        <span>Chef</span>
      </div>
      <nav class="side-nav" aria-label="Chef navigation">
        <a class="active" href="index.html" aria-current="page">
          <i class="fa-solid fa-house"></i><span>Dashboard</span>
        </a>
        <a href="orders.php"><i class="fa-solid fa-utensils"></i><span>Orders</span></a>
        <a href="stock.php"><i class="fa-solid fa-cube"></i><span>Stock</span></a>
        <a href="menu.php"><i class="fa-solid fa-bell-concierge"></i><span>Menu</span></a>
        <a href="messages.php"><i class="fa-solid fa-envelope"></i><span>Messages</span></a>
      </nav>
      <p class="sidebar-motto">Good Food<br />Great Stay<span>Better Moments</span></p>
    </aside>

    <main class="main-content">
      <div class="page-heading">
        <h1>Chef Dashboard</h1>
        <p>Manage kitchen orders and stock</p>
      </div>

      <section class="summary-grid" aria-label="Kitchen overview">
        <article class="summary-card">
          <span class="summary-icon orders-icon"><i class="fa-solid fa-utensils"></i></span>
          <div>
            <h2>New Orders</h2><strong>3</strong>
          </div>
        </article>
        <article class="summary-card">
          <span class="summary-icon preparing-icon" aria-hidden="true">👨‍🍳</span>
          <div>
            <h2>Preparing</h2><strong>2</strong>
          </div>
        </article>
        <article class="summary-card">
          <span class="summary-icon ready-icon"><i class="fa-solid fa-check"></i></span>
          <div>
            <h2>Ready</h2><strong>1</strong>
          </div>
        </article>
        <article class="summary-card">
          <span class="summary-icon low-stock-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
          <div>
            <h2>Low Stock</h2><strong>2</strong>
          </div>
        </article>
      </section>

      <div class="data-grid">
        <section class="panel orders-panel" id="orders">
          <h2 class="panel-heading">
            <i class="fa-solid fa-utensils"></i> Today’s Kitchen Orders
          </h2>
          <div class="table-scroll">
            <table class="orders-table">
              <thead>
                <tr>
                  <th scope="col">Order #</th>
                  <th scope="col">Room</th>
                  <th scope="col">Food Item</th>
                  <th scope="col">Qty</th>
                  <th scope="col">Status</th>
                  <th scope="col">Action</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <th scope="row">#1001</th>
                  <td>204</td>
                  <td>Grilled Chicken</td>
                  <td>2</td>
                  <td><span class="status status-new">New</span></td>
                  <td><button class="action-button" type="button">Start</button></td>
                </tr>
                <tr>
                  <th scope="row">#1002</th>
                  <td>105</td>
                  <td>Beef Burger</td>
                  <td>1</td>
                  <td><span class="status status-preparing">Preparing</span></td>
                  <td><button class="action-button" type="button">Update</button></td>
                </tr>
                <tr>
                  <th scope="row">#1003</th>
                  <td>301</td>
                  <td>Vegetable Pasta</td>
                  <td>2</td>
                  <td><span class="status status-preparing">Preparing</span></td>
                  <td><button class="action-button" type="button">Update</button></td>
                </tr>
                <tr>
                  <th scope="row">#1004</th>
                  <td>202</td>
                  <td>Chicken Caesar Salad</td>
                  <td>1</td>
                  <td><span class="status status-ready">Ready</span></td>
                  <td><button class="action-button" type="button">Done</button></td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <section class="panel stock-panel" id="stock">
          <h2 class="panel-heading">
            <i class="fa-solid fa-cube"></i> Kitchen Stock
          </h2>
          <div class="table-scroll">
            <table class="stock-table">
              <thead>
                <tr>
                  <th scope="col" colspan="2">Ingredient</th>
                  <th scope="col">Quantity</th>
                  <th scope="col">Status</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td class="ingredient-icon" aria-hidden="true">🍗</td>
                  <td>Chicken</td>
                  <td>5 kg</td>
                  <td><span class="status status-ok">OK</span></td>
                </tr>
                <tr>
                  <td class="ingredient-icon" aria-hidden="true">🥩</td>
                  <td>Beef</td>
                  <td>3 kg</td>
                  <td><span class="status status-low">Low Stock</span></td>
                </tr>
                <tr>
                  <td class="ingredient-icon" aria-hidden="true">🍅</td>
                  <td>Tomatoes</td>
                  <td>8 kg</td>
                  <td><span class="status status-ok">OK</span></td>
                </tr>
                <tr>
                  <td class="ingredient-icon" aria-hidden="true">🫗</td>
                  <td>Cooking Oil</td>
                  <td>1 L</td>
                  <td><span class="status status-low">Low Stock</span></td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </main>
  </div>
</body>

</html>