<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/pickup_points.php");

requireRole('admin');
ensurePickupPointTables($conn);

$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $feedback = 'Operational pickup point setup and assignment are handled by Environmental Officers.';
    $feedbackType = 'rejected';
}

$pickupPoints = mysqli_query(
    $conn,
    "SELECT pp.*, u.fullname AS creator_name
    FROM pickup_points pp
    LEFT JOIN users u ON u.id = pp.created_by
    ORDER BY pp.id DESC"
);

$collectors = mysqli_query(
    $conn,
    "SELECT id, fullname, email FROM users WHERE role='garbage_collector' ORDER BY fullname ASC"
);

$pointOptions = mysqli_query(
    $conn,
    "SELECT id, point_name, zone_name FROM pickup_points WHERE is_active='1' ORDER BY point_name ASC"
);

$tasks = mysqli_query(
    $conn,
    "SELECT pt.*, pp.point_name, pp.zone_name, u.fullname AS collector_name
    FROM pickup_tasks pt
    INNER JOIN pickup_points pp ON pp.id = pt.pickup_point_id
    INNER JOIN users u ON u.id = pt.collector_user_id
    ORDER BY pt.scheduled_date DESC, pt.id DESC"
);

$sortingLogs = mysqli_query(
    $conn,
    "SELECT psl.*, pp.point_name, u.fullname AS logger_name
    FROM pickup_sorting_logs psl
    INNER JOIN pickup_points pp ON pp.id = psl.pickup_point_id
    INNER JOIN users u ON u.id = psl.logged_by
    ORDER BY psl.logged_at DESC
    LIMIT 30"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Manage Pickup Points</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Manage Pickup Points and Collection</h2>
            <p class="small-muted">Define small-area pickup points, assign garbage collectors, and monitor sorting
                quality.</p>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <h3>Governance Notice</h3>
            <p class="small-muted">Pickup point creation and collector task assignment are operational actions managed by Environmental Officers.</p>

            <h3>Pickup Points</h3>
            <table>
                <tr>
                    <th>ID</th>
                    <th>Point Name</th>
                    <th>Zone</th>
                    <th>Location</th>
                    <th>Sorting Rules</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($pickupPoints)) { ?>
                    <tr>
                        <td><?php echo (int) $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['point_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['zone_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['location_note']); ?></td>
                        <td><?php echo htmlspecialchars($row['sorting_rules']); ?></td>
                    </tr>
                <?php } ?>
            </table>

            <h3>Assigned Pickup Tasks</h3>
            <table>
                <tr>
                    <th>Task ID</th>
                    <th>Pickup Point</th>
                    <th>Zone</th>
                    <th>Collector</th>
                    <th>Scheduled Date</th>
                    <th>Status</th>
                </tr>
                <?php while ($task = mysqli_fetch_assoc($tasks)) { ?>
                    <tr>
                        <td><?php echo (int) $task['id']; ?></td>
                        <td><?php echo htmlspecialchars($task['point_name']); ?></td>
                        <td><?php echo htmlspecialchars($task['zone_name']); ?></td>
                        <td><?php echo htmlspecialchars($task['collector_name']); ?></td>
                        <td><?php echo htmlspecialchars($task['scheduled_date']); ?></td>
                        <td><span class="badge pending"><?php echo htmlspecialchars($task['status']); ?></span></td>
                    </tr>
                <?php } ?>
            </table>

            <h3>Recent Sorting Logs</h3>
            <table>
                <tr>
                    <th>Pickup Point</th>
                    <th>Logged By</th>
                    <th>Organic (kg)</th>
                    <th>Recyclable (kg)</th>
                    <th>Residual (kg)</th>
                    <th>Hazardous (kg)</th>
                    <th>Contamination</th>
                    <th>Logged At</th>
                </tr>
                <?php while ($log = mysqli_fetch_assoc($sortingLogs)) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($log['point_name']); ?></td>
                        <td><?php echo htmlspecialchars($log['logger_name']); ?></td>
                        <td><?php echo htmlspecialchars($log['organic_kg']); ?></td>
                        <td><?php echo htmlspecialchars($log['recyclable_kg']); ?></td>
                        <td><?php echo htmlspecialchars($log['residual_kg']); ?></td>
                        <td><?php echo htmlspecialchars($log['hazardous_kg']); ?></td>
                        <td><?php echo htmlspecialchars($log['contamination_level']); ?></td>
                        <td><?php echo htmlspecialchars($log['logged_at']); ?></td>
                    </tr>
                <?php } ?>
            </table>

            <div class="inline-actions">
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>