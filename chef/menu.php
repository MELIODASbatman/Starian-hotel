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
    content="Sunrise Hotel chef food menu management." />
  <title>Food Menu | Sunrise Hotel</title>
  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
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
        <a href="index.html"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
        <a href="orders.html"><i class="fa-solid fa-utensils"></i><span>Orders</span></a>
        <a href="stock.html"><i class="fa-solid fa-cube"></i><span>Stock</span></a>
        <a class="active" href="menu.html" aria-current="page">
          <i class="fa-solid fa-bell-concierge"></i><span>Menu</span>
        </a>
        <a href="#settings"><i class="fa-solid fa-gear"></i><span>Settings</span></a>
      </nav>
      <p class="sidebar-motto">Good Food<br />Great Stay<span>Better Moments</span></p>
    </aside>

    <main class="main-content chef-menu-page">
      <div class="chef-menu-heading">
        <div class="chef-menu-title">
          <i class="fa-solid fa-bell-concierge" aria-hidden="true"></i>
          <div>
            <h1>Food Menu</h1>
            <p>Manage hotel menu</p>
          </div>
        </div>
        <button class="add-food-button" type="button">
          <i class="fa-solid fa-plus" aria-hidden="true"></i> Add New Food
        </button>
      </div>

      <nav class="food-category-nav" aria-label="Food menu categories">
        <a href="#main-dishes">Main Dishes</a>
        <a href="#breakfast">Breakfast</a>
        <a href="#salads">Salads</a>
        <a href="#drinks">Drinks</a>
      </nav>

      <section class="chef-menu-category" id="main-dishes" aria-labelledby="main-dishes-heading">
        <div class="food-category-heading">
          <h2 id="main-dishes-heading">Main Dishes</h2><span>6 dishes</span>
        </div>
        <div class="food-menu-grid">
          <article class="chef-food-card">
            <img src="../img/grilled chicken.jpg" alt="Grilled chicken with sides" />
            <div class="chef-food-info">
              <h2>Grilled Chicken</h2>
              <p>Tender chicken served with fries and fresh salad.</p>
              <strong class="chef-food-price">KSh 450</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Grilled Chicken">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Grilled Chicken">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/burger.jpg" alt="Beef burger" />
            <div class="chef-food-info">
              <h2>Beef Burger</h2>
              <p>Juicy beef patty with vegetables and special sauce.</p>
              <strong class="chef-food-price">KSh 400</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Beef Burger">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Beef Burger">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/pasta.jpg" alt="Vegetable pasta" />
            <div class="chef-food-info">
              <h2>Vegetable Pasta</h2>
              <p>Pasta prepared with fresh vegetables and herbs.</p>
              <strong class="chef-food-price">KSh 350</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Vegetable Pasta">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Vegetable Pasta">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/fish.jpg" alt="Fish meal with chips" />
            <div class="chef-food-info">
              <h2>Fish and Chips</h2>
              <p>Crispy fish served with golden fries and lemon.</p>
              <strong class="chef-food-price">KSh 450</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Fish and Chips">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Fish and Chips">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/vegetable pizza.jpg" alt="Vegetable pizza" />
            <div class="chef-food-info">
              <h2>Vegetable Pizza</h2>
              <p>Pizza topped with fresh vegetables.</p>
              <strong class="chef-food-price">KSh 700</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Vegetable Pizza">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Vegetable Pizza">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/Chicken Curry and Rice.jpg" alt="Chicken curry and rice" />
            <div class="chef-food-info">
              <h2>Chicken Curry and Rice</h2>
              <p>Chicken curry served with rice.</p>
              <strong class="chef-food-price">KSh 450</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Chicken Curry and Rice">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Chicken Curry and Rice">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
        </div>
      </section>

      <section class="chef-menu-category" id="breakfast" aria-labelledby="breakfast-heading">
        <div class="food-category-heading">
          <h2 id="breakfast-heading">Breakfast</h2><span>4 dishes</span>
        </div>
        <div class="food-menu-grid">
          <article class="chef-food-card">
            <img src="../img/Full Breakfast.jpg" alt="Full breakfast" />
            <div class="chef-food-info">
              <h2>Full Breakfast</h2>
              <p>A hearty breakfast served with a selection of morning favourites.</p>
              <strong class="chef-food-price">KSh 650</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Full Breakfast">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Full Breakfast">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/Eggs on Toast.jpg" alt="Eggs on toast" />
            <div class="chef-food-info">
              <h2>Eggs on Toast</h2>
              <p>Freshly prepared eggs served on toasted bread.</p>
              <strong class="chef-food-price">KSh 350</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Eggs on Toast">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Eggs on Toast">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/Buttermilk Pancakes.jpg" alt="Buttermilk pancakes" />
            <div class="chef-food-info">
              <h2>Buttermilk Pancakes</h2>
              <p>Fluffy buttermilk pancakes served for a delicious breakfast.</p>
              <strong class="chef-food-price">KSh 400</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Buttermilk Pancakes">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Buttermilk Pancakes">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/Granola and Fruit Bowl.jpg" alt="Granola and fruit bowl" />
            <div class="chef-food-info">
              <h2>Granola and Fruit Bowl</h2>
              <p>A refreshing bowl of granola and fresh fruit.</p>
              <strong class="chef-food-price">KSh 450</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Granola and Fruit Bowl">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Granola and Fruit Bowl">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
        </div>
      </section>

      <section class="chef-menu-category" id="salads" aria-labelledby="salads-heading">
        <div class="food-category-heading">
          <h2 id="salads-heading">Salads</h2><span>3 dishes</span>
        </div>
        <div class="food-menu-grid">
          <article class="chef-food-card">
            <img src="../img/chicken Caesar salad.jpg" alt="Chicken Caesar salad" />
            <div class="chef-food-info">
              <h2>Chicken Caesar Salad</h2>
              <p>Fresh lettuce, chicken, croutons and dressing.</p>
              <strong class="chef-food-price">KSh 350</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Chicken Caesar Salad">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Chicken Caesar Salad">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/Avocado and Tomato Salad.jpg" alt="Avocado and tomato salad" />
            <div class="chef-food-info">
              <h2>Avocado and Tomato Salad</h2>
              <p>Fresh avocado and tomato salad.</p>
              <strong class="chef-food-price">KSh 350</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Avocado and Tomato Salad">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Avocado and Tomato Salad">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/Garden Salad.jpg" alt="Garden salad" />
            <div class="chef-food-info">
              <h2>Garden Salad</h2>
              <p>A crisp garden salad made with fresh vegetables.</p>
              <strong class="chef-food-price">KSh 300</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Garden Salad">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Garden Salad">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
        </div>
      </section>

      <section class="chef-menu-category" id="drinks" aria-labelledby="drinks-heading">
        <div class="food-category-heading">
          <h2 id="drinks-heading">Drinks</h2><span>3 drinks</span>
        </div>
        <div class="food-menu-grid">
          <article class="chef-food-card">
            <img src="../img/Fresh Fruit Juice.jpg" alt="Fresh fruit juice" />
            <div class="chef-food-info">
              <h2>Fresh Fruit Juice</h2>
              <p>Freshly prepared fruit juice.</p>
              <strong class="chef-food-price">KSh 250</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Fresh Fruit Juice">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Fresh Fruit Juice">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/House Coffee.jpg" alt="House coffee" />
            <div class="chef-food-info">
              <h2>House Coffee</h2>
              <p>Freshly brewed house coffee.</p>
              <strong class="chef-food-price">KSh 200</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit House Coffee">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete House Coffee">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
          <article class="chef-food-card">
            <img src="../img/Iced Lemon Mint.jpg" alt="Iced lemon mint" />
            <div class="chef-food-info">
              <h2>Iced Lemon Mint</h2>
              <p>A chilled lemon and mint refreshment.</p>
              <strong class="chef-food-price">KSh 250</strong>
              <span class="food-availability">Available</span>
              <div class="food-card-actions">
                <button class="edit-food-button" type="button" aria-label="Edit Iced Lemon Mint">
                  <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit
                </button>
                <button class="delete-food-button" type="button" aria-label="Delete Iced Lemon Mint">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </article>
        </div>
      </section>
    </main>
  </div>
</body>

</html>