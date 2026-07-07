<?php

session_start();

include("config/db.php");
include("config/password_reset.php");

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

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['fullname'] = $user['fullname'];
    $_SESSION['role'] = $user['role'];

    $dashboardPath = '';

    if ($user['role'] == 'community_member') {
        $dashboardPath = 'community/dashboard.php';
    } elseif ($user['role'] == 'garbage_collector') {
        $dashboardPath = 'garbage_collector/dashboard.php';
    } elseif ($user['role'] == 'environmental_officer') {
        $dashboardPath = 'officer/dashboard.php';
    } elseif (
        $user['role'] == 'admin' ||
        $user['role'] == 'account_admin' ||
        $user['role'] == 'operations_admin' ||
        $user['role'] == 'communications_admin'
    ) {
        $dashboardPath = 'admin/dashboard.php';
    } else {
        header("Location: login.php?error=Unknown+user+role");
        exit;
    }

    $safeWordHash = trim((string) ($user['safe_word_hash'] ?? ''));
    if ($safeWordHash === '') {
        header("Location: set_safe_word.php?next=" . urlencode($dashboardPath));
        exit;
    }

    header("Location: $dashboardPath");

    exit;

} else {

    header("Location: login.php?error=Invalid+Email+or+Password");
    exit;

}

?>