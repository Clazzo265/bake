<?php
$page_title = "Our Products - Our Bakery";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/db_connect.php';

$category = isset($_GET['category']) ? trim($_GET['category']) : '';
$sql = "SELECT id, name, price, category, description, image, stock FROM products";
$params = [];
$types = '';

if (!empty($category)) {
    $sql .= " WHERE category = ?";
    $params[] = $category;
    $types .= 's';
}

try {
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new Exception("Failed to prepare statement: " . $conn->error);
    }
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $products = [];
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
    $stmt->close();
} catch (Exception $e) {
    $products = [];
    $error_message = "Error fetching products: " . $e->getMessage();
}
$conn->close();
?>

<h1>Our Products</h1>

<?php if (!empty($error_message)): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
<?php endif; ?>

<div class="product-filters">
    <button class="btn filter-btn active" data-category="">All</button>
    <button class="btn filter-btn" data-category="Cakes">Cakes</button>
    <button class="btn filter-btn" data-category="Cookies">Cookies</button>
    <button class="btn filter-btn" data-category="Bread">Bread</button>
    <button class="btn filter-btn" data-category="Samosa">Samosa</button>
    <button class="btn filter-btn" data-category="Pastries">Pastries</button>
    <button class="btn filter-btn" data-category="Drinks">Drinks</button>
    <button class="btn filter-btn" data-category="Desserts">Desserts</button>
</div>

<div id="products-grid" class="product-grid">
    <?php if (empty($products)): ?>
        <p>No products found in this category.</p>
    <?php else: ?>
        <?php foreach ($products as $product): ?>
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
        const productsGrid = document.getElementById('products-grid');
        const filterButtons = document.querySelectorAll('.filter-btn');

        const urlParams = new URLSearchParams(window.location.search);
        const initialCategory = urlParams.get('category') || '';
        if (initialCategory) {
            const activeButton = document.querySelector(`.filter-btn[data-category="${initialCategory}"]`);
            if (activeButton) {
                filterButtons.forEach(btn => btn.classList.remove('active'));
                activeButton.classList.add('active');
            }
        }
        window.fetchAndDisplayProducts('products-grid', initialCategory);

        filterButtons.forEach(button => {
            button.addEventListener('click', function() {
                filterButtons.forEach(btn => btn.classList.remove('active'));
                this.classList.add('active');
                const category = this.dataset.category;
                window.fetchAndDisplayProducts('products-grid', category);
                window.history.pushState({}, '', category ? `?category=${encodeURIComponent(category)}` : '/bakery/products.php');
            });
        });
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>