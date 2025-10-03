<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['project_id'])) {
    $_SESSION['error'] = 'Invalid request.';
    redirect('/task-manager/modules/projects/view.php');
}

$projectId = (int)$_POST['project_id'];
$db = getDB();
$userId = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'member';

try {
    // Fetch project
    $stmt = $db->prepare('SELECT * FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$project) {
        $_SESSION['error'] = 'Project not found.';
        redirect('/task-manager/modules/projects/view.php');
    }

    // Permission: admin or project creator
    if ($role !== 'admin' && $project['created_by'] != $userId) {
        $_SESSION['error'] = "You don't have permission to delete this project.";
        redirect('/task-manager/modules/projects/view.php?id=' . $projectId);
    }

    // Delete project (CASCADE will remove tasks, comments, etc.)
    $stmt = $db->prepare('DELETE FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);

    $_SESSION['success'] = 'Project deleted successfully!';
    redirect('/task-manager/modules/dashboard/index.php');
} catch (PDOException $e) {
    error_log('Project delete error: ' . $e->getMessage());
    $_SESSION['error'] = 'Error deleting project.';
    redirect('/task-manager/modules/projects/view.php?id=' . $projectId);
}