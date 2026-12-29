<?php
require_once __DIR__ . "/includes/auth.php";

$categories = require __DIR__ . "/../php/menu_categories.php";

$menuItems = [];
$archivedItems = [];
$menuStatusMessages = [
  "archived" => "Food item archived successfully.",
  "restored" => "Food item restored successfully.",
  "unchanged" => "The food item was already in that archive state.",
  "invalid" => "Invalid food item request.",
  "error" => "Unable to update the food item. Please try again."
];
$menuStatusInput = $_GET["menu_status"] ?? "";
$menuStatus = is_string($menuStatusInput) ? $menuStatusInput : "";

if (empty($_SESSION["chef_csrf_token"])) {
  $_SESSION["chef_csrf_token"] = bin2hex(random_bytes(32));
}

$menuQuery = $conn->query("
  SELECT id, food_name, description, category, price, image, is_available, is_archived
  FROM food_menu
  ORDER BY id ASC
");

if (!$menuQuery) {
  error_log("Chef menu query error: " . $conn->error);
  http_response_code(500);
  exit("Unable to load the food menu right now.");
}

while ($item = $menuQuery->fetch_assoc()) {
  $itemCategory = trim((string) ($item["category"] ?? ""));
  if (strcasecmp($itemCategory, "Main Dish") === 0) {
    $itemCategory = "Main Dishes";
  }

  foreach ($categories as $category) {
    if (strcasecmp($category, $itemCategory) === 0) {
      $itemCategory = $category;
      break;
    }
  }

  $item["category"] = $itemCategory;
  if ((int) $item["is_archived"] === 1) {
    $archivedItems[] = $item;
    continue;
  }

  $menuItems[] = $item;

  if ($itemCategory !== "" && !in_array($itemCategory, $categories, true)) {
    $categoryExists = false;
    foreach ($categories as $category) {
      if (strcasecmp($category, $itemCategory) === 0) {
        $categoryExists = true;
        break;
      }
    }

    if (!$categoryExists) {
      $categories[] = $itemCategory;
    }
  }
}

$categoryIds = [
  "Main Dishes" => "main-dishes",
  "Breakfast" => "breakfast",
  "Salads" => "salads",
  "Drinks" => "drinks"
];

foreach ($categories as $index => $category) {
  if (!isset($categoryIds[$category])) {
    $categoryIds[$category] = "menu-category-" . $index;
  }
}
?>


<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta
    name="description"
    content="Starian Hotel chef food menu management." />
  <title>Food Menu | Starian Hotel</title>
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
          <span><?php echo htmlspecialchars($chefName, ENT_QUOTES, "UTF-8"); ?></span>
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
        <a href="index.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
        <a href="orders.php"><i class="fa-solid fa-utensils"></i><span>Orders</span></a>
        <a href="stock.php"><i class="fa-solid fa-cube"></i><span>Stock</span></a>
        <a class="active" href="menu.php" aria-current="page">
          <i class="fa-solid fa-bell-concierge"></i><span>Menu</span>
        </a>
        <a href="messages.php"><i class="fa-solid fa-envelope"></i><span>Messages</span></a>
      </nav>
      <p class="sidebar-motto">Good Food<br />Great Stay<span>Better Moments</span></p>
    </aside>

    <main class="main-content chef-menu-page">
      <?php if (isset($_GET["success"])): ?>

        <?php if ($_GET["success"] === "added"): ?>

          <div class="success-message" role="status" aria-live="polite">
            <i class="fa-solid fa-circle-check"></i>
            <span>Food item added successfully!</span>
          </div>

        <?php elseif ($_GET["success"] === "updated"): ?>

          <div class="success-message" role="status" aria-live="polite">
            <i class="fa-solid fa-circle-check"></i>
            <span>Food item updated successfully!</span>
          </div>

        <?php endif; ?>

      <?php endif; ?>

      <?php if (isset($menuStatusMessages[$menuStatus])): ?>
        <div class="<?php echo in_array($menuStatus, ["archived", "restored"], true) ? "success-message" : "error-message"; ?>"
          role="status" aria-live="polite">
          <?php echo htmlspecialchars($menuStatusMessages[$menuStatus], ENT_QUOTES, "UTF-8"); ?>
        </div>
      <?php endif; ?>

      <div class="chef-menu-heading">
        <div class="chef-menu-title">
          <i class="fa-solid fa-bell-concierge" aria-hidden="true"></i>
          <div>
            <h1>Food Menu</h1>
            <p>Manage hotel menu</p>
          </div>
        </div>
        <a class="add-food-button" href="add-food.php">
          <i class="fa-solid fa-plus" aria-hidden="true"></i> Add New Food
        </a>
      </div>

      <nav class="food-category-nav" aria-label="Food menu categories">
        <?php foreach ($categories as $category): ?>
          <a href="#<?php echo htmlspecialchars($categoryIds[$category], ENT_QUOTES, "UTF-8"); ?>">
            <?php echo htmlspecialchars($category, ENT_QUOTES, "UTF-8"); ?>
          </a>
        <?php endforeach; ?>
      </nav>

      <?php foreach ($categories as $category):
        $categoryFoods = array_filter($menuItems, function ($item) use ($category) {
          return strcasecmp(trim($item["category"]), trim($category)) === 0;
        });
        $categoryId = $categoryIds[$category];
        $headingId = $categoryId . "-heading";
      ?>
        <section class="chef-menu-category" id="<?php echo htmlspecialchars($categoryId, ENT_QUOTES, "UTF-8"); ?>" aria-labelledby="<?php echo htmlspecialchars($headingId, ENT_QUOTES, "UTF-8"); ?>">
          <div class="food-category-heading">
            <h2 id="<?php echo htmlspecialchars($headingId, ENT_QUOTES, "UTF-8"); ?>"><?php echo htmlspecialchars($category, ENT_QUOTES, "UTF-8"); ?></h2>
            <span><?php echo count($categoryFoods); ?> <?php echo strcasecmp($category, "Drinks") === 0 ? "drinks" : "dishes"; ?></span>
          </div>
          <div class="food-menu-grid">
            <?php foreach ($categoryFoods as $item):
              $imageFilename = rawurldecode(basename((string) ($item["image"] ?? "")));
              $imagePath = "../img/" . rawurlencode($imageFilename);
              $foodName = (string) ($item["food_name"] ?? "");
              $isAvailable = (int) $item["is_available"] === 1;
            ?>
              <article class="chef-food-card">
                <img
                  src="<?php echo htmlspecialchars($imagePath, ENT_QUOTES, "UTF-8"); ?>"
                  alt="<?php echo htmlspecialchars($foodName, ENT_QUOTES, "UTF-8"); ?>" />
                <div class="chef-food-info">
                  <h2><?php echo htmlspecialchars($foodName, ENT_QUOTES, "UTF-8"); ?></h2>
                  <p><?php echo htmlspecialchars((string) ($item["description"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                  <strong class="chef-food-price">KSh <?php echo number_format((float) $item["price"]); ?></strong>
                  <span class="food-availability<?php echo $isAvailable ? "" : " food-availability-unavailable"; ?>">
                    <?php echo $isAvailable ? "Available" : "Unavailable"; ?>
                  </span>
                  <div class="food-card-actions">
                    <a class="edit-food-button"
                      href="edit-food.php?id=<?php echo (int) $item['id']; ?>"
                      aria-label="Edit <?php echo htmlspecialchars($foodName, ENT_QUOTES, "UTF-8"); ?>">

                      <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit

                    </a>
                    <form method="post" action="archive-food.php"
                      onsubmit="return confirm('Archive this food item? It will no longer be offered for new orders.');">
                      <input type="hidden" name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION["chef_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
                      <input type="hidden" name="food_id" value="<?php echo (int) $item["id"]; ?>">
                      <input type="hidden" name="action" value="archive">
                      <button class="delete-food-button" type="submit"
                        aria-label="Archive <?php echo htmlspecialchars($foodName, ENT_QUOTES, "UTF-8"); ?>">
                        <i class="fa-solid fa-box-archive" aria-hidden="true"></i> Archive
                      </button>
                    </form>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>

      <section class="chef-menu-category" id="archived-items" aria-labelledby="archived-items-heading">
        <div class="food-category-heading">
          <h2 id="archived-items-heading">Archived Items</h2>
          <span><?php echo count($archivedItems); ?> items</span>
        </div>
        <?php if ($archivedItems === []): ?>
          <p>No archived food items.</p>
        <?php else: ?>
          <div class="food-menu-grid">
            <?php foreach ($archivedItems as $item):
              $imageFilename = rawurldecode(basename((string) ($item["image"] ?? "")));
              $imagePath = "../img/" . rawurlencode($imageFilename);
              $foodName = (string) ($item["food_name"] ?? "");
            ?>
              <article class="chef-food-card">
                <img src="<?php echo htmlspecialchars($imagePath, ENT_QUOTES, "UTF-8"); ?>"
                  alt="<?php echo htmlspecialchars($foodName, ENT_QUOTES, "UTF-8"); ?>">
                <div class="chef-food-info">
                  <h2><?php echo htmlspecialchars($foodName, ENT_QUOTES, "UTF-8"); ?></h2>
                  <p><?php echo htmlspecialchars((string) ($item["description"] ?? ""), ENT_QUOTES, "UTF-8"); ?></p>
                  <strong class="chef-food-price">KSh <?php echo number_format((float) $item["price"]); ?></strong>
                  <span class="food-availability food-availability-unavailable">
                    Archived · <?php echo (int) $item["is_available"] === 1 ? "Available before archive" : "Unavailable before archive"; ?>
                  </span>
                  <div class="food-card-actions">
                    <form method="post" action="archive-food.php"
                      onsubmit="return confirm('Restore this food item with its current details and availability?');">
                      <input type="hidden" name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION["chef_csrf_token"], ENT_QUOTES, "UTF-8"); ?>">
                      <input type="hidden" name="food_id" value="<?php echo (int) $item["id"]; ?>">
                      <input type="hidden" name="action" value="restore">
                      <button class="edit-food-button" type="submit"
                        aria-label="Restore <?php echo htmlspecialchars($foodName, ENT_QUOTES, "UTF-8"); ?>">
                        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Restore
                      </button>
                    </form>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    </main>
  </div>
  <script>
    document.querySelectorAll(".success-message").forEach((message) => {
      window.setTimeout(() => {
        message.classList.add("success-message-dismissed");
        window.setTimeout(() => message.remove(), 350);
      }, 5000);
    });
  </script>
</body>

</html>