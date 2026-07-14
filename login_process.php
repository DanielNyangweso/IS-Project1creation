<?php

session_start();

include("config/db.php");
include("config/password_reset.php");

// Ensure account activation flag exists for legacy databases.
function ensureUsersIsActiveColumn(mysqli $conn): void
{
    $columnCheck = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'is_active'");

    if (!$columnCheck || mysqli_num_rows($columnCheck) === 0) {
        mysqli_query(
            $conn,
            "ALTER TABLE users
            ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1"
        );
    }
}

ensureUserSafeWordColumn($conn);
ensureUsersIsActiveColumn($conn);

// Read and validate submitted credentials.
$email = trim($_POST['email']);
$password = $_POST['password'];

if ($email == '' || $password == '') {
    header("Location: login.php?error=Email+and+password+are+required");
    exit;
}

$escapedEmail = mysqli_real_escape_string($conn, $email);
$sql = "SELECT * FROM users WHERE email='$escapedEmail'";

$result = mysqli_query($conn, $sql);

if (mysqli_num_rows($result) == 1) {

    $user = mysqli_fetch_assoc($result);

    // Support both hashed passwords and legacy plain-text records.
    $passwordMatches = false;

    if (password_verify($password, $user['password'])) {
        $passwordMatches = true;
    } elseif ($password === $user['password']) {
        $passwordMatches = true;
    }

    if (!$passwordMatches) {
        header("Location: login.php?error=Invalid+Email+or+Password");
        exit;
    }

    $isActive = (int) ($user['is_active'] ?? 1);
    if ($isActive !== 1) {
        header("Location: login.php?error=This+account+is+disabled.+Contact+an+administrator");
        exit;
    }

    $role = (string) ($user['role'] ?? '');
    // Normalize specialized admin roles to the main admin role.
    if (in_array($role, ['account_admin', 'operations_admin', 'communications_admin'], true)) {
        $role = 'admin';
    }

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['fullname'] = $user['fullname'];
    $_SESSION['role'] = $role;

    $dashboardPath = '';

    // Role-based access control and redirection to the appropriate dashboard.
    if ($role == 'community_member') {
        $dashboardPath = 'community/dashboard.php';
    } elseif ($role == 'garbage_collector') {
        $dashboardPath = 'garbage_collector/dashboard.php';
    } elseif ($role == 'environmental_officer') {
        $dashboardPath = 'officer/dashboard.php';
    } elseif ($role == 'admin') {
        $dashboardPath = 'admin/dashboard.php';
    } else {
        header("Location: login.php?error=Unknown+user+role");
        exit;
    }

    // Force safe-word setup once before entering the dashboard.
    $safeWordHash = trim((string) ($user['safe_word_hash'] ?? ''));
    if ($safeWordHash === '') {
        header("Location: set_safe_word.php?next=" . urlencode($dashboardPath));
        exit;
    }

    // Flash message is shown on the next page load after redirect.
    $_SESSION['flash_success'] = 'You have successfully logged in.';

    header("Location: $dashboardPath");

    exit;

} else {

    header("Location: login.php?error=Invalid+Email+or+Password");
    exit;

}

?>