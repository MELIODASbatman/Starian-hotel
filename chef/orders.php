<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta
      name="description"
      content="Sunrise Hotel chef kitchen orders."
    />
    <title>Kitchen Orders | Sunrise Hotel</title>
    <link
      rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    />
    <link rel="stylesheet" href="css/chef.css" />
  </head>
  <body>
    <div class="dashboard">
      <input class="menu-checkbox" type="checkbox" id="chef-menu" />

      <header class="topbar">
        <a class="brand" href="index.html" aria-label="Sunrise Hotel home">
          <img src="../img/starianlogo.png" alt="" />
          <span>Sunrise <strong>Hotel</strong></span>
        </a>
        <label class="menu-toggle" for="chef-menu" aria-label="Toggle navigation">
          <i class="fa-solid fa-bars"></i>
        </label>
        <div class="topbar-actions">
          <button class="notification-button" type="button" aria-label="2 notifications">
            <i class="fa-solid fa-bell"></i><span>2</span>
          </button>
          <button class="account-button" type="button">
            <span class="account-avatar" aria-hidden="true">👨‍🍳</span>
            <span>Chef Daniel</span>
            <i class="fa-solid fa-chevron-down account-chevron"></i>
          </button>
          <a class="logout-button" href="../logout.php">
            <i class="fa-solid fa-right-from-bracket"></i> Logout
          </a>
        </div>
      </header>

      <aside class="sidebar">
        <div class="chef-profile">
          <span class="chef-avatar" aria-hidden="true">👨‍🍳</span>
          <strong>Chef Daniel</strong>
          <span>Chef</span>
        </div>
        <nav class="side-nav" aria-label="Chef navigation">
          <a href="index.html">
            <i class="fa-solid fa-house"></i><span>Dashboard</span>
          </a>
          <a class="active" href="orders.html" aria-current="page">
            <i class="fa-solid fa-utensils"></i><span>Orders</span>
          </a>
          <a href="stock.html"><i class="fa-solid fa-cube"></i><span>Stock</span></a>
          <a href="menu.html"><i class="fa-solid fa-bell-concierge"></i><span>Menu</span></a>
          <a href="#settings"><i class="fa-solid fa-gear"></i><span>Settings</span></a>
        </nav>
        <p class="sidebar-motto">Good Food<br />Great Stay<span>Better Moments</span></p>
      </aside>

      <main class="main-content orders-page">
        <div class="page-heading orders-heading">
          <i class="fa-solid fa-bell-concierge orders-heading-icon" aria-hidden="true"></i>
          <div>
            <h1>Kitchen Orders</h1>
            <p>Manage food orders</p>
          </div>
        </div>

        <section class="summary-grid orders-summary-grid" aria-label="Order overview">
          <article class="summary-card">
            <span class="summary-icon new-order-icon"><i class="fa-solid fa-bell-concierge"></i></span>
            <div><h2>New Orders</h2><strong>2</strong></div>
          </article>
          <article class="summary-card">
            <span class="summary-icon preparing-order-icon"><i class="fa-solid fa-fire"></i></span>
            <div><h2>Preparing</h2><strong>1</strong></div>
          </article>
          <article class="summary-card">
            <span class="summary-icon ready-icon"><i class="fa-solid fa-check"></i></span>
            <div><h2>Ready</h2><strong>1</strong></div>
          </article>
        </section>

        <section class="panel kitchen-orders-panel" aria-label="Kitchen orders">
          <div class="table-scroll">
            <table class="kitchen-orders-table">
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
                  <td><span class="status status-ready">Ready</span></td>
                  <td><button class="action-button done-button" type="button">Done</button></td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </main>
    </div>
  </body>
</html>
