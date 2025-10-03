<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

// Only admins and managers can view performance reports
if (getUserRole() === 'member') {
    $_SESSION['error'] = "You don't have permission to view performance reports";
    redirect('/task-manager/modules/dashboard/index.php');
}

$db = getDB();
$userId = $_SESSION['user_id'];

// Get filter parameters
$teamId = $_GET['team_id'] ?? null;
$projectId = $_GET['project_id'] ?? null;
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

    // Get projects if team is selected
    $projects = [];
    if ($teamId) {
        $stmt = $db->prepare("SELECT id, name FROM projects WHERE team_id = ?");
        $stmt->execute([$teamId]);
        $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Build performance query based on filters
    $query = "
        SELECT 
            u.id as user_id,
            u.full_name,
            u.email,
            COUNT(t.id) as total_tasks,
            SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) as completed_tasks,
            SUM(CASE WHEN t.status = 'completed' AND t.completed_at <= t.due_date THEN 1 ELSE 0 END) as on_time_tasks,
            AVG(pe.completion_score) as avg_completion,
            AVG(pe.timeliness_score) as avg_timeliness,
            AVG((pe.completion_score + pe.timeliness_score) / 2) as performance_score
        FROM users u
        LEFT JOIN tasks t ON u.id = t.assigned_to
        LEFT JOIN performance_evaluations pe ON t.id = pe.task_id
    ";

    $conditions = [];
    $params = [];

    if ($projectId) {
        $conditions[] = "t.project_id = ?";
        $params[] = $projectId;
    } elseif ($teamId) {
        $conditions[] = "t.project_id IN (SELECT id FROM projects WHERE team_id = ?)";
        $params[] = $teamId;
    }

    // Apply time period filter
    $dateCondition = "";
    switch ($timePeriod) {
        case 'week':
            $dateCondition = "AND t.due_date >= DATE_SUB(NOW(), INTERVAL 1 WEEK)";
            break;
        case 'month':
            $dateCondition = "AND t.due_date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
            break;
        case 'quarter':
            $dateCondition = "AND t.due_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)";
            break;
        case 'year':
            $dateCondition = "AND t.due_date >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
            break;
    }

    if (!empty($conditions)) {
        $query .= " WHERE " . implode(" AND ", $conditions) . " $dateCondition";
    } else {
        $query .= " WHERE 1=1 $dateCondition";
    }

    $query .= " GROUP BY u.id HAVING total_tasks > 0 ORDER BY performance_score DESC";

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $performanceData = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Performance report error: " . $e->getMessage());
    $_SESSION['error'] = "Error generating performance report";
    redirect('/task-manager/modules/dashboard/index.php');
}

