<?php

session_start();

include("config/db.php");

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

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['fullname'] = $user['fullname'];
    $_SESSION['role'] = $user['role'];

    if ($user['role'] == 'community_member') {
        header("Location: community/dashboard.php");
    } elseif ($user['role'] == 'garbage_collector') {
        header("Location: garbage_collector/dashboard.php");
    } elseif ($user['role'] == 'environmental_officer') {
        header("Location: officer/dashboard.php");
    } elseif ($user['role'] == 'admin') {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: login.php?error=Unknown+user+role");
    }

    exit;

} else {

    header("Location: login.php?error=Invalid+Email+or+Password");
    exit;

}

?>