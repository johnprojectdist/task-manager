<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

if (!isset($_GET['team_id'])) {
    $_SESSION['error'] = "Team ID not specified";
    redirect('/task-manager/modules/teams/');
}

$teamId = (int)$_GET['team_id'];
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
        $_SESSION['error'] = "You don't have permission to invite members to this team";
        redirect('/task-manager/modules/teams/');
    }

    // Get team details
    $stmt = $db->prepare("SELECT id, name FROM teams WHERE id = ?");
    $stmt->execute([$teamId]);
    $team = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$team) {
        $_SESSION['error'] = "Team not found";
        redirect('/task-manager/modules/teams/');
    }

    // Get all users not already in the team
    $stmt = $db->prepare("
        SELECT id, full_name, email 
        FROM users 
        WHERE id NOT IN (
            SELECT user_id FROM team_members WHERE team_id = ?
        )
        AND id != ?
    ");
    $stmt->execute([$teamId, $userId]);
    $availableUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        $role = $_POST['role'] === 'manager' ? 'manager' : 'member';

        // Validate email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = "Invalid email address";
            redirect("/task-manager/modules/teams/invite.php?team_id=$teamId");
        }

        // Check if user exists
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // User exists - add directly to team
            $userIdToAdd = $user['id'];

            // Check if user is already in the team
            $stmt = $db->prepare("SELECT 1 FROM team_members WHERE team_id = ? AND user_id = ?");
            $stmt->execute([$teamId, $userIdToAdd]);
            
            if ($stmt->fetch()) {
                $_SESSION['error'] = "User is already a member of this team";
                redirect("/task-manager/modules/teams/invite.php?team_id=$teamId");
            }

            // Add user to team
            $stmt = $db->prepare("INSERT INTO team_members (team_id, user_id, role) VALUES (?, ?, ?)");
            $stmt->execute([$teamId, $userIdToAdd, $role]);

            // Create notification for the user
            $stmt = $db->prepare("INSERT INTO notifications 
                                (user_id, title, message, type, related_id) 
                                VALUES (?, ?, ?, 'team_invite', ?)");
            $stmt->execute([
                $userIdToAdd,
                "Team Invitation",
                "You have been added to the team '{$team['name']}' as a {$role}",
                $teamId
            ]);

            $_SESSION['success'] = "User added to team successfully";
            redirect("/task-manager/modules/teams/view.php?id=$teamId");
        } else {
            // User doesn't exist - send email invitation (simulated here)
            // In a real app, you would send an actual email with a registration link
            $_SESSION['success'] = "Invitation sent to $email";
            redirect("/task-manager/modules/teams/view.php?id=$teamId");
        }
    }
} catch (PDOException $e) {
    error_log("Team invitation error: " . $e->getMessage());
    $_SESSION['error'] = "Error processing invitation";
    redirect('/task-manager/modules/teams/');
}

$pageTitle = "Invite Members | " . htmlspecialchars($team['name']);
include __DIR__ . '/../../includes/header.php';
?>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Invite Members to <?php echo htmlspecialchars($team['name']); ?></h2>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address*</label>
                            <input type="email" class="form-control" id="email" name="email" required>
                            <small class="text-muted">Enter the email address of the user you want to invite</small>
                        </div>
                        
                        <div class="mb-3">
                            <label for="role" class="form-label">Role*</label>
                            <select class="form-select" id="role" name="role" required>
                                <option value="member">Member</option>
                                <option value="manager">Manager</option>
                            </select>
                        </div>
                        
                        <div class="d-flex justify-content-between">
                            <a href="/task-manager/modules/teams/view.php?id=<?php echo $teamId; ?>" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">Send Invitation</button>
                        </div>
                    </form>
                    
                    <?php if (!empty($availableUsers)): ?>
                        <hr class="my-4">
                        <h5 class="mb-3">Available Users</h5>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($availableUsers as $user): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                                            <td>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="email" value="<?php echo htmlspecialchars($user['email']); ?>">
                                                    <input type="hidden" name="role" value="member">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">Add as Member</button>
                                                </form>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="email" value="<?php echo htmlspecialchars($user['email']); ?>">
                                                    <input type="hidden" name="role" value="manager">
                                                    <button type="submit" class="btn btn-sm btn-outline-success">Add as Manager</button>
                                                </form>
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
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>