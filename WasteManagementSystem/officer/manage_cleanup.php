<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireRole('environmental_officer');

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
                    <a class="btn" href="dashboard.php">Home</a>
                    <a class="btn" href="verify_reports.php">Verify Waste Reports</a>
                    <a class="btn" href="manage_pickup_points.php">Manage Pickup Points</a>
                    <a class="btn" href="manage_cleanup.php">Manage Cleanup Events</a>
                    <a class="btn" href="../notifications.php">Notifications</a>
                    <a class="btn btn-danger" href="../logout.php">Logout</a>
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
