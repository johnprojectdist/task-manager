<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

$db = getDB();
$userId = $_SESSION['user_id'];
$userRole = getUserRole();

if (!isset($_GET['id'])) {
    // Show list of projects the user has access to
    $userId = $_SESSION['user_id'];
    $projects = [];
    
    try {
        if (isAdmin()) {
            $stmt = $db->query("
                SELECT p.*, t.name as team_name, 
                       COUNT(DISTINCT tsk.id) as task_count,
                       SUM(CASE WHEN tsk.status = 'completed' THEN 1 ELSE 0 END) as completed_tasks
                FROM projects p
                LEFT JOIN teams t ON p.team_id = t.id
                LEFT JOIN tasks tsk ON p.id = tsk.project_id
                GROUP BY p.id
                ORDER BY p.created_at DESC
            ");
            $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $db->prepare("
                SELECT p.*, t.name as team_name,
                       COUNT(DISTINCT tsk.id) as task_count,
                       SUM(CASE WHEN tsk.status = 'completed' THEN 1 ELSE 0 END) as completed_tasks
                FROM projects p
                JOIN teams t ON p.team_id = t.id
                JOIN team_members tm ON t.id = tm.team_id
                LEFT JOIN tasks tsk ON p.id = tsk.project_id
                WHERE tm.user_id = ?
                GROUP BY p.id
                ORDER BY p.created_at DESC
            ");
            $stmt->execute([$userId]);
            $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($projects)) {
            $_SESSION['error'] = "No projects found";
            redirect('/task-manager/modules/projects/error.php');
        }

        // Display projects list
        include __DIR__ . '/../../includes/header.php';
        ?>
        <div class="container">
            <div class="row justify-content-between mb-4">
                <div class="col">
                    <h2>Projects</h2>
                </div>
                <?php if ($_SESSION['role'] !== 'member'): ?>
                <div class="col text-end">
                    <a href="/task-manager/modules/projects/create.php" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Create New Project
                    </a>
                </div>
                <?php endif; ?>
            </div>

            <div class="row row-cols-1 row-cols-md-3 g-4">
                <?php foreach ($projects as $project): ?>
                    <div class="col">
                        <div class="card h-100">
                            <div class="card-body">
                                <h5 class="card-title"><?php echo htmlspecialchars($project['name']); ?></h5>
                                <div class="mb-2">
                                    <span class="badge bg-primary"><?php echo htmlspecialchars($project['team_name']); ?></span>
                                    <span class="badge bg-<?php 
                                        echo $project['status'] === 'completed' ? 'success' : 
                                            ($project['status'] === 'in_progress' ? 'primary' : 'secondary'); 
                                    ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $project['status'])); ?>
                                    </span>
                                </div>
                                <p class="card-text">
                                    <?php echo htmlspecialchars(substr($project['description'] ?: 'No description provided', 0, 100)) . '...'; ?>
                                </p>
                                <div class="mb-3">
                                    <small class="text-muted">
                                        <?php echo $project['task_count']; ?> tasks 
                                        (<?php echo $project['completed_tasks']; ?> completed)
                                    </small>
                                </div>
                                <a href="/task-manager/modules/projects/view.php?id=<?php echo $project['id']; ?>" 
                                   class="btn btn-outline-primary btn-sm">
                                    View Details
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        include __DIR__ . '/../../includes/footer.php';
        exit;
    } catch (PDOException $e) {
        error_log("Projects list error: " . $e->getMessage());
        $_SESSION['error'] = "Error loading projects list";
        redirect('/task-manager/modules/projects/error.php');
    }
}

$projectId = (int)$_GET['id'];
$db = getDB();
$userId = $_SESSION['user_id'];

