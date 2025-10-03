<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Support both JSON and form-encoded submissions
$raw = file_get_contents('php://input');
$ct = $_SERVER['CONTENT_TYPE'] ?? '';
$input = (stripos($ct, 'application/json') !== false) ? json_decode($raw, true) : null;
$taskId = $input['task_id'] ?? ($_POST['task_id'] ?? null);
$status = $input['status'] ?? ($_POST['status'] ?? null);

if (!$taskId || !$status) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing parameters']);
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];

try {
    // Get task details
    $stmt = $db->prepare("SELECT * FROM tasks WHERE id = ?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$task) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Task not found']);
        exit;
    }

// Check if user has permission to update this task
    if (!isAdmin() && $task['assigned_to'] !== $userId && $task['created_by'] !== $userId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Forbidden']);
        exit;
    }

    // Update task status
    $stmt = $db->prepare("UPDATE tasks SET status = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$status, $taskId]);

    // If status is completed, set completed_at
    if ($status === 'completed' && $task['status'] !== 'completed') {
        $stmt = $db->prepare("UPDATE tasks SET completed_at = NOW() WHERE id = ?");
        $stmt->execute([$taskId]);

        // Create notification for task creator
        $stmt = $db->prepare("INSERT INTO notifications 
                            (user_id, title, message, type, related_id) 
                            VALUES (?, ?, ?, 'task_completed', ?)");
        $stmt->execute([
            $task['created_by'],
            "Task Completed",
            "Task '{$task['title']}' has been marked as completed",
            $taskId
        ]);
    }

// If this was a normal form POST, redirect back to the task page
if (!($input)) {
    $_SESSION['success'] = 'Task status updated';
    header('Content-Type: text/html');
    redirect('/task-manager/modules/tasks/view.php?id=' . $taskId);
}

echo json_encode(['success' => true]);
} catch (PDOException $e) {
    error_log("Task status update error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error']);
}