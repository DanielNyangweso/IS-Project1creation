<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/pickup_points.php");
include("../config/communication.php");

requireRole('environmental_officer');
ensurePickupPointTables($conn);
ensureCommunicationTables($conn);

$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_point') {
        $pointName = trim($_POST['point_name'] ?? '');
        $zoneName = trim($_POST['zone_name'] ?? '');
        $locationNote = trim($_POST['location_note'] ?? '');
        $sortingRules = trim($_POST['sorting_rules'] ?? 'Organic | Recyclable | Residual | Hazardous');

        if ($pointName === '' || $zoneName === '' || $locationNote === '') {
            $feedback = 'Pickup point name, zone, and location are required.';
            $feedbackType = 'rejected';
        } elseif (createPickupPoint($conn, $pointName, $zoneName, $locationNote, $sortingRules, (int) $_SESSION['user_id'])) {
            $feedback = 'Pickup point created successfully.';
        } else {
            $feedback = 'Unable to create pickup point.';
            $feedbackType = 'rejected';
        }
    } elseif ($action === 'assign_task') {
        $pointId = (int) ($_POST['pickup_point_id'] ?? 0);
        $collectorId = (int) ($_POST['collector_user_id'] ?? 0);
        $scheduledDate = trim($_POST['scheduled_date'] ?? '');

        if ($pointId <= 0 || $collectorId <= 0 || $scheduledDate === '') {
            $feedback = 'Pickup point, collector, and schedule date are required.';
            $feedbackType = 'rejected';
        } elseif (createPickupTask($conn, $pointId, $collectorId, $scheduledDate, (int) $_SESSION['user_id'])) {
            $taskId = (int) mysqli_insert_id($conn);
            createUserNotification(
                $conn,
                'New Pickup Task Assigned',
                "You have been assigned a pickup task on $scheduledDate. Open your pickup task page for details.",
                (int) $_SESSION['user_id'],
                $collectorId,
                'pickup_task',
                $taskId
            );
            createRoleNotification(
                $conn,
                'Pickup Task Assignment Logged',
                "Officer assigned task #$taskId to collector user #$collectorId for $scheduledDate.",
                (int) $_SESSION['user_id'],
                'admin',
                'pickup_task',
                $taskId
            );
            $feedback = 'Pickup task assigned successfully.';
        } else {
            $feedback = 'Unable to assign pickup task.';
            $feedbackType = 'rejected';
        }
    }
}

$pickupPoints = mysqli_query(
    $conn,
    "SELECT pp.* FROM pickup_points pp ORDER BY pp.id DESC"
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
    <title>Pickup Point Coordination</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Pickup Point Coordination</h2>
            <p class="small-muted">Manage pickup points in the selected area, assign collection tasks, and oversee waste
                sorting quality.</p>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <h3>Create Pickup Point</h3>
            <form action="manage_pickup_points.php" method="POST">
                <input type="hidden" name="action" value="create_point">

                <label for="point_name">Pickup Point Name</label>
                <input id="point_name" type="text" name="point_name" required>

                <label for="zone_name">Zone Name</label>
                <input id="zone_name" type="text" name="zone_name" placeholder="Example: North Zone" required>

                <label for="location_note">Location Description</label>
                <input id="location_note" type="text" name="location_note" placeholder="Example: Near Market Entrance"
                    required>

                <label for="sorting_rules">Sorting Rules</label>
                <textarea id="sorting_rules" name="sorting_rules"
                    required>Organic | Recyclable | Residual | Hazardous</textarea>

                <button type="submit">Create Pickup Point</button>
            </form>

            <h3>Assign Pickup Task</h3>
            <form action="manage_pickup_points.php" method="POST">
                <input type="hidden" name="action" value="assign_task">

                <label for="pickup_point_id">Pickup Point</label>
                <select id="pickup_point_id" name="pickup_point_id" required>
                    <option value="">Select Pickup Point</option>
                    <?php while ($point = mysqli_fetch_assoc($pointOptions)) { ?>
                        <option value="<?php echo (int) $point['id']; ?>">
                            <?php echo htmlspecialchars($point['point_name'] . ' - ' . $point['zone_name']); ?>
                        </option>
                    <?php } ?>
                </select>

                <label for="collector_user_id">Assign Garbage Collector</label>
                <select id="collector_user_id" name="collector_user_id" required>
                    <option value="">Select Collector</option>
                    <?php while ($collector = mysqli_fetch_assoc($collectors)) { ?>
                        <option value="<?php echo (int) $collector['id']; ?>">
                            <?php echo htmlspecialchars($collector['fullname'] . ' (' . $collector['email'] . ')'); ?>
                        </option>
                    <?php } ?>
                </select>

                <label for="scheduled_date">Scheduled Date</label>
                <input id="scheduled_date" type="date" name="scheduled_date" min="<?php echo date('Y-m-d'); ?>"
                    required>

                <button type="submit">Assign Task</button>
            </form>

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
                <a class="btn" href="manage_cleanup.php">Manage Cleanup Events</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>