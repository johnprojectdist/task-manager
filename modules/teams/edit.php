<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

if (!isset($_GET['id'])) {
    $_SESSION['error'] = 'Team ID not specified';
    redirect('/task-manager/modules/teams/view.php');
}

$teamId = (int)$_GET['id'];
$db = getDB();
$userId = $_SESSION['user_id'];
$userRole = getUserRole();

try {
    // Fetch team
    $stmt = $db->prepare('SELECT * FROM teams WHERE id = ?');
    $stmt->execute([$teamId]);
    $team = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$team) {
        $_SESSION['error'] = 'Team not found';
        redirect('/task-manager/modules/teams/view.php');
    }

    // Permission: admin, team manager, or team creator can edit
    $stmt = $db->prepare('SELECT role FROM team_members WHERE team_id = ? AND user_id = ?');
    $stmt->execute([$teamId, $userId]);
    $membership = $stmt->fetch(PDO::FETCH_ASSOC);

    $isManager = $membership && $membership['role'] === 'manager';
    $canEdit = isAdmin() || $isManager || ((int)$team['created_by'] === (int)$userId);
    if (!$canEdit) {
        $_SESSION['error'] = "You don't have permission to edit this team";
        redirect('/task-manager/modules/teams/view.php?id=' . $teamId);
    }

    // Current members
    $stmt = $db->prepare('SELECT u.id, u.full_name, u.email, tm.role, tm.joined_at
                          FROM users u JOIN team_members tm ON u.id = tm.user_id
                          WHERE tm.team_id = ?
                          ORDER BY tm.role DESC, u.full_name ASC');
    $stmt->execute([$teamId]);
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Users not in this team (for add)
    $stmt = $db->prepare('SELECT id, full_name, email FROM users 
                          WHERE id NOT IN (SELECT user_id FROM team_members WHERE team_id = ?)');
    $stmt->execute([$teamId]);
    $nonMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Team edit load error: ' . $e->getMessage());
    $_SESSION['error'] = 'Error loading team';
    redirect('/task-manager/modules/teams/view.php');
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Update basic details
        if (isset($_POST['update_team'])) {
            $name = sanitizeInput($_POST['name']);
            $description = sanitizeInput($_POST['description']);
            if (empty($name)) {
                throw new Exception('Team name is required');
            }
            $stmt = $db->prepare('UPDATE teams SET name = ?, description = ? WHERE id = ?');
            $stmt->execute([$name, $description, $teamId]);
            $_SESSION['success'] = 'Team updated successfully';
            redirect('/task-manager/modules/teams/edit.php?id=' . $teamId);
        }

        // Remove member
        if (isset($_POST['remove_member']) && isset($_POST['member_id'])) {
            $memberId = (int)$_POST['member_id'];
            if ($memberId === $userId && !isAdmin()) {
                throw new Exception('You cannot remove yourself');
            }
            $stmt = $db->prepare('DELETE FROM team_members WHERE team_id = ? AND user_id = ?');
            $stmt->execute([$teamId, $memberId]);
            $_SESSION['success'] = 'Member removed';
            redirect('/task-manager/modules/teams/edit.php?id=' . $teamId);
        }

        // Change member role
        if (isset($_POST['change_role']) && isset($_POST['member_id']) && isset($_POST['new_role'])) {
            $memberId = (int)$_POST['member_id'];
            $newRole = $_POST['new_role'] === 'manager' ? 'manager' : 'member';
            if ($memberId === $userId && !isAdmin()) {
                throw new Exception('You cannot change your own role');
            }
            $stmt = $db->prepare('UPDATE team_members SET role = ? WHERE team_id = ? AND user_id = ?');
            $stmt->execute([$newRole, $teamId, $memberId]);
            $_SESSION['success'] = 'Member role updated';
            redirect('/task-manager/modules/teams/edit.php?id=' . $teamId);
        }

        // Add member
        if (isset($_POST['add_member']) && isset($_POST['new_member_id'])) {
            $newMemberId = (int)$_POST['new_member_id'];
            $role = $_POST['role'] === 'manager' ? 'manager' : 'member';
            $stmt = $db->prepare('INSERT INTO team_members (team_id, user_id, role) VALUES (?, ?, ?)');
            $stmt->execute([$teamId, $newMemberId, $role]);
            $_SESSION['success'] = 'Member added';
            redirect('/task-manager/modules/teams/edit.php?id=' . $teamId);
        }

        $_SESSION['error'] = 'Invalid action';
        redirect('/task-manager/modules/teams/edit.php?id=' . $teamId);
    } catch (Exception $e) {
        error_log('Team edit action error: ' . $e->getMessage());
        $_SESSION['error'] = $e->getMessage();
        redirect('/task-manager/modules/teams/edit.php?id=' . $teamId);
    }
}

$pageTitle = 'Edit Team: ' . htmlspecialchars($team['name']);
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row">
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header">
                    <h2 class="card-title mb-0">Team Details</h2>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label for="name" class="form-label">Team Name</label>
                            <input type="text" id="name" name="name" class="form-control" value="<?php echo htmlspecialchars($team['name']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea id="description" name="description" class="form-control" rows="4"><?php echo htmlspecialchars($team['description']); ?></textarea>
                        </div>
                        <div class="d-flex justify-content-between">
                            <a href="/task-manager/modules/teams/view.php?id=<?php echo $teamId; ?>" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" name="update_team" class="btn btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header">
                    <h2 class="card-title mb-0">Manage Members</h2>
                </div>
                <div class="card-body">
                    <h6 class="mb-3">Current Members</h6>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Role</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($members as $m): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($m['full_name']); ?></strong>
                                            <div class="text-muted small"><?php echo htmlspecialchars($m['email']); ?></div>
                                        </td>
                                        <td>
                                            <?php if ($m['id'] === $userId && !isAdmin()): ?>
                                                <span class="badge bg-primary">You (<?php echo $m['role']; ?>)</span>
                                            <?php else: ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="member_id" value="<?php echo $m['id']; ?>">
                                                    <select name="new_role" class="form-select form-select-sm d-inline w-auto" onchange="this.form.submit()">
                                                        <option value="member" <?php echo $m['role'] === 'member' ? 'selected' : ''; ?>>Member</option>
                                                        <option value="manager" <?php echo $m['role'] === 'manager' ? 'selected' : ''; ?>>Manager</option>
                                                    </select>
                                                    <input type="hidden" name="change_role" value="1">
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($m['id'] !== $userId || isAdmin()): ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Remove this member from the team?');">
                                                    <input type="hidden" name="member_id" value="<?php echo $m['id']; ?>">
                                                    <button type="submit" name="remove_member" class="btn btn-sm btn-outline-danger">
                                                        <i class="bi bi-trash"></i> Remove
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <hr>
                    <h6 class="mb-3">Add Member</h6>
                    <?php if (empty($nonMembers)): ?>
                        <p class="text-muted">No users available to add.</p>
                    <?php else: ?>
                        <form method="POST" class="row g-2 align-items-end">
                            <div class="col-7">
                                <label for="new_member_id" class="form-label">User</label>
                                <select class="form-select" id="new_member_id" name="new_member_id" required>
                                    <option value="">Choose a user...</option>
                                    <?php foreach ($nonMembers as $u): ?>
                                        <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['full_name']); ?> (<?php echo htmlspecialchars($u['email']); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-3">
                                <label for="role" class="form-label">Role</label>
                                <select class="form-select" id="role" name="role" required>
                                    <option value="member">Member</option>
                                    <option value="manager">Manager</option>
                                </select>
                            </div>
                            <div class="col-2">
                                <button type="submit" name="add_member" class="btn btn-primary w-100">
                                    Add
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
