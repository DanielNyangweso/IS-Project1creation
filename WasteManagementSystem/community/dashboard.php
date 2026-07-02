<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/communication.php");

requireRole('community_member');
ensureCommunicationTables($conn);

$user_id = $_SESSION['user_id'];

$result = mysqli_query(
    $conn,
    "SELECT SUM(points) AS total_points
FROM rewards
WHERE user_id='$user_id'"
);

$data = mysqli_fetch_assoc($result);

$points = $data['total_points'];

if ($points == NULL) {
    $points = 0;
}

$unreadNotifications = getUnreadNotificationCount($conn, (int) $_SESSION['user_id'], 'community_member');

?>

<!DOCTYPE html>
<html>

<head>
    <title>Community Dashboard</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h1>Community Dashboard</h1>

            <h3>Welcome <?php echo $_SESSION['fullname']; ?></h3>

            <div class="metrics">
                <div class="metric">
                    <span class="label">Points</span>
                    <span class="value"><?php echo $points; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Unread Notifications</span>
                    <span class="value"><?php echo $unreadNotifications; ?></span>
                </div>
            </div>

            <div class="inline-actions">
                <a class="btn" href="submit_report.php">Submit Waste Report</a>
                <a class="btn" href="my_reports.php">Track My Report Collection</a>
                <a class="btn" href="cleanup_events.php">Cleanup Events and Notifications</a>
                <a class="btn" href="../notifications.php">Notifications</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>