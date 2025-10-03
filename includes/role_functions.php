<?php
// Add these at the top of your functions.php file
function ensureUserRole() {
    if (!isset($_SESSION['role']) && isset($_SESSION['user_role'])) {
        $_SESSION['role'] = $_SESSION['user_role'];
    } else if (!isset($_SESSION['user_role']) && isset($_SESSION['role'])) {
        $_SESSION['user_role'] = $_SESSION['role'];
    }
    return $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'member';
}

function getUserRole() {
    return ensureUserRole();
}

function isAdmin() {
    return getUserRole() === 'admin';
}

function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        require_once __DIR__ . '/../config/db.php';
        try {
            $pdo = new PDO("mysql:host=$host;dbname=$database", $username, $password);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $e) {
            error_log("Connection failed: " . $e->getMessage());
            throw $e;
        }
    }
    return $pdo;
}
