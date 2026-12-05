<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta
    name="description"
    content="Starian Hotel chef kitchen stock." />
  <title>Kitchen Stock | Starian Hotel</title>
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
          <span class="account-avatar" aria-hidden="true">👨‍🍳</span>
          <span>Chef Daniel</span>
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
        <strong>Chef Daniel</strong>
        <span>Chef</span>
      </div>
      <nav class="side-nav" aria-label="Chef navigation">
        <a href="index.php">
          <i class="fa-solid fa-house"></i><span>Dashboard</span>
        </a>
        <a href="orders.php">
          <i class="fa-solid fa-utensils"></i><span>Orders</span>
        </a>
        <a class="active" href="stock.php" aria-current="page">
          <i class="fa-solid fa-cube"></i><span>Stock</span>
        </a>
        <a href="menu.php"><i class="fa-solid fa-bell-concierge"></i><span>Menu</span></a>
        <a href="messages.php"><i class="fa-solid fa-envelope"></i><span>Messages</span></a>
      </nav>
      <p class="sidebar-motto">Good Food<br />Great Stay<span>Better Moments</span></p>
    </aside>

    <main class="main-content stock-page">
      <div class="page-heading stock-heading">
        <i class="fa-solid fa-cube stock-heading-icon" aria-hidden="true"></i>
        <div>
          <h1>Kitchen Stock</h1>
          <p>Check and update stock</p>
        </div>
      </div>

      <section class="panel stock-page-panel" aria-label="Kitchen stock">
        <div class="table-scroll">
          <table class="stock-page-table">
            <thead>
              <tr>
                <th scope="col" colspan="2">Ingredient</th>
                <th scope="col">Quantity</th>
                <th scope="col">Status</th>
                <th scope="col">Action</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td class="stock-image-cell"><span class="stock-image" aria-hidden="true">🍗</span></td>
                <th scope="row">Chicken</th>
                <td>5 kg</td>
                <td><span class="status status-ok">OK</span></td>
                <td><button class="stock-update-button" type="button">Update</button></td>
              </tr>
              <tr>
                <td class="stock-image-cell"><span class="stock-image" aria-hidden="true">🥩</span></td>
                <th scope="row">Beef</th>
                <td>3 kg</td>
                <td><span class="status status-low">Low Stock</span></td>
                <td><button class="stock-update-button" type="button">Update</button></td>
              </tr>
              <tr>
                <td class="stock-image-cell"><span class="stock-image" aria-hidden="true">🍅</span></td>
                <th scope="row">Tomatoes</th>
                <td>8 kg</td>
                <td><span class="status status-ok">OK</span></td>
                <td><button class="stock-update-button" type="button">Update</button></td>
              </tr>
              <tr>
                <td class="stock-image-cell"><span class="stock-image" aria-hidden="true">🫗</span></td>
                <th scope="row">Cooking Oil</th>
                <td>1 L</td>
                <td><span class="status status-low">Low Stock</span></td>
                <td><button class="stock-update-button" type="button">Update</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </main>
  </div>
</body>

</html>