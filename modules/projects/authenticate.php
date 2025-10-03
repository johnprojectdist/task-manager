<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

if (!isset($_GET['id'])) {
    $_SESSION['error'] = "Project ID not specified";
    redirect('/task-manager/modules/projects/');
}

$projectId = (int)$_GET['id'];
$db = getDB();

try {
    // Get project details
    $stmt = $db->prepare("SELECT id, name, password FROM projects WHERE id = ?");
    $stmt->execute([$projectId]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$project) {
        $_SESSION['error'] = "Project not found";
        redirect('/task-manager/modules/projects/');
    }

    // Check if project has password and user hasn't already authenticated
    if (!$project['password'] || isset($_SESSION['accessed_projects'][$projectId])) {
        redirect("/task-manager/modules/projects/view.php?id=$projectId");
    }

    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $password = $_POST['password'] ?? '';

        if (password_verify($password, $project['password'])) {
            // Store in session that user has accessed this project
            $_SESSION['accessed_projects'][$projectId] = true;
            $_SESSION['success'] = "Access granted";
            redirect("/task-manager/modules/projects/view.php?id=$projectId");
        } else {
            $_SESSION['error'] = "Incorrect password";
            redirect("/task-manager/modules/projects/authenticate.php?id=$projectId");
        }
    }
} catch (PDOException $e) {
    error_log("Project authentication error: " . $e->getMessage());
    $_SESSION['error'] = "Error accessing project";
    redirect('/task-manager/modules/projects/');
}

$pageTitle = "Authenticate | " . htmlspecialchars($project['name']);
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-4">
            <div class="card shadow">
                <div class="card-body p-4">
                    <h2 class="card-title text-center mb-4">Project Access</h2>
                    <p class="text-center mb-4">The project "<strong><?php echo htmlspecialchars($project['name']); ?></strong>" is password protected.</p>
                    
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
                    <?php endif; ?>
                    
                    <form method="POST">
                        <div class="mb-3">
                            <label for="password" class="form-label">Enter Password</label>
                            <input type="password" class="form-control" id="password" name="password" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Continue</button>
                    </form>
                    
                    <div class="text-center mt-3">
                        <a href="/task-manager/modules/projects/view.php" class="text-muted">Back to Projects</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>