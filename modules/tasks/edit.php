<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

if (!isset($_GET['id'])) {
    $_SESSION['error'] = "Task ID not specified";
    redirect('/task-manager/modules/dashboard/index.php');
}

$taskId = (int)$_GET['id'];
$db = getDB();
$userId = $_SESSION['user_id'];

// Get task details
try {
    $stmt = $db->prepare("SELECT * FROM tasks WHERE id = ?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$task) {
        $_SESSION['error'] = "Task not found";
        redirect('/task-manager/modules/dashboard/index.php');
    }

    // Check if user has permission to edit this task
    if (getUserRole() !== 'admin' && $task['created_by'] !== $userId) {
        $_SESSION['error'] = "You don't have permission to edit this task";
        redirect('/task-manager/modules/dashboard/index.php');
    }

} catch (PDOException $e) {
    error_log("Task edit error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading task details";
    redirect('/task-manager/modules/dashboard/index.php');
}

// Get projects and team members for dropdowns
$projects = [];
$members = [];

try {
    if (getUserRole() === 'admin') {
        $projects = $db->query("SELECT id, name FROM projects")->fetchAll(PDO::FETCH_ASSOC);
        $members = $db->query("SELECT id, full_name FROM users")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        // For non-admins, only show projects they're part of
        $stmt = $db->prepare("SELECT p.id, p.name FROM projects p
                             JOIN teams t ON p.team_id = t.id
                             JOIN team_members tm ON t.id = tm.team_id
                             WHERE tm.user_id = ?");
        $stmt->execute([$userId]);
        $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get team members to assign to
        if (!empty($projects)) {
            $stmt = $db->prepare("SELECT u.id, u.full_name FROM users u
                                JOIN team_members tm ON u.id = tm.user_id
                                JOIN teams t ON tm.team_id = t.id
                                JOIN projects p ON t.id = p.team_id
                                WHERE p.id IN (" . implode(',', array_column($projects, 'id')) . ")");
            $stmt->execute();
            $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (PDOException $e) {
    error_log("Project/member fetch error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading project/member data";
    // redirect("/task-manager/modules/tasks/view.php?id=$taskId");
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = sanitizeInput($_POST['title']);
    $description = sanitizeInput($_POST['description']);
    $projectId = $_POST['project_id'];
    $assignedTo = $_POST['assigned_to'];
    $priority = $_POST['priority'];
    $dueDate = $_POST['due_date'] ?: null;
    $status = $_POST['status'];

    // Validation
    $errors = [];
    if (empty($title)) {
        $errors['title'] = 'Title is required';
    }
    if (empty($projectId)) {
        $errors['project_id'] = 'Project is required';
    }
    if (empty($assignedTo)) {
        $errors['assigned_to'] = 'Assignee is required';
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();

            // Update task
            $stmt = $db->prepare("UPDATE tasks SET 
                                title = ?, 
                                description = ?, 
                                project_id = ?, 
                                assigned_to = ?, 
                                priority = ?, 
                                due_date = ?, 
                                status = ?,
                                updated_at = NOW()
                                WHERE id = ?");
            $stmt->execute([
                $title, 
                $description, 
                $projectId, 
                $assignedTo, 
                $priority, 
                $dueDate, 
                $status,
                $taskId
            ]);

            // If status changed to completed, set completed_at
            if ($status === 'completed' && $task['status'] !== 'completed') {
                $stmt = $db->prepare("UPDATE tasks SET completed_at = NOW() WHERE id = ?");
                $stmt->execute([$taskId]);
            }

            // If assigned_to changed, create notification
            if ($assignedTo != $task['assigned_to']) {
                $stmt = $db->prepare("INSERT INTO notifications 
                                    (user_id, title, message, type, related_id) 
                                    VALUES (?, ?, ?, 'task_assignment', ?)");
                $stmt->execute([
                    $assignedTo,
                    "Task Reassigned",
                    "You have been assigned to a task: $title",
                    $taskId
                ]);
            }

            $db->commit();

            $_SESSION['success'] = "Task updated successfully!";
            // redirect("/task-manager/modules/tasks/view.php?id=$taskId");
            redirect("/task-manager/modules/dashboard/index.php");
        } catch (PDOException $e) {
            $db->rollBack();
            error_log("Task update error: " . $e->getMessage());
            $_SESSION['error'] = "Error updating task";
            redirect("/task-manager/modules/tasks/edit.php?id=$taskId");
        }
    }
}

$pageTitle = "Edit Task: " . htmlspecialchars($task['title']);
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Edit Task</h2>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label for="title" class="form-label">Title*</label>
                            <input type="text" class="form-control <?php echo isset($errors['title']) ? 'is-invalid' : ''; ?>" 
                                   id="title" name="title" value="<?php echo htmlspecialchars($task['title']); ?>" required>
                            <?php if (isset($errors['title'])): ?>
                                <div class="invalid-feedback"><?php echo $errors['title']; ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="4"><?php echo htmlspecialchars($task['description']); ?></textarea>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="project_id" class="form-label">Project*</label>
                                <select class="form-select <?php echo isset($errors['project_id']) ? 'is-invalid' : ''; ?>" 
                                        id="project_id" name="project_id" required>
                                    <option value="">Select Project</option>
                                    <?php foreach ($projects as $project): ?>
                                        <option value="<?php echo $project['id']; ?>" 
                                            <?php echo $project['id'] == $task['project_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($project['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['project_id'])): ?>
                                    <div class="invalid-feedback"><?php echo $errors['project_id']; ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-6">
                                <label for="assigned_to" class="form-label">Assign To*</label>
                                <select class="form-select <?php echo isset($errors['assigned_to']) ? 'is-invalid' : ''; ?>" 
                                        id="assigned_to" name="assigned_to" required>
                                    <option value="">Select Team Member</option>
                                    <?php foreach ($members as $member): ?>
                                        <option value="<?php echo $member['id']; ?>" 
                                            <?php echo $member['id'] == $task['assigned_to'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($member['full_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['assigned_to'])): ?>
                                    <div class="invalid-feedback"><?php echo $errors['assigned_to']; ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label for="priority" class="form-label">Priority</label>
                                <select class="form-select" id="priority" name="priority">
                                    <option value="low" <?php echo $task['priority'] === 'low' ? 'selected' : ''; ?>>Low</option>
                                    <option value="medium" <?php echo $task['priority'] === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                    <option value="high" <?php echo $task['priority'] === 'high' ? 'selected' : ''; ?>>High</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label for="due_date" class="form-label">Due Date</label>
                                <input type="datetime-local" class="form-control" id="due_date" name="due_date" 
                                       value="<?php echo $task['due_date'] ? date('Y-m-d\TH:i', strtotime($task['due_date'])) : ''; ?>">
                            </div>

                            <div class="col-md-4">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="todo" <?php echo $task['status'] === 'todo' ? 'selected' : ''; ?>>To Do</option>
                                    <option value="in_progress" <?php echo $task['status'] === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                    <option value="completed" <?php echo $task['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                </select>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between">
                            <a href="/task-manager/modules/dashboard/index.php" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">Update Task</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>