try {
    // Get project details
    $stmt = $db->prepare("
        SELECT p.*, t.name as team_name, u.full_name as created_by_name
        FROM projects p
        JOIN teams t ON p.team_id = t.id
        JOIN users u ON p.created_by = u.id
        WHERE p.id = ?
    ");
    $stmt->execute([$projectId]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$project) {
        $_SESSION['error'] = "Project not found";
        redirect('/task-manager/modules/projects/error.php');
    }

    // Check if project is password protected
    if ($project['password'] && !isset($_SESSION['accessed_projects'][$projectId])) {
        redirect("/task-manager/modules/projects/authenticate.php?id=$projectId");
    }

    // Check if user is part of the team
    $stmt = $db->prepare("
        SELECT 1 FROM team_members
        WHERE team_id = ? AND user_id = ?
    ");
    $stmt->execute([$project['team_id'], $userId]);
    $isTeamMember = $stmt->fetch();

    if ($_SESSION['role'] !== 'admin' && !$isTeamMember) {
        $_SESSION['error'] = "You don't have permission to view this project";
        redirect('/task-manager/modules/projects/error.php');
    }

    // Get project tasks
    $stmt = $db->prepare("
        SELECT t.*, u.full_name as assigned_to_name
        FROM tasks t
        JOIN users u ON t.assigned_to = u.id
        WHERE t.project_id = ?
        ORDER BY 
            CASE WHEN t.due_date IS NULL THEN 1 ELSE 0 END,
            t.due_date ASC,
            CASE t.priority 
                WHEN 'high' THEN 1
                WHEN 'medium' THEN 2
                WHEN 'low' THEN 3
                ELSE 4
            END
    ");
    $stmt->execute([$projectId]);
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get team members
    $stmt = $db->prepare("
        SELECT u.id, u.full_name, u.email, tm.role as team_role
        FROM users u
        JOIN team_members tm ON u.id = tm.user_id
        WHERE tm.team_id = ?
    ");
    $stmt->execute([$project['team_id']]);
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Project view error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading project details";
    redirect('/task-manager/modules/projects/error.php');
}

$pageTitle = "Project: " . htmlspecialchars($project['name']);
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row">
        <div class="col-md-8">
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h2 class="card-title mb-0"><?php echo htmlspecialchars($project['name']); ?></h2>
                    <div>
                        <span class="badge bg-primary"><?php echo htmlspecialchars($project['team_name']); ?></span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <h5 class="mb-2">Description</h5>
                        <div class="project-description">
                            <?php echo nl2br(htmlspecialchars($project['description'] ?: 'No description provided')); ?>
                        </div>
                    </div>
                    
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <h5 class="mb-2">Details</h5>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item px-0">
                                    <strong>Team:</strong> <?php echo htmlspecialchars($project['team_name']); ?>
                                </li>
                                <li class="list-group-item px-0">
                                    <strong>Created By:</strong> <?php echo htmlspecialchars($project['created_by_name']); ?>
                                </li>
                                <li class="list-group-item px-0">
                                    <strong>Status:</strong> 
                                    <span class="badge bg-<?php 
                                        echo $project['status'] === 'completed' ? 'success' : 
                                            ($project['status'] === 'in_progress' ? 'primary' : 'secondary'); 
                                    ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $project['status'])); ?>
                                    </span>
                                </li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h5 class="mb-2">Timeline</h5>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item px-0">
                                    <strong>Created:</strong> 
                                    <?php echo date('M j, Y', strtotime($project['created_at'])); ?>
                                </li>
                                <?php if ($project['start_date']): ?>
                                <li class="list-group-item px-0">
                                    <strong>Start Date:</strong> 
                                    <?php echo date('M j, Y', strtotime($project['start_date'])); ?>
                                </li>
                                <?php endif; ?>
                                <?php if ($project['end_date']): ?>
                                <li class="list-group-item px-0">
                                    <strong>End Date:</strong> 
                                    <?php echo date('M j, Y', strtotime($project['end_date'])); ?>
                                    <?php if (strtotime($project['end_date']) < time() && $project['status'] !== 'completed'): ?>
                                        <span class="badge bg-danger ms-2">Overdue</span>
                                    <?php endif; ?>
                                </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                    
                    <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'manager'): ?>
                    <div class="project-actions mb-4">
                        <h5 class="mb-2">Project Actions</h5>
                        <div class="d-flex gap-2">
                            <a href="/task-manager/modules/projects/edit.php?id=<?php echo $projectId; ?>" class="btn btn-outline-secondary me-2">
                                <i class="bi bi-pencil"></i> Edit
                            </a>
                            <a href="/task-manager/modules/tasks/create.php?project_id=<?php echo $projectId; ?>" class="btn btn-outline-primary me-2">
                                <i class="bi bi-plus-circle"></i> Add Task
                            </a>
                            <?php if ($_SESSION['role'] === 'admin' || $project['created_by'] == $userId): ?>
                                <form method="POST" action="/task-manager/modules/projects/delete.php" onsubmit="return confirm('Are you sure you want to delete this project? All tasks will also be deleted.');">
                                    <input type="hidden" name="project_id" value="<?php echo $projectId; ?>">
                                    <button type="submit" class="btn btn-outline-danger">
                                        <i class="bi bi-trash"></i> Delete
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="card mb-4">
                <div class="card-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Tasks</h5>
                        <span class="badge bg-primary"><?php echo count($tasks); ?> tasks</span>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (empty($tasks)): ?>
                        <p class="text-muted">No tasks found for this project.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Task</th>
                                        <th>Assigned To</th>
                                        <th>Priority</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tasks as $task): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($task['title']); ?></td>
                                            <td><?php echo htmlspecialchars($task['assigned_to_name']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $task['priority'] === 'high' ? 'danger' : 
                                                        ($task['priority'] === 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($task['priority']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($task['due_date']): ?>
                                                    <?php echo date('M j, Y', strtotime($task['due_date'])); ?>
                                                    <?php if (strtotime($task['due_date']) < time() && $task['status'] !== 'completed'): ?>
                                                        <span class="badge bg-danger">Overdue</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    No deadline
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $task['status'] === 'completed' ? 'success' : 
                                                        ($task['status'] === 'in_progress' ? 'primary' : 'secondary'); 
                                                ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $task['status'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <!-- <a href="/task-manager/modules/tasks/view.php?id=<?php echo $task['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye"></i>
                                                </a> -->
                                                <?php if ($_SESSION['role'] === 'admin' || $task['created_by'] == $userId): ?>
                                                    <a href="/task-manager/modules/tasks/edit.php?id=<?php echo $task['id']; ?>" class="btn btn-sm btn-outline-secondary"style="margin-left: 8px;">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">Team Members</h5>
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-flush">
                        <?php foreach ($members as $member): ?>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <div>
                                    <strong><?php echo htmlspecialchars($member['full_name']); ?></strong>
                                    <div class="text-muted small"><?php echo htmlspecialchars($member['email']); ?></div>
                                </div>
                                <span class="badge bg-<?php echo $member['team_role'] === 'manager' ? 'primary' : 'secondary'; ?>">
                                    <?php echo ucfirst($member['team_role']); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Project Progress</h5>
                </div>
                <div class="card-body">
                    <?php
                    $totalTasks = count($tasks);
                    $completedTasks = array_reduce($tasks, function($carry, $task) {
                        return $carry + ($task['status'] === 'completed' ? 1 : 0);
                    }, 0);
                    $progress = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0;
                    ?>
                    
                    <div class="progress mb-3" style="height: 20px;">
                        <div class="progress-bar bg-success" role="progressbar" 
                             style="width: <?php echo $progress; ?>%;" 
                             aria-valuenow="<?php echo $progress; ?>" 
                             aria-valuemin="0" 
                             aria-valuemax="100">
                            <?php echo $progress; ?>%
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <span class="badge bg-success"><?php echo $completedTasks; ?> completed</span>
                        <span class="badge bg-secondary"><?php echo $totalTasks - $completedTasks; ?> remaining</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>