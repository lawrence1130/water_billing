<?php
session_start();
require 'db.php';

// Strict Access Control: Only logged-in Admins can access this page
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Admin') {
    header("Location: index.php");
    exit;
}

$error   = '';
$success = '';

// 1. Handle Create New User Account
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_user') {
    $full_name = trim($_POST['full_name'] ?? '');
    $username  = trim($_POST['username'] ?? '');
    $password  = $_POST['password'] ?? '';
    $role      = $_POST['role'] ?? '';

    $allowed_roles = ['Admin', 'Meter Reader', 'Cashier'];

    if (empty($full_name) || empty($username) || empty($password)) {
        $error = "All fields are required.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } elseif (!in_array($role, $allowed_roles, true)) {
        $error = "Invalid role selected.";
    } else {
        try {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)");
            $stmt->execute([$username, $password_hash, $full_name, $role]);

            $success = "Staff account '$username' ($role) created successfully.";
        } catch (PDOException $e) {
            $error = "Username '$username' already exists. Please choose another username.";
        }
    }
}

// 2. Handle Delete User Account
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_user') {
    $target_user_id = (int)($_POST['user_id'] ?? 0);

    // Prevent the currently logged-in Admin from deleting their own account
    if ($target_user_id === (int)$_SESSION['user_id']) {
        $error = "Action blocked: You cannot delete your own active Admin account.";
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
            $stmt->execute([$target_user_id]);
            $success = "User account deleted successfully.";
        } catch (PDOException $e) {
            $error = "Database Error: Could not delete user account.";
        }
    }
}

// 3. Fetch All Registered Users for Admin Management Table
$users_list = $pdo->query("SELECT user_id, username, full_name, role, created_at FROM users ORDER BY user_id ASC")->fetchAll();

require 'register_view.html.php';