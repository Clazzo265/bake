<?php
// C:\xampp\htdocs\bakery\api\payment.php

header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../vendor/autoload.php';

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

$user_id = $_SESSION['user_id'];
$YOUR_DOMAIN = 'http://localhost/bakery'; // Make sure this matches your XAMPP domain and project path

// --- CURRENCY CONVERSION CONFIGURATION ---
// Define the exchange rate: MWK to USD
// This is a MOCK RATE. In production, GET THIS FROM A REAL-TIME EXCHANGE RATE API.
// A common service for this is Open Exchange Rates, Fixer.io, ExchangeRate-API etc.
const MWK_TO_USD_EXCHANGE_RATE = 0.0006; // Example: 1 MWK = 0.0006 USD (adjust as needed for current rate)
const STRIPE_CURRENCY = 'usd'; // Stripe supported currency (e.g., 'usd', 'eur', 'zar')

function convertMwKToUsdCents($amount_mwk) {
    $amount_usd = $amount_mwk * MWK_TO_USD_EXCHANGE_RATE;
    return (int) round($amount_usd * 100); // Convert to cents and cast to integer
}
// --- END CURRENCY CONFIGURATION ---

try {
    // 1. Fetch actual cart items from DB to calculate total and prepare line items
    $line_items = [];
    $total_mwk_amount = 0; // Keep track of total in MWK first

    $stmt_cart = $conn->prepare("
        SELECT
            c.product_id,
            c.quantity,
            p.name AS product_name,
            p.price AS product_price, /* This price is in MWK */
            p.image AS product_image,
            p.stock AS product_stock
        FROM cart c
        JOIN products p ON c.product_id = p.id
        WHERE c.user_id = ?
    ");
    if ($stmt_cart === false) throw new Exception("Failed to prepare cart fetch statement: " . $conn->error);
    $stmt_cart->bind_param("i", $user_id);
    $stmt_cart->execute();
    $result_cart = $stmt_cart->get_result();

    if ($result_cart->num_rows === 0) {
        throw new Exception("Your cart is empty. Cannot create checkout session.");
    }

    while ($item = $result_cart->fetch_assoc()) {
        if ($item['quantity'] > $item['product_stock']) {
            throw new Exception("Not enough stock for '" . $item['product_name'] . "'. Only " . $item['product_stock'] . " available.");
        }
        $item_price_mwk = floatval($item['product_price']);
        $total_mwk_amount += ($item['quantity'] * $item_price_mwk);

        // Convert individual item price to USD cents for Stripe
        $unit_amount_usd_cents = convertMwKToUsdCents($item_price_mwk);

        $line_items[] = [
            'price_data' => [
                'currency' => STRIPE_CURRENCY, // Use the supported currency (e.g., 'usd')
                'product_data' => [
                    'name' => $item['product_name'],
                    // 'images' => [$YOUR_DOMAIN . '/' . $item['product_image']] // Optional: if image URLs are public
                ],
                'unit_amount' => $unit_amount_usd_cents, // Amount in USD cents
            ],
            'quantity' => $item['quantity'],
        ];
    }
    $stmt_cart->close();

    if ($total_mwk_amount <= 0) {
        throw new Exception("Cart total must be greater than zero.");
    }

    // 2. Create Stripe Checkout Session
    $checkout_session = \Stripe\Checkout\Session::create([
        'line_items' => $line_items,
        'mode' => 'payment',
        'success_url' => $YOUR_DOMAIN . '/checkout.php?success=1&session_id={CHECKOUT_SESSION_ID}', // Add session_id for success page if needed
        'cancel_url' => $YOUR_DOMAIN . '/checkout.php?cancel=1',
        // Optional: Pre-fill customer email if available
        // 'customer_email' => $_SESSION['user_email'] ?? null,
        'metadata' => [
            'user_id' => $user_id, // Pass user_id to Stripe for later reference (e.g., in webhooks)
            'total_amount_mwk' => $total_mwk_amount, // Store original MWK total in metadata
            'stripe_currency_used' => STRIPE_CURRENCY,
            'mwk_to_usd_rate' => MWK_TO_USD_EXCHANGE_RATE,
        ],
    ]);

    echo json_encode(['id' => $checkout_session->id]);

} catch (\Stripe\Exception\ApiErrorException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(400); // Or 500 depending on the nature of the error
    echo json_encode(['error' => $e->getMessage()]);
} finally {
    if ($conn && $conn->ping()) {
        $conn->close();
    }
}