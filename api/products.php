<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db_connect.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGetProducts($conn);
        break;
    case 'POST':
        if (isset($_POST['action']) && $_POST['action'] === 'add_product') {
            handleAddProduct($conn, $_POST, $_FILES);
        } else {
            http_response_code(400);
            echo json_encode(["message" => "Invalid action for POST request."]);
        }
        break;
    default:
        http_response_code(405);
        echo json_encode(["message" => "Method not allowed."]);
        break;
}

$conn->close();

function handleGetProducts($conn) {
    $category = $_GET['category'] ?? '';
    $is_featured = isset($_GET['featured']) && $_GET['featured'] === 'true';
    
    $sql = "SELECT id, name, price, category, description, image, stock FROM products";
    $params = [];
    $types = '';
    
    if ($is_featured) {
        $sql .= " WHERE is_featured = 1";
        $sql .= " ORDER BY RAND() LIMIT 4";
    } elseif (!empty($category)) {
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
        echo json_encode($products);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["error" => "Error fetching products: " . $e->getMessage()]);
    }
}

function handleAddProduct($conn, $post_data, $file_data) {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
        $_SESSION['add_product_message'] = ['text' => 'Access denied. You must be logged in as an administrator.', 'type' => 'danger'];
        header('Location: ../admin_add_product.php');
        exit();
    }

    if (!isset($post_data['csrf_token']) || $post_data['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['add_product_message'] = ['text' => 'Invalid CSRF token.', 'type' => 'danger'];
        header('Location: ../admin_add_product.php');
        exit();
    }

    $name = trim($post_data['name'] ?? '');
    $price = filter_var($post_data['price'] ?? 0, FILTER_VALIDATE_FLOAT);
    $category = trim($post_data['category'] ?? '');
    $description = trim($post_data['description'] ?? '');
    $stock = filter_var($post_data['stock'] ?? 0, FILTER_VALIDATE_INT);
    $is_featured = isset($post_data['is_featured']) ? 1 : 0;
    $image_file = $file_data['image'] ?? null;

    $allowed_categories = ['Cakes', 'Cookies', 'Pastries', 'Bread', 'Samosa', 'Drinks', 'Desserts'];
    if (empty($name) || $price === false || !in_array($category, $allowed_categories) || empty($description) || $stock === false) {
        $_SESSION['add_product_message'] = ['text' => 'Please fill all required fields correctly.', 'type' => 'danger'];
        header('Location: ../admin_add_product.php');
        exit();
    }
    if ($price <= 0 || $stock < 0) {
        $_SESSION['add_product_message'] = ['text' => 'Price must be positive, and stock cannot be negative.', 'type' => 'danger'];
        header('Location: ../admin_add_product.php');
        exit();
    }

    $target_dir = __DIR__ . '/../public/images/';
    $image_path_for_db = null;

    if ($image_file && $image_file['error'] === UPLOAD_ERR_OK) {
        $file_name = basename($image_file['name']);
        $imageFileType = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        $max_file_size = 2 * 1024 * 1024;

        $unique_file_name = uniqid('prod_', true) . '.' . $imageFileType;
        $target_file = $target_dir . $unique_file_name;

        if (!in_array($imageFileType, $allowed_extensions)) {
            $_SESSION['add_product_message'] = ['text' => 'Only JPG, JPEG, PNG, and GIF files are allowed.', 'type' => 'danger'];
            header('Location: ../admin_add_product.php');
            exit();
        }
        if ($image_file['size'] > $max_file_size) {
            $_SESSION['add_product_message'] = ['text' => 'File is too large. Max size is 2MB.', 'type' => 'danger'];
            header('Location: ../admin_add_product.php');
            exit();
        }
        if (!is_dir($target_dir) || !is_writable($target_dir)) {
            $_SESSION['add_product_message'] = ['text' => 'Image upload directory is not writable.', 'type' => 'danger'];
            header('Location: ../admin_add_product.php');
            exit();
        }
        if (move_uploaded_file($image_file['tmp_name'], $target_file)) {
            $image_path_for_db = 'public/images/' . $unique_file_name;
        } else {
            $_SESSION['add_product_message'] = ['text' => 'Error uploading image.', 'type' => 'danger'];
            header('Location: ../admin_add_product.php');
            exit();
        }
    } else {
        $_SESSION['add_product_message'] = ['text' => 'No image uploaded or an upload error occurred.', 'type' => 'danger'];
        header('Location: ../admin_add_product.php');
        exit();
    }

    try {
        $stmt = $conn->prepare("INSERT INTO products (name, price, category, description, image, stock, is_featured) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt === false) {
            throw new Exception("Failed to prepare statement: " . $conn->error);
        }
        $stmt->bind_param("sdsssii", $name, $price, $category, $description, $image_path_for_db, $stock, $is_featured);
        $stmt->execute();
        $product_id = $conn->insert_id;
        $stmt->close();

        $_SESSION['admin_message'] = ['text' => "Product '$name' added successfully! Product ID: $product_id", 'type' => 'success'];
        header('Location: ../admin_dashboard.php');
        exit();
    } catch (Exception $e) {
        if ($image_path_for_db && file_exists($target_file)) {
            unlink($target_file);
        }
        $_SESSION['add_product_message'] = ['text' => 'Database error: ' . $e->getMessage(), 'type' => 'danger'];
        header('Location: ../admin_add_product.php');
        exit();
    }
}