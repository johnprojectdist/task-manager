<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

// Only admins and managers can view productivity reports
if (getUserRole() === 'member') {
    $_SESSION['error'] = "You don't have permission to view productivity reports";
    redirect('/task-manager/modules/dashboard/index.php');
}

$db = getDB();
$userId = $_SESSION['user_id'];

// Get filter parameters
$teamId = $_GET['team_id'] ?? null;
$timePeriod = $_GET['time_period'] ?? 'month';

try {
    // Get teams the user can view reports for
    if (getUserRole() === 'admin') {
        $teams = $db->query("SELECT id, name FROM teams")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $db->prepare("SELECT t.id, t.name FROM teams t
                             JOIN team_members tm ON t.id = tm.team_id
                             WHERE tm.user_id = ? AND tm.role = 'manager'");
        $stmt->execute([$userId]);
        $teams = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Build productivity query based on filters
    $query = "
        SELECT 
            DATE_FORMAT(t.completed_at, '%Y-%m-%d') as completion_date,
            COUNT(t.id) as tasks_completed,
            AVG(TIMESTAMPDIFF(HOUR, t.created_at, t.completed_at)) as avg_completion_time_hours
        FROM tasks t
        JOIN projects p ON t.project_id = p.id
        WHERE t.status = 'completed'
    ";

    $params = [];

    if ($teamId) {
        $query .= " AND p.team_id = ?";
        $params[] = $teamId;
    }

    // Apply time period filter
    switch ($timePeriod) {
        case 'week':
            $query .= " AND t.completed_at >= DATE_SUB(NOW(), INTERVAL 1 WEEK)";
            break;
        case 'month':
            $query .= " AND t.completed_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
            break;
        case 'quarter':
            $query .= " AND t.completed_at >= DATE_SUB(NOW(), INTERVAL 3 MONTH)";
            break;
        case 'year':
            $query .= " AND t.completed_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
            break;
    }

    $query .= " GROUP BY completion_date ORDER BY completion_date ASC";

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $productivityData = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Prepare data for charts
    $labels = [];
    $tasksCompleted = [];
    $completionTimes = [];

    foreach ($productivityData as $data) {
        $labels[] = date('M j', strtotime($data['completion_date']));
        $tasksCompleted[] = $data['tasks_completed'];
        $completionTimes[] = round($data['avg_completion_time_hours'], 1);
    }

} catch (PDOException $e) {
    error_log("Productivity report error: " . $e->getMessage());
    $_SESSION['error'] = "Error generating productivity report";
    redirect('/task-manager/modules/dashboard/index.php');
}

$pageTitle = "Productivity Report";
$additionalScripts = ['https://cdn.jsdelivr.net/npm/chart.js', '/task-manager/assets/js/charts.js'];
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Productivity Report</h2>
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-6">
                            <label for="team_id" class="form-label">Team</label>
                            <select class="form-select" id="team_id" name="team_id" onchange="this.form.submit()">
                                <option value="">All Teams</option>
                                <?php foreach ($teams as $team): ?>
                                    <option value="<?php echo $team['id']; ?>" <?php echo $teamId == $team['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($team['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label for="time_period" class="form-label">Time Period</label>
                            <select class="form-select" id="time_period" name="time_period" onchange="this.form.submit()">
                                <option value="week" <?php echo $timePeriod === 'week' ? 'selected' : ''; ?>>Last Week</option>
                                <option value="month" <?php echo $timePeriod === 'month' ? 'selected' : ''; ?>>Last Month</option>
                                <option value="quarter" <?php echo $timePeriod === 'quarter' ? 'selected' : ''; ?>>Last Quarter</option>
                                <option value="year" <?php echo $timePeriod === 'year' ? 'selected' : ''; ?>>Last Year</option>
                            </select>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (empty($productivityData)): ?>
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-body">
                        <p class="text-muted">No productivity data found for the selected filters.</p>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Tasks Completed</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="tasksChart" height="250"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Average Completion Time (hours)</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="timeChart" height="250"></canvas>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Detailed Productivity Data</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Tasks Completed</th>
                                        <th>Avg Completion Time (hours)</th>
                                        <th>Productivity Score</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $totalTasks = 0;
                                    $totalTime = 0;
                                    foreach ($productivityData as $data): 
                                        $totalTasks += $data['tasks_completed'];
                                        $totalTime += $data['avg_completion_time_hours'] * $data['tasks_completed'];
                                        $productivityScore = $data['tasks_completed'] > 0 ? 
                                            min(100, round(100 * (10 / $data['avg_completion_time_hours']))) : 0;
                                    ?>
                                        <tr>
                                            <td><?php echo date('M j, Y', strtotime($data['completion_date'])); ?></td>
                                            <td><?php echo $data['tasks_completed']; ?></td>
                                            <td><?php echo round($data['avg_completion_time_hours'], 1); ?></td>
                                            <td>
                                                <div class="progress" style="height: 20px;">
                                                    <div class="progress-bar bg-success" role="progressbar" 
                                                         style="width: <?php echo $productivityScore; ?>%;" 
                                                         aria-valuenow="<?php echo $productivityScore; ?>" 
                                                         aria-valuemin="0" 
                                                         aria-valuemax="100">
                                                        <?php echo $productivityScore; ?>%
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="table-primary">
                                        <td><strong>Total/Average</strong></td>
                                        <td><strong><?php echo $totalTasks; ?></strong></td>
                                        <td><strong><?php echo $totalTasks > 0 ? round($totalTime / $totalTasks, 1) : 0; ?></strong></td>
                                        <td>
                                            <?php 
                                            $avgCompletionTime = $totalTasks > 0 ? $totalTime / $totalTasks : 0;
                                            $overallScore = $totalTasks > 0 ? min(100, round(100 * (10 / $avgCompletionTime))) : 0;
                                            ?>
                                            <div class="progress" style="height: 20px;">
                                                <div class="progress-bar bg-primary" role="progressbar" 
                                                     style="width: <?php echo $overallScore; ?>%;" 
                                                     aria-valuenow="<?php echo $overallScore; ?>" 
                                                     aria-valuemin="0" 
                                                     aria-valuemax="100">
                                                    <?php echo $overallScore; ?>%
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Tasks Completed Chart
            const tasksCtx = document.getElementById('tasksChart').getContext('2d');
            const tasksChart = new Chart(tasksCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($labels); ?>,
                    datasets: [{
                        label: 'Tasks Completed',
                        data: <?php echo json_encode($tasksCompleted); ?>,
                        backgroundColor: 'rgba(40, 167, 69, 0.7)',
                        borderColor: 'rgba(40, 167, 69, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Number of Tasks'
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Date'
                            }
                        }
                    }
                }
            });
            
            // Completion Time Chart
            const timeCtx = document.getElementById('timeChart').getContext('2d');
            const timeChart = new Chart(timeCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode($labels); ?>,
                    datasets: [{
                        label: 'Avg Completion Time (hours)',
                        data: <?php echo json_encode($completionTimes); ?>,
                        backgroundColor: 'rgba(23, 162, 184, 0.2)',
                        borderColor: 'rgba(23, 162, 184, 1)',
                        borderWidth: 2,
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: false,
                            title: {
                                display: true,
                                text: 'Hours'
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Date'
                            }
                        }
                    }
                }
            });
        });
        </script>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>