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
    // Show list of teams for the user
    $userId = $_SESSION['user_id'];
    $teams = [];
    
    try {
        if (isAdmin()) {
            $stmt = $db->query("
                SELECT t.*, COUNT(tm.user_id) as member_count
                FROM teams t
                LEFT JOIN team_members tm ON t.id = tm.team_id
                GROUP BY t.id
                ORDER BY t.created_at DESC
            ");
            $teams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $db->prepare("
                SELECT t.*, COUNT(tm2.user_id) as member_count
                FROM teams t
                JOIN team_members tm ON t.id = tm.team_id
                LEFT JOIN team_members tm2 ON t.id = tm2.team_id
                WHERE tm.user_id = ?
                GROUP BY t.id
                ORDER BY t.created_at DESC
            ");
            $stmt->execute([$userId]);
            $teams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($teams)) {
            $_SESSION['error'] = "No teams found";
            redirect('/task-manager/modules/teams/error.php');
        }

        // Display teams list
        include __DIR__ . '/../../includes/header.php';
        ?>
        <div class="container">
            <div class="row justify-content-between mb-4">
                <div class="col">
                    <h2>Teams</h2>
                </div>
                <?php if ($_SESSION['role'] !== 'member'): ?>
                <div class="col text-end">
                    <a href="/task-manager/modules/teams/create.php" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Create New Team
                    </a>
                </div>
                <?php endif; ?>
            </div>

            <div class="row row-cols-1 row-cols-md-3 g-4">
                <?php foreach ($teams as $team): ?>
                    <div class="col">
                        <div class="card h-100">
                            <div class="card-body">
                                <h5 class="card-title"><?php echo htmlspecialchars($team['name']); ?></h5>
                                <p class="card-text text-muted small">
                                    <?php echo $team['member_count']; ?> members
                                </p>
                                <p class="card-text">
                                    <?php echo htmlspecialchars(substr($team['description'] ?: 'No description provided', 0, 100)) . '...'; ?>
                                </p>
                                <a href="/task-manager/modules/teams/view.php?id=<?php echo $team['id']; ?>" 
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
        error_log("Teams list error: " . $e->getMessage());
        $_SESSION['error'] = "Error loading teams list";
        redirect('/task-manager/modules/teams/error.php');
    }
}

$teamId = (int)$_GET['id'];
$db = getDB();
$userId = $_SESSION['user_id'];

try {
    // Get team details
    $stmt = $db->prepare("
        SELECT t.*, u.full_name as created_by_name
        FROM teams t
        JOIN users u ON t.created_by = u.id
        WHERE t.id = ?
    ");
    $stmt->execute([$teamId]);
    $team = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$team) {
        $_SESSION['error'] = "Team not found";
        redirect('/task-manager/modules/teams/error.php');
    }

    // Check if user is part of the team
    $stmt = $db->prepare("SELECT role FROM team_members WHERE team_id = ? AND user_id = ?");
    $stmt->execute([$teamId, $userId]);
    $membership = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($_SESSION['role'] !== 'admin' && !$membership) {
        $_SESSION['error'] = "You don't have permission to view this team";
        redirect('/task-manager/modules/teams/error.php');
    }

    // Get team members
    $stmt = $db->prepare("
        SELECT u.id, u.full_name, u.email, tm.role, tm.joined_at
        FROM users u
        JOIN team_members tm ON u.id = tm.user_id
        WHERE tm.team_id = ?
        ORDER BY tm.role DESC, u.full_name ASC
    ");
    $stmt->execute([$teamId]);
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get team projects
    $stmt = $db->prepare("
        SELECT p.id, p.name, p.status, p.start_date, p.end_date, COUNT(t.id) as task_count
        FROM projects p
        LEFT JOIN tasks t ON p.id = t.project_id
        WHERE p.team_id = ?
        GROUP BY p.id
        ORDER BY p.status ASC, p.end_date ASC
    ");
    $stmt->execute([$teamId]);
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Team view error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading team details";
    redirect('/task-manager/modules/teams/error.php');
}

$pageTitle = "Team: " . htmlspecialchars($team['name']);
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row">
        <div class="col-md-8">
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h2 class="card-title mb-0"><?php echo htmlspecialchars($team['name']); ?></h2>
                    <div>
                        <?php if ($_SESSION['role'] === 'admin' || $membership['role'] === 'manager'): ?>
                            <a href="/task-manager/modules/teams/manage.php?id=<?php echo $teamId; ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-people-fill"></i> Manage Members
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <h5 class="mb-2">Description</h5>
                        <div class="team-description">
                            <?php echo nl2br(htmlspecialchars($team['description'] ?: 'No description provided')); ?>
                        </div>
                    </div>
                    
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <h5 class="mb-2">Details</h5>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item px-0">
                                    <strong>Created By:</strong> <?php echo htmlspecialchars($team['created_by_name']); ?>
                                </li>
                                <li class="list-group-item px-0">
                                    <strong>Created On:</strong> <?php echo date('M j, Y', strtotime($team['created_at'])); ?>
                                </li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h5 class="mb-2">Statistics</h5>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item px-0">
                                    <strong>Members:</strong> <?php echo count($members); ?>
                                </li>
                                <li class="list-group-item px-0">
                                    <strong>Projects:</strong> <?php echo count($projects); ?>
                                </li>
                            </ul>
                        </div>
                    </div>
                    
                    <?php if ($_SESSION['role'] === 'admin' || $team['created_by'] == $userId): ?>
                    <div class="team-actions mb-4">
                        <h5 class="mb-2">Team Actions</h5>
                        <div class="d-flex gap-2">
                            <a href="/task-manager/modules/teams/edit.php?id=<?php echo $teamId; ?>" class="btn btn-outline-secondary me-2">
                                <i class="bi bi-pencil"></i> Edit
                            </a>
                            <a href="/task-manager/modules/projects/create.php?team_id=<?php echo $teamId; ?>" class="btn btn-outline-primary me-2">
                                <i class="bi bi-folder-plus"></i> Add Project
                            </a>
                            <?php if ($_SESSION['role'] === 'admin' || $team['created_by'] == $userId): ?>
                                <form method="POST" action="/task-manager/modules/teams/delete.php" onsubmit="return confirm('Are you sure you want to delete this team? All projects will also be deleted.');">
                                    <input type="hidden" name="team_id" value="<?php echo $teamId; ?>">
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
                        <h5 class="card-title mb-0">Projects</h5>
                        <span class="badge bg-primary"><?php echo count($projects); ?> projects</span>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (empty($projects)): ?>
                        <p class="text-muted">No projects found for this team.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Project</th>
                                        <th>Tasks</th>
                                        <th>Status</th>
                                        <th>Timeline</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($projects as $project): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($project['name']); ?></td>
                                            <td><?php echo $project['task_count']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $project['status'] === 'completed' ? 'success' : 
                                                        ($project['status'] === 'in_progress' ? 'primary' : 'secondary'); 
                                                ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $project['status'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($project['start_date'] && $project['end_date']): ?>
                                                    <?php echo date('M j', strtotime($project['start_date'])); ?> - 
                                                    <?php echo date('M j, Y', strtotime($project['end_date'])); ?>
                                                    <?php if (strtotime($project['end_date']) < time() && $project['status'] !== 'completed'): ?>
                                                        <span class="badge bg-danger">Overdue</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    No dates set
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="/task-manager/modules/projects/view.php?id=<?php echo $project['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <?php if ($_SESSION['role'] === 'admin' || $membership['role'] === 'manager'): ?>
                                                    <a href="/task-manager/modules/projects/edit.php?id=<?php echo $project['id']; ?>" class="btn btn-sm btn-outline-secondary">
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
                                    <div class="text-muted small">
                                        Joined <?php echo date('M j, Y', strtotime($member['joined_at'])); ?>
                                    </div>
                                </div>
                                <span class="badge bg-<?php echo $member['role'] === 'manager' ? 'primary' : 'secondary'; ?>">
                                    <?php echo ucfirst($member['role']); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    
                    <?php if ($_SESSION['role'] === 'admin' || $membership['role'] === 'manager'): ?>
                        <div class="mt-3">
                            <a href="/task-manager/modules/teams/invite.php?team_id=<?php echo $teamId; ?>" class="btn btn-sm btn-outline-primary w-100">
                                <i class="bi bi-plus"></i> Invite Members
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Team Activity</h5>
                </div>
                <div class="card-body">
                    <ul class="activity-timeline">
                        
                        
                        <li>
                            <div class="timeline-badge"></div>
                            <div class="timeline-panel">
                                <div class="timeline-heading">
                                    <h6 class="timeline-title">Team created</h6>
                                    <span class="text-muted"><small><?php echo date('M j, Y', strtotime($team['created_at'])); ?></small></span>
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>