$pageTitle = "Performance Report";
$additionalScripts = ['https://cdn.jsdelivr.net/npm/chart.js', '/task-manager/assets/js/charts.js'];
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Performance Report</h2>
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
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
                        
                        <div class="col-md-4">
                            <label for="project_id" class="form-label">Project</label>
                            <select class="form-select" id="project_id" name="project_id" onchange="this.form.submit()" <?php echo empty($projects) ? 'disabled' : ''; ?>>
                                <option value="">All Projects</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?php echo $project['id']; ?>" <?php echo $projectId == $project['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($project['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-4">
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
    
    <?php if (empty($performanceData)): ?>
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-body">
                        <p class="text-muted">No performance data found for the selected filters.</p>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="row mb-4">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Performance Scores</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="performanceChart" height="300"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Top Performers</h5>
                    </div>
                    <div class="card-body">
                        <ul class="list-group">
                            <?php 
                            $topPerformers = array_slice($performanceData, 0, 3);
                            foreach ($topPerformers as $performer): 
                                $score = round($performer['performance_score'] * 20, 1); // Convert to percentage
                            ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?php echo htmlspecialchars($performer['full_name']); ?></strong>
                                        <div class="text-muted small"><?php echo htmlspecialchars($performer['email']); ?></div>
                                    </div>
                                    <span class="badge bg-primary rounded-pill"><?php echo $score; ?>%</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Detailed Performance Data</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Total Tasks</th>
                                        <th>Completed</th>
                                        <th>On Time</th>
                                        <th>Completion Score</th>
                                        <th>Timeliness Score</th>
                                        <th>Performance Score</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($performanceData as $data): 
                                        $completionRate = $data['total_tasks'] > 0 ? round(($data['completed_tasks'] / $data['total_tasks']) * 100) : 0;
                                        $onTimeRate = $data['completed_tasks'] > 0 ? round(($data['on_time_tasks'] / $data['completed_tasks']) * 100) : 0;
                                        $avgCompletion = round($data['avg_completion'] * 20, 1); // Convert to percentage
                                        $avgTimeliness = round($data['avg_timeliness'] * 20, 1);
                                        $performanceScore = round($data['performance_score'] * 20, 1);
                                    ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($data['full_name']); ?></strong>
                                                <div class="text-muted small"><?php echo htmlspecialchars($data['email']); ?></div>
                                            </td>
                                            <td><?php echo $data['total_tasks']; ?></td>
                                            <td>
                                                <?php echo $data['completed_tasks']; ?>
                                                <small class="text-muted">(<?php echo $completionRate; ?>%)</small>
                                            </td>
                                            <td>
                                                <?php echo $data['on_time_tasks']; ?>
                                                <small class="text-muted">(<?php echo $onTimeRate; ?>%)</small>
                                            </td>
                                            <td>
                                                <div class="progress" style="height: 20px;">
                                                    <div class="progress-bar bg-success" role="progressbar" 
                                                         style="width: <?php echo $avgCompletion; ?>%;" 
                                                         aria-valuenow="<?php echo $avgCompletion; ?>" 
                                                         aria-valuemin="0" 
                                                         aria-valuemax="100">
                                                        <?php echo $avgCompletion; ?>%
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="progress" style="height: 20px;">
                                                    <div class="progress-bar bg-info" role="progressbar" 
                                                         style="width: <?php echo $avgTimeliness; ?>%;" 
                                                         aria-valuenow="<?php echo $avgTimeliness; ?>" 
                                                         aria-valuemin="0" 
                                                         aria-valuemax="100">
                                                        <?php echo $avgTimeliness; ?>%
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="progress" style="height: 20px;">
                                                    <div class="progress-bar bg-primary" role="progressbar" 
                                                         style="width: <?php echo $performanceScore; ?>%;" 
                                                         aria-valuenow="<?php echo $performanceScore; ?>" 
                                                         aria-valuemin="0" 
                                                         aria-valuemax="100">
                                                        <?php echo $performanceScore; ?>%
                                                    </div>
                                                </div>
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
        
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('performanceChart').getContext('2d');
            const performanceChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: [<?php echo implode(',', array_map(function($user) { 
                        return "'" . addslashes($user['full_name']) . "'"; 
                    }, $performanceData)); ?>],
                    datasets: [
                        {
                            label: 'Completion Score',
                            data: [<?php echo implode(',', array_map(function($user) { 
                                return round($user['avg_completion'] * 20, 1); 
                            }, $performanceData)); ?>],
                            backgroundColor: '#28a745',
                        },
                        {
                            label: 'Timeliness Score',
                            data: [<?php echo implode(',', array_map(function($user) { 
                                return round($user['avg_timeliness'] * 20, 1); 
                            }, $performanceData)); ?>],
                            backgroundColor: '#17a2b8',
                        },
                        {
                            label: 'Overall Score',
                            data: [<?php echo implode(',', array_map(function($user) { 
                                return round($user['performance_score'] * 20, 1); 
                            }, $performanceData)); ?>],
                            backgroundColor: '#007bff',
                        }
                    ]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            title: {
                                display: true,
                                text: 'Score (%)'
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Team Members'
                            }
                        }
                    },
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.dataset.label + ': ' + context.raw + '%';
                                }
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