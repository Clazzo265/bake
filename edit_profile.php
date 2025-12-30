<?php
$page_title = "Edit Profile - Our Bakery";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/db_connect.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: /bakery/login.php?redirect=edit_profile.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user = null;
$error_message = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = filter_input(INPUT_POST, 'name', FILTER_SANITIZE_STRING);
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $phone = filter_input(INPUT_POST, 'phone', FILTER_SANITIZE_STRING);

    if (empty($name) || empty($email) || empty($phone)) {
        $error_message = "All fields are required.";
    } elseif (!preg_match("/^\+265[0-9]{9}$/", $phone)) {
        $error_message = "Invalid phone number format. Use +265 followed by 9 digits.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Invalid email format.";
    } else {
        try {
            $stmt = $conn->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?");
            if ($stmt === false) {
                throw new Exception("Failed to prepare statement: " . $conn->error);
            }
            $stmt->bind_param("sssi", $name, $email, $phone, $user_id);
            $stmt->execute();
            if ($stmt->affected_rows > 0) {
                $success_message = "Profile updated successfully.";
            } else {
                $error_message = "No changes made to profile.";
            }
            $stmt->close();
        } catch (Exception $e) {
            $error_message = "Error updating profile: " . $e->getMessage();
        }
    }
}

// Fetch user details
try {
    $stmt = $conn->prepare("SELECT name, email, phone FROM users WHERE id = ?");
    if ($stmt === false) {
        throw new Exception("Failed to prepare statement: " . $conn->error);
    }
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
} catch (Exception $e) {
    $error_message = "Error fetching user details: " . $e->getMessage();
}
$conn->close();
?>

<h1>Edit Profile</h1>

<?php if (!empty($error_message)): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
<?php endif; ?>
<?php if (!empty($success_message)): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($success_message); ?></div>
<?php endif; ?>

<?php if ($user): ?>
    <form method="POST" id="edit-profile-form">
        <div class="form-group">
            <label for="name">Full Name *</label>
            <input type="text" class="form-control" id="name" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>
        </div>
        <div class="form-group">
            <label for="email">Email Address *</label>
            <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
        </div>
        <div class="form-group">
            <label for="phone">Phone Number (+265) *</label>
            <input type="tel" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" pattern="\+265[0-9]{9}" placeholder="+265999123456" required>
        </div>
        <button type="submit" class="btn btn-primary">Update Profile</button>
        <a href="/bakery/profile.php" class="btn">Cancel</a>
    </form>
<?php else: ?>
    <div class="alert alert-danger">User profile not found.</div>
<?php endif; ?>

<script src="/bakery/public/js/scripts.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const form = document.getElementById('edit-profile-form');
        if (form) {
            form.addEventListener('submit', (event) => {
                const phone = form.querySelector('#phone').value;
                if (!/^\+265[0-9]{9}$/.test(phone)) {
                    event.preventDefault();
                    showToast('Invalid phone number format. Use +265 followed by 9 digits.', 'error');
                }
            });
        }
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>