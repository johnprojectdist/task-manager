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

$input = json_decode(file_get_contents('php://input'), true);
$taskId = $input['task_id'] ?? null;
$comment = trim($input['comment'] ?? '');

if (!$taskId || empty($comment)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing parameters']);
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];

try {
    // Check if task exists and user has access
    $stmt = $db->prepare("
        SELECT 1 FROM tasks t
        LEFT JOIN projects p ON t.project_id = p.id
        LEFT JOIN team_members tm ON p.team_id = tm.team_id
        WHERE t.id = ? AND (t.assigned_to = ? OR t.created_by = ? OR tm.user_id = ? OR ? = 'admin')
    ");
    $stmt->execute([$taskId, $userId, $userId, $userId, $_SESSION['user_role']]);
    
    if (!$stmt->fetch()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Forbidden']);
        exit;
    }

    // Add comment
    $stmt = $db->prepare("INSERT INTO task_comments (task_id, user_id, comment) VALUES (?, ?, ?)");
    $stmt->execute([$taskId, $userId, $comment]);
    $commentId = $db->lastInsertId();

    // Get comment details for response
    $stmt = $db->prepare("
        SELECT tc.*, u.full_name, u.username
        FROM task_comments tc
        JOIN users u ON tc.user_id = u.id
        WHERE tc.id = ?
    ");
    $stmt->execute([$commentId]);
    $newComment = $stmt->fetch(PDO::FETCH_ASSOC);

    // Create notification for task assignee and creator (except if it's the commenter)
    $stmt = $db->prepare("
        SELECT DISTINCT u.id 
        FROM tasks t
        JOIN users u ON (t.assigned_to = u.id OR t.created_by = u.id)
        WHERE t.id = ? AND u.id != ?
    ");
    $stmt->execute([$taskId, $userId]);
    $usersToNotify = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($usersToNotify as $user) {
        $stmt = $db->prepare("INSERT INTO notifications 
                            (user_id, title, message, type, related_id) 
                            VALUES (?, ?, ?, 'task_comment', ?)");
        $stmt->execute([
            $user['id'],
            "New Comment on Task",
            substr($comment, 0, 50) . (strlen($comment) > 50 ? '...' : ''),
            $taskId
        ]);
    }

    echo json_encode([
        'success' => true,
        'comment' => [
            'id' => $newComment['id'],
            'comment' => htmlspecialchars($newComment['comment']),
            'created_at' => date('M j, Y g:i A', strtotime($newComment['created_at'])),
            'user' => [
                'full_name' => htmlspecialchars($newComment['full_name']),
                'username' => htmlspecialchars($newComment['username'])
            ]
        ]
    ]);
} catch (PDOException $e) {
    error_log("Add comment error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error']);
}