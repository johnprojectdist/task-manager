<?php
require_once __DIR__ . '/../config/db.php';

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getUserRole() {
    return $_SESSION['role'] ?? 'member';
}

function isAdmin() {
    return getUserRole() === 'admin';
}

function redirect($url) {
    header("Location: $url");
    exit();
}

function sanitizeInput($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

function getTaskPerformanceScore($userId) {
    $pdo = getDB();

    if (isAdmin()) {
        // Admin TPS across all teams they manage; if none explicitly, use all teams
        $stmt = $pdo->prepare("SELECT team_id FROM team_members WHERE user_id = ? AND role = 'manager'");
        $stmt->execute([$userId]);
        $teamIds = array_map(function($row) { return (int)$row['team_id']; }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        $teamIds = array_values(array_unique($teamIds));

        $teamFilter = '';
        $params = [];
        if (count($teamIds) > 0) {
            $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
            $teamFilter = "WHERE p.team_id IN ($placeholders)";
            $params = $teamIds;
        } else {
            // No explicit teams: operate on all tasks (no WHERE filter)
            $teamFilter = '';
            $params = [];
        }

        // Evaluation-based average across managed teams
        $sql = "SELECT AVG((pe.completion_score + pe.timeliness_score)/2) AS tps, COUNT(*) AS cnt
                FROM performance_evaluations pe
                JOIN tasks t ON pe.task_id = t.id
                JOIN projects p ON t.project_id = p.id
                $teamFilter";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $evalCount = (int)($row['cnt'] ?? 0);
        if ($evalCount > 0 && $row['tps'] !== null) {
            return round(((float)$row['tps']) * 20, 1);
        }

        // Fallback: derive from tasks across managed teams
        $sql = "SELECT 
                    COUNT(*) AS total,
                    SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) AS completed,
                    SUM(CASE WHEN t.status = 'completed' AND t.completed_at IS NOT NULL AND (t.due_date IS NULL OR t.completed_at <= t.due_date) THEN 1 ELSE 0 END) AS on_time
                FROM tasks t
                JOIN projects p ON t.project_id = p.id
                $teamFilter";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $metrics = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'completed' => 0, 'on_time' => 0];
    } else {
        // Non-admin: use per-user evaluations, else fallback to their task metrics
        $stmt = $pdo->prepare("SELECT AVG((completion_score + timeliness_score)/2) AS tps, COUNT(*) AS cnt
                               FROM performance_evaluations WHERE user_id = ?");
        $stmt->execute([$userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $evalCount = (int)($result['cnt'] ?? 0);
        if ($evalCount > 0 && $result['tps'] !== null) {
            return round(((float)$result['tps']) * 20, 1);
        }

        $stmt = $pdo->prepare("SELECT 
                                    COUNT(*) AS total,
                                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
                                    SUM(CASE WHEN status = 'completed' AND completed_at IS NOT NULL AND (due_date IS NULL OR completed_at <= due_date) THEN 1 ELSE 0 END) AS on_time
                               FROM tasks
                               WHERE assigned_to = ?");
        $stmt->execute([$userId]);
        $metrics = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'completed' => 0, 'on_time' => 0];
    }

    $total = (int)($metrics['total'] ?? 0);
    $completed = (int)($metrics['completed'] ?? 0);
    $onTime = (int)($metrics['on_time'] ?? 0);

    if ($total <= 0) {
        return 0.0;
    }

    $completionRate = $completed > 0 ? ($completed / $total) : 0.0;
    $onTimeRate = $completed > 0 ? ($onTime / $completed) : 0.0;

    $score = (0.5 * $completionRate + 0.5 * $onTimeRate) * 100.0;
    return round($score, 1);
}
// Add these to your existing functions.php file

/**
 * Get all comments for a task
 */
function getTaskComments($taskId) {
    // global $pdo;
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT tc.*, u.full_name, u.username
        FROM task_comments tc
        JOIN users u ON tc.user_id = u.id
        WHERE tc.task_id = ?
        ORDER BY tc.created_at DESC
    ");
    $stmt->execute([$taskId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Get all files for a task or project
 */
function getFiles($taskId = null, $projectId = null) {
    // global $pdo;
    $pdo = getDB();
    
    $query = "
        SELECT f.*, u.full_name as uploaded_by_name
        FROM files f
        JOIN users u ON f.uploaded_by = u.id
        WHERE ";
    
    $params = [];
    
    if ($taskId) {
        $query .= "f.task_id = ?";
        $params[] = $taskId;
    } elseif ($projectId) {
        $query .= "f.project_id = ?";
        $params[] = $projectId;
    } else {
        return [];
    }
    
    $query .= " ORDER BY f.uploaded_at DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Format file size in human-readable format
 */
function formatFileSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } elseif ($bytes > 1) {
        return $bytes . ' bytes';
    } elseif ($bytes == 1) {
        return '1 byte';
    } else {
        return '0 bytes';
    }
}

/**
 * Get user by ID
 */
function getUserById($userId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}
?>