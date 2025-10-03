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
$stats = [
    'total' => 0,
    'completed' => 0,
    'overdue' => 0,
    'pending' => 0
];
$tps = 0; // Initialize Task Performance Score
$evalCount = 0; // Number of performance evaluations for the current user

// Initialize arrays for admin views
$adminTeams = [];
$adminProjects = [];

try {
    // Initialize $tps with a default value
    $tps = 0;
    
    // Get task statistics
    $whereClause = isAdmin() 
        ? "WHERE created_by = ? OR assigned_to = ?"
        : "WHERE assigned_to = ?";
    
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status != 'completed' AND due_date < NOW() THEN 1 ELSE 0 END) as overdue,
            SUM(CASE WHEN status = 'todo' THEN 1 ELSE 0 END) as pending
        FROM tasks 
        " . $whereClause);
    
    if (isAdmin()) {
        $stmt->execute([$userId, $userId]);
    } else {
        $stmt->execute([$userId]);
    }
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get recent tasks
    $whereClause = ($_SESSION['role'] === 'admin') 
        ? "WHERE t.created_by = ? OR t.assigned_to = ?"
        : "WHERE t.assigned_to = ?";

    $stmt = $db->prepare("
        SELECT t.*, p.name as project_name 
        FROM tasks t
        LEFT JOIN projects p ON t.project_id = p.id
        " . $whereClause . "
        ORDER BY 
            CASE WHEN t.due_date IS NULL THEN 1 ELSE 0 END,
            t.due_date ASC,
            CASE t.priority 
                WHEN 'high' THEN 1
                WHEN 'medium' THEN 2
                WHEN 'low' THEN 3
                ELSE 4
            END
        LIMIT 5
    ");

    $userRole = getUserRole();
    if ($userRole === 'admin') {
        $stmt->execute([$userId, $userId]);
    } else {
        $stmt->execute([$userId]);
    }
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get performance score
    $tps = getTaskPerformanceScore($userId);

    // Get evaluation count for gauge caption
    if (isAdmin()) {
        // Count evaluations across teams the admin manages; if none explicitly, count all
        $stmt = $db->prepare("SELECT team_id FROM team_members WHERE user_id = ? AND role = 'manager'");
        $stmt->execute([$userId]);
        $teamIds = array_map(function($row) { return (int)$row['team_id']; }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        $teamIds = array_values(array_unique($teamIds));

        if (count($teamIds) > 0) {
            $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
            $sql = "SELECT COUNT(*) AS cnt
                    FROM performance_evaluations pe
                    JOIN tasks t ON pe.task_id = t.id
                    JOIN projects p ON t.project_id = p.id
                    WHERE p.team_id IN ($placeholders)";
            $stmt = $db->prepare($sql);
            $stmt->execute($teamIds);
        } else {
            // No explicit managed teams; count all evaluations
            $stmt = $db->prepare("SELECT COUNT(*) AS cnt FROM performance_evaluations");
            $stmt->execute();
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $evalCount = (int)($row['cnt'] ?? 0);
    } else {
        $stmt = $db->prepare("SELECT COUNT(*) AS cnt FROM performance_evaluations WHERE user_id = ?");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $evalCount = (int)($row['cnt'] ?? 0);
    }

} catch (PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading dashboard data";
}

$pageTitle = "Dashboard";
$additionalScripts = ['https://cdn.jsdelivr.net/npm/chart.js', '/task-manager/assets/js/charts.js'];
include __DIR__ . '/../../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-md-3 sidebar">
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title">Quick Actions</h5>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="/task-manager/modules/tasks/create.php">
                                <i class="bi bi-plus-circle"></i> New Task
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="/task-manager/modules/projects/create.php">
                                <i class="bi bi-folder-plus"></i> New Project
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="/task-manager/modules/teams/create.php">
                                <i class="bi bi-people-fill"></i> New Team
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
            
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Task Performance Score</h5>
                    <div class="tps-gauge" data-score="<?php echo number_format((float)$tps, 1); ?>">
                        <?php if ((int)($stats['total'] ?? 0) > 0 || $evalCount > 0): ?>
                            <div class="gauge-body">
                                <div class="gauge-fill" style="transform: rotate(<?php echo max(0, min(180, ($tps / 100 * 180))); ?>deg);"></div>
<div class=\"gauge-cover\">                               <div class=\"gauge-value\"></div>                              <div class=\"gauge-label\"></div>                          </div>
                            </div>
                            <?php if ($evalCount > 0): ?>
                                <div class="text-muted small mt-2">Based on <?php echo $evalCount; ?> evaluation<?php echo $evalCount !== 1 ? 's' : ''; ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="py-3">
                                <div class="display-6" style="font-size: 2rem;">No data</div>
                                <div class="text-muted small">No tasks or evaluations yet</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-9 main-content">
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="card stat-card">
                        <div class="card-body">
                            <h6 class="card-subtitle mb-2">Total Tasks</h6>
                            <h3 class="card-title"><?php echo $stats['total']; ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stat-card">
                        <div class="card-body">
                            <h6 class="card-subtitle mb-2">Completed</h6>
                            <h3 class="card-title text-success"><?php echo $stats['completed']; ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stat-card">
                        <div class="card-body">
                            <h6 class="card-subtitle mb-2">Pending</h6>
                            <h3 class="card-title text-warning"><?php echo $stats['pending']; ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card stat-card">
                        <div class="card-body">
                            <h6 class="card-subtitle mb-2">Overdue</h6>
                            <h3 class="card-title text-danger"><?php echo $stats['overdue']; ?></h3>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title">Recent Tasks</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($tasks)): ?>
                        <p class="text-muted">No tasks found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Task</th>
                                        <th>Project</th>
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
                                            <td><?php echo htmlspecialchars($task['project_name'] ?? 'N/A'); ?></td>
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
                                                <a href="/task-manager/modules/tasks/edit.php?id=<?php echo $task['id']; ?>" class="btn btn-sm btn-outline-secondary" style="margin-left: 8px;">
                                                    <i class="bi bi-pencil" ></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="text-end">
                            <a href="/task-manager/modules/tasks/view.php" class="btn btn-primary">View All Tasks</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Task Status Distribution</h5>
                        </div>
                        <div class="card-body">
                            <canvas id="taskStatusChart" height="200"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Recent Activity</h5>
                        </div>
                        <div class="card-body">
                            <ul class="activity-feed">
                                <li>
                                    <div class="feed-item">
                                        <span class="text-muted">Just now</span>
                                        <p>You logged in to the system</p>
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Task Status Chart
    const ctx = document.getElementById('taskStatusChart').getContext('2d');
    const taskStatusChart = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Completed', 'Pending', 'Overdue', 'In Progress'],
            datasets: [{
                data: [
                    <?php echo $stats['completed']; ?>,
                    <?php echo $stats['pending']; ?>,
                    <?php echo $stats['overdue']; ?>,
                    <?php echo $stats['total'] - $stats['completed'] - $stats['pending'] - $stats['overdue']; ?>
                ],
                backgroundColor: [
                    '#28a745',
                    '#ffc107',
                    '#dc3545',
                    '#007bff'
                ],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>