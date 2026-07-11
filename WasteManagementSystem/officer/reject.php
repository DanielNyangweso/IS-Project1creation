<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireRole('environmental_officer');

$report_id = $_GET['id'];

mysqli_query(
    $conn,
    "UPDATE reports
SET status='Rejected'
WHERE report_id='$report_id'"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Report Rejected</title>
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
                <h2>Report Rejected</h2>
                <p>The selected report has been marked as rejected.</p>
            </section>
        </div>
    </main>
</body>

</html>