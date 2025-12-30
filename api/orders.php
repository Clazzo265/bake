<?php
// C:\xampp\htdocs\bakery\api\orders.php
// This API endpoint is primarily designed to create an order in your database
// AFTER a payment has been successfully confirmed with Stripe.
// For Stripe Checkout Sessions, this is MOST RELIABLY triggered by a Stripe Webhook.
// A direct POST from frontend is generally used for Stripe Payment Intents (where payment is confirmed on your site).

header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../vendor/autoload.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

\Stripe\Stripe::setApiKey('YOUR_STRIPE_SECRET_KEY'); // Replace with your actual Stripe Secret Key!

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'POST':
        handlePostOrder($conn, $input);
        break;
    case 'GET': // Optional: Endpoint to retrieve user's past orders
        handleGetOrders($conn);
        break;
    default:
        http_response_code(405);
        echo json_encode(["message" => "Method not allowed."]);
        break;
}

$conn->close();

function handlePostOrder($conn, $data) {
    // This endpoint should ideally be protected and only called by a trusted source
    // like your own webhook handler, or after secure client-side payment confirmation.

    // For simplicity, we'll assume user_id is passed or from session.
    // In a webhook, user_id would come from session metadata you added to Checkout Session.
    $user_id = $_SESSION['user_id'] ?? null;
    if (!$user_id) {
        http_response_code(401);
        echo json_encode(["message" => "Authentication required to place an order."]);
        return;
    }

    $shipping_info = $data['shipping_info'] ?? null;
    $payment_intent_id = $data['payment_intent_id'] ?? null; // For Payment Intents flow
    $stripe_checkout_session_id = $data['stripe_checkout_session_id'] ?? null; // If called from webhook


    if (!$shipping_info) {
        http_response_code(400);
        echo json_encode(["message" => "Shipping information is required."]);
        return;
    }

    // Sanitize shipping info
    $name = filter_var(trim($shipping_info['name'] ?? ''), FILTER_SANITIZE_STRING);
    $address = filter_var(trim($shipping_info['address'] ?? ''), FILTER_SANITIZE_STRING);
    $city = filter_var(trim($shipping_info['city'] ?? ''), FILTER_SANITIZE_STRING);
    $zip = filter_var(trim($shipping_info['zip'] ?? ''), FILTER_SANITIZE_STRING);
    $country = filter_var(trim($shipping_info['country'] ?? ''), FILTER_SANITIZE_STRING);

    $shipping_address_text = "$name, $address, $city, $zip, $country";

    try {
        // --- Verify payment intent/session status with Stripe (CRITICAL) ---
        // This is a crucial security step. DO NOT trust client-side payment status.
        // For Checkout Sessions, you'd typically retrieve the session using $stripe_checkout_session_id
        // and check its status. This is handled more robustly in a webhook.
        if ($payment_intent_id) {
            $paymentIntent = \Stripe\PaymentIntent::retrieve($payment_intent_id);
            if ($paymentIntent->status !== 'succeeded') {
                http_response_code(400);
                echo json_encode(["message" => "Payment not succeeded. Current status: " . $paymentIntent->status]);
                return;
            }
            // You can also get metadata from paymentIntent->metadata if you stored user_id there.
        } else if (!$stripe_checkout_session_id) { // If no PI or Session ID provided, something's wrong
            http_response_code(400);
            echo json_encode(["message" => "Payment intent ID or Stripe Checkout Session ID is required for order creation."]);
            return;
        }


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
        $order_total_mwk = 0;

        while ($row = $result_cart->fetch_assoc()) {
            if ($row['quantity'] > $row['product_stock']) {
                $conn->rollback();
                http_response_code(400);
                echo json_encode(["message" => "Not enough stock for '" . $row['product_name'] . "'. Only " . $row['product_stock'] . " available. Order cancelled."]);
                return;
            }
            $cart_items[] = $row;
            $order_total_mwk += ($row['quantity'] * $row['product_price']);
        }
        $stmt_cart->close();

        if (empty($cart_items)) {
            $conn->rollback();
            http_response_code(400);
            echo json_encode(["message" => "Your cart is empty. Cannot place an order."]);
            return;
        }

        // 2. Insert into orders table
        $status = 'pending'; // Or 'processing', 'completed' depending on your flow
        $stmt_order = $conn->prepare("INSERT INTO orders (user_id, total, status, shipping_address) VALUES (?, ?, ?, ?)");
        if ($stmt_order === false) throw new Exception("Failed to prepare order insert statement: " . $conn->error);
        $stmt_order->bind_param("idss", $user_id, $order_total_mwk, $status, $shipping_address_text);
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

        http_response_code(200); // OK
        echo json_encode(["success" => true, "message" => "Order placed successfully!", "order_id" => $order_id, "total_mwk" => $order_total_mwk]);

    } catch (\Stripe\Exception\ApiErrorException $e) {
        $conn->rollback();
        http_response_code(500);
        echo json_encode(["error" => "Stripe API Error: " . $e->getMessage()]);
    } catch (Exception $e) {
        $conn->rollback();
        http_response_code(500);
        echo json_encode(["error" => "An error occurred during order creation: " . $e->getMessage()]);
    }
}

// Optional: Function to handle GET requests for past orders
function handleGetOrders($conn) {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(["message" => "Authentication required to view orders."]);
        return;
    }
    $user_id = $_SESSION['user_id'];

    try {
        $stmt = $conn->prepare("
            SELECT
                o.id AS order_id,
                o.total,
                o.status,
                o.order_date,
                o.shipping_address,
                GROUP_CONCAT(CONCAT(oi.quantity, 'x ', p.name, ' (MWK ', oi.price, ')') SEPARATOR '; ') AS items_summary
            FROM orders o
            JOIN order_items oi ON o.id = oi.order_id
            JOIN products p ON oi.product_id = p.id
            WHERE o.user_id = ?
            GROUP BY o.id
            ORDER BY o.order_date DESC
        ");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $orders = [];
        while ($row = $result->fetch_assoc()) {
            $orders[] = $row;
        }
        $stmt->close();
        echo json_encode($orders);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["error" => "Error fetching orders: " . $e->getMessage()]);
    }
}