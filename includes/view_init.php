<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/role_functions.php';

if (!isLoggedIn()) {
    redirect('/task-manager/modules/auth/login.php');
}

$db = getDB();
$userId = $_SESSION['user_id'];
$userRole = getUserRole(); // This will handle both role and user_role cases
?>
