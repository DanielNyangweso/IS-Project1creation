<!DOCTYPE html>
<html>

<head>
    <title>Login</title>
    <link rel="stylesheet" href="css/theme.css">
</head>

<body>
    <?php
    $error = '';
    $success = '';

    // Read feedback messages passed via query string after redirects.
    if (isset($_GET['error'])) {
        $error = $_GET['error'];
    }

    if (isset($_GET['success'])) {
        $success = $_GET['success'];
    }
    ?>

    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="register.php">Create Account</a>
                    <a class="btn" href="index.php">Back to Home</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Waste Management System Login</h2>
                <p class="small-muted">Sign in to continue.</p>

            <?php if ($error != '') { ?>
                <p class="badge rejected"><?php echo htmlspecialchars($error); ?></p>
            <?php } ?>

            <?php if ($success != '') { ?>
                <p class="badge approved"><?php echo htmlspecialchars($success); ?></p>
            <?php } ?>

            <form action="login_process.php" method="POST">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" required>

                <label for="password">Password</label>
                <input id="password" type="password" name="password" required>

                <button type="submit">Login</button>
            </form>

            <p class="small-muted"><a href="forgot_password.php">Forgot your password?</a></p>

            </section>
        </div>
    </main>

</body>

</html>