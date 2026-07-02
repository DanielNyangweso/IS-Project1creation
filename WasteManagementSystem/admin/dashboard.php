<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/communication.php");

requireRole('admin');
ensureCommunicationTables($conn);

$userCount = mysqli_num_rows(
    mysqli_query($conn, "SELECT * FROM users")
);

$reportCount = mysqli_num_rows(
    mysqli_query($conn, "SELECT * FROM reports")
);

$unreadNotifications = getUnreadNotificationCount($conn, (int) $_SESSION['user_id'], 'admin');

?>

<!DOCTYPE html>
<html>

<head>
    <title>Administrator Dashboard</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h1>Administrator Dashboard</h1>

            <h3>Welcome <?php echo $_SESSION['fullname']; ?></h3>

            <div class="metrics">
                <div class="metric">
                    <span class="label">Total Users</span>
                    <span class="value"><?php echo $userCount; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Total Reports</span>
                    <span class="value"><?php echo $reportCount; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Unread Notifications</span>
                    <span class="value"><?php echo $unreadNotifications; ?></span>
                </div>
            </div>

            <div class="inline-actions">
                <a class="btn" href="manage_users.php">Manage Users</a>
                <a class="btn" href="view_reports.php">View Reports</a>
                <a class="btn" href="manage_cleanup.php">Manage Cleanup Events</a>
                <a class="btn" href="manage_pickup_points.php">Manage Pickup Points</a>
                <a class="btn" href="../notifications.php">Notifications</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>