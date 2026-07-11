<?php

session_start();

include("config/db.php");
include("config/password_reset.php");

ensureUserSafeWordColumn($conn);

$fullname = trim($_POST['fullname'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';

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

$escapedEmail = mysqli_real_escape_string($conn, $email);
$checkStmt = mysqli_prepare(
    $conn,
    "SELECT id FROM users WHERE LOWER(TRIM(email)) = ? LIMIT 1"
);

if ($checkStmt === false) {
	header("Location: register.php?error=Unable+to+validate+email+right+now");
	exit;
}

mysqli_stmt_bind_param($checkStmt, 's', $email);
mysqli_stmt_execute($checkStmt);
mysqli_stmt_store_result($checkStmt);

if (mysqli_stmt_num_rows($checkStmt) > 0) {
	mysqli_stmt_close($checkStmt);
	header("Location: register.php?error=Email+already+exists");
	exit;
}

mysqli_stmt_close($checkStmt);

$escapedName = mysqli_real_escape_string($conn, $fullname);
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);
$escapedPassword = mysqli_real_escape_string($conn, $hashedPassword);

$insertSql = "INSERT INTO users(fullname,email,password,role)
VALUES('$escapedName','$escapedEmail','$escapedPassword','community_member')";

if (mysqli_query($conn, $insertSql)) {
	header("Location: login.php?success=Community+account+created+successfully");
	exit;
}

header("Location: register.php?error=Unable+to+create+account.+Please+try+again");
exit;
?>