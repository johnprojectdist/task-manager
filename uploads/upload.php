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

// Check if file was uploaded
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No file uploaded or upload error']);
    exit;
}

$taskId = $_POST['task_id'] ?? null;
$projectId = $_POST['project_id'] ?? null;

if (!$taskId && !$projectId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No task or project specified']);
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];

try {
    // Verify user has access to the task/project
    if ($taskId) {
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
    } elseif ($projectId) {
        $stmt = $db->prepare("
            SELECT 1 FROM projects p
            LEFT JOIN team_members tm ON p.team_id = tm.team_id
            WHERE p.id = ? AND (p.created_by = ? OR tm.user_id = ? OR ? = 'admin')
        ");
        $stmt->execute([$projectId, $userId, $userId, $_SESSION['user_role']]);
        
        if (!$stmt->fetch()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Forbidden']);
            exit;
        }
    }

    // File validation
    $file = $_FILES['file'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    $allowedTypes = [
        'image/jpeg', 
        'image/png', 
        'image/gif',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/plain'
    ];

    if ($file['size'] > $maxSize) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'File size exceeds 5MB limit']);
        exit;
    }

    if (!in_array($file['type'], $allowedTypes)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'File type not allowed']);
        exit;
    }

    // Generate unique filename
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid() . '.' . $ext;
    $uploadDir = __DIR__ . '/../../uploads/';
    $filepath = $uploadDir . $filename;

    // Create uploads directory if it doesn't exist
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        throw new Exception("Failed to move uploaded file");
    }

    // Save file record to database
    $stmt = $db->prepare("
        INSERT INTO files 
        (task_id, project_id, uploaded_by, file_name, file_path, file_size, file_type) 
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $taskId,
        $projectId,
        $userId,
        $file['name'],
        $filename,
        $file['size'],
        $file['type']
    ]);
    $fileId = $db->lastInsertId();

    // Create notification for relevant users
    if ($taskId) {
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
                                VALUES (?, ?, ?, 'file_upload', ?)");
            $stmt->execute([
                $user['id'],
                "New File Uploaded",
                "A new file '{$file['name']}' was uploaded to a task",
                $taskId
            ]);
        }
    }

    echo json_encode([
        'success' => true,
        'file' => [
            'id' => $fileId,
            'name' => htmlspecialchars($file['name']),
            'size' => formatFileSize($file['size']),
            'type' => $file['type'],
            'url' => "/uploads/$filename",
            'uploaded_at' => date('M j, Y g:i A')
        ]
    ]);
} catch (Exception $e) {
    error_log("File upload error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'File upload failed']);
}

function formatFileSize($bytes) {
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return round($bytes / 1024, 2) . ' KB';
    } else {
        return $bytes . ' bytes';
    }
}