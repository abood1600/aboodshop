<?php
session_start();

// If user is NOT logged in, redirect to login page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Function to check permissions
function hasPermission($permission)
{
    global $db;

    // Admins have all permissions
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        return true;
    }

    // Get user permissions from DB (reload to be safe, or use session if updated on login)
    // Using session for performance, but need to make sure we load it on login
    if (isset($_SESSION['permissions'])) {
        $perms = json_decode($_SESSION['permissions'], true);
        if (is_array($perms) && in_array($permission, $perms)) {
            return true;
        }
    }

    return false;
}

// Function to enforce permission (redirect if denied)
function checkPermission($permission)
{
    if (!hasPermission($permission)) {
        die("<div style='padding:20px; text-align:center; color:red;'>
            <h1>عذراً، ليس لديك صلاحية للوصول لهذه الصفحة</h1>
            <a href='index.php'>العودة للرئيسية</a>
            </div>");
    }
}
?>