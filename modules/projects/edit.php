<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

// Debug information
error_log("User Role from Session: " . ($_SESSION['role'] ?? 'not set'));
error_log("User Role from function: " . getUserRole());

if (!isset($_GET['id'])) {
    $_SESSION['error'] = "Project ID not specified";
    redirect('/task-manager/modules/dashboard/index.php');
}

$projectId = (int)$_GET['id'];
$db = getDB();
$userId = $_SESSION['user_id'];

// Get project details
try {
    $stmt = $db->prepare("SELECT * FROM projects WHERE id = ?");
    $stmt->execute([$projectId]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$project) {
        $_SESSION['error'] = "Project not found";
        redirect('/task-manager/modules/projects/view.php');
    }

    // Check if user has permission to edit this project
    if ($_SESSION['role'] !== 'admin') {
        // Check if user is a manager of the project's team
        $stmt = $db->prepare("
            SELECT 1 FROM team_members
            WHERE team_id = ? AND user_id = ? AND role = 'manager'
        ");
        $stmt->execute([$project['team_id'], $userId]);
        
        if (!$stmt->fetch() && $project['created_by'] !== $userId) {
            $_SESSION['error'] = "You don't have permission to edit this project";
            redirect('/task-manager/modules/projects/view.php');
        }
    }

} catch (PDOException $e) {
    error_log("Project edit error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading project details";
    redirect('/task-manager/modules/projects/view.php');
}

// Get teams for dropdown
$teams = [];
try {
    if ($_SESSION['role'] === 'admin') {
        $teams = $db->query("SELECT id, name FROM teams")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $db->prepare("SELECT t.id, t.name FROM teams t
                             JOIN team_members tm ON t.id = tm.team_id
                             WHERE tm.user_id = ? AND tm.role = 'manager'");
        $stmt->execute([$userId]);
        $teams = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log("Teams fetch error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading teams";
    redirect("/task-manager/modules/projects/view.php?id=$projectId");
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = sanitizeInput($_POST['name']);
    $description = sanitizeInput($_POST['description']);
    $teamId = $_POST['team_id'];
    $startDate = $_POST['start_date'] ?: null;
    $endDate = $_POST['end_date'] ?: null;
    $status = isset($_POST['status']) ? trim($_POST['status']) : null;
    $password = $_POST['password'] ? password_hash($_POST['password'], PASSWORD_BCRYPT) : $project['password'];

    // Debug information
    error_log("Update attempt by user ID: " . $_SESSION['user_id'] . " with role: " . $_SESSION['role']);
    error_log("Project data: " . json_encode([
        'project_id' => $projectId,
        'name' => $name,
        'team_id' => $teamId,
        'status' => $status,
        'current_status' => $project['status']
    ]));

    $errors = [];
    if (empty($name)) {
        $errors['name'] = 'Project name is required';
    }
    if (empty($teamId)) {
        $errors['team_id'] = 'Team is required';
    }
    
    // Validate status
    $validStatuses = ['not_started', 'in_progress', 'completed'];
    if (!in_array($status, $validStatuses)) {
        $errors['status'] = 'Invalid status value';
        error_log("Invalid status value: " . $status);
    }

    if (empty($errors)) {
        try {
            // Debug values before update
            error_log("Updating project with values: " . json_encode([
                'name' => $name,
                'description' => $description,
                'team_id' => $teamId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => $status,
                'project_id' => $projectId
            ]));

            // First verify if status is valid
            if (!in_array($status, ['not_started', 'in_progress', 'completed'])) {
                throw new Exception("Invalid status value: " . $status);
            }

            $stmt = $db->prepare("UPDATE projects SET 
                                name = :name, 
                                description = :description, 
                                team_id = :team_id, 
                                start_date = :start_date, 
                                end_date = :end_date, 
                                status = :status,
                                password = :password
                                WHERE id = :id");
            
            $updateResult = $stmt->execute([
                ':name' => $name,
                ':description' => $description,
                ':team_id' => $teamId,
                ':start_date' => $startDate,
                ':end_date' => $endDate,
                ':status' => $status,
                ':password' => $password,
                ':id' => $projectId
            ]);

            $_SESSION['success'] = "Project updated successfully!";
            redirect("/task-manager/modules/projects/view.php?id=$projectId");
        } catch (PDOException $e) {
            error_log("Project update error: " . $e->getMessage());
            error_log("SQL State: " . $e->getCode());
            error_log("Project Data: " . json_encode([
                'name' => $name,
                'team_id' => $teamId,
                'status' => $status,
                'project_id' => $projectId
            ]));
            $_SESSION['error'] = "Error updating project";
            redirect("/task-manager/modules/projects/edit.php?id=$projectId");
        }
    }
}

$pageTitle = "Edit Project: " . htmlspecialchars($project['name']);
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Edit Project</h2>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label for="name" class="form-label">Project Name*</label>
                            <input type="text" class="form-control <?php echo isset($errors['name']) ? 'is-invalid' : ''; ?>" 
                                   id="name" name="name" value="<?php echo htmlspecialchars($project['name']); ?>" required>
                            <?php if (isset($errors['name'])): ?>
                                <div class="invalid-feedback"><?php echo $errors['name']; ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="4"><?php echo htmlspecialchars($project['description']); ?></textarea>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="team_id" class="form-label">Team*</label>
                                <select class="form-select <?php echo isset($errors['team_id']) ? 'is-invalid' : ''; ?>" 
                                        id="team_id" name="team_id" required>
                                    <option value="">Select Team</option>
                                    <?php foreach ($teams as $team): ?>
                                        <option value="<?php echo $team['id']; ?>" 
                                            <?php echo $team['id'] == $project['team_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($team['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['team_id'])): ?>
                                    <div class="invalid-feedback"><?php echo $errors['team_id']; ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-6">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="not_started" <?php echo $project['status'] === 'not_started' ? 'selected' : ''; ?>>Not Started</option>
                                    <option value="in_progress" <?php echo $project['status'] === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                    <option value="completed" <?php echo $project['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                </select>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="start_date" class="form-label">Start Date</label>
                                <input type="date" class="form-control" id="start_date" name="start_date"
                                       value="<?php echo $project['start_date'] ? date('Y-m-d', strtotime($project['start_date'])) : ''; ?>">
                            </div>

                            <div class="col-md-6">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date"
                                       value="<?php echo $project['end_date'] ? date('Y-m-d', strtotime($project['end_date'])) : ''; ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label">Change Password (optional)</label>
                            <input type="password" class="form-control" id="password" name="password">
                            <small class="text-muted">Leave blank to keep current password</small>
                        </div>

                        <div class="d-flex justify-content-between">
                            <a href="/task-manager/modules/projects/view.php?id=<?php echo $projectId; ?>" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">Update Project</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>