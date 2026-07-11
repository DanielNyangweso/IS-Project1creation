<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireRole('environmental_officer');

$reportId = (int) ($_GET['id'] ?? 0);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Legacy Approval Disabled</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="dashboard.php">Home</a>
                    <a class="btn" href="verify_reports.php">Verify Waste Reports</a>
                    <a class="btn" href="manage_pickup_points.php">Manage Pickup Points</a>
                    <a class="btn" href="../notifications.php">Notifications</a>
                    <a class="btn btn-danger" href="../logout.php">Logout</a>
                </div>
            </aside>

            <section class="card content-panel center">
                <h2>Legacy Approval Disabled</h2>
                <p class="small-muted">This page no longer awards points or changes report status.</p>
                <?php if ($reportId > 0) { ?>
                    <p>Use <strong>Verify Waste Reports</strong> to route and verify report #<?php echo $reportId; ?>.</p>
                <?php } else { ?>
                    <p>Use <strong>Verify Waste Reports</strong> to process reports and award points after final verification.</p>
                <?php } ?>
                <p><a class="btn" href="verify_reports.php">Go to Verify Waste Reports</a></p>
            </section>
        </div>
    </main>
</body>

</html>