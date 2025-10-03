<?php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (isLoggedIn()) {
    redirect('/task-manager/modules/dashboard/');
}

$errors = [];
$email = $full_name = $role = '';
$key="devu";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitizeInput($_POST['email']);
    $full_name = sanitizeInput($_POST['full_name']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = isset($_POST["role_selection"]) ? sanitizeInput($_POST["role_selection"]) : '';
    $secrect_key = isset($_POST["secrect-key"]) ? sanitizeInput($_POST["secrect-key"]) : '';

    // Validation
    if (empty($email)) {
        $errors['email'] = 'Email is required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email';
    }

    if (empty($full_name)) {
        $errors['full_name'] = 'Full name is required';
    }

    if (empty($password)) {
        $errors['password'] = 'Password is required';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters';
    }

    if ($password !== $confirm_password) {
        $errors['confirm_password'] = 'Passwords do not match';
    }

    if (empty($role) || !in_array($role, ['admin',  'member'])) {
        $errors['role'] = 'Invalid role selected';
    }

    if($role==="admin" && $secrect_key!=$key){
        $errors['role'] = 'Invalid Secrect Key';
    }

    // Check if email already exists
    $db = getDB();
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $errors['email'] = 'Email already exists';
    }

    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_BCRYPT);

        try {
            $stmt = $db->prepare("INSERT INTO users (email, password, full_name, role) VALUES (?, ?, ?, ?)");
            $stmt->execute([$email, $hashed_password, $full_name, $role]);

            $_SESSION['success'] = 'Registration successful! Please login.';
            redirect('/task-manager/modules/auth/login.php');
        } catch (PDOException $e) {
            error_log("Registration error: " . $e->getMessage());
            $errors[] = 'Registration failed. Please try again.';
        }
    }
}

$pageTitle = "Register";
include __DIR__ . '/../../includes/header.php';
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow">
                <div class="card-body p-4">
                    <h2 class="card-title text-center mb-4">Create Account</h2>

                    <form method="POST" novalidate>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control <?php echo isset($errors['email']) ? 'is-invalid' : ''; ?>" 
                                   id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
                            <?php if (isset($errors['email'])): ?>
                                <div class="invalid-feedback"><?php echo $errors['email']; ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="full_name" class="form-label">Full Name</label>
                            <input type="text" class="form-control <?php echo isset($errors['full_name']) ? 'is-invalid' : ''; ?>" 
                                   id="full_name" name="full_name" value="<?php echo htmlspecialchars($full_name); ?>" required>
                            <?php if (isset($errors['full_name'])): ?>
                                <div class="invalid-feedback"><?php echo $errors['full_name']; ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control <?php echo isset($errors['password']) ? 'is-invalid' : ''; ?>" 
                                   id="password" name="password" required>
                            <?php if (isset($errors['password'])): ?>
                                <div class="invalid-feedback"><?php echo $errors['password']; ?></div>
                            <?php endif; ?>
                            <small class="form-text text-muted">At least 8 characters</small>
                        </div>

                        <div class="mb-3">
                            <label for="confirm_password" class="form-label">Confirm Password</label>
                            <input type="password" class="form-control <?php echo isset($errors['confirm_password']) ? 'is-invalid' : ''; ?>" 
                                   id="confirm_password" name="confirm_password" required>
                            <?php if (isset($errors['confirm_password'])): ?>
                                <div class="invalid-feedback"><?php echo $errors['confirm_password']; ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Role Selection</label><br>

                            <input type="radio" id="role_admin" name="role_selection" value="admin" <?php if ($role === 'admin') echo 'checked'; ?>>
                            <label for="role_admin">Admin</label><br>

                           

                            <input type="radio" id="role_member" name="role_selection" value="member" <?php if ($role === 'member') echo 'checked'; ?>>
                            <label for="role_member">Member</label>

                            <?php if (isset($errors['role'])): ?>
                                <div class="text-danger mt-1"><?php echo $errors['role']; ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="secrect-key" class="form-label">If you Are Admin Enter secrect-key</label>
                            <input type="text" class="form-control" id="secrect-key" name="secrect-key">

                        </div>

                        <button type="submit" class="btn btn-primary w-100">Register</button>
                    </form>

                    <div class="text-center mt-3">
                        Already have an account? <a href="/task-manager/modules/auth/login.php">Login here</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
