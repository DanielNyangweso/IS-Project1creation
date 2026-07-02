<?php

session_start();

include("config/db.php");

$fullname = trim($_POST['fullname'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';
$role = $_POST['role'] ?? '';

if ($fullname == '' || $email == '' || $password == '' || $confirm_password == '') {
    header("Location: register.php?error=All+fields+are+required");
    exit;
}

if (!preg_match('/^\S+\s+\S+.*$/', $fullname)) {
    header("Location: register.php?error=Please+enter+at+least+two+names");
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strpos($email, '@') === false) {
    header("Location: register.php?error=Please+enter+a+valid+email+with+the+@+symbol");
    exit;
}

if (strlen($password) < 8) {
    header("Location: register.php?error=Password+must+be+at+least+8+characters");
    exit;
}

if (!preg_match('/[A-Z]/', $password)) {
    header("Location: register.php?error=Password+must+include+at+least+one+uppercase+letter");
    exit;
}

if (!preg_match('/[^A-Za-z0-9]/', $password)) {
    header("Location: register.php?error=Password+must+include+at+least+one+symbol");
    exit;
}

if ($password !== $confirm_password) {
    header("Location: register.php?error=Passwords+do+not+match");
    exit;
}

$allowedRoles = ['community_member', 'garbage_collector', 'environmental_officer'];

if (!in_array($role, $allowedRoles, true)) {
    header("Location: register.php?error=Invalid+role+selected");
    exit;
}

$escapedEmail = mysqli_real_escape_string($conn, $email);
$checkSql = "SELECT id FROM users WHERE email='$escapedEmail'";
$checkResult = mysqli_query($conn, $checkSql);

if ($checkResult === false) {
    header("Location: register.php?error=Unable+to+validate+email+right+now");
    exit;
}

if (mysqli_num_rows($checkResult) > 0) {
    header("Location: register.php?error=Email+already+exists");
    exit;
}

$escapedName = mysqli_real_escape_string($conn, $fullname);
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);
$escapedPassword = mysqli_real_escape_string($conn, $hashedPassword);

$insertSql = "INSERT INTO users(fullname,email,password,role)
VALUES('$escapedName','$escapedEmail','$escapedPassword','$role')";

if (mysqli_query($conn, $insertSql)) {
    header("Location: login.php?success=Account+created+successfully");
    exit;
}

header("Location: register.php?error=Unable+to+create+account.+Please+try+again");
exit;

?>