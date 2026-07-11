<?php

session_start();

include("config/db.php");
include("config/password_reset.php");

ensurePasswordResetTable($conn);
ensureUserSafeWordColumn($conn);

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $safeWord = trim($_POST['safe_word'] ?? '');

    if ($email === '' || $safeWord === '') {
        $error = 'Email and safe word are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strpos($email, '@') === false) {
        $error = 'Please enter a valid email address.';
    } else {
        $token = createPasswordResetToken($conn, $email, $safeWord);
        if ($token !== '') {
            header('Location: reset_password.php?token=' . urlencode($token));
            exit;
        }

        $error = 'Unable to verify your details. Please try again.';
    }
}

?>

<!DOCTYPE html>
<html>

<head>
    <title>Forgot Password</title>
    <link rel="stylesheet" href="css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="login.php">Back to Login</a>
                    <a class="btn" href="register.php">Create Account</a>
                    <a class="btn" href="index.php">Back to Home</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Forgot Password</h2>
                <p class="small-muted">Enter your account email and safe word to confirm it is you.</p>

                <?php if ($error !== '') { ?>
                    <p class="badge rejected"><?php echo htmlspecialchars($error); ?></p>
                <?php } ?>

                <?php if ($success !== '') { ?>
                    <p class="badge approved"><?php echo htmlspecialchars($success); ?></p>
                <?php } ?>

                <form action="forgot_password.php" method="POST">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" required>

                    <label for="safe_word">Safe Word</label>
                    <input id="safe_word" type="password" name="safe_word" required>

                    <button type="submit">Reset Password</button>
                </form>
            </section>
        </div>
    </main>
</body>

</html>
