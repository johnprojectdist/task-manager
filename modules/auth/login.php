<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (isLoggedIn()) {
    redirect('/task-manager/modules/dashboard/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitizeInput($_POST['email']);
    $password = $_POST['password'];
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE  email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        
        redirect('/task-manager/modules/dashboard/index.php');
    } else {
        $error = "Invalid credentials ";
    }
}
?> 

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Task Manager</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="/task-manager/assets/css/auth.css">
</head>
<body>
    <div class="auth-container">
        <div class="auth-card active">
            <h1>Welcome back</h1>
            <p>Log in to your account</p>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
           <form method="POST" class="auth-form" novalidate>
    <div class="mb-3">
        <label for="email" >Email:</label>
        <input type="text" 
               id="email" 
               name="email" 
               class="form-control <?php echo isset($error) ? 'is-invalid' : ''; ?>" 
               required>
        <?php if (isset($error)): ?>
            <div class="invalid-feedback"><?php echo $error; ?></div>
        <?php endif; ?>
    </div>

    <div class="mb-3">
        <label for="password" >Password:</label>
        <input type="password" 
               id="password" 
               name="password" 
               class="form-control <?php echo isset($error) ? 'is-invalid' : ''; ?>" 
               required>
    </div>

    <button type="submit" class="btn btn-primary w-100">Log in</button>
</form>

            
            <div class="auth-footer">
                Don't have an account? <a href="/task-manager/modules/auth/register.php">Sign up</a>
            </div>
        </div>
    </div>
</body>
</html>