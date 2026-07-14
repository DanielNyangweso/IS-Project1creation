<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function getApplicationBasePath(): string
{
    // Build a consistent web path prefix so links work from role subfolders.
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    // dirname() may return backslashes on Windows even when input uses '/'.
    $scriptDir = trim(str_replace('\\', '/', dirname($scriptName)), '/');

    if ($scriptDir === '' || $scriptDir === '.') {
        return '';
    }

    $segments = array_values(array_filter(explode('/', $scriptDir), 'strlen'));
    $roleDirectories = ['admin', 'community', 'officer', 'garbage_collector'];
    $lastSegment = end($segments);

    if ($lastSegment !== false && in_array($lastSegment, $roleDirectories, true)) {
        array_pop($segments);
    }

    return implode('/', $segments);
}

function appUrl(string $relativePath): string
{
    $relativePath = ltrim($relativePath, '/');
    $basePath = getApplicationBasePath();

    if ($basePath === '') {
        return '/' . $relativePath;
    }

    return '/' . $basePath . '/' . $relativePath;
}

function requireRole(string $role): void
{
    // Block unauthenticated access.
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        header('Location: ' . appUrl('login.php?error=Please+log+in+first'));
        exit;
    }

    // Block users with the wrong role.
    if ($_SESSION['role'] !== $role) {
        header('Location: ' . appUrl('login.php?error=Access+denied+for+this+section'));
        exit;
    }
}

function requireAnyRole(array $roles): void
{
    // Block unauthenticated access.
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        header('Location: ' . appUrl('login.php?error=Please+log+in+first'));
        exit;
    }

    $currentRole = (string) $_SESSION['role'];
    if (!in_array($currentRole, $roles, true)) {
        header('Location: ' . appUrl('login.php?error=Access+denied+for+this+section'));
        exit;
    }
}

function popFlashMessage(string $key): string
{
    // Read-once message helper for post-redirect feedback.
    if (!isset($_SESSION[$key])) {
        return '';
    }

    $message = (string) $_SESSION[$key];
    unset($_SESSION[$key]);

    return $message;
}

function getAdminNavLinks(string $role): array
{
    if ($role !== 'admin') {
        return [];
    }

    $links = [
        ['href' => 'dashboard.php', 'label' => 'Home']
    ];

    $links[] = ['href' => 'manage_users.php', 'label' => 'Manage Users'];
    $links[] = ['href' => 'view_reports.php', 'label' => 'View Reports'];
    $links[] = ['href' => 'manage_pickup_points.php', 'label' => 'Manage Pickup Points'];

    $links[] = ['href' => appUrl('notifications.php'), 'label' => 'Notifications'];
    $links[] = ['href' => appUrl('logout.php'), 'label' => 'Logout', 'isDanger' => true];

    return $links;
}

?>