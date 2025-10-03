<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['team_id'])) {
    $_SESSION['error'] = 'Invalid request.';
    redirect('/task-manager/modules/dashboard/index.php');
}

$teamId = (int)$_POST['team_id'];
$db = getDB();
$userId = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'member';

try {
    // Fetch team
    $stmt = $db->prepare('SELECT * FROM teams WHERE id = ?');
    $stmt->execute([$teamId]);
    $team = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$team) {
        $_SESSION['error'] = 'Team not found.';
        redirect('/task-manager/modules/teams/view.php');
    }

    // Permission: admin or team creator
    if ($role !== 'admin' && $team['created_by'] != $userId) {
        $_SESSION['error'] = "You don't have permission to delete this team.";
        redirect('/task-manager/modules/teams/view.php?id=' . $teamId);
    }

    // Delete team (CASCADE will remove projects, members, etc.)
    $stmt = $db->prepare('DELETE FROM teams WHERE id = ?');
    $stmt->execute([$teamId]);

    $_SESSION['success'] = 'Team deleted successfully!';
    redirect('/task-manager/modules/dashboard/index.php');
} catch (PDOException $e) {
    error_log('Team delete error: ' . $e->getMessage());
    $_SESSION['error'] = 'Error deleting team.';
    redirect('/task-manager/modules/teams/view.php?id=' . $teamId);
}
