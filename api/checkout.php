<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db_connect.php';

require_once __DIR__ . '/../vendor/autoload.php'; // Include Stripe PHP library
\Stripe\Stripe::setApiKey('sk_test_your_secret_key'); // Replace with your Stripe secret key

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["message" => "Please log in to checkout."]);
    exit();
}

$user_id = $_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["message" => "Method not allowed."]);
    exit();
}

$name = filter_var($input['name'] ?? '', FILTER_SANITIZE_STRING);
$phone = filter_var($input['phone'] ?? '', FILTER_SANITIZE_STRING);
$email = filter_var($input['email'] ?? '', FILTER_SANITIZE_EMAIL);
$address = filter_var($input['address'] ?? '', FILTER_SANITIZE_STRING);
$notes = filter_var($input['notes'] ?? '', FILTER_SANITIZE_STRING);
$payment_method = filter_var($input['payment_method'] ?? '', FILTER_SANITIZE_STRING);
$total = filter_var($input['total'] ?? 0, FILTER_VALIDATE_FLOAT);
$cart_items = $input['cart_items'] ?? [];

if (empty($name) || empty($phone) || empty($email) || empty($address) || empty($payment_method) || $total <= 0 || empty($cart_items)) {
    http_response_code(400);
    echo json_encode(["message" => "Invalid checkout data."]);
    exit();
}

if (!preg_match("/^\+265[0-9]{9}$/", $phone)) {
    http_response_code(400);
    echo json_encode(["message" => "Invalid phone number format. Use +265 followed by 9 digits."]);
    exit();
}

try {
    $conn->begin_transaction();

    // Insert order
    $stmt = $conn->prepare("
        INSERT INTO orders (user_id, total, name, phone, email, address, notes, payment_method)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if ($stmt === false) {
        throw new Exception("Failed to prepare statement: " . $conn->error);
    }
    $stmt->bind_param("idssssss", $user_id, $total, $name, $phone, $email, $address, $notes, $payment_method);
    $stmt->execute();
    $order_id = $conn->insert_id;
    $stmt->close();

    // Insert order items
    foreach ($cart_items as $item) {
        $product_id = filter_var($item['product_id'] ?? 0, FILTER_VALIDATE_INT);
        $quantity = filter_var($item['quantity'] ?? 0, FILTER_VALIDATE_INT);
        $price = filter_var($item['product_price'] ?? 0, FILTER_VALIDATE_FLOAT);

        if ($product_id <= 0 || $quantity <= 0 || $price <= 0) {
            throw new Exception("Invalid cart item data.");
        }

        $stmt = $conn->prepare("
            INSERT INTO order_items (order_id, product_id, quantity, price)
            VALUES (?, ?, ?, ?)
        ");
        if ($stmt === false) {
            throw new Exception("Failed to prepare statement: " . $conn->error);
        }
        $stmt->bind_param("iiid", $order_id, $product_id, $quantity, $price);
        $stmt->execute();
        $stmt->close();
    }

    // Clear cart
    $stmt = $conn->prepare("DELETE FROM cart WHERE user_id = ?");
    if ($stmt === false) {
        throw new Exception("Failed to prepare statement: " . $conn->error);
    }
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->close();

    // Handle Stripe payment if selected
    $response_data = ['order_id' => $order_id];
    if ($payment_method === 'stripe') {
        $paymentIntent = \Stripe\PaymentIntent::create([
            'amount' => $total * 100, // Convert MWK to smallest unit (e.g., tambala)
            'currency' => 'mwk', // Check Stripe's supported currencies; may need USD if MWK unsupported
            'metadata' => ['order_id' => $order_id],
            'description' => 'Order #' . $order_id . ' from Our Bakery'
        ]);
        $response_data['paymentIntent'] = ['client_secret' => $paymentIntent->client_secret];
    }

    $conn->commit();
    http_response_code(200);
    echo json_encode($response_data);
} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(["error" => "Error processing checkout: " . $e->getMessage()]);
}

$conn->close();