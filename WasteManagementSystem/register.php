<?php
session_start();

$error = '';
$success = '';

if (isset($_GET['error'])) {
    $error = $_GET['error'];
}

if (isset($_GET['success'])) {
    $success = $_GET['success'];
}
?>

<!DOCTYPE html>
<html>

<head>
    <title>Sign Up</title>
    <link rel="stylesheet" href="css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="login.php">Go to Login</a>
                    <a class="btn" href="index.php">Back to Home</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Create Member Account</h2>

            <?php if ($error != '') { ?>
                <p class="badge rejected"><?php echo htmlspecialchars($error); ?></p>
            <?php } ?>

            <?php if ($success != '') { ?>
                <p class="badge approved"><?php echo htmlspecialchars($success); ?></p>
            <?php } ?>

            <form id="registerForm" action="register_process.php" method="POST" novalidate>
                <label for="fullname">Full Name</label>
                <input id="fullname" type="text" name="fullname" required>
                <p id="err_fullname" class="field-error hidden"></p>

                <label for="email">Email</label>
                <input id="email" type="email" name="email" required>
                <p id="err_email" class="field-error hidden"></p>

                <label for="password">Password</label>
                <input id="password" type="password" name="password" minlength="8" required>
                <div class="requirements-box" aria-live="polite">
                    <p class="small-muted">Password requirements:</p>
                    <ul class="requirements-list">
                        <li id="req_password_length" class="req-missing">At least 8 characters</li>
                        <li id="req_password_upper" class="req-missing">At least one uppercase letter</li>
                        <li id="req_password_symbol" class="req-missing">At least one symbol (for example: ! @ # $)</li>
                    </ul>
                </div>
                <p id="err_password" class="field-error hidden"></p>

                <label for="confirm_password">Confirm Password</label>
                <input id="confirm_password" type="password" name="confirm_password" minlength="8" required>
                <p id="err_confirm_password" class="field-error hidden"></p>

                <button type="submit">Create Account</button>
            </form>
            </section>
        </div>
    </main>
    <script src="js/register-validation.js"></script>
</body>

</html>