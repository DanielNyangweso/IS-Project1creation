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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'complete_morning_duty') {
        $assignmentId = (int) ($_POST['assignment_id'] ?? 0);

        if ($assignmentId <= 0) {
            $feedback = 'Invalid morning duty assignment selected.';
            $feedbackType = 'rejected';
        } elseif (markMorningDutyCompleted($conn, $assignmentId, $collectorId)) {
            $feedback = 'Morning duty marked as completed.';
        } else {
            $feedback = 'Unable to update morning duty status.';
            $feedbackType = 'rejected';
        }
    }
}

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

$unreadNotifications = getUnreadNotificationCount($conn, $collectorId, 'garbage_collector');

$assignedPickupPoints = mysqli_query(
    $conn,
    "SELECT pp.id, pp.point_name, pp.zone_name, pp.location_note
    FROM pickup_points pp
    INNER JOIN collector_division_assignments cda
        ON cda.division_name = pp.zone_name
    WHERE cda.collector_user_id='$collectorId'
    AND pp.is_active='1'
    ORDER BY pp.zone_name ASC, pp.point_name ASC"
);

$morningDutyAssignments = mysqli_query(
    $conn,
    "SELECT mda.*, pp.point_name, pp.zone_name, pp.location_note
    FROM morning_duty_assignments mda
    INNER JOIN pickup_points pp ON pp.id = mda.pickup_point_id
    WHERE mda.collector_user_id='$collectorId'
    AND mda.duty_date >= CURDATE()
    AND mda.status='Pending'
    ORDER BY mda.duty_date ASC, pp.zone_name ASC"
);

$loginSuccessMessage = popFlashMessage('flash_success');

?>

<!DOCTYPE html>
<html>

<head>
    <title>Garbage Collector Home</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="dashboard.php">Home</a>
                    <a class="btn" href="pickup_tasks.php">View Tasks</a>
                    <a class="btn" href="report_collections.php">View Collection Reports</a>
                    <a class="btn" href="../notifications.php">Notifications (<?php echo $unreadNotifications; ?>)</a>
                    <a class="btn btn-danger" href="<?php echo htmlspecialchars(appUrl('logout.php')); ?>">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h1>Garbage Collector Home</h1>

                <?php if ($loginSuccessMessage !== '') { ?>
                    <p class="badge approved"><?php echo htmlspecialchars($loginSuccessMessage); ?></p>
                <?php } ?>

                <h3>Welcome <?php echo htmlspecialchars($_SESSION['fullname']); ?></h3>
                <p class="small-muted">Start with assigned reports, submit collection, then update pickup task status.</p>

                <?php if ($feedback !== '') { ?>
                    <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
                <?php } ?>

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
                    <span class="label">Unread Notifications</span>
                    <span class="value"><?php echo $unreadNotifications; ?></span>
                </div>
            </div>

            <h3>Assigned Pickup Points</h3>
            <table>
                <tr>
                    <th>Point</th>
                    <th>Division</th>
                    <th>Location</th>
                </tr>
                <?php if ($assignedPickupPoints && mysqli_num_rows($assignedPickupPoints) > 0) { ?>
                    <?php while ($point = mysqli_fetch_assoc($assignedPickupPoints)) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($point['point_name']); ?></td>
                            <td><?php echo htmlspecialchars($point['zone_name']); ?></td>
                            <td><?php echo htmlspecialchars($point['location_note']); ?></td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr>
                        <td colspan="3" class="small-muted">No pickup points assigned yet. Contact the environmental officer.</td>
                    </tr>
                <?php } ?>
            </table>

            <h3>Morning Duty Assignments (Before 8:00 AM)</h3>
            <table>
                <tr>
                    <th>Date</th>
                    <th>Pickup Point</th>
                    <th>Division</th>
                    <th>Location</th>
                    <th>Deadline</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
                <?php if ($morningDutyAssignments && mysqli_num_rows($morningDutyAssignments) > 0) { ?>
                    <?php while ($duty = mysqli_fetch_assoc($morningDutyAssignments)) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($duty['duty_date']); ?></td>
                            <td><?php echo htmlspecialchars($duty['point_name']); ?></td>
                            <td><?php echo htmlspecialchars($duty['zone_name']); ?></td>
                            <td><?php echo htmlspecialchars($duty['location_note']); ?></td>
                            <td><?php echo htmlspecialchars(substr((string) $duty['set_out_deadline'], 0, 5)); ?></td>
                            <td><span class="badge pending"><?php echo htmlspecialchars($duty['status']); ?></span></td>
                            <td>
                                <form action="dashboard.php" method="POST">
                                    <input type="hidden" name="action" value="complete_morning_duty">
                                    <input type="hidden" name="assignment_id" value="<?php echo (int) $duty['id']; ?>">
                                    <button type="submit">Completed</button>
                                </form>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr>
                        <td colspan="7" class="small-muted">No pending morning duty assignments.</td>
                    </tr>
                <?php } ?>
            </table>

            </section>
        </div>
    </main>
</body>

</html>