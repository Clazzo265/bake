<?php
// C:\xampp\htdocs\bakery\api\stripe-webhook.php
// This script handles Stripe webhook events, primarily for fulfilling orders
// after a successful Checkout Session.

header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../vendor/autoload.php';

\Stripe\Stripe::setApiKey('YOUR_STRIPE_SECRET_KEY'); // Your Stripe Secret Key!

// It's good practice to log webhook events for debugging
error_log("Stripe Webhook received: " . date('Y-m-d H:i:s'));

// Get the raw POST body and Stripe-Signature header
$payload = @file_get_contents('php://input');
$sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'];
$endpoint_secret = 'YOUR_WEBHOOK_SIGNING_SECRET'; // REPLACE THIS with your actual Webhook Signing Secret from Stripe Dashboard!

$event = null;

try {
    $event = \Stripe\Webhook::constructEvent(
        $payload, $sig_header, $endpoint_secret
    );
    error_log("Webhook Signature Verified. Event type: " . $event->type);
} catch(\UnexpectedValueException $e) {
    // Invalid payload
    http_response_code(400);
    error_log("Webhook Error: Invalid payload - " . $e->getMessage());
    echo json_encode(['error' => 'Invalid payload']);
    exit();
} catch(\Stripe\Exception\SignatureVerificationException $e) {
    // Invalid signature
    http_response_code(400);
    error_log("Webhook Error: Invalid signature - " . $e->getMessage());
    echo json_encode(['error' => 'Invalid signature']);
    exit();
} catch (Exception $e) {
    http_response_code(500);
    error_log("Webhook Error: General exception - " . $e->getMessage());
    echo json_encode(['error' => 'An unexpected error occurred.']);
    exit();
}

// Handle the event
switch ($event->type) {
    case 'checkout.session.completed':
        $session = $event->data->object; // Contains a Stripe Checkout Session object

        // Only fulfill the order if the payment was successful
        // (This might be automatically true for `checkout.session.completed`,
        // but good to check payment_status for robustness)
        if ($session->payment_status === 'paid') {
            error_log("Checkout Session Completed: Session ID " . $session->id . " for user " . $session->metadata->user_id);

            // Retrieve metadata that you stored when creating the Checkout Session
            $user_id = $session->metadata->user_id;
            $total_amount_mwk = $session->metadata->total_amount_mwk;
            $shipping_details = $session->shipping_details; // If you collected shipping on Stripe Checkout

            // Construct shipping address from Stripe details if collected
            $shipping_address_text = 'N/A';
            if ($shipping_details && $shipping_details->address) {
                $address_parts = [
                    $shipping_details->name ?? '',
                    implode(', ', array_filter([$shipping_details->address->line1, $shipping_details->address->line2])),
                    $shipping_details->address->city ?? '',
                    $shipping_details->address->state ?? '',
                    $shipping_details->address->postal_code ?? '',
                    $shipping_details->address->country ?? ''
                ];
                $shipping_address_text = implode(', ', array_filter($address_parts));
            } else {
                // If you collected shipping info on your own site, you'd need to
                // retrieve it from your database based on user_id, or pass more via metadata.
                // For this example, we'll try to get it from a dummy session variable or pass it from metadata.
                // More reliably, you would have saved the shipping details in your own DB
                // BEFORE redirecting to Stripe.
            }

            // Call your internal order processing function/logic
            // This is the core logic that should be safe to run only once.
            processOrder($conn, $user_id, $total_amount_mwk, $shipping_address_text, $session->id);

        } else {
            error_log("Checkout Session Completed but payment not paid: Session ID " . $session->id . ", Status: " . $session->payment_status);
        }
        break;
    // ... handle other event types
    default:
        error_log("Received unexpected event type " . $event->type);
        break;
}

http_response_code(200); // Respond with 200 OK to Stripe immediately
echo json_encode(['status' => 'success']);


