<?php

session_start();

header("Content-Type: application/json");

require_once __DIR__ . "/db.php";

// 1. Check whether the customer is logged in
if (!isset($_SESSION["user_id"])) {
  http_response_code(401);

  echo json_encode([
    "success" => false,
    "message" => "Please log in before placing your order.",
    "redirect" => "../login.php"
  ]);

  exit;
}

// 2. Check that the account belongs to a customer
if (($_SESSION["role"] ?? "") !== "customer") {
  http_response_code(403);

  echo json_encode([
    "success" => false,
    "message" => "You are not authorized to place food orders."
  ]);

  exit;
}

// 3. Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  http_response_code(405);

  echo json_encode([
    "success" => false,
    "message" => "Invalid request method."
  ]);

  exit;
}

// 4. Check the customer's current account status
$userId = (int) $_SESSION["user_id"];

$statusStatement = $conn->prepare(
  "SELECT status
     FROM users
     WHERE id = ? AND role = 'customer'
     LIMIT 1"
);

if (!$statusStatement) {
  error_log("Unable to prepare customer status check: " . $conn->error);

  http_response_code(500);

  echo json_encode([
    "success" => false,
    "message" => "Unable to verify your account right now."
  ]);

  exit;
}

if (!$statusStatement->bind_param("i", $userId)) {
  error_log("Unable to bind customer status check: " . $statusStatement->error);
  $statusStatement->close();

  http_response_code(500);

  echo json_encode([
    "success" => false,
    "message" => "Unable to verify your account right now."
  ]);

  exit;
}

if (!$statusStatement->execute()) {
  error_log("Unable to check customer status: " . $statusStatement->error);

  $statusStatement->close();

  http_response_code(500);

  echo json_encode([
    "success" => false,
    "message" => "Unable to verify your account right now."
  ]);

  exit;
}

$customer = $statusStatement->get_result()->fetch_assoc();

$statusStatement->close();

// Reject missing or inactive accounts
if (!$customer || $customer["status"] !== "active") {

  $_SESSION = [];

  if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
      session_name(),
      "",
      time() - 42000,
      $params["path"],
      $params["domain"],
      $params["secure"],
      $params["httponly"]
    );
  }

  session_destroy();

  http_response_code(403);

  echo json_encode([
    "success" => false,
    "message" => "Your account has been deactivated. Please contact the administrator.",
    "redirect" => "../login.php?account=inactive"
  ]);

  exit;
}

// 3. Read the JSON sent by JavaScript
$input = json_decode(file_get_contents("php://input"), true);

if (!is_array($input) || !isset($input["items"]) || !is_array($input["items"])) {
  http_response_code(400);

  echo json_encode([
    "success" => false,
    "message" => "Invalid order data."
  ]);

  exit;
}

$items = $input["items"];
// Get and validate the customer's payment method
$paymentMethod = $input["payment_method"] ?? "";

if (!in_array($paymentMethod, ["mpesa", "pay_at_hotel"], true)) {
  http_response_code(400);

  echo json_encode([
    "success" => false,
    "message" => "Please select a valid payment method."
  ]);

  exit;
}

// Set the initial payment status
$paymentStatus = ($paymentMethod === "mpesa")
  ? "pending"
  : "unpaid";

// 4. Check that the cart is not empty
if (empty($items)) {
  http_response_code(400);

  echo json_encode([
    "success" => false,
    "message" => "Your cart is empty."
  ]);

  exit;
}

// Limit the number of different food items in one order
if (count($items) > 16) {
  http_response_code(400);

  echo json_encode([
    "success" => false,
    "message" => "Your order contains too many different items."
  ]);

  exit;
}
$transactionStarted = false;

