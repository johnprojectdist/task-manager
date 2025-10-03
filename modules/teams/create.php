<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

// Only admins and managers can create teams
if ($_SESSION['role'] === 'member') {
    $_SESSION['error'] = "You don't have permission to create teams";
    redirect('/task-manager/modules/dashboard/');
}

$db = getDB();
$userId = $_SESSION['user_id'];
$users = [];

try {
    // Get all users for member selection
    $users = $db->query("SELECT id, full_name, email FROM users WHERE id != $userId")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Users fetch error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading users";
    redirect('/task-manager/modules/dashboard/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = sanitizeInput($_POST['name']);
    $description = sanitizeInput($_POST['description']);
    $members = $_POST['members'] ?? [];
    $managerIds = $_POST['managers'] ?? [];

    $errors = [];
    if (empty($name)) {
        $errors['name'] = 'Team name is required';
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();

            // Create team
            $stmt = $db->prepare("INSERT INTO teams (name, description, created_by) VALUES (?, ?, ?)");
            $stmt->execute([$name, $description, $userId]);
            $teamId = $db->lastInsertId();

            // Add creator as manager
            $stmt = $db->prepare("INSERT INTO team_members (team_id, user_id, role) VALUES (?, ?, 'manager')");
            $stmt->execute([$teamId, $userId]);

            // Add other members
            foreach ($members as $memberId) {
                $role = in_array($memberId, $managerIds) ? 'manager' : 'member';
                $stmt = $db->prepare("INSERT INTO team_members (team_id, user_id, role) VALUES (?, ?, ?)");
                $stmt->execute([$teamId, $memberId, $role]);
            }

            $db->commit();

            $_SESSION['success'] = "Team created successfully!";
            redirect("/task-manager/modules/teams/view.php?id=$teamId");
        } catch (PDOException $e) {
            $db->rollBack();
            error_log("Team creation error: " . $e->getMessage());
            $_SESSION['error'] = "Error creating team";
            redirect('/task-manager/modules/teams/create.php');
        }
    }
}

$pageTitle = "Create Team";
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Create New Team</h2>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label for="name" class="form-label">Team Name*</label>
                            <input type="text" class="form-control <?php echo isset($errors['name']) ? 'is-invalid' : ''; ?>" 
                                   id="name" name="name" value="<?php echo htmlspecialchars($name ?? ''); ?>" required>
                            <?php if (isset($errors['name'])): ?>
                                <div class="invalid-feedback"><?php echo $errors['name']; ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($description ?? ''); ?></textarea>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Team Members</label>
                            <div class="members-list" style="max-height: 300px; overflow-y: auto;">
                                <?php foreach ($users as $user): ?>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input member-checkbox" type="checkbox" 
                                               id="member-<?php echo $user['id']; ?>" 
                                               name="members[]" value="<?php echo $user['id']; ?>">
                                        <label class="form-check-label d-flex justify-content-between align-items-center" 
                                               for="member-<?php echo $user['id']; ?>">
                                            <span>
                                                <?php echo htmlspecialchars($user['full_name']); ?>
                                                <small class="text-muted">(<?php echo htmlspecialchars($user['email']); ?>)</small>
                                            </span>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input manager-toggle" type="checkbox" 
                                                       name="managers[]" value="<?php echo $user['id']; ?>" 
                                                       id="manager-<?php echo $user['id']; ?>" disabled>
                                                <label class="form-check-label small" for="manager-<?php echo $user['id']; ?>">Manager</label>
                                            </div>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between">
                            <a href="/task-manager/modules/dashboard/index.php" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">Create Team</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Enable manager toggle when member is selected
    document.querySelectorAll('.member-checkbox').forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const managerToggle = document.getElementById(`manager-${this.value}`);
            managerToggle.disabled = !this.checked;
            if (!this.checked) managerToggle.checked = false;
        });
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>