<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireAnyRole(['admin', 'operations_admin']);

$adminNavLinks = getAdminNavLinks((string) $_SESSION['role']);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Feature Removed</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <?php foreach ($adminNavLinks as $link) { ?>
                        <a class="btn<?php echo !empty($link['isDanger']) ? ' btn-danger' : ''; ?>" href="<?php echo htmlspecialchars($link['href']); ?>"><?php echo htmlspecialchars($link['label']); ?></a>
                    <?php } ?>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Feature Removed</h2>
                <p class="small-muted">Cleanup events are no longer available in this system.</p>

            </section>
        </div>
    </main>
</body>

</html>
