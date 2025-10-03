<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    $_SESSION['error'] = 'You must be logged in to submit an evaluation';
    redirect('/task-manager/modules/auth/login.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method';
    redirect('/task-manager/modules/dashboard/index.php');
}

$db = getDB();
$evaluatorId = $_SESSION['user_id'];
$userRole = getUserRole();

$taskId = isset($_POST['task_id']) ? (int)$_POST['task_id'] : null;
$evaluatedUserId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : null;
$completionScore = isset($_POST['completion_score']) ? (int)$_POST['completion_score'] : null;
$timelinessScore = isset($_POST['timeliness_score']) ? (int)$_POST['timeliness_score'] : null;
$feedback = isset($_POST['feedback']) ? trim($_POST['feedback']) : null;

try {
    if (!$taskId || !$evaluatedUserId || !$completionScore || !$timelinessScore) {
        throw new Exception('Missing required fields');
    }

    // Validate score ranges (DB has CHECK 1..5)
    if ($completionScore < 1 || $completionScore > 5 || $timelinessScore < 1 || $timelinessScore > 5) {
        throw new Exception('Scores must be between 1 and 5');
    }

    // Fetch task and verify permissions
    $stmt = $db->prepare('SELECT * FROM tasks WHERE id = ?');
    $stmt->execute([$taskId]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$task) {
        throw new Exception('Task not found');
    }

    // Ensure evaluated user matches the task's assignee
    if ((int)$task['assigned_to'] !== $evaluatedUserId) {
        throw new Exception('Invalid evaluated user for this task');
    }

    // Only allow evaluation when task is completed
    if ($task['status'] !== 'completed') {
        throw new Exception('Task must be completed before evaluation');
    }

    // Permission: admin, manager, or task creator may evaluate
    if (!isAdmin() && $userRole !== 'manager' && (int)$task['created_by'] !== $evaluatorId) {
        throw new Exception("You don't have permission to evaluate this task");
    }

    // Check if an evaluation already exists for this task
    $stmt = $db->prepare('SELECT id FROM performance_evaluations WHERE task_id = ?');
    $stmt->execute([$taskId]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        // Update existing evaluation
        $stmt = $db->prepare('UPDATE performance_evaluations 
            SET user_id = :user_id,
                evaluator_id = :evaluator_id,
                completion_score = :completion_score,
                timeliness_score = :timeliness_score,
                feedback = :feedback,
                evaluated_at = NOW()
            WHERE id = :id');
        $stmt->execute([
            ':user_id' => $evaluatedUserId,
            ':evaluator_id' => $evaluatorId,
            ':completion_score' => $completionScore,
            ':timeliness_score' => $timelinessScore,
            ':feedback' => $feedback,
            ':id' => $existing['id']
        ]);
    } else {
        // Insert new evaluation
        $stmt = $db->prepare('INSERT INTO performance_evaluations 
            (user_id, evaluator_id, task_id, completion_score, timeliness_score, feedback)
            VALUES (:user_id, :evaluator_id, :task_id, :completion_score, :timeliness_score, :feedback)');
        $stmt->execute([
            ':user_id' => $evaluatedUserId,
            ':evaluator_id' => $evaluatorId,
            ':task_id' => $taskId,
            ':completion_score' => $completionScore,
            ':timeliness_score' => $timelinessScore,
            ':feedback' => $feedback,
        ]);
    }

    $_SESSION['success'] = 'Evaluation saved successfully';
    redirect('/task-manager/modules/tasks/view.php?id=' . $taskId);
} catch (Exception $e) {
    error_log('Performance evaluation error: ' . $e->getMessage());
    $_SESSION['error'] = 'Error saving evaluation: ' . $e->getMessage();
    redirect('/task-manager/modules/tasks/view.php?id=' . ($taskId ?: ''));
}
