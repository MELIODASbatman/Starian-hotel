<?php

session_start();

// Load avatar helper
require_once __DIR__ . "/php/avatar_helpers.php";

// Check whether someone is logged in
$isLoggedIn = isset($_SESSION["user_id"]);

// Verify account status for logged-in customers
if (
  $isLoggedIn &&
  ($_SESSION["role"] ?? "") === "customer"
) {
  require_once __DIR__ . "/includes/customer-auth.php";
}

// Load avatar information
$avatarFilename = getAvatarFilename($_SESSION["avatar"] ?? null);

// Connect to database
require_once __DIR__ . "/php/db.php";

$categories = require __DIR__ . "/php/menu_categories.php";

$menuItems = [];

$sql = "SELECT id, food_name, description, category, price, image
        FROM food_menu
        WHERE is_available = 1 AND is_archived = 0
        ORDER BY id ASC";

$result = $conn->query($sql);

if (!$result) {
  error_log("Customer menu query error: " . $conn->error);
  http_response_code(500);
  exit("Unable to load the menu right now. Please try again later.");
}

if ($result) {
  while ($row = $result->fetch_assoc()) {
    $itemCategory = trim((string) ($row["category"] ?? ""));
    if (strcasecmp($itemCategory, "Main Dish") === 0) {
      $itemCategory = "Main Dishes";
      $row["category"] = $itemCategory;
    }

    $menuItems[] = $row;
    $hasCategory = false;
    foreach ($categories as $category) {
      if (strcasecmp(trim($category), $itemCategory) === 0) {
        $hasCategory = true;
        break;
      }
    }

    if ($itemCategory !== "" && !$hasCategory) {
      $categories[] = $itemCategory;
    }
  }
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta
    name="description"
    content="Explore fresh meals, breakfast favourites, salads and drinks at Starian Hotel." />
  <title>Menu | Starian Hotel</title>
  <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css" />
  <link rel="stylesheet" href="css/signup.css?v=9" />
  <link rel="stylesheet" href="css/menu.css?v=5" />
</head>

<body>
  <section class="navi">
    <img src="img/starianlogo.png" alt="Starian Hotel logo" />
    <h1>Starian <span>Hotel</span></h1>
    <button
      class="nav-toggle"
      type="button"
      aria-label="Open navigation menu"
      aria-expanded="false"
      aria-controls="main-navigation">
      <span></span>
      <span></span>
      <span></span>
    </button>
    <nav class="nav-links" id="main-navigation">
      <ul>
        <li><a href="index.php">Home</a></li>
        <li><a href="rooms.php">Rooms</a></li>
        <li><a href="menu.php">Menu</a></li>
        <li><a href="about.php">About</a></li>
        <li><a href="contact.php">Contact</a></li>

        <?php if ($isLoggedIn): ?>
          <li>
            <a href="dashboard.php" class="account-link">
              <img src="img/avatars/<?php echo htmlspecialchars($avatarFilename, ENT_QUOTES, "UTF-8"); ?>" alt="" class="nav-avatar" />
              <span><?php echo htmlspecialchars($_SESSION["fullname"] ?? "My Account"); ?></span>
            </a>
          </li>

        <?php else: ?>
          <li><a class="loginup" href="login.php">Login</a></li>
          <li><a class="signup" href="signup.php">Sign Up</a></li>
        <?php endif; ?>
      </ul>
    </nav>
  </section>

  <main>
    <section class="menu-hero">
      <div class="menu-hero-content">
        <p class="menu-eyebrow">FRESH FROM OUR KITCHEN</p>
        <h2>Our Menu</h2>
        <p>Delicious meals made with fresh ingredients.</p>
        <nav class="breadcrumbs" aria-label="Breadcrumb">
          <a href="index.php">Home</a>
          <span aria-hidden="true">&rsaquo;</span>
          <span aria-current="page">Menu</span>
        </nav>
      </div>
    </section>

    <section class="menu-content" aria-label="Hotel food and drinks">
      <p
        class="menu-selection-feedback"
        id="menu-selection-feedback"
        role="status"
        aria-live="polite"
        hidden></p>
      <nav class="category-nav" aria-label="Menu categories">
        <?php
        $categoryIds = [
          "Main Dishes" => "main-dishes",
          "Breakfast" => "breakfast",
          "Salads" => "salads",
          "Drinks" => "drinks"
        ];

        foreach ($categories as $index => $category):
          $categoryId = $categoryIds[$category] ?? "menu-category-" . $index;
          $categoryIds[$category] = $categoryId;
        ?>
          <a href="#<?php echo htmlspecialchars($categoryId, ENT_QUOTES, "UTF-8"); ?>">
            <?php echo htmlspecialchars($category, ENT_QUOTES, "UTF-8"); ?>
          </a>
        <?php endforeach; ?>
      </nav>

      <?php
      $categoryDescriptions = [
        "Main Dishes" => "FAVOURITES FROM THE KITCHEN",
        "Breakfast" => "A GREAT START TO YOUR DAY",
        "Salads" => "LIGHT, CRISP AND FRESH",
        "Drinks" => "REFRESH AND RECHARGE"
      ];

      foreach ($categories as $category):
        $categoryFoods = array_filter(
          $menuItems,
          function ($food) use ($category) {
            return strcasecmp(
              trim($food["category"]),
              trim($category)
            ) === 0;
          }
        );
      ?>


        <section
          class="food-category"
          id="<?php echo htmlspecialchars($categoryIds[$category], ENT_QUOTES, "UTF-8"); ?>">
          <div class="category-heading">
            <div>
              <p class="category-kicker">
                <?php echo htmlspecialchars($categoryDescriptions[$category] ?? "FROM OUR KITCHEN", ENT_QUOTES, "UTF-8"); ?>
              </p>

              <h2><?php echo htmlspecialchars($category, ENT_QUOTES, "UTF-8"); ?></h2>
            </div>

            <span>
              <?php echo count($categoryFoods); ?>
              <?php echo $category === "Drinks" ? "drinks" : "dishes"; ?>
            </span>
          </div>

          <div class="food-grid">

            <?php foreach ($categoryFoods as $food):
              $imageFilename = rawurldecode(basename((string) ($food["image"] ?? "")));
              $imagePath = "img/" . rawurlencode($imageFilename);
            ?>
              <article class="food-card">

                <img
                  src="<?php echo htmlspecialchars($imagePath, ENT_QUOTES, "UTF-8"); ?>"
                  alt="<?php echo htmlspecialchars($food["food_name"], ENT_QUOTES, "UTF-8"); ?>"
                  loading="lazy">

                <div class="food-info">

                  <h3
                    data-food-id="<?php echo (int) $food["id"]; ?>">
                    <?php echo htmlspecialchars($food["food_name"]); ?>
                  </h3>

                  <p>
                    <?php echo htmlspecialchars($food["description"]); ?>
                  </p>

                  <strong class="food-price">
                    KSh <?php echo number_format((float) $food["price"]); ?>
                  </strong>

                </div>

              </article>

            <?php endforeach; ?>

          </div>
        </section>

      <?php endforeach; ?>

    </section>
  </main>
  <button
    class="cart-button"
    id="open-cart"
    type="button"
    aria-label="Open cart, 0 items"
    aria-haspopup="dialog"
    aria-controls="cart-dialog">
    <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
    <span class="cart-count" id="cart-count" aria-hidden="true">0</span>
  </button>
  <p class="visually-hidden" id="cart-feedback" role="status" aria-live="polite"></p>

  <dialog class="cart-dialog" id="cart-dialog" aria-labelledby="cart-heading">
    <section class="cart-content">
      <header class="cart-header">
        <div>
          <p class="category-kicker">YOUR SELECTION</p>
          <h2 id="cart-heading">Shopping Cart</h2>
        </div>
        <button
          class="close-cart-button"
          id="close-cart"
          type="button"
          aria-label="Close shopping cart">
          <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
      </header>
      <p class="empty-order" id="empty-order">
        Your cart is empty. Choose a quantity and add a dish.
      </p>
      <ul
        class="order-items"
        id="order-items"
        aria-label="Cart items"></ul>
      <p class="order-total" id="order-total" hidden></p>
      <div class="cart-actions">
        <button class="clear-order-button" id="clear-order" type="button">
          Clear cart
        </button>
        <button class="close-cart-action" id="continue-shopping" type="button">
          Continue shopping
        </button>
      </div>
      <div class="payment-method-field">
        <label for="payment-method">Choose Payment Method</label>

        <select id="payment-method" name="payment_method" required>
          <option value="">Select payment method</option>
          <option value="mpesa">Pay Online (M-Pesa)</option>
          <option value="pay_at_hotel">Pay at Hotel</option>
        </select>
      </div>
      <button class="place-order-button" id="place-order" type="button" disabled>
        Place Order
      </button>
      <p
        class="order-status"
        id="order-status"
        role="status"
        aria-live="polite"></p>
    </section>
  </dialog>

  <!--footer-->
  <footer class="footer">
    <div class="footer-brand">
      <img src="img/starianlogo.png" alt="Starian Hotel logo" />

      <div>
        <h2>Starian <span>Hotel</span></h2>
        <p>Relax Dine Enjoy</p>
      </div>
    </div>

    <div class="footer-contact">
      <p>
        <i class="fa-solid fa-location-dot"></i>
        &nbsp; section 58 Road, Nakuru, Kenya
      </p>

      <p>
        <i class="fa-solid fa-phone"></i>
        &nbsp; +254 754 171 383
      </p>

      <p>
        <i class="fa-solid fa-envelope"></i>
        &nbsp; brianmagana048@gmail.com
      </p>
    </div>

    <div class="footer-social">
      <p>Follow Us</p>

      <a href="#" aria-label="Facebook">
        <i class="fa-brands fa-facebook-f"></i>
      </a>

      <a href="#" aria-label="Instagram">
        <i class="fa-brands fa-instagram"></i>
      </a>

      <a href="#" aria-label="Twitter">
        <i class="fa-brands fa-twitter"></i>
      </a>
    </div>
  </footer>
  <script src="javascript/navigation.js?v=1"></script>
  <script src="javascript/menu.js?v=8"></script>
</body>

</html>