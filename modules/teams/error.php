<?php
 require_once __DIR__ . '/../../includes/functions.php';

 if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

  include __DIR__ . '/../../includes/header.php'; 
$errorMessage = $_SESSION['error'] ?? "An unexpected error occurred.";
unset($_SESSION['error']); 

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Error | Task Manager</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
   
    
    <main class="container mt-5">
        <div class="alert alert-danger text-center">
            <h4 class="alert-heading">Oops!</h4>
            <p><?php echo htmlspecialchars($errorMessage); ?></p>
            <hr>
            <a href="/task-manager/modules/dashboard/" class="btn btn-primary">Go to Dashboard</a>
        </div>
    </main>

    
</body>
</html>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
