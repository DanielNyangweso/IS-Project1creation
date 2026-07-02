<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/pickup_points.php");
include("../config/communication.php");

requireRole('garbage_collector');
ensurePickupPointTables($conn);
ensureCommunicationTables($conn);

$collectorId = (int) $_SESSION['user_id'];

$pendingCountResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM pickup_tasks
    WHERE collector_user_id='$collectorId' AND status='Pending Collection'"
);
$pendingCount = (int) (mysqli_fetch_assoc($pendingCountResult)['total'] ?? 0);

$collectedCountResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM pickup_tasks
    WHERE collector_user_id='$collectorId' AND status='Collected'"
);
$collectedCount = (int) (mysqli_fetch_assoc($collectedCountResult)['total'] ?? 0);

$deliveredCountResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM pickup_tasks
    WHERE collector_user_id='$collectorId' AND status='Delivered'"
);
$deliveredCount = (int) (mysqli_fetch_assoc($deliveredCountResult)['total'] ?? 0);

$unreadNotifications = getUnreadNotificationCount($conn, $collectorId, 'garbage_collector');

?>

<!DOCTYPE html>
<html>

<head>
    <title>Garbage Collector Dashboard</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h1>Garbage Collector Dashboard</h1>
            <h3>Welcome <?php echo htmlspecialchars($_SESSION['fullname']); ?></h3>

            <div class="metrics">
                <div class="metric">
                    <span class="label">Pending Collection</span>
                    <span class="value"><?php echo $pendingCount; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Collected</span>
                    <span class="value"><?php echo $collectedCount; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Delivered</span>
                    <span class="value"><?php echo $deliveredCount; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Unread Notifications</span>
                    <span class="value"><?php echo $unreadNotifications; ?></span>
                </div>
            </div>

            <div class="inline-actions">
                <a class="btn" href="report_collections.php">Area Collection Reports</a>
                <a class="btn" href="pickup_tasks.php">View Pickup Tasks</a>
                <a class="btn" href="../notifications.php">Notifications</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>