try {
  if (!$conn->begin_transaction()) {
    error_log("Unable to start food order transaction: " . $conn->error);
    throw new RuntimeException("Unable to start your order right now.");
  }

  $transactionStarted = true;

  $validatedItems = [];
  $seenFoodIds = [];
  $totalAmount = 0;

  // 5. Validate each food item using its database ID
  $foodStatement = $conn->prepare(
    "SELECT id, food_name, price
         FROM food_menu
         WHERE id = ? AND is_available = 1 AND is_archived = 0
         FOR UPDATE
    "
  );

  if (!$foodStatement) {
    error_log("Unable to prepare food availability check: " . $conn->error);
    throw new RuntimeException("We could not verify menu availability right now.");
  }

  foreach ($items as $item) {
    $foodId = filter_var(
      $item["food_id"] ?? null,
      FILTER_VALIDATE_INT
    );

    $quantity = filter_var(
      $item["quantity"] ?? null,
      FILTER_VALIDATE_INT
    );


    if (
      $foodId === false ||
      $foodId === null ||
      $foodId < 1 ||
      $quantity === false ||
      $quantity === null ||
      $quantity < 1 ||
      $quantity > 100
    ) {
      throw new Exception(
        "An item or quantity in your cart is invalid."
      );
    }

    if (isset($seenFoodIds[$foodId])) {
      throw new Exception("Your cart contains a duplicate food item.");
    }

    $seenFoodIds[$foodId] = true;

    if (
      !$foodStatement->bind_param("i", $foodId) ||
      !$foodStatement->execute()
    ) {
      error_log("Unable to check food availability: " . $foodStatement->error);
      throw new RuntimeException("We could not verify menu availability right now.");
    }

    $result = $foodStatement->get_result();
    $food = $result->fetch_assoc();

    if (!$food) {
      throw new Exception(
        "One of the selected items is unavailable."
      );
    }

    $priceInCents = (int) round((float) $food["price"] * 100);
    $subtotalInCents = $priceInCents * $quantity;

    if (
      $priceInCents <= 0 ||
      $subtotalInCents > 9999999999
    ) {
      throw new Exception(
        "The order total is outside the permitted range."
      );
    }

    $totalAmount += $subtotalInCents;

    $validatedItems[] = [
      "food_id" => (int) $food["id"],
      "quantity" => $quantity,
      "price" => $priceInCents / 100,
      "subtotal" => $subtotalInCents / 100
    ];
  }

  $foodStatement->close();

  if ($totalAmount <= 0 || $totalAmount > 9999999999) {
    throw new Exception("The order total is invalid.");
  }


  // 6. Save the main order
  $userId = (int) $_SESSION["user_id"];
  $totalAmount = $totalAmount / 100;

  $orderStatus = "pending";

  $orderStatement = $conn->prepare(
    "INSERT INTO food_orders
    (
        user_id,
        total_amount,
        order_status,
        payment_status,
        payment_method
    )
    VALUES (?, ?, ?, ?, ?)"
  );

  if (!$orderStatement) {
    error_log("Unable to prepare food order insert: " . $conn->error);
    throw new RuntimeException("Unable to save your order right now.");
  }

  if (
    !$orderStatement->bind_param(
      "idsss",
      $userId,
      $totalAmount,
      $orderStatus,
      $paymentStatus,
      $paymentMethod
    ) ||
    !$orderStatement->execute()
  ) {
    error_log("Unable to save food order: " . $orderStatement->error);
    $orderStatement->close();

    throw new RuntimeException("Unable to save your order right now.");
  }

  $orderId = $conn->insert_id;

  $orderStatement->close();


  // 7. Save each food item in the order
  $itemStatement = $conn->prepare(
    "INSERT INTO food_order_items
         (order_id, food_id, quantity, price, subtotal)
         VALUES (?, ?, ?, ?, ?)"
  );

  if (!$itemStatement) {
    error_log("Unable to prepare food order item insert: " . $conn->error);
    throw new RuntimeException("Unable to save your order items right now.");
  }

  foreach ($validatedItems as $item) {
    $foodId = $item["food_id"];
    $quantity = $item["quantity"];
    $price = $item["price"];
    $subtotal = $item["subtotal"];

    if (
      !$itemStatement->bind_param(
        "iiidd",
        $orderId,
        $foodId,
        $quantity,
        $price,
        $subtotal
      ) ||
      !$itemStatement->execute()
    ) {
      error_log("Unable to save food order item: " . $itemStatement->error);
      $itemStatement->close();

      throw new RuntimeException("Unable to save your order items right now.");
    }
  }

  $itemStatement->close();

  // 8. Commit the transaction
  if (!$conn->commit()) {
    error_log("Unable to commit food order transaction: " . $conn->error);
    throw new RuntimeException("Unable to complete your order right now.");
  }

  $transactionStarted = false;

  require_once __DIR__ . "/send-email.php";
  $customerEmailSent = sendFoodOrderStatusEmail($conn, $orderId, "pending");

  echo json_encode([
    "success" => true,
    "message" => $customerEmailSent
      ? "Your food order has been placed successfully!"
      : "Your order was placed, but we could not send the status email. Please check your email address or contact the hotel.",
    "status_email_sent" => $customerEmailSent,
    "order_id" => $orderId,
    "total_amount" => $totalAmount
  ]);
} catch (Throwable $error) {
  if ($transactionStarted) {
    if (!$conn->rollback()) {
      error_log("Food order rollback failed: " . $conn->error);
    }

    $transactionStarted = false;
  }

  error_log("Food order error: " . $error->getMessage());

  http_response_code($error instanceof RuntimeException ? 500 : 400);

  echo json_encode([
    "success" => false,
    "message" => $error instanceof Exception
      ? $error->getMessage()
      : "We could not place your order. Please try again."
  ]);
}

$conn->close();
