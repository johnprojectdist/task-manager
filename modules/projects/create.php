<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

// Only admins and managers can create projects
if ($_SESSION['role'] === 'member') {
    $_SESSION['error'] = "You don't have permission to create projects";
    redirect('/task-manager/modules/dashboard/index.php');
}

$db = getDB();
$userId = $_SESSION['user_id'];
$teams = [];

try {
    // Get teams the user can create projects for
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
    redirect('/task-manager/modules/dashboard/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = sanitizeInput($_POST['name']);
    $description = sanitizeInput($_POST['description']);
    $teamId = $_POST['team_id'];
    $startDate = $_POST['start_date'] ?: null;
    $endDate = $_POST['end_date'] ?: null;
    $password = $_POST['password'] ? password_hash($_POST['password'], PASSWORD_BCRYPT) : null;

    $errors = [];
    if (empty($name)) {
        $errors['name'] = 'Project name is required';
    }
    if (empty($teamId)) {
        $errors['team_id'] = 'Team is required';
    }

    if (empty($errors)) {
        try {
            $stmt = $db->prepare("INSERT INTO projects 
                                (team_id, name, description, start_date, end_date, password, created_by)
                                VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $teamId, 
                $name, 
                $description, 
                $startDate, 
                $endDate, 
                $password,
                $userId
            ]);

            $projectId = $db->lastInsertId();
            $_SESSION['success'] = "Project created successfully!";
            redirect("/task-manager/modules/projects/view.php?id=$projectId");
        } catch (PDOException $e) {
            error_log("Project creation error: " . $e->getMessage());
            $_SESSION['error'] = "Error creating project";
            redirect('/task-manager/modules/projects/create.php');
        }
    }
}

$pageTitle = "Create Project";
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Create New Project</h2>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label for="name" class="form-label">Project Name*</label>
                            <input type="text" class="form-control <?php echo isset($errors['name']) ? 'is-invalid' : ''; ?>" 
                                   id="name" name="name" value="<?php echo htmlspecialchars($name ?? ''); ?>" required>
                            <?php if (isset($errors['name'])): ?>
                                <div class="invalid-feedback"><?php echo $errors['name']; ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="4"><?php echo htmlspecialchars($description ?? ''); ?></textarea>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="team_id" class="form-label">Team*</label>
                                <select class="form-select <?php echo isset($errors['team_id']) ? 'is-invalid' : ''; ?>" 
                                        id="team_id" name="team_id" required>
                                    <option value="">Select Team</option>
                                    <?php foreach ($teams as $team): ?>
                                        <option value="<?php echo $team['id']; ?>" 
                                            <?php echo isset($teamId) && $teamId == $team['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($team['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['team_id'])): ?>
                                    <div class="invalid-feedback"><?php echo $errors['team_id']; ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-6">
                                <label for="password" class="form-label">Password (optional)</label>
                                <input type="password" class="form-control" id="password" name="password">
                                <small class="text-muted">If set, users will need this password to access the project</small>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="start_date" class="form-label">Start Date</label>
                                <input type="date" class="form-control" id="start_date" name="start_date"
                                       value="<?php echo isset($startDate) ? htmlspecialchars($startDate) : ''; ?>">
                            </div>

                            <div class="col-md-6">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date"
                                       value="<?php echo isset($endDate) ? htmlspecialchars($endDate) : ''; ?>">
                            </div>
                        </div>

                        <div class="d-flex justify-content-between">
                            <a href="/task-manager/modules/dashboard" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">Create Project</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>