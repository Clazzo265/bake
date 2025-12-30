<?php
$page_title = "Add Product - Our Bakery";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/db_connect.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    $_SESSION['add_product_message'] = ['text' => 'Access denied. You must be logged in as an administrator.', 'type' => 'danger'];
    header('Location: login.php');
    exit();
}

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
?>

<h1>Add New Product</h1>

<?php if (isset($_SESSION['add_product_message'])): ?>
    <div class="alert alert-<?php echo $_SESSION['add_product_message']['type']; ?>">
        <?php echo htmlspecialchars($_SESSION['add_product_message']['text']); ?>
    </div>
    <?php unset($_SESSION['add_product_message']); ?>
<?php endif; ?>

<form action="api/products.php" method="POST" enctype="multipart/form-data">
    <input type="hidden" name="action" value="add_product">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    
    <div class="form-group">
        <label for="name">Product Name</label>
        <input type="text" id="name" name="name" required class="form-control">
    </div>
    
    <div class="form-group">
        <label for="price">Price (MWK)</label>
        <input type="number" id="price" name="price" step="0.01" min="0.01" required class="form-control">
    </div>
    
    <div class="form-group">
        <label for="category">Category</label>
        <select id="category" name="category" required class="form-control">
            <option value="Cakes">Cakes</option>
            <option value="Cookies">Cookies</option>
            <option value="Bread">Bread</option>
            <option value="Samosa">Samosa</option>
            <option value="Pastries">Pastries</option>
            <option value="Drinks">Drinks</option>
            <option value="Desserts">Desserts</option>
        </select>
    </div>
    
    <div class="form-group">
        <label for="description">Description</label>
        <textarea id="description" name="description" required class="form-control"></textarea>
    </div>
    
    <div class="form-group">
        <label for="image">Product Image</label>
        <input type="file" id="image" name="image" accept="image/*" required class="form-control-file">
    </div>
    
    <div class="form-group">
        <label for="stock">Stock</label>
        <input type="number" id="stock" name="stock" min="0" required class="form-control">
    </div>
    
    <div class="form-group">
        <label for="is_featured">Featured Product</label>
        <input type="checkbox" id="is_featured" name="is_featured">
    </div>
    
    <button type="submit" class="btn">Add Product</button>
</form>

<?php require_once __DIR__ . '/includes/footer.php'; ?>