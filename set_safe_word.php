<?php

session_start();

include('config/db.php');
include('config/password_reset.php');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: login.php?error=Please+log+in+first');
    exit;
}

ensureUserSafeWordColumn($conn);

$userId = (int) $_SESSION['user_id'];
$userRole = (string) $_SESSION['role'];
$next = trim($_GET['next'] ?? ($_POST['next'] ?? ''));
$error = '';
$success = '';

// Only allow known internal redirect targets.
$allowedNext = [
    'community/dashboard.php',
    'garbage_collector/dashboard.php',
    'officer/dashboard.php',
    'admin/dashboard.php',
    'notifications.php'
];

$defaultNext = 'notifications.php';
if ($userRole === 'community_member') {
    $defaultNext = 'community/dashboard.php';
} elseif ($userRole === 'garbage_collector') {
    $defaultNext = 'garbage_collector/dashboard.php';
} elseif ($userRole === 'environmental_officer') {
    $defaultNext = 'officer/dashboard.php';
} elseif ($userRole === 'admin') {
    $defaultNext = 'admin/dashboard.php';
}

if (!in_array($next, $allowedNext, true)) {
    $next = $defaultNext;
}

$userSql = "SELECT password, safe_word_hash FROM users WHERE id='$userId' LIMIT 1";
$userResult = mysqli_query($conn, $userSql);
$user = ($userResult && mysqli_num_rows($userResult) === 1) ? mysqli_fetch_assoc($userResult) : null;

// If session user no longer exists, force clean logout.
if ($user === null) {
    header('Location: logout.php');
    exit;
}

$hasSafeWord = trim((string) ($user['safe_word_hash'] ?? '')) !== '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = $_POST['current_password'] ?? '';
    $safeWord = trim($_POST['safe_word'] ?? '');
    $confirmSafeWord = trim($_POST['confirm_safe_word'] ?? '');

    $storedPassword = (string) ($user['password'] ?? '');
    $passwordMatches = false;

    // Support both hashed passwords and legacy plain-text records.
    if ($currentPassword !== '') {
        if (password_verify($currentPassword, $storedPassword)) {
            $passwordMatches = true;
        } elseif ($currentPassword === $storedPassword) {
            $passwordMatches = true;
        }
    }

    if (!$passwordMatches) {
        $error = 'Current password is incorrect.';
    } elseif ($safeWord === '' || $confirmSafeWord === '') {
        $error = 'Safe word and confirmation are required.';
    } elseif (strlen($safeWord) < 4) {
        $error = 'Safe word must be at least 4 characters.';
    } elseif ($safeWord !== $confirmSafeWord) {
        $error = 'Safe words do not match.';
    } else {
        $safeWordHash = mysqli_real_escape_string($conn, password_hash($safeWord, PASSWORD_DEFAULT));

        if (mysqli_query($conn, "UPDATE users SET safe_word_hash='$safeWordHash' WHERE id='$userId' LIMIT 1")) {
            header('Location: ' . $next . '?success=Safe+word+saved+successfully');
            exit;
        }

        $error = 'Unable to save safe word right now. Please try again.';
    }
}

?>

<!DOCTYPE html>
<html>

<head>
    <title>Set Safe Word</title>
    <link rel="stylesheet" href="css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="<?php echo htmlspecialchars($next); ?>">Back</a>
                    <a class="btn" href="notifications.php">Notifications</a>
                    <a class="btn btn-danger" href="logout.php">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2><?php echo $hasSafeWord ? 'Update Safe Word' : 'Set Safe Word'; ?></h2>
                <p class="small-muted">Set your safe word for secure password recovery.</p>

                <?php if ($error !== '') { ?>
                    <p class="badge rejected"><?php echo htmlspecialchars($error); ?></p>
                <?php } ?>

                <?php if ($success !== '') { ?>
                    <p class="badge approved"><?php echo htmlspecialchars($success); ?></p>
                <?php } ?>

                <form action="set_safe_word.php" method="POST">
                    <input type="hidden" name="next" value="<?php echo htmlspecialchars($next); ?>">

                    <label for="current_password">Current Password</label>
                    <input id="current_password" type="password" name="current_password" required>

                    <label for="safe_word">Safe Word</label>
                    <input id="safe_word" type="password" name="safe_word" minlength="4" required>

                    <label for="confirm_safe_word">Confirm Safe Word</label>
                    <input id="confirm_safe_word" type="password" name="confirm_safe_word" minlength="4" required>

                    <button type="submit">Save Safe Word</button>
                </form>
            </section>
        </div>
    </main>
</body>

</html>
