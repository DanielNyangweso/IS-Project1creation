<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireRole('community_member');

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
                    <a class="btn" href="dashboard.php">Community Home & Leaderboard</a>
                    <a class="btn" href="submit_report.php">Submit Report</a>
                    <a class="btn" href="my_reports.php">My Reports</a>
                    <a class="btn" href="pickup_points.php">Pickup Points</a>
                    <a class="btn" href="../notifications.php">Notifications</a>
                    <a class="btn btn-danger" href="../logout.php">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Feature Removed</h2>
                <p class="small-muted">Volunteer cleanup is no longer available in this system.</p>
            </section>
        </div>
    </main>
</body>

</html>
