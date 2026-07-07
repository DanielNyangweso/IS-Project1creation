<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireRole(string $role): void
{
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        header("Location: ../login.php?error=Please+log+in+first");
        exit;
    }

    if ($_SESSION['role'] !== $role) {
        header("Location: ../login.php?error=Access+denied+for+this+section");
        exit;
    }
}

function requireAnyRole(array $roles): void
{
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        header("Location: ../login.php?error=Please+log+in+first");
        exit;
    }

    $currentRole = (string) $_SESSION['role'];
    if (!in_array($currentRole, $roles, true)) {
        header("Location: ../login.php?error=Access+denied+for+this+section");
        exit;
    }
}

function getAdminNavLinks(string $role): array
{
    $links = [
        ['href' => 'dashboard.php', 'label' => 'Home']
    ];

    if ($role === 'admin' || $role === 'account_admin') {
        $links[] = ['href' => 'manage_users.php', 'label' => 'Manage Users'];
    }

    if ($role === 'admin' || $role === 'operations_admin') {
        $links[] = ['href' => 'view_reports.php', 'label' => 'View Reports'];
        $links[] = ['href' => 'manage_pickup_points.php', 'label' => 'Manage Pickup Points'];
    }

    $links[] = ['href' => '../notifications.php', 'label' => 'Notifications'];
    $links[] = ['href' => '../logout.php', 'label' => 'Logout', 'isDanger' => true];

    return $links;
}

?>