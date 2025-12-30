<?php
// C:\xampp\htdocs\bakery\api\users.php

header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db_connect.php';

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? ''; // Get action from query parameter

$input = json_decode(file_get_contents('php://input'), true); // For POST/PUT/DELETE JSON body

switch ($action) {
    case 'register':
        if ($method == 'POST') {
            handleUserRegister($conn, $input);
        } else {
            http_response_code(405); // Method Not Allowed
            echo json_encode(["message" => "Method not allowed for register action."]);
        }
        break;
    case 'login':
        if ($method == 'POST') {
            handleUserLogin($conn, $input);
        } else {
            http_response_code(405); // Method Not Allowed
            echo json_encode(["message" => "Method not allowed for login action."]);
        }
        break;
    case 'logout':
        if ($method == 'GET' || $method == 'POST') { // Can be GET or POST for simplicity
            handleUserLogout();
        } else {
            http_response_code(405);
            echo json_encode(["message" => "Method not allowed for logout action."]);
        }
        break;
    default:
        http_response_code(400); // Bad Request
        echo json_encode(["message" => "Invalid or missing action parameter."]);
        break;
}

$conn->close(); // Close database connection after handling request

function handleUserRegister($conn, $data) {
    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    // Basic validation
    if (empty($name) || empty($email) || empty($password)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "All fields are required."]);
        return;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Invalid email format."]);
        return;
    }
    if (strlen($password) < 6) { // Minimum password length
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Password must be at least 6 characters long."]);
        return;
    }

    try {
        // Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            http_response_code(409); // Conflict
            echo json_encode(["success" => false, "message" => "Email already registered."]);
            $stmt->close();
            return;
        }
        $stmt->close();

        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // Insert new user with default 'customer' role
        $role = 'customer'; // Default role for new registrations
        $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("ssss", $name, $email, $hashed_password, $role);
        $stmt->execute();

        // Automatically log in the user after successful registration
        $_SESSION['user_id'] = $conn->insert_id;
        $_SESSION['user_name'] = $name;
        $_SESSION['user_email'] = $email;
        $_SESSION['user_role'] = $role; // Set the default role

        http_response_code(201); // Created
        echo json_encode(["success" => true, "message" => "Registration successful! You are now logged in.", "user_name" => $name]);
        $stmt->close();

    } catch (Exception $e) {
        http_response_code(500); // Internal Server Error
        echo json_encode(["success" => false, "message" => "Registration failed: " . $e->getMessage()]);
    }
}

function handleUserLogin($conn, $data) {
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    if (empty($email) || empty($password)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Email and password are required."]);
        return;
    }

    try {
        // Fetch user data, including the role
        $stmt = $conn->prepare("SELECT id, name, email, password, role FROM users WHERE email = ?");
        if ($stmt === false) throw new Exception("Failed to prepare statement: " . $conn->error);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            // Login successful
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role']; // *** THIS IS THE CRUCIAL LINE ***

            http_response_code(200); // OK
            echo json_encode(["success" => true, "message" => "Login successful!", "user_name" => $user['name'], "user_role" => $user['role']]);
        } else {
            // Login failed (invalid email or password)
            http_response_code(401); // Unauthorized
            echo json_encode(["success" => false, "message" => "Invalid email or password."]);
        }
    } catch (Exception $e) {
        http_response_code(500); // Internal Server Error
        echo json_encode(["success" => false, "message" => "Login failed: " . $e->getMessage()]);
    }
}

function handleUserLogout() {
    // Unset all session variables
    $_SESSION = array();

    // Destroy the session
    session_destroy();

    // Clear session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    http_response_code(200); // OK
    echo json_encode(["success" => true, "message" => "Logout successful."]);
}