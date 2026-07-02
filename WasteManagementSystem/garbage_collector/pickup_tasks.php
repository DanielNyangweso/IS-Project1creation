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
$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $taskId = (int) ($_POST['task_id'] ?? 0);

    if ($action === 'update_status' && $taskId > 0) {
        $newStatus = trim($_POST['status'] ?? '');
        $collectorNote = trim($_POST['collector_note'] ?? '');

        if (updatePickupTaskStatus($conn, $taskId, $collectorId, $newStatus, $collectorNote)) {
            createRoleNotification(
                $conn,
                'Collector Status Update',
                "Collector user #$collectorId updated pickup task #$taskId to status: $newStatus.",
                $collectorId,
                'environmental_officer',
                'pickup_task',
                $taskId
            );
            createRoleNotification(
                $conn,
                'Collector Status Update',
                "Collector user #$collectorId updated pickup task #$taskId to status: $newStatus.",
                $collectorId,
                'admin',
                'pickup_task',
                $taskId
            );
            $feedback = 'Task status updated.';
        } else {
            $feedback = 'Unable to update task status.';
            $feedbackType = 'rejected';
        }
    } elseif ($action === 'log_sorting' && $taskId > 0) {
        $pickupPointId = (int) ($_POST['pickup_point_id'] ?? 0);
        $organicKg = (float) ($_POST['organic_kg'] ?? 0);
        $recyclableKg = (float) ($_POST['recyclable_kg'] ?? 0);
        $residualKg = (float) ($_POST['residual_kg'] ?? 0);
        $hazardousKg = (float) ($_POST['hazardous_kg'] ?? 0);
        $contamination = trim($_POST['contamination_level'] ?? 'Low');
        $note = trim($_POST['sorting_note'] ?? '');

        if ($pickupPointId <= 0) {
            $feedback = 'Invalid pickup point for sorting log.';
            $feedbackType = 'rejected';
        } elseif (
            logSortingForTask(
                $conn,
                $taskId,
                $pickupPointId,
                $collectorId,
                $organicKg,
                $recyclableKg,
                $residualKg,
                $hazardousKg,
                $contamination,
                $note
            )
        ) {
            createRoleNotification(
                $conn,
                'Sorting Log Submitted',
                "Collector user #$collectorId submitted sorting data for pickup task #$taskId.",
                $collectorId,
                'environmental_officer',
                'pickup_task',
                $taskId
            );
            createRoleNotification(
                $conn,
                'Sorting Log Submitted',
                "Collector user #$collectorId submitted sorting data for pickup task #$taskId.",
                $collectorId,
                'admin',
                'pickup_task',
                $taskId
            );
            $feedback = 'Sorting log saved successfully.';
        } else {
            $feedback = 'Unable to save sorting log.';
            $feedbackType = 'rejected';
        }
    }
}

$tasks = mysqli_query(
    $conn,
    "SELECT pt.*, pp.point_name, pp.zone_name, pp.location_note
    FROM pickup_tasks pt
    INNER JOIN pickup_points pp ON pp.id = pt.pickup_point_id
    WHERE pt.collector_user_id='$collectorId'
    ORDER BY pt.scheduled_date DESC, pt.id DESC"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>My Pickup Tasks</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>My Pickup Tasks</h2>
            <p class="small-muted">Update pickup status and record sorted waste quantities collected at each pickup
                point.</p>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <table>
                <tr>
                    <th>Task</th>
                    <th>Pickup Point</th>
                    <th>Zone</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
                <?php while ($task = mysqli_fetch_assoc($tasks)) { ?>
                    <tr>
                        <td>#<?php echo (int) $task['id']; ?></td>
                        <td><?php echo htmlspecialchars($task['point_name']); ?></td>
                        <td><?php echo htmlspecialchars($task['zone_name']); ?></td>
                        <td><?php echo htmlspecialchars($task['scheduled_date']); ?></td>
                        <td><span class="badge pending"><?php echo htmlspecialchars($task['status']); ?></span></td>
                        <td>
                            <form action="pickup_tasks.php" method="POST" style="margin-bottom: 10px;">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="task_id" value="<?php echo (int) $task['id']; ?>">

                                <select name="status" required>
                                    <option value="Pending Collection" <?php echo $task['status'] === 'Pending Collection' ? 'selected' : ''; ?>>Pending Collection</option>
                                    <option value="Collected" <?php echo $task['status'] === 'Collected' ? 'selected' : ''; ?>>Collected</option>
                                    <option value="Delivered" <?php echo $task['status'] === 'Delivered' ? 'selected' : ''; ?>>Delivered</option>
                                </select>
                                <input type="text" name="collector_note" placeholder="Collection note (optional)">
                                <button type="submit">Save Status</button>
                            </form>

                            <form action="pickup_tasks.php" method="POST">
                                <input type="hidden" name="action" value="log_sorting">
                                <input type="hidden" name="task_id" value="<?php echo (int) $task['id']; ?>">
                                <input type="hidden" name="pickup_point_id"
                                    value="<?php echo (int) $task['pickup_point_id']; ?>">

                                <label>Organic (kg)</label>
                                <input type="number" step="0.01" min="0" name="organic_kg" value="0" required>
                                <label>Recyclable (kg)</label>
                                <input type="number" step="0.01" min="0" name="recyclable_kg" value="0" required>
                                <label>Residual (kg)</label>
                                <input type="number" step="0.01" min="0" name="residual_kg" value="0" required>
                                <label>Hazardous (kg)</label>
                                <input type="number" step="0.01" min="0" name="hazardous_kg" value="0" required>
                                <label>Contamination Level</label>
                                <select name="contamination_level" required>
                                    <option value="Low">Low</option>
                                    <option value="Medium">Medium</option>
                                    <option value="High">High</option>
                                </select>
                                <input type="text" name="sorting_note" placeholder="Sorting note (optional)">
                                <button type="submit">Log Sorting</button>
                            </form>
                        </td>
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