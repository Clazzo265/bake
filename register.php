<?php
// C:\xampp\htdocs\bakery\register.php
$page_title = "Register - Our Bakery";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/db_connect.php';

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$registration_message = '';
$message_type = ''; // 'success' or 'error'

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $address = trim($_POST['address'] ?? '');

    // Basic validation
    if (empty($email) || empty($password) || empty($name) || empty($address)) {
        $registration_message = "All fields are required.";
        $message_type = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $registration_message = "Invalid email format.";
        $message_type = 'error';
    } elseif (strlen($password) < 6) { // Example password strength
        $registration_message = "Password must be at least 6 characters long.";
        $message_type = 'error';
    } else {
        // Hash the password securely
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // In a real application, you would send an API call to /api/users.php (POST)
        // or directly insert into the database here.

        // Check if email already exists (important before inserting)
        $stmt_check = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt_check->bind_param("s", $email);
        $stmt_check->execute();
        $stmt_check->store_result();

        if ($stmt_check->num_rows > 0) {
            $registration_message = "Email already registered. Please log in.";
            $message_type = 'error';
        } else {
            // Prepare and execute the insert statement
            $stmt_insert = $conn->prepare("INSERT INTO users (email, password, name, address) VALUES (?, ?, ?, ?)");
            $stmt_insert->bind_param("ssss", $email, $hashed_password, $name, $address);

            if ($stmt_insert->execute()) {
                $registration_message = "Registration successful! You can now log in.";
                $message_type = 'success';
                // Optionally log the user in directly
                // $_SESSION['user_id'] = $conn->insert_id;
                // $_SESSION['user_name'] = $name;
                // header("Location: index.php");
                // exit();
            } else {
                $registration_message = "Registration failed: " . $conn->error;
                $message_type = 'error';
            }
            $stmt_insert->close();
        }
        $stmt_check->close();
    }
}
?>

<h1>Register</h1>

<?php if ($registration_message): ?>
    <p style="color: <?php echo ($message_type === 'success' ? 'green' : 'red'); ?>;"><?php echo $registration_message; ?></p>
<?php endif; ?>

<form action="register.php" method="POST">
    <div class="form-group">
        <label for="name">Name:</label>
        <input type="text" id="name" name="name" required value="<?php echo htmlspecialchars($name ?? ''); ?>">
    </div>
    <div class="form-group">
        <label for="email">Email:</label>
        <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($email ?? ''); ?>">
    </div>
    <div class="form-group">
        <label for="password">Password:</label>
        <input type="password" id="password" name="password" required>
    </div>
    <div class="form-group">
        <label for="address">Address:</label>
        <textarea id="address" name="address" rows="3" required><?php echo htmlspecialchars($address ?? ''); ?></textarea>
    </div>
    <button type="submit" class="btn">Register</button>
</form>

<p>Already have an account? <a href="login.php">Login here</a>.</p>

<?php require_once __DIR__ . '/includes/footer.php'; ?>