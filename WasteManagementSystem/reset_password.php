<?php

session_start();

include("config/db.php");
include("config/password_reset.php");

ensurePasswordResetTable($conn);

$error = '';
$success = '';
$token = trim($_GET['token'] ?? ($_POST['token'] ?? ''));
$resetRecord = null;

if ($token !== '') {
    $resetRecord = getValidPasswordResetRecord($conn, $token);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($token === '') {
        $error = 'Reset token is missing.';
    } elseif ($resetRecord === null) {
        $error = 'This reset link is invalid or has expired. Please request a new one.';
    } elseif ($password === '' || $confirmPassword === '') {
        $error = 'Password and confirmation are required.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $error = 'Password must include at least one uppercase letter.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $error = 'Password must include at least one symbol.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $resetDone = completePasswordReset(
            $conn,
            (int) $resetRecord['reset_id'],
            (int) $resetRecord['user_id'],
            $passwordHash
        );

        if ($resetDone) {
            header("Location: login.php?success=Password+reset+successful.+Please+login");
            exit;
        }

        $error = 'Unable to reset password right now. Please request a new reset link.';
    }
}

?>

<!DOCTYPE html>
<html>

<head>
    <title>Reset Password</title>
    <link rel="stylesheet" href="css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="login.php">Back to Login</a>
                    <a class="btn" href="forgot_password.php">Request New Link</a>
                    <a class="btn" href="index.php">Back to Home</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Reset Password</h2>

                <?php if ($error !== '') { ?>
                    <p class="badge rejected"><?php echo htmlspecialchars($error); ?></p>
                <?php } ?>

                <?php if ($success !== '') { ?>
                    <p class="badge approved"><?php echo htmlspecialchars($success); ?></p>
                <?php } ?>

                <?php if ($token === '') { ?>
                    <p class="small-muted">No reset token was provided. Request a new reset link.</p>
                <?php } elseif ($resetRecord === null) { ?>
                    <p class="small-muted">This reset link is invalid or expired.</p>
                <?php } else { ?>
                    <p class="small-muted">Resetting password for: <?php echo htmlspecialchars($resetRecord['email']); ?></p>

                    <form action="reset_password.php" method="POST">
                        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                        <label for="password">New Password</label>
                        <input id="password" type="password" name="password" minlength="8" required>

                        <label for="confirm_password">Confirm New Password</label>
                        <input id="confirm_password" type="password" name="confirm_password" minlength="8" required>

                        <button type="submit">Update Password</button>
                    </form>
                <?php } ?>
            </section>
        </div>
    </main>
</body>

</html>
