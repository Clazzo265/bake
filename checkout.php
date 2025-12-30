<?php
$page_title = "Checkout - Our Bakery";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/db_connect.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: /bakery/login.php?redirect=checkout.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$cart_items = [];
$total = 0;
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
$conn->close();
?>

<h1>Checkout</h1>

<?php if (!empty($error_message)): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
<?php endif; ?>

<?php if (empty($cart_items)): ?>
    <div class="alert alert-info">Your cart is empty. <a href="/bakery/products.php">Start shopping!</a></div>
<?php else: ?>
    <div class="row">
        <!-- Cart Summary -->
        <div class="col-md-6">
            <h2>Your Cart</h2>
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
                    <?php foreach ($cart_items as $item): ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center;">
                                    <img src="<?php echo htmlspecialchars($item['product_image']); ?>" alt="<?php echo htmlspecialchars($item['product_name']); ?>" style="width: 50px; height: 50px; object-fit: cover; margin-right: 10px;" onerror="this.src='/bakery/public/images/placeholder.jpg'">
                                    <?php echo htmlspecialchars($item['product_name']); ?>
                                </div>
                            </td>
                            <td>MWK <?php echo number_format($item['product_price'], 2, '.', ','); ?></td>
                            <td><?php echo $item['quantity']; ?></td>
                            <td>MWK <?php echo number_format($item['quantity'] * $item['product_price'], 2, '.', ','); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" style="text-align: right;"><strong>Total:</strong></td>
                        <td><strong>MWK <?php echo number_format($total, 2, '.', ','); ?></strong></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Delivery and Payment Form -->
        <div class="col-md-6">
            <h2>Delivery Information</h2>
            <form id="checkout-form">
                <div class="form-group">
                    <label for="name">Full Name *</label>
                    <input type="text" class="form-control" id="name" name="name" required>
                </div>
                <div class="form-group">
                    <label for="phone">Phone Number (+265) *</label>
                    <input type="tel" class="form-control" id="phone" name="phone" pattern="\+265[0-9]{9}" placeholder="+265123456789" required>
                </div>
                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <input type="email" class="form-control" id="email" name="email" required>
                </div>
                <div class="form-group">
                    <label for="address">Delivery Address *</label>
                    <textarea class="form-control" id="address" name="address" rows="4" placeholder="e.g., Area 47, Lilongwe" required></textarea>
                </div>
                <div class="form-group">
                    <label for="notes">Order Notes (Optional)</label>
                    <textarea class="form-control" id="notes" name="notes" rows="4"></textarea>
                </div>
                <div class="form-group">
                    <label for="payment_method">Payment Method *</label>
                    <select class="form-control" id="payment_method" name="payment_method" required>
                        <option value="stripe">Credit/Debit Card (via Stripe)</option>
                        <option value="cash">Cash on Delivery</option>
                        <!-- Add local options if needed -->
                        <option value="airtel_money">Airtel Money</option>
                        <option value="tnm_mpamba">TNM Mpamba</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Place Order</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<script src="https://js.stripe.com/v3/"></script>
<script src="/bakery/public/js/scripts.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const stripe = Stripe('pk_test_your_publishable_key'); // Replace with your Stripe publishable key
        const form = document.getElementById('checkout-form');
        if (form) {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const submitButton = form.querySelector('button[type="submit"]');
                submitButton.disabled = true;

                const formData = new FormData(form);
                const data = {
                    name: formData.get('name'),
                    phone: formData.get('phone'),
                    email: formData.get('email'),
                    address: formData.get('address'),
                    notes: formData.get('notes'),
                    payment_method: formData.get('payment_method'),
                    total: <?php echo json_encode($total); ?>,
                    cart_items: <?php echo json_encode($cart_items); ?>
                };

                try {
                    const response = await fetch('/bakery/api/checkout.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(data)
                    });
                    const result = await response.json();

                    if (response.ok) {
                        if (result.paymentIntent) {
                            // Handle Stripe payment
                            const { client_secret } = result.paymentIntent;
                            const { error } = await stripe.confirmCardPayment(client_secret, {
                                payment_method: {
                                    card: {
                                        // In a real app, use Elements to collect card details
                                        // For testing, assume card is handled
                                    },
                                    billing_details: {
                                        name: data.name,
                                        email: data.email,
                                        phone: data.phone,
                                        address: { line1: data.address }
                                    }
                                }
                            });

                            if (error) {
                                showToast('Payment failed: ' + error.message, 'error');
                                submitButton.disabled = false;
                            } else {
                                showToast('Order placed successfully!');
                                window.location.href = '/bakery/order_confirmation.php?order_id=' + result.order_id;
                            }
                        } else {
                            // Non-Stripe payment (e.g., Cash, Airtel Money)
                            showToast('Order placed successfully!');
                            window.location.href = '/bakery/order_confirmation.php?order_id=' + result.order_id;
                        }
                    } else {
                        showToast('Error: ' + (result.message || 'Failed to place order.'), 'error');
                        submitButton.disabled = false;
                    }
                } catch (error) {
                    console.error('Checkout error:', error);
                    showToast('An error occurred while placing order. Please try again.', 'error');
                    submitButton.disabled = false;
                }
            });
        }
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>