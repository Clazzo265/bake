<?php
$page_title = "Order Confirmation - Our Bakery";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/db_connect.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: /bakery/login.php?redirect=order_confirmation.php");
    exit();
}

$order_id = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
if (!$order_id) {
    echo '<div class="alert alert-danger">Invalid order ID.</div>';
    require_once __DIR__ . '/includes/footer.php';
    exit();
}

try {
    $stmt = $conn->prepare("
        SELECT o.*, oi.product_id, oi.quantity, oi.price, p.name AS product_name
        FROM orders o
        LEFT JOIN order_items oi ON o.id = oi.order_id
        LEFT JOIN products p ON oi.product_id = p.id
        WHERE o.id = ? AND o.user_id = ?
    ");
    if ($stmt === false) {
        throw new Exception("Failed to prepare statement: " . $conn->error);
    }
    $stmt->bind_param("ii", $order_id, $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $order = null;
    $order_items = [];
    while ($row = $result->fetch_assoc()) {
        if (!$order) {
            $order = [
                'id' => $row['id'],
                'total' => $row['total'],
                'name' => $row['name'],
                'phone' => $row['phone'],
                'email' => $row['email'],
                'address' => $row['address'],
                'notes' => $row['notes'],
                'payment_method' => $row['payment_method'],
                'payment_status' => $row['payment_status'],
                'order_status' => $row['order_status'],
                'created_at' => $row['created_at']
            ];
        }
        if ($row['product_id']) {
            $order_items[] = [
                'product_name' => $row['product_name'],
                'quantity' => $row['quantity'],
                'price' => $row['price']
            ];
        }
    }
    $stmt->close();
} catch (Exception $e) {
    $error_message = "Error fetching order: " . $e->getMessage();
}
$conn->close();
?>

<h1>Order Confirmation</h1>

<?php if (!empty($error_message)): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
<?php elseif (empty($order)): ?>
    <div class="alert alert-danger">Order not found.</div>
<?php else: ?>
    <div class="alert alert-success">Thank you for your order, <?php echo htmlspecialchars($order['name']); ?>!</div>
    <h2>Order #<?php echo $order['id']; ?></h2>
    <p><strong>Order Date:</strong> <?php echo date('F j, Y, g:i a', strtotime($order['created_at'])); ?></p>
    <p><strong>Total:</strong> MWK <?php echo number_format($order['total'], 2, '.', ','); ?></p>
    <p><strong>Payment Method:</strong> <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $order['payment_method']))); ?></p>
    <p><strong>Payment Status:</strong> <?php echo htmlspecialchars(ucfirst($order['payment_status'])); ?></p>
    <p><strong>Order Status:</strong> <?php echo htmlspecialchars(ucfirst($order['order_status'])); ?></p>
    <h3>Delivery Information</h3>
    <p><strong>Name:</strong> <?php echo htmlspecialchars($order['name']); ?></p>
    <p><strong>Phone:</strong> <?php echo htmlspecialchars($order['phone']); ?></p>
    <p><strong>Email:</strong> <?php echo htmlspecialchars($order['email']); ?></p>
    <p><strong>Address:</strong> <?php echo htmlspecialchars($order['address']); ?></p>
    <?php if (!empty($order['notes'])): ?>
        <p><strong>Notes:</strong> <?php echo htmlspecialchars($order['notes']); ?></p>
    <?php endif; ?>
    <h3>Order Items</h3>
    <table class="cart-table">
        <thead>
            <tr>
                <th>Product</th>
                <th>Price</th>
                <th>Quantity</th>
                <th>Subtotal</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($order_items as $item): ?>
                <tr>
                    <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                    <td>MWK <?php echo number_format($item['price'], 2, '.', ','); ?></td>
                    <td><?php echo $item['quantity']; ?></td>
                    <td>MWK <?php echo number_format($item['quantity'] * $item['price'], 2, '.', ','); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <a href="/bakery/products.php" class="btn">Continue Shopping</a>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>