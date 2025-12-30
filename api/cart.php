<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db_connect.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["message" => "Please log in to access cart."]);
    exit();
}

$user_id = $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'GET':
        handleGetCart($conn, $user_id);
        break;
    case 'POST':
        handlePostCart($conn, $user_id, $input);
        break;
    case 'PUT':
        handlePutCart($conn, $user_id, $input);
        break;
    case 'DELETE':
        handleDeleteCart($conn, $user_id, $input);
        break;
    default:
        http_response_code(405);
        echo json_encode(["message" => "Method not allowed."]);
        break;
}

$conn->close();

function handleGetCart($conn, $user_id) {
    try {
        $stmt = $conn->prepare("
            SELECT
                c.id AS cart_item_id,
                c.product_id,
                c.quantity,
                p.name AS product_name,
                p.price AS product_price,
                p.image AS product_image,
                p.stock AS product_stock
            FROM cart c
            JOIN products p ON c.product_id = p.id
            WHERE c.user_id = ?
        ");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $cart_items = [];
        while ($row = $result->fetch_assoc()) {
            $cart_items[] = $row;
        }
        $stmt->close();
        echo json_encode($cart_items);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["error" => "Error fetching cart: " . $e->getMessage()]);
    }
}

function handlePostCart($conn, $user_id, $data) {
    $product_id = filter_var($data['product_id'] ?? 0, FILTER_VALIDATE_INT);
    $quantity = filter_var($data['quantity'] ?? 1, FILTER_VALIDATE_INT);

    if ($product_id <= 0 || $quantity <= 0) {
        http_response_code(400);
        echo json_encode(["message" => "Invalid product ID or quantity."]);
        return;
    }

    try {
        // Check product and stock
        $stmt = $conn->prepare("SELECT name, stock FROM products WHERE id = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $product = $result->fetch_assoc();
        $stmt->close();

        if (!$product) {
            http_response_code(404);
            echo json_encode(["message" => "Product not found."]);
            return;
        }

        // Check existing cart item
        $stmt = $conn->prepare("SELECT quantity FROM cart WHERE user_id = ? AND product_id = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("ii", $user_id, $product_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $existing_item = $result->fetch_assoc();
        $stmt->close();

        $new_quantity = $existing_item ? $existing_item['quantity'] + $quantity : $quantity;

        if ($new_quantity > $product['stock']) {
            http_response_code(400);
            echo json_encode(["message" => "Not enough stock for '" . $product['name'] . "'. Only " . $product['stock'] . " available."]);
            return;
        }

        // Update or insert cart item
        $stmt = $conn->prepare("INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("iiii", $user_id, $product_id, $new_quantity, $new_quantity);
        $stmt->execute();
        $stmt->close();

        // Update stock
        $stmt = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("ii", $quantity, $product_id);
        $stmt->execute();
        $stmt->close();

        http_response_code(200);
        echo json_encode(["message" => "Product added to cart successfully."]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["error" => "Error adding to cart: " . $e->getMessage()]);
    }
}

function handlePutCart($conn, $user_id, $data) {
    $cart_item_id = filter_var($data['cart_item_id'] ?? 0, FILTER_VALIDATE_INT);
    $quantity = filter_var($data['quantity'] ?? 0, FILTER_VALIDATE_INT);

    if ($cart_item_id <= 0 || $quantity <= 0) {
        http_response_code(400);
        echo json_encode(["message" => "Invalid cart item ID or quantity."]);
        return;
    }

    try {
        $stmt = $conn->prepare("
            SELECT c.product_id, c.quantity AS current_quantity, p.stock, p.name
            FROM cart c
            JOIN products p ON c.product_id = p.id
            WHERE c.id = ? AND c.user_id = ?
        ");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("ii", $cart_item_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $item = $result->fetch_assoc();
        $stmt->close();

        if (!$item) {
            http_response_code(404);
            echo json_encode(["message" => "Cart item not found."]);
            return;
        }

        if ($quantity > $item['stock']) {
            http_response_code(400);
            echo json_encode(["message" => "Not enough stock for '" . $item['name'] . "'. Only " . $item['stock'] . " available."]);
            return;
        }

        $quantity_diff = $quantity - $item['current_quantity'];
        $stmt = $conn->prepare("UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("iii", $quantity, $cart_item_id, $user_id);
        $stmt->execute();
        $affected_rows = $stmt->affected_rows;
        $stmt->close();

        if ($quantity_diff != 0) {
            $stmt = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
            if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
            $stmt->bind_param("ii", $quantity_diff, $item['product_id']);
            $stmt->execute();
            $stmt->close();
        }

        if ($affected_rows > 0) {
            echo json_encode(["message" => "Cart updated successfully."]);
        } else {
            http_response_code(400);
            echo json_encode(["message" => "No changes made to cart."]);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["error" => "Error updating cart: " . $e->getMessage()]);
    }
}

function handleDeleteCart($conn, $user_id, $data) {
    $cart_item_id = filter_var($data['cart_item_id'] ?? 0, FILTER_VALIDATE_INT);

    if ($cart_item_id <= 0) {
        http_response_code(400);
        echo json_encode(["message" => "Invalid cart item ID."]);
        return;
    }

    try {
        $stmt = $conn->prepare("SELECT product_id, quantity FROM cart WHERE id = ? AND user_id = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("ii", $cart_item_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $item = $result->fetch_assoc();
        $stmt->close();

        if (!$item) {
            http_response_code(404);
            echo json_encode(["message" => "Cart item not found."]);
            return;
        }

        $stmt = $conn->prepare("DELETE FROM cart WHERE id = ? AND user_id = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("ii", $cart_item_id, $user_id);
        $stmt->execute();
        $affected_rows = $stmt->affected_rows;
        $stmt->close();

        // Restore stock
        $stmt = $conn->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("ii", $item['quantity'], $item['product_id']);
        $stmt->execute();
        $stmt->close();

        if ($affected_rows > 0) {
            echo json_encode(["message" => "Item removed from cart."]);
        } else {
            http_response_code(404);
            echo json_encode(["message" => "Cart item not found."]);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["error" => "Error removing cart item: " . $e->getMessage()]);
    }
}