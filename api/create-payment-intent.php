<?php
// C:\xampp\htdocs\bakery\api\create-payment-intent.php

header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../vendor/autoload.php'; // Path to Composer's autoload

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

\Stripe\Stripe::setApiKey('YOUR_STRIPE_SECRET_KEY'); // Replace with your actual Stripe Secret Key!

try {
    // In a real application, you would fetch the user's cart items from the database
    // and calculate the total securely on the server side.
    // For this example, we'll use a dummy total or calculate from dummy items for now.

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    // Example: If client sends some item info, re-validate it against DB.
    // For now, let's assume the cart total comes from a server-side calculation
    // associated with the user's session.
    // Replace with your actual logic to get the total from the user's cart in the DB.
    $user_id = $_SESSION['user_id'];
    $total_amount_cents = 0; // Stripe expects amount in cents

    $stmt_cart = $conn->prepare("
        SELECT
            c.product_id,
            c.quantity,
            p.price AS product_price,
            p.stock AS product_stock
        FROM cart c
        JOIN products p ON c.product_id = p.id
        WHERE c.user_id = ?
    ");
    if ($stmt_cart === false) throw new Exception("Failed to prepare cart fetch statement.");
    $stmt_cart->bind_param("i", $user_id);
    $stmt_cart->execute();
    $result_cart = $stmt_cart->get_result();

    if ($result_cart->num_rows === 0) {
        throw new Exception("Your cart is empty. Cannot create payment intent.");
    }

    while ($item = $result_cart->fetch_assoc()) {
        if ($item['quantity'] > $item['product_stock']) {
            throw new Exception("Not enough stock for one or more items in your cart.");
        }
        $total_amount_cents += ($item['quantity'] * $item['product_price'] * 100); // Convert to cents
    }
    $stmt_cart->close();
    $conn->close(); // Close connection after fetching cart data

    if ($total_amount_cents <= 0) {
        throw new Exception("Cart total must be greater than zero.");
    }

    // Create a PaymentIntent with the order amount and currency
    $paymentIntent = \Stripe\PaymentIntent::create([
        'amount' => $total_amount_cents,
        'currency' => 'usd', // Use your desired currency
        'automatic_payment_methods' => [
            'enabled' => true,
        ],
        // You can add more metadata here if needed, like user_id, order_id (if already created)
    ]);

    echo json_encode([
        'clientSecret' => $paymentIntent->client_secret,
    ]);

} catch (\Stripe\Exception\ApiErrorException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(400); // Or 500 depending on the nature of the error
    echo json_encode(['error' => $e->getMessage()]);
}
?>