<?php
// C:\xampp\htdocs\bakery\admin_dashboard.php
session_start();

// --- ADMIN AUTHENTICATION LOGIC ---
// This is critical. Only allow logged-in administrators to access this page.
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    // If not logged in or not an admin, redirect to login page.
    // Use an absolute path for header redirects to avoid issues with different levels.
    $redirect_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]/bakery/login.php?redirect=admin_dashboard.php";
    header('Location: ' . $redirect_url);
    exit();
}
// --- END ADMIN AUTHENTICATION LOGIC ---

// Include necessary files (e.g., header, db_connect if you need to fetch data for the dashboard)
// For a simple dashboard, db_connect might not be immediately necessary for display.
require_once __DIR__ . '/includes/db_connect.php'; // Included for consistency, close if not used.
$conn->close(); // Close DB connection immediately if not used further on this page.

$admin_name = $_SESSION['user_name'] ?? 'Admin'; // Get admin's name from session
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Our Bakery</title>
    <link href="public/css/bootstrap.min.css" rel="stylesheet"> <link rel="stylesheet" href="public/css/bake.css"> <style>
        /* Basic styles for the admin dashboard */
        body { padding-top: 20px; background-color: #f8f9fa; }
        .dashboard-container { max-width: 900px; margin-top: 30px; }
        .admin-card { background-color: #fff; border: 1px solid #e9ecef; border-radius: .25rem; padding: 20px; margin-bottom: 20px; box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,.075); }
        .admin-nav .btn { margin-bottom: 10px; width: 100%; text-align: left; }
    </style>
</head>
<body>
    <div class="container dashboard-container">
        <h1 class="mb-4">Welcome, <?php echo htmlspecialchars($admin_name); ?>!</h1>
        <p class="lead">This is your administration dashboard. From here you can manage various aspects of your bakery.</p>

        <?php
        // Display any general messages here if needed (e.g., from other admin actions)
        if (isset($_SESSION['admin_message'])) {
            $msg_text = $_SESSION['admin_message']['text'];
            $msg_type = $_SESSION['admin_message']['type'];
            echo '<div class="alert alert-' . htmlspecialchars($msg_type) . ' alert-dismissible fade show" role="alert">' . htmlspecialchars($msg_text) . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
            unset($_SESSION['admin_message']);
        }
        ?>

        <div class="row">
            <div class="col-md-4">
                <div class="admin-card">
                    <h3>Quick Actions</h3>
                    <div class="admin-nav">
                        <a href="admin_add_product.php" class="btn btn-primary">Add New Product</a>
                        <a href="#" class="btn btn-info disabled">Manage Products (Coming Soon)</a>
                        <a href="#" class="btn btn-info disabled">View Orders (Coming Soon)</a>
                        <a href="#" class="btn btn-info disabled">Manage Users (Coming Soon)</a>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="admin-card">
                    <h3>Dashboard Overview</h3>
                    <p>This section can display important metrics or recent activities:</p>
                    <ul>
                        <li>Total Products: N/A</li>
                        <li>Pending Orders: N/A</li>
                        <li>Recent Users: N/A</li>
                    </ul>
                    <p class="text-muted"> (Implement fetching data from database for these sections later.)</p>
                </div>
            </div>
        </div>

        <div class="text-center mt-4">
            <a href="logout.php" class="btn btn-danger">Logout Admin</a>
            <a href="index.php" class="btn btn-secondary">Back to Public Site</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>