// --- Order Processing Function (moved from api/orders.php logic) ---
function processOrder($conn, $user_id, $order_total_mwk, $shipping_address_text, $stripe_session_id) {
    // Implement idempotency: Check if this order has already been processed for this Stripe Session ID
    // This prevents duplicate orders if the webhook is sent multiple times.
    $stmt_check_order = $conn->prepare("SELECT id FROM orders WHERE stripe_session_id = ?");
    $stmt_check_order->bind_param("s", $stripe_session_id);
    $stmt_check_order->execute();
    $result_check_order = $stmt_check_order->get_result();
    if ($result_check_order->num_rows > 0) {
        error_log("Order for Stripe Session ID " . $stripe_session_id . " already processed. Skipping.");
        $stmt_check_order->close();
        return; // Order already exists, exit
    }
    $stmt_check_order->close();


    try {
        // Start Transaction
        $conn->begin_transaction();

        // 1. Fetch items from the user's cart (source of truth for order)
        $stmt_cart = $conn->prepare("
            SELECT
                c.product_id,
                c.quantity,
                p.name AS product_name,
                p.price AS product_price,
                p.stock AS product_stock
            FROM cart c
            JOIN products p ON c.product_id = p.id
            WHERE c.user_id = ?
        ");
        if ($stmt_cart === false) throw new Exception("Failed to prepare cart statement: " . $conn->error);
        $stmt_cart->bind_param("i", $user_id);
        $stmt_cart->execute();
        $result_cart = $stmt_cart->get_result();
        $cart_items = [];

        while ($row = $result_cart->fetch_assoc()) {
            if ($row['quantity'] > $row['product_stock']) {
                // This shouldn't ideally happen if stock was checked at checkout initiate
                // but good to have. Log and potentially flag.
                error_log("Insufficient stock for product " . $row['product_id'] . " during order processing.");
                $conn->rollback();
                return; // Fail order if stock is truly an issue
            }
            $cart_items[] = $row;
        }
        $stmt_cart->close();

        if (empty($cart_items)) {
            error_log("Cart was empty for user " . $user_id . " during order processing for session " . $stripe_session_id);
            $conn->rollback();
            return; // No items to order
        }

        // 2. Insert into orders table
        $status = 'processing'; // Or 'completed'
        $stmt_order = $conn->prepare("INSERT INTO orders (user_id, total, status, shipping_address, stripe_session_id) VALUES (?, ?, ?, ?, ?)");
        if ($stmt_order === false) throw new Exception("Failed to prepare order insert statement: " . $conn->error);
        $stmt_order->bind_param("idsss", $user_id, $order_total_mwk, $status, $shipping_address_text, $stripe_session_id);
        $stmt_order->execute();
        $order_id = $conn->insert_id;
        $stmt_order->close();

        // 3. Insert into order_items and update product stock
        $stmt_order_item = $conn->prepare("INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
        $stmt_update_stock = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");

        foreach ($cart_items as $item) {
            // Add to order_items
            if ($stmt_order_item === false) throw new Exception("Failed to prepare order item statement: " . $conn->error);
            $stmt_order_item->bind_param("iiid", $order_id, $item['product_id'], $item['quantity'], $item['product_price']);
            $stmt_order_item->execute();

            // Update product stock
            if ($stmt_update_stock === false) throw new Exception("Failed to prepare update stock statement: " . $conn->error);
            $stmt_update_stock->bind_param("ii", $item['quantity'], $item['product_id']);
            $stmt_update_stock->execute();
        }
        $stmt_order_item->close();
        $stmt_update_stock->close();

        // 4. Clear the user's cart
        $stmt_clear_cart = $conn->prepare("DELETE FROM cart WHERE user_id = ?");
        if ($stmt_clear_cart === false) throw new Exception("Failed to prepare clear cart statement: " . $conn->error);
        $stmt_clear_cart->bind_param("i", $user_id);
        $stmt_clear_cart->execute();
        $stmt_clear_cart->close();

        // Commit Transaction
        $conn->commit();
        error_log("Order " . $order_id . " successfully processed for user " . $user_id . " via webhook.");

        // Optional: Send confirmation email to user here

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Error processing order via webhook for session " . $stripe_session_id . ": " . $e->getMessage());
        // You might want to notify an admin if an order fails to process here.
    } finally {
        if ($conn && $conn->ping()) {
            $conn->close();
        }
    }
}