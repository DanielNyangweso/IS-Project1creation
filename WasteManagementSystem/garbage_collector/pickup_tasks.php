<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/pickup_points.php");
include("../config/communication.php");
include("../config/report_workflow.php");

requireRole('garbage_collector');
ensurePickupPointTables($conn);
ensureCommunicationTables($conn);
ensureReportWorkflowSchema($conn);

$collectorId = (int) $_SESSION['user_id'];
backfillCollectorPickupTasksFromReports($conn, $collectorId);
$feedback = '';
$feedbackType = 'approved';

$unreadNotifications = getUnreadNotificationCount($conn, $collectorId, 'garbage_collector');

$officerAssignedTasks = mysqli_query(
    $conn,
    "SELECT r.report_id, r.location, r.risk_level, r.status, r.created_at, u.fullname AS reporter_name
    FROM reports r
    LEFT JOIN users u ON u.id = r.user_id
    WHERE (
        r.collector_user_id='$collectorId' OR
        ((r.collector_user_id IS NULL OR r.collector_user_id='0') AND r.assigned_user_id='$collectorId')
    )
    AND (
        r.status='Officer Assigned' OR
        r.status='Collector Assigned' OR
        r.status='Collected' OR
        r.status='Collected Awaiting Delivery' OR
        r.status='Delivery Reported' OR
        r.status='Completed Awaiting Verification'
    )
    ORDER BY r.created_at DESC, r.report_id DESC"
);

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
    } elseif ($action === 'send_feedback') {
        $targetType = trim($_POST['target_type'] ?? '');
        $targetId = (int) ($_POST['target_id'] ?? 0);
        $message = trim($_POST['feedback_message'] ?? '');

        if ($targetId <= 0 || $message === '') {
            $feedback = 'Feedback target and message are required.';
            $feedbackType = 'rejected';
        } elseif (!in_array($targetType, ['pickup_task', 'waste_report'], true)) {
            $feedback = 'Invalid feedback target selected.';
            $feedbackType = 'rejected';
        } else {
            $isOwnedByCollector = false;

            if ($targetType === 'pickup_task') {
                $ownershipResult = mysqli_query(
                    $conn,
                    "SELECT id FROM pickup_tasks
                    WHERE id='$targetId' AND collector_user_id='$collectorId'
                    LIMIT 1"
                );

                $isOwnedByCollector = $ownershipResult && mysqli_num_rows($ownershipResult) === 1;
            } else {
                $ownershipResult = mysqli_query(
                    $conn,
                    "SELECT report_id FROM reports
                    WHERE report_id='$targetId' AND (
                        collector_user_id='$collectorId' OR
                        (collector_user_id IS NULL AND assigned_user_id='$collectorId')
                    )
                    LIMIT 1"
                );

                $isOwnedByCollector = $ownershipResult && mysqli_num_rows($ownershipResult) === 1;
            }

            if (!$isOwnedByCollector) {
                $feedback = 'You can only send feedback for work assigned to you.';
                $feedbackType = 'rejected';
            } else {
                $targetLabel = $targetType === 'pickup_task' ? "pickup task #$targetId" : "report #$targetId";
                $fullMessage = "Collector user #$collectorId feedback for $targetLabel: $message";

                $sentToOfficer = createRoleNotification(
                    $conn,
                    'Collector Feedback',
                    $fullMessage,
                    $collectorId,
                    'environmental_officer',
                    $targetType,
                    $targetId
                );

                $sentToAdmin = createRoleNotification(
                    $conn,
                    'Collector Feedback',
                    $fullMessage,
                    $collectorId,
                    'admin',
                    $targetType,
                    $targetId
                );

                if ($sentToOfficer && $sentToAdmin) {
                    $feedback = 'Feedback sent successfully.';
                } else {
                    $feedback = 'Unable to send feedback right now.';
                    $feedbackType = 'rejected';
                }
            }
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

$orders = mysqli_query(
    $conn,
    "SELECT report_id, location, risk_level, status, collection_note, delivery_note, created_at
    FROM reports
    WHERE (
        collector_user_id='$collectorId' OR
        (collector_user_id IS NULL AND assigned_user_id='$collectorId')
    )
    ORDER BY report_id DESC"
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
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="dashboard.php">Home</a>
                    <a class="btn" href="report_collections.php">Area Collection Reports</a>
                    <a class="btn" href="pickup_tasks.php">View Tasks</a>
                    <a class="btn" href="../notifications.php">Notifications (<?php echo $unreadNotifications; ?>)</a>
                    <a class="btn btn-danger" href="../logout.php">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
            <h2>Assigned Tasks From Environmental Officer</h2>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <table>
                <tr>
                    <th>Report ID</th>
                    <th>Reporter</th>
                    <th>Location</th>
                    <th>Risk</th>
                    <th>Status</th>
                    <th>Assigned At</th>
                    <th>Action</th>
                </tr>
                <?php if ($officerAssignedTasks && mysqli_num_rows($officerAssignedTasks) > 0) { ?>
                    <?php while ($task = mysqli_fetch_assoc($officerAssignedTasks)) { ?>
                        <tr>
                            <td>#<?php echo (int) $task['report_id']; ?></td>
                            <td><?php echo htmlspecialchars($task['reporter_name'] ?? 'Unknown'); ?></td>
                            <td><?php echo htmlspecialchars($task['location']); ?></td>
                            <td><?php echo htmlspecialchars($task['risk_level'] ?? 'Low'); ?></td>
                            <?php
                            $statusLabel = (string) ($task['status'] ?? '');
                            if ($statusLabel === 'Delivery Reported') {
                                $statusLabel = 'Collected';
                            }
                            ?>
                            <td><span class="badge pending"><?php echo htmlspecialchars($statusLabel); ?></span></td>
                            <td><?php echo htmlspecialchars($task['created_at']); ?></td>
                            <td><a class="btn btn-secondary" href="report_collections.php">Open Task</a></td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr>
                        <td colspan="7" class="small-muted">No new tasks assigned by the environmental officer yet.</td>
                    </tr>
                <?php } ?>
            </table>

            </section>
        </div>
    </main>
</body>

</html>