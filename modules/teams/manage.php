<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

if (!isset($_GET['id'])) {
    $_SESSION['error'] = "Team ID not specified";
    redirect('/task-manager/modules/teams/');
}

$teamId = (int)$_GET['id'];
$db = getDB();
$userId = $_SESSION['user_id'];

try {
    // Check if user is a manager or admin of this team
    $stmt = $db->prepare("
        SELECT tm.role 
        FROM team_members tm
        WHERE tm.team_id = ? AND tm.user_id = ?
    ");
    $stmt->execute([$teamId, $userId]);
    $membership = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($_SESSION['role'] !== 'admin' && (!$membership || $membership['role'] !== 'manager')) {
        $_SESSION['error'] = "You don't have permission to manage this team";
        redirect('/task-manager/modules/teams/');
    }

    // Get team details
    $stmt = $db->prepare("SELECT name FROM teams WHERE id = ?");
    $stmt->execute([$teamId]);
    $team = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$team) {
        $_SESSION['error'] = "Team not found";
        redirect('/task-manager/modules/teams/');
    }

    // Get current team members
    $stmt = $db->prepare("
        SELECT u.id, u.full_name, u.email,  tm.role, tm.joined_at
        FROM users u
        JOIN team_members tm ON u.id = tm.user_id
        WHERE tm.team_id = ? AND (u.role != 'admin')
        ORDER BY tm.role DESC, u.full_name ASC
    ");
    $stmt->execute([$teamId]);
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get all other users
    $stmt = $db->prepare("
        SELECT id, full_name, email
        FROM users 
        WHERE id NOT IN (
            SELECT user_id FROM team_members  WHERE team_id = ? 
        )
        AND id != ? AND role != 'admin'
    ");
    $stmt->execute([$teamId, $userId]);
    $nonMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Team management error: " . $e->getMessage());
    $_SESSION['error'] = "Error loading team details";
    redirect('/task-manager/modules/teams/');
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['remove_member'])) {
        $memberId = (int)$_POST['member_id'];
        
        try {
            // Don't allow removing yourself
            if ($memberId === $userId) {
                throw new Exception("You cannot remove yourself from the team");
            }

            $stmt = $db->prepare("DELETE FROM team_members WHERE team_id = ? AND user_id = ?" );
            $stmt->execute([$teamId, $memberId]);

            $_SESSION['success'] = "Member removed successfully";
            redirect("/task-manager/modules/teams/manage.php?id=$teamId");
        } catch (Exception $e) {
            error_log("Remove member error: " . $e->getMessage());
            $_SESSION['error'] = $e->getMessage();
            redirect("/task-manager/modules/teams/manage.php?id=$teamId");
        }
    } elseif (isset($_POST['change_role'])) {
        $memberId = (int)$_POST['member_id'];
        $newRole = $_POST['new_role'];
        
        try {
            // Don't allow changing your own role
            if ($memberId === $userId) {
                throw new Exception("You cannot change your own role");
            }

            $stmt = $db->prepare("UPDATE team_members SET role = ? WHERE team_id = ? AND user_id = ?");
            $stmt->execute([$newRole, $teamId, $memberId]);

            $_SESSION['success'] = "Member role updated successfully";
            redirect("/task-manager/modules/teams/manage.php?id=$teamId");
        } catch (Exception $e) {
            error_log("Change role error: " . $e->getMessage());
            $_SESSION['error'] = $e->getMessage();
            redirect("/task-manager/modules/teams/manage.php?id=$teamId");
        }
    } elseif (isset($_POST['add_member'])) {
        $newMemberId = (int)$_POST['new_member_id'];
        $role = $_POST['role'];
        
        try {
            $stmt = $db->prepare("INSERT INTO team_members (team_id, user_id, role) VALUES (?, ?, ?)");
            $stmt->execute([$teamId, $newMemberId, $role]);

            $_SESSION['success'] = "Member added successfully";
            redirect("/task-manager/modules/teams/manage.php?id=$teamId");
        } catch (Exception $e) {
            error_log("Add member error: " . $e->getMessage());
            $_SESSION['error'] = "Error adding member";
            redirect("/task-manager/modules/teams/manage.php?id=$teamId");
        }
    }
}

$pageTitle = "Manage Team: " . htmlspecialchars($team['name']);
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row">
        <div class="col-md-8">
            <div class="card mb-4">
                <div class="card-header">
                    <h2 class="card-title">Manage Team Members</h2>
                </div>
                <div class="card-body">
                    <h5 class="mb-3">Current Members</h5>
                    
                    <?php if (empty($members)): ?>
                        <p class="text-muted">No members found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Joined</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($members as $member): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($member['full_name']); ?></td>
                                            <td><?php echo htmlspecialchars($member['email']); ?></td>
                                            <td>
                                                <?php if ($member['id'] === $userId and $member['role'] ): ?>
                                                    <span class="badge bg-primary">You (<?php echo $member['role']; ?>)</span>
                                                <?php else: ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                                                        <select name="new_role" class="form-select form-select-sm d-inline w-auto" 
                                                                onchange="this.form.submit()" <?php echo $member['id'] === $userId ? 'disabled' : ''; ?>>
                                                            <option value="member" <?php echo $member['role'] === 'member' ? 'selected' : ''; ?>>Member</option>
                                                            <option value="manager" <?php echo $member['role'] === 'manager' ? 'selected' : ''; ?>>Manager</option>
                                                        </select>
                                                        <input type="hidden" name="change_role" value="1">
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($member['joined_at'])); ?></td>
                                            <td>
                                                <?php if ($member['id'] !== $userId): ?>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                                                        <button type="submit" name="remove_member" class="btn btn-sm btn-outline-danger" 
                                                                onclick="return confirm('Are you sure you want to remove this member?');">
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
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title">Add New Members</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($nonMembers)): ?>
                        <p class="text-muted">No users available to add.</p>
                    <?php else: ?>
                        <form method="POST">
                            <div class="mb-3">
                                <label for="new_member_id" class="form-label">Select User</label>
                                <select class="form-select" id="new_member_id" name="new_member_id" required>
                                    <option value="">Choose a user...</option>
                                    <?php foreach ($nonMembers as $user): ?>
                                        <option value="<?php echo $user['id']; ?>">
                                            <?php echo htmlspecialchars($user['full_name']); ?> (<?php echo htmlspecialchars($user['email']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label for="role" class="form-label">Role</label>
                                <select class="form-select" id="role" name="role" required>
                                    <option value="member">Member</option>
                                    <option value="manager">Manager</option>
                                </select>
                            </div>
                            
                            <button type="submit" name="add_member" class="btn btn-primary w-100">
                                <i class="bi bi-plus"></i> Add to Team
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>