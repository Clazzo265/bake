<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Browse delicious bakery products at Our Bakery.">
    <title><?php echo htmlspecialchars($page_title ?? 'Our Bakery'); ?></title>
    <link href="/bakery/public/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/bakery/public/css/bake.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/toastify-js/src/toastify.min.css">
    <script src="https://cdn.jsdelivr.net/npm/toastify-js"></script>
</head>
<body>
    <header>
        <h1><span class="bakery-logo-text">Our Bakery</span></h1>
        <nav>
            <ul>
                <li><a href="/bakery/index.php">Home</a></li>
                <li><a href="/bakery/products.php">Products</a></li>
                <li><a href="/bakery/cart.php">Cart <span id="cart-count">0</span></a></li>
                <?php if (session_status() == PHP_SESSION_NONE) session_start(); ?>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <li><a href="/bakery/profile.php">Profile</a></li>
                    <li><a href="/bakery/logout.php">Logout</a></li>
                    <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                        <li><a href="/bakery/admin_dashboard.php">Admin Dashboard</a></li>
                    <?php endif; ?>
                <?php else: ?>
                    <li><a href="/bakery/login.php">Login</a></li>
                <?php endif; ?>
            </ul>
        </nav>
    </header>
    <div class="container">