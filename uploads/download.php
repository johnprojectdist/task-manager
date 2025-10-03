<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

if (!isset($_GET['id'])) {
    $_SESSION['error'] = "File ID not specified";
    redirect('/task-manager/modules/dashboard/');
}

$fileId = (int)$_GET['id'];
$db = getDB();
$userId = $_SESSION['user_id'];

try {
    // Get file details
    $stmt = $db->prepare("
        SELECT f.*, 
               t.id as task_id, t.title as task_title,
               p.id as project_id, p.name as project_name
        FROM files f
        LEFT JOIN tasks t ON f.task_id = t.id
        LEFT JOIN projects p ON f.project_id = p.id OR t.project_id = p.id
        WHERE f.id = ?
    ");
    $stmt->execute([$fileId]);
    $file = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$file) {
        $_SESSION['error'] = "File not found";
        redirect('/task-manager/modules/dashboard/');
    }

    // Check if user has access to the file
    $hasAccess = false;
    
    if ($_SESSION['user_role'] === 'admin') {
        $hasAccess = true;
    } elseif ($file['task_id']) {
        $stmt = $db->prepare("
            SELECT 1 FROM tasks t
            LEFT JOIN projects p ON t.project_id = p.id
            LEFT JOIN team_members tm ON p.team_id = tm.team_id
            WHERE t.id = ? AND (t.assigned_to = ? OR t.created_by = ? OR tm.user_id = ?)
        ");
        $stmt->execute([$file['task_id'], $userId, $userId, $userId]);
        $hasAccess = (bool)$stmt->fetch();
    } elseif ($file['project_id']) {
        $stmt = $db->prepare("
            SELECT 1 FROM projects p
            LEFT JOIN team_members tm ON p.team_id = tm.team_id
            WHERE p.id = ? AND (p.created_by = ? OR tm.user_id = ?)
        ");
        $stmt->execute([$file['project_id'], $userId, $userId]);
        $hasAccess = (bool)$stmt->fetch();
    }

    if (!$hasAccess) {
        $_SESSION['error'] = "You don't have permission to access this file";
        redirect('/task-manager/modules/dashboard/');
    }

    // Verify file exists
    $filePath = __DIR__ . '/../../uploads/' . $file['file_path'];
    if (!file_exists($filePath)) {
        $_SESSION['error'] = "File not found on server";
        redirect('/task-manager/modules/dashboard/');
    }

    // Record download in database
    $stmt = $db->prepare("INSERT INTO file_downloads (file_id, user_id) VALUES (?, ?)");
    $stmt->execute([$fileId, $userId]);

    // Send file to browser
    header('Content-Description: File Transfer');
    header('Content-Type: ' . $file['file_type']);
    header('Content-Disposition: attachment; filename="' . basename($file['file_name']) . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($filePath));
    readfile($filePath);
    exit;

} catch (PDOException $e) {
    error_log("File download error: " . $e->getMessage());
    $_SESSION['error'] = "Error downloading file";
    redirect('/task-manager/modules/dashboard/');
}