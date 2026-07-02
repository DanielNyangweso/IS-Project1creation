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
        <section class="card">
            <h2>Create Account</h2>
            <p class="small-muted">Register as a community member to submit and track waste reports.</p>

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
                <p id="err_password" class="field-error hidden"></p>

                <label for="confirm_password">Confirm Password</label>
                <input id="confirm_password" type="password" name="confirm_password" minlength="8" required>
                <p id="err_confirm_password" class="field-error hidden"></p>

                <label for="role">Register As</label>
                <select id="role" name="role" required>
                    <option value="community_member">Community Member</option>
                    <option value="garbage_collector">Garbage Collector</option>
                    <option value="environmental_officer">Environmental Officer</option>
                </select>

                <button type="submit">Create Account</button>
            </form>

            <div class="inline-actions">
                <a class="btn" href="login.php">Go to Login</a>
                <a class="btn" href="index.php">Back to Home</a>
            </div>
        </section>
    </main>
    <script src="js/register-validation.js"></script>
</body>

</html>