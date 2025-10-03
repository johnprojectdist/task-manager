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

// Initialize variables
$tasks = [];
$taskId = isset($_GET['id']) ? (int)$_GET['id'] : null;

if ($taskId === null) {
    // Show all tasks
    try {
        if ($userRole === 'admin') {
            $stmt = $db->prepare("
                SELECT t.*, 
                       p.name as project_name,
                       u_assigned.full_name as assigned_to_name,
                       u_created.full_name as created_by_name
                FROM tasks t
                LEFT JOIN projects p ON t.project_id = p.id
                LEFT JOIN users u_assigned ON t.assigned_to = u_assigned.id
                LEFT JOIN users u_created ON t.created_by = u_created.id
                WHERE t.created_by = ? OR t.assigned_to = ?
                ORDER BY t.created_at DESC");
            $stmt->execute([$userId, $userId]);
        } else {
            $stmt = $db->prepare("
                SELECT t.*, 
                       p.name as project_name,
                       u_assigned.full_name as assigned_to_name,
                       u_created.full_name as created_by_name
                FROM tasks t
                LEFT JOIN projects p ON t.project_id = p.id
                LEFT JOIN users u_assigned ON t.assigned_to = u_assigned.id
                LEFT JOIN users u_created ON t.created_by = u_created.id
                WHERE t.assigned_to = ?
                ORDER BY t.created_at DESC");
            $stmt->execute([$userId]);
        }
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error loading tasks: " . $e->getMessage());
        $_SESSION['error'] = "Error loading tasks list";
        redirect('/task-manager/modules/dashboard/index.php');
    }
} else {
$db = getDB();
$userId = $_SESSION['user_id'];

try {
    // Get task details
    $stmt = $db->prepare("
        SELECT t.*, 
               p.name as project_name,
               u_assigned.full_name as assigned_to_name,
               u_created.full_name as created_by_name
        FROM tasks t
        LEFT JOIN projects p ON t.project_id = p.id
        LEFT JOIN users u_assigned ON t.assigned_to = u_assigned.id
        LEFT JOIN users u_created ON t.created_by = u_created.id
        WHERE t.id = ?
    ");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$task) {
        $_SESSION['error'] = "Task not found";
        redirect('/task-manager/modules/tasks/error.php');
    }

    // Check if user has permission to view this task
    if ($userRole !== 'admin' && $task['assigned_to'] !== $userId && $task['created_by'] !== $userId) {
        // Check if user is in the same team as the task
        $stmt = $db->prepare("
            SELECT 1 FROM team_members tm
            JOIN projects p ON tm.team_id = p.team_id
            WHERE p.id = ? AND tm.user_id = ?
        ");
        $stmt->execute([$task['project_id'], $userId]);
        if (!$stmt->fetch()) {
            $_SESSION['error'] = "You don't have permission to view this task";
            redirect('/task-manager/modules/tasks/error.php');
        }
    }

    // Get task comments
    $stmt = $db->prepare("
        SELECT tc.*, u.full_name, u.username
        FROM task_comments tc
        JOIN users u ON tc.user_id = u.id
        WHERE tc.task_id = ?
        ORDER BY tc.created_at DESC
    ");
    $stmt->execute([$taskId]);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Task view error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading task details";
    redirect('/task-manager/modules/tasks/error.php');
}
}
$pageTitle = isset($task) ? "Task: " . htmlspecialchars($task['title']) : "Tasks";
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <?php if (!isset($task) && !empty($tasks)): ?>
        <!-- Show task list -->
        <div class="row">
            <div class="col-12">
                <div class="card mb-4">
                    <div class="card-header">
                        <h2 class="card-title mb-0">Tasks</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Project</th>
                                        <th>Assigned To</th>
                                        <th>Status</th>
                                        <th>Due Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tasks as $t): ?>
                                    <tr>
                                        <td><a ><?php echo htmlspecialchars($t['title']); ?></a></td>
                                        <td><?php echo htmlspecialchars($t['project_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($t['assigned_to_name'] ?? 'Unassigned'); ?></td>
                                        <td><span class="badge bg-<?php echo $t['status'] === 'completed' ? 'success' : ($t['status'] === 'in_progress' ? 'primary' : 'secondary'); ?>"><?php echo ucfirst(str_replace('_', ' ', $t['status'])); ?></span></td>
                                        <td><?php echo $t['due_date'] ? date('M j, Y', strtotime($t['due_date'])) : 'No deadline'; ?></td>
                                        <td>
                                            <a href="edit.php?id=<?php echo $t['id']; ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php elseif (isset($task)): ?>
    <div class="row">
        <div class="col-md-8">
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h2 class="card-title mb-0"><?php echo htmlspecialchars($task['title']); ?></h2>
                    <div>
                        <span class="badge bg-<?php 
                            echo $task['priority'] === 'high' ? 'danger' : 
                                ($task['priority'] === 'medium' ? 'warning' : 'success'); 
                        ?> me-2">
                            <?php echo ucfirst($task['priority']); ?>
                        </span>
                        <span class="badge bg-<?php 
                            echo $task['status'] === 'completed' ? 'success' : 
                                ($task['status'] === 'in_progress' ? 'primary' : 'secondary'); 
                        ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $task['status'])); ?>
                        </span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <h5 class="mb-2">Description</h5>
                        <div class="task-description">
                            <?php echo nl2br(htmlspecialchars($task['description'] ?: 'No description provided')); ?>
                        </div>
                    </div>
                    
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <h5 class="mb-2">Details</h5>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item px-0">
                                    <strong>Project:</strong> 
                                    <?php echo $task['project_name'] ? htmlspecialchars($task['project_name']) : 'None'; ?>
                                </li>
                                <li class="list-group-item px-0">
                                    <strong>Assigned To:</strong> 
                                    <?php echo htmlspecialchars($task['assigned_to_name']); ?>
                                </li>
                                <li class="list-group-item px-0">
                                    <strong>Created By:</strong> 
                                    <?php echo htmlspecialchars($task['created_by_name']); ?>
                                </li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h5 class="mb-2">Timeline</h5>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item px-0">
                                    <strong>Created:</strong> 
                                    <?php echo date('M j, Y g:i A', strtotime($task['created_at'])); ?>
                                </li>
                                <li class="list-group-item px-0">
                                    <strong>Last Updated:</strong> 
                                    <?php echo date('M j, Y g:i A', strtotime($task['updated_at'])); ?>
                                </li>
                                <li class="list-group-item px-0">
                                    <strong>Due Date:</strong> 
                                    <?php if ($task['due_date']): ?>
                                        <?php echo date('M j, Y g:i A', strtotime($task['due_date'])); ?>
                                        <?php if (strtotime($task['due_date']) < time() && $task['status'] !== 'completed'): ?>
                                            <span class="badge bg-danger ms-2">Overdue</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        No deadline
                                    <?php endif; ?>
                                </li>
                                <?php if ($task['status'] === 'completed' && $task['completed_at']): ?>
                                <li class="list-group-item px-0">
                                    <strong>Completed:</strong> 
                                    <?php echo date('M j, Y g:i A', strtotime($task['completed_at'])); ?>
                                </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                    
                    <?php if ($task['assigned_to'] == $userId || $userRole === 'admin' || $userRole === 'manager'): ?>
                    <div class="task-actions mb-4">
                        <h5 class="mb-2">Task Actions</h5>
                        <div class="d-flex gap-2">
                            <?php if ($task['status'] !== 'completed'): ?>
                                <form method="POST" action="/task-manager/modules/tasks/update_status.php" class="me-2">
                                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                                    <input type="hidden" name="status" value="completed">
                                    <button type="submit" class="btn btn-success">
                                        <i class="bi bi-check-circle"></i> Mark Complete
                                    </button>
                                </form>
                                
                                <?php if ($task['status'] !== 'in_progress'): ?>
                                    <form method="POST" action="/task-manager/modules/tasks/update_status.php" class="me-2">
                                        <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                                        <input type="hidden" name="status" value="in_progress">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-arrow-right-circle"></i> Start Progress
                                        </button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                            
                            <a href="/task-manager/modules/tasks/edit.php?id=<?php echo $taskId; ?>" class="btn btn-outline-secondary me-2">
                                <i class="bi bi-pencil"></i> Edit
                            </a>
                            
<?php if (isAdmin() || $task['created_by'] == $userId): ?>
                                <form method="POST" action="/task-manager/modules/tasks/delete.php" onsubmit="return confirm('Are you sure you want to delete this task?');">
                                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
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
                    <h5 class="card-title mb-0">Comments</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($comments)): ?>
                        <p class="text-muted">No comments yet.</p>
                    <?php else: ?>
                        <div class="comments-list">
                            <?php foreach ($comments as $comment): ?>
                                <div class="comment mb-3">
                                    <div class="comment-header d-flex justify-content-between mb-2">
                                        <div>
                                            <strong><?php echo htmlspecialchars($comment['full_name']); ?></strong>
                                            <span class="text-muted ms-2">@<?php echo htmlspecialchars($comment['username']); ?></span>
                                        </div>
                                        <small class="text-muted"><?php echo date('M j, Y g:i A', strtotime($comment['created_at'])); ?></small>
                                    </div>
                                    <div class="comment-body">
                                        <?php echo nl2br(htmlspecialchars($comment['comment'])); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="add-comment mt-4">
                        <h6>Add Comment</h6>
                        <form method="POST" action="/task-manager/modules/tasks/add_comment.php">
                            <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                            <div class="mb-3">
                                <textarea class="form-control" name="comment" rows="3" required placeholder="Write your comment here..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Post Comment</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">Task History</h5>
                </div>
                <div class="card-body">
                    <ul class="activity-timeline">
                        <li>
                            <div class="timeline-badge success"></div>
                            <div class="timeline-panel">
                                <div class="timeline-heading">
                                    <h6 class="timeline-title">Task Completed</h6>
                                    <span class="text-muted"><small>Just now</small></span>
                                </div>
                            </div>
                        </li>
                        <li>
                            <div class="timeline-badge primary"></div>
                            <div class="timeline-panel">
                                <div class="timeline-heading">
                                    <h6 class="timeline-title">Status changed to In Progress</h6>
                                    <span class="text-muted"><small>2 hours ago</small></span>
                                </div>
                            </div>
                        </li>
                        <li>
                            <div class="timeline-badge info"></div>
                            <div class="timeline-panel">
                                <div class="timeline-heading">
                                    <h6 class="timeline-title">Task assigned to you</h6>
                                    <span class="text-muted"><small>Yesterday</small></span>
                                </div>
                            </div>
                        </li>
                        <li>
                            <div class="timeline-badge"></div>
                            <div class="timeline-panel">
                                <div class="timeline-heading">
                                    <h6 class="timeline-title">Task created</h6>
                                    <span class="text-muted"><small>3 days ago</small></span>
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
            
            <?php if (isAdmin() || $userRole === 'manager' || $task['created_by'] == $userId): ?>
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Performance Evaluation</h5>
                </div>
                <div class="card-body">
                    <?php
                    $stmt = $db->prepare("SELECT * FROM performance_evaluations WHERE task_id = ?");
                    $stmt->execute([$taskId]);
                    $evaluation = $stmt->fetch(PDO::FETCH_ASSOC);
                    ?>
                    
                    <?php if ($evaluation): ?>
                        <div class="evaluation-result mb-3">
                            <div class="row">
                                <div class="col-6">
                                    <div class="rating-box">
                                        <h6>Completion</h6>
                                        <div class="stars">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <i class="bi bi-star<?php echo $i <= $evaluation['completion_score'] ? '-fill' : ''; ?> text-warning"></i>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="rating-box">
                                        <h6>Timeliness</h6>
                                        <div class="stars">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <i class="bi bi-star<?php echo $i <= $evaluation['timeliness_score'] ? '-fill' : ''; ?> text-warning"></i>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <?php if (!empty($evaluation['feedback'])): ?>
                                <div class="feedback mt-3">
                                    <h6>Feedback</h6>
                                    <p><?php echo nl2br(htmlspecialchars($evaluation['feedback'])); ?></p>
                                </div>
                            <?php endif; ?>
                            
                            <div class="text-muted small mt-2">
                                Evaluated by <?php 
                                    $stmt = $db->prepare("SELECT full_name FROM users WHERE id = ?");
                                    $stmt->execute([$evaluation['evaluator_id']]);
                                    $evaluator = $stmt->fetch(PDO::FETCH_ASSOC);
                                    echo htmlspecialchars($evaluator['full_name']);
                                ?> on <?php echo date('M j, Y', strtotime($evaluation['evaluated_at'])); ?>
                            </div>
                        </div>
                    <?php elseif ($task['status'] === 'completed'): ?>
                        <form method="POST" action="/task-manager/modules/tasks/evaluate.php">
                            <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                            <input type="hidden" name="user_id" value="<?php echo $task['assigned_to']; ?>">
                            
                            <div class="mb-3">
                                <label class="form-label">Completion Score</label>
                                <div class="rating">
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <input type="radio" id="completion-<?php echo $i; ?>" name="completion_score" value="<?php echo $i; ?>" required>
                                        <label for="completion-<?php echo $i; ?>"><i class="bi bi-star-fill"></i></label>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Timeliness Score</label>
                                <div class="rating">
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <input type="radio" id="timeliness-<?php echo $i; ?>" name="timeliness_score" value="<?php echo $i; ?>" required>
                                        <label for="timeliness-<?php echo $i; ?>"><i class="bi bi-star-fill"></i></label>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="feedback" class="form-label">Feedback</label>
                                <textarea class="form-control" id="feedback" name="feedback" rows="3"></textarea>
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100">Submit Evaluation</button>
                        </form>
                    <?php else: ?>
                        <p class="text-muted">Evaluation will be available once the task is completed.</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
                    
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>