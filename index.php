<?php
$page_title = "Home - Our Bakery";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/db_connect.php';

$sql = "SELECT id, name, price, category, description, image, stock 
        FROM products 
        WHERE is_featured = 1 
        ORDER BY RAND() 
        LIMIT 4";
try {
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new Exception("Failed to prepare statement: " . $conn->error);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $featured_products = [];
    while ($row = $result->fetch_assoc()) {
        $featured_products[] = $row;
    }
    $stmt->close();
} catch (Exception $e) {
    $featured_products = [];
    $error_message = "Error fetching featured products: " . $e->getMessage();
}
$conn->close();
?>

<h1>Welcome to Our Bakery!</h1>
<p>Discover our delicious range of fresh Samosa, cakes, and breads.</p>

<h2>Featured Products</h2>
<div id="featured-products-grid" class="product-grid">
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
    <?php elseif (empty($featured_products)): ?>
        <p>No featured products available.</p>
    <?php else: ?>
        <?php foreach ($featured_products as $product): ?>
            <div class="product-card">
                <img src="<?php echo htmlspecialchars($product['image']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>" onerror="this.src='/bakery/public/images/placeholder.jpg'">
                <h3><?php echo htmlspecialchars($product['name']); ?></h3>
                <p class="price">MWK <?php echo number_format($product['price'], 2, '.', ','); ?></p>
                <p><?php echo htmlspecialchars($product['description']); ?></p>
                <button class="btn add-to-cart" data-product-id="<?php echo $product['id']; ?>" <?php echo $product['stock'] <= 0 ? 'disabled' : ''; ?>>
                    <?php echo $product['stock'] <= 0 ? 'Out of Stock' : 'Add to Cart'; ?>
                </button>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script src="public/js/scripts.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        window.fetchAndDisplayProducts('featured-products-grid', '', true);
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>