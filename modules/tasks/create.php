<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}
$pdo = getDB();
// Check if user has permission to create tasks
if ($_SESSION['role'] === 'member') {
    // Members can only create tasks if assigned to the project
    // Additional checks would be needed here
    $_SESSION['error'] = "You don't have permmission to crate task";
    redirect('/task-manager/modules/tasks/error.php');

}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = sanitizeInput($_POST['title']);
    $description = sanitizeInput($_POST['description']);
    $projectId = $_POST['project_id'];
    $assignedTo = $_POST['assigned_to'];
    $priority = $_POST['priority'];
    $dueDate = $_POST['due_date'];

    try {
        $stmt = $pdo->prepare("INSERT INTO tasks 
                             (project_id, title, description, assigned_to, created_by, priority, due_date) 
                             VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $projectId, 
            $title, 
            $description, 
            $assignedTo, 
            $_SESSION['user_id'], 
            $priority, 
            $dueDate
        ]);

        // Create notification for assigned user
        $taskId = $pdo->lastInsertId();
        $stmt = $pdo->prepare("INSERT INTO notifications 
                             (user_id, title, message, type, related_id) 
                             VALUES (?, ?, ?, 'task_assignment', ?)");
        $stmt->execute([
            $assignedTo,
            "New Task Assigned",
            "You have been assigned a new task: $title",
            $taskId
        ]);

        $_SESSION['success'] = "Task created successfully!";
        // redirect("/task-manager/modules/tasks/view.php?id=$taskId");
    } catch (PDOException $e) {
        $error = "Error creating task: " . $e->getMessage();
    }
}

// Get projects this user can assign tasks to
$projects = [];
$members = [];

if ($_SESSION['role'] === 'admin') {
    $projects = $pdo->query("SELECT * FROM projects")->fetchAll(PDO::FETCH_ASSOC);
    $members = $pdo->query("SELECT id, full_name FROM users")->fetchAll(PDO::FETCH_ASSOC);
} else {
    // For managers/members, only show projects they're part of
    $userId = $_SESSION['user_id'];
    $stmt = $pdo->prepare("SELECT p.* FROM projects p
                          JOIN teams t ON p.team_id = t.id
                          JOIN team_members tm ON t.id = tm.team_id
                          WHERE tm.user_id = ?");
    $stmt->execute([$userId]);
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get team members to assign to
    $stmt = $pdo->prepare("SELECT u.id, u.full_name FROM users u
                          JOIN team_members tm ON u.id = tm.user_id
                          JOIN teams t ON tm.team_id = t.id
                          JOIN projects p ON t.id = p.team_id
                          WHERE p.id IN (" . implode(',', array_column($projects, 'id')) . ")
                          AND u.id != ?");
    $stmt->execute([$userId]);
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Task | Task Manager</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../../includes/header.php'; ?>
    
    <main class="main-content">
        <div class="content-header">
            <h1>Create New Task</h1>
        </div>

        <div class="content-body">
            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>

            <form class="task-form" method="POST">
                <div class="form-group">
                    <label for="title">Task Title*</label>
                    <input type="text" id="title" name="title" required>
                </div>

                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" rows="4"></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="project_id">Project*</label>
                        <select id="project_id" name="project_id" required>
                            <option value="">Select Project</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo $project['id']; ?>">
                                    <?php echo htmlspecialchars($project['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="assigned_to">Assign To*</label>
                        <select id="assigned_to" name="assigned_to" required>
                            <option value="">Select Team Member</option>
                            <?php foreach ($members as $member): ?>
                                <option value="<?php echo $member['id']; ?>">
                                    <?php echo htmlspecialchars($member['full_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="priority">Priority</label>
                        <select id="priority" name="priority">
                            <option value="low">Low</option>
                            <option value="medium" selected>Medium</option>
                            <option value="high">High</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="due_date">Due Date</label>
                        <input type="datetime-local" id="due_date" name="due_date">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">Create Task</button>
                    <a href="/task-manager/modules/dashboard/index.php" class="btn-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>