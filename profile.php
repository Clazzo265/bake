<?php
$page_title = "Your Profile - Our Bakery";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/db_connect.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: /bakery/login.php?redirect=profile.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Fetch user details
$user = null;
try {
    $stmt = $conn->prepare("SELECT name, email, phone FROM users WHERE id = ?");
    if ($stmt === false) {
        throw new Exception("Failed to prepare statement: " . $conn->error);
    }
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
} catch (Exception $e) {
    $error_message = "Error fetching user details: " . $e->getMessage();
}

// Fetch order history
$orders = [];
try {
    $stmt = $conn->prepare("
        SELECT o.id, o.total, o.payment_method, o.order_status, o.created_at,
               oi.product_id, oi.quantity, oi.price, p.name AS product_name
        FROM orders o
        LEFT JOIN order_items oi ON o.id = oi.order_id
        LEFT JOIN products p ON oi.product_id = p.id
        WHERE o.user_id = ?
        ORDER BY o.created_at DESC
    ");
    if ($stmt === false) {
        throw new Exception("Failed to prepare statement: " . $conn->error);
    }
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $current_order_id = null;
    while ($row = $result->fetch_assoc()) {
        if ($row['id'] !== $current_order_id) {
            $orders[$row['id']] = [
                'id' => $row['id'],
                'total' => $row['total'],
                'payment_method' => $row['payment_method'],
                'order_status' => $row['order_status'],
                'created_at' => $row['created_at'],
                'items' => []
            ];
            $current_order_id = $row['id'];
        }
        if ($row['product_id']) {
            $orders[$row['id']]['items'][] = [
                'product_name' => $row['product_name'],
                'quantity' => $row['quantity'],
                'price' => $row['price']
            ];
        }
    }
    $stmt->close();
} catch (Exception $e) {
    $error_message = !empty($error_message) ? $error_message : "Error fetching orders: " . $e->getMessage();
}
$conn->close();
?>

<h1>Your Profile</h1>

<?php if (!empty($error_message)): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
<?php elseif (empty($user)): ?>
    <div class="alert alert-danger">User profile not found.</div>
<?php else: ?>
    <!-- Personal Information -->
    <div class="profile-section">
        <h2>Personal Information</h2>
        <p><strong>Name:</strong> <?php echo htmlspecialchars($user['name']); ?></p>
        <p><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
        <p><strong>Phone:</strong> <?php echo htmlspecialchars($user['phone']); ?></p>
        <a href="/bakery/edit_profile.php" class="btn">Edit Profile</a>
    </div>

    <!-- Order History -->
    <div class="profile-section">
        <h2>Order History</h2>
        <?php if (empty($orders)): ?>
            <div class="alert alert-info">You have no orders yet. <a href="/bakery/products.php">Start shopping!</a></div>
        <?php else: ?>
            <?php foreach ($orders as $order): ?>
                <div class="order-card">
                    <h3>Order #<?php echo $order['id']; ?></h3>
                    <p><strong>Date:</strong> <?php echo date('F j, Y, g:i a', strtotime($order['created_at'])); ?></p>
                    <p><strong>Total:</strong> MWK <?php echo number_format($order['total'], 2, '.', ','); ?></p>
                    <p><strong>Payment Method:</strong> <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $order['payment_method']))); ?></p>
                    <p><strong>Status:</strong> <?php echo htmlspecialchars(ucfirst($order['order_status'])); ?></p>
                    <h4>Items</h4>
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
                            <?php foreach ($order['items'] as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                    <td>MWK <?php echo number_format($item['price'], 2, '.', ','); ?></td>
                                    <td><?php echo $item['quantity']; ?></td>
                                    <td>MWK <?php echo number_format($item['quantity'] * $item['price'], 2, '.', ','); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>