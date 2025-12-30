<?php
$page_title = "Your Cart - Our Bakery";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/db_connect.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Server-side fallback for cart items
$cart_items = [];
$total = 0;
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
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
        if ($stmt === false) {
            throw new Exception("Failed to prepare statement: " . $conn->error);
        }
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $cart_items[] = $row;
            $total += $row['quantity'] * $row['product_price'];
        }
        $stmt->close();
    } catch (Exception $e) {
        $error_message = "Error fetching cart: " . $e->getMessage();
    }
}
$conn->close();
?>

<h1>Your Shopping Cart</h1>

<?php if (!empty($error_message)): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
<?php endif; ?>

<table class="cart-table">
    <thead>
        <tr>
            <th>Product</th>
            <th>Price</th>
            <th>Quantity</th>
            <th>Subtotal</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!isset($_SESSION['user_id'])): ?>
            <tr><td colspan="5">Please <a href="/bakery/login.php?redirect=cart.php">log in</a> to view your cart.</td></tr>
        <?php elseif (empty($cart_items)): ?>
            <tr><td colspan="5">Your cart is empty. <a href="/bakery/products.php">Start shopping!</a></td></tr>
        <?php else: ?>
            <?php foreach ($cart_items as $item): ?>
                <tr>
                    <td>
                        <div style="display: flex; align-items: center;">
                            <img src="<?php echo htmlspecialchars($item['product_image']); ?>" alt="<?php echo htmlspecialchars($item['product_name']); ?>" style="width: 50px; height: 50px; object-fit: cover; margin-right: 10px;" onerror="this.src='/bakery/public/images/placeholder.jpg'">
                            <?php echo htmlspecialchars($item['product_name']); ?>
                        </div>
                    </td>
                    <td>MWK <?php echo number_format($item['product_price'], 2, '.', ','); ?></td>
                    <td>
                        <input type="number" class="quantity-input" value="<?php echo $item['quantity']; ?>" min="1" max="<?php echo $item['product_stock']; ?>" data-cart-item-id="<?php echo $item['cart_item_id']; ?>">
                    </td>
                    <td>MWK <?php echo number_format($item['quantity'] * $item['product_price'], 2, '.', ','); ?></td>
                    <td><button class="btn btn-remove" data-cart-item-id="<?php echo $item['cart_item_id']; ?>">Remove</button></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="3" style="text-align: right;"><strong>Total:</strong></td>
            <td><strong>MWK <?php echo number_format($total, 2, '.', ','); ?></strong></td>
            <td></td>
        </tr>
    </tfoot>
</table>
<div style="text-align: right; margin-top: 20px;" class="btn-checkout-container">
    <?php if (!empty($cart_items) && isset($_SESSION['user_id'])): ?>
        <a href="checkout.php" class="btn">Proceed to Checkout</a>
    <?php endif; ?>
</div>

<script src="/bakery/public/js/scripts.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        window.fetchAndDisplayCart();
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>