<?php
session_start();

include("../config/auth.php");
include("../config/db.php");
include("../config/communication.php");

requireRole('environmental_officer');
ensureCommunicationTables($conn);

$unreadNotifications = getUnreadNotificationCount($conn, (int) $_SESSION['user_id'], 'environmental_officer');
?>

<!DOCTYPE html>
<html>

<head>
    <title>Environmental Officer Dashboard</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h1>Environmental Officer Dashboard</h1>

            <h3>
                Welcome
                <?php echo $_SESSION['fullname']; ?>
            </h3>

            <div class="metrics">
                <div class="metric">
                    <span class="label">Unread Notifications</span>
                    <span class="value"><?php echo $unreadNotifications; ?></span>
                </div>
            </div>

            <div class="inline-actions">
                <a class="btn" href="verify_reports.php">Verify Waste Reports</a>
                <a class="btn" href="manage_cleanup.php">Manage Cleanup Events</a>
                <a class="btn" href="manage_pickup_points.php">Manage Pickup Points</a>
                <a class="btn" href="../notifications.php">Notifications</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>