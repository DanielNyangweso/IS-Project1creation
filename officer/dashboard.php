<?php
session_start();

include("../config/auth.php");
include("../config/db.php");
include("../config/communication.php");
include("../config/report_workflow.php");
include("../config/pickup_points.php");

requireRole('environmental_officer');
ensureCommunicationTables($conn);
ensureReportWorkflowSchema($conn);
ensurePickupPointTables($conn);

$messageFeedback = '';
$messageFeedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'send_announcement') {
        $audience = trim($_POST['audience'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $senderUserId = (int) $_SESSION['user_id'];

        if ($audience === '' || $title === '' || $message === '') {
            $messageFeedback = 'Audience, title, and message are required.';
            $messageFeedbackType = 'rejected';
        } elseif (!in_array($audience, ['all_users', 'community_member', 'garbage_collector'], true)) {
            $messageFeedback = 'Invalid audience selected.';
            $messageFeedbackType = 'rejected';
        } else {
            $sent = false;

            if ($audience === 'all_users') {
                $sent = createBroadcastNotification($conn, $title, $message, $senderUserId, 'announcement', null);
            } else {
                $sent = createRoleNotification($conn, $title, $message, $senderUserId, $audience, 'announcement', null);
            }

            if ($sent) {
                $messageFeedback = 'Message sent successfully.';
            } else {
                $messageFeedback = 'Unable to send message right now.';
                $messageFeedbackType = 'rejected';
            }
        }
    }
}

function getScalarCount(mysqli $conn, string $sql): int
{
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return (int) ($row['total'] ?? 0);
}

$totalReports = getScalarCount($conn, "SELECT COUNT(*) AS total FROM reports");
$pendingReview = getScalarCount($conn, "SELECT COUNT(*) AS total FROM reports WHERE status='Pending'");
$officerAssigned = getScalarCount($conn, "SELECT COUNT(*) AS total FROM reports WHERE status='Officer Assigned'");
$collectorAssigned = getScalarCount($conn, "SELECT COUNT(*) AS total FROM reports WHERE status='Collector Assigned'");
$closedReports = getScalarCount($conn, "SELECT COUNT(*) AS total FROM reports WHERE status='Closed'");
$rejectedReports = getScalarCount($conn, "SELECT COUNT(*) AS total FROM reports WHERE status='Rejected'");

$newReportsThisWeek = getScalarCount(
    $conn,
    "SELECT COUNT(*) AS total
    FROM reports
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
);

$closedThisWeek = getScalarCount(
    $conn,
    "SELECT COUNT(*) AS total
    FROM reports
    WHERE cleanup_verified_at IS NOT NULL
    AND cleanup_verified_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
);

$pendingPickupTasks = getScalarCount(
    $conn,
    "SELECT COUNT(*) AS total FROM pickup_tasks WHERE status='Pending Collection'"
);

$collectedPickupTasks = getScalarCount(
    $conn,
    "SELECT COUNT(*) AS total FROM pickup_tasks WHERE status='Collected'"
);

$todayScheduledPickups = getScalarCount(
    $conn,
    "SELECT COUNT(*) AS total FROM pickup_tasks WHERE scheduled_date=CURDATE()"
);

$upcomingCollectionRequests = getScalarCount(
    $conn,
    "SELECT COUNT(*) AS total
    FROM community_collection_requests
    WHERE scheduled_date >= CURDATE()"
);

$totalCollectors = getScalarCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users WHERE role='garbage_collector'"
);

$collectorsWithDivision = getScalarCount(
    $conn,
    "SELECT COUNT(DISTINCT collector_user_id) AS total
    FROM collector_division_assignments"
);

$collectorsWithoutDivision = max(0, $totalCollectors - $collectorsWithDivision);

$unreadNotifications = getUnreadNotificationCount($conn, (int) $_SESSION['user_id'], 'environmental_officer');
$loginSuccessMessage = popFlashMessage('flash_success');
?>

<!DOCTYPE html>
<html>

<head>
    <title>Environmental Officer Home</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="dashboard.php">Home</a>
                    <a class="btn" href="verify_reports.php">Verify Waste Reports</a>
                    <a class="btn" href="manage_collectors.php">Manage Collectors</a>
                    <a class="btn" href="manage_pickup_points.php">Manage Pickup Points</a>
                    <a class="btn" href="../notifications.php">Notifications</a>
                    <a class="btn btn-danger" href="<?php echo htmlspecialchars(appUrl('logout.php')); ?>">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h1>Environmental Officer Home</h1>

            <?php if ($loginSuccessMessage !== '') { ?>
                <p class="badge approved"><?php echo htmlspecialchars($loginSuccessMessage); ?></p>
            <?php } ?>

            <h3>
                Welcome
                <?php echo $_SESSION['fullname']; ?>
            </h3>

            <div class="metrics">
                <div class="metric">
                    <span class="label">Total Reports</span>
                    <span class="value"><?php echo $totalReports; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Unread Notifications</span>
                    <span class="value"><?php echo $unreadNotifications; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Pending Review</span>
                    <span class="value"><?php echo $pendingReview; ?></span>
                </div>
                <div class="metric">
                    <span class="label">New Reports (7 Days)</span>
                    <span class="value"><?php echo $newReportsThisWeek; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Closed (7 Days)</span>
                    <span class="value"><?php echo $closedThisWeek; ?></span>
                </div>
            </div>

            <h3>Report Workflow Status</h3>
            <table>
                <tr>
                    <th>Status</th>
                    <th>Cases</th>
                </tr>
                <tr>
                    <td>Officer Assigned</td>
                    <td><?php echo $officerAssigned; ?></td>
                </tr>
                <tr>
                    <td>Collector Assigned</td>
                    <td><?php echo $collectorAssigned; ?></td>
                </tr>
                <tr>
                    <td>Closed</td>
                    <td><?php echo $closedReports; ?></td>
                </tr>
                <tr>
                    <td>Rejected</td>
                    <td><?php echo $rejectedReports; ?></td>
                </tr>
            </table>

            <h3>Pickup Operations Snapshot</h3>
            <table>
                <tr>
                    <th>Operation Metric</th>
                    <th>Count</th>
                </tr>
                <tr>
                    <td>Pickup Tasks Pending Collection</td>
                    <td><?php echo $pendingPickupTasks; ?></td>
                </tr>
                <tr>
                    <td>Pickup Tasks Collected</td>
                    <td><?php echo $collectedPickupTasks; ?></td>
                </tr>
                <tr>
                    <td>Pickups Scheduled for Today</td>
                    <td><?php echo $todayScheduledPickups; ?></td>
                </tr>
                <tr>
                    <td>Upcoming Community Collection Requests</td>
                    <td><?php echo $upcomingCollectionRequests; ?></td>
                </tr>
            </table>

            <h3>Collector Division Coverage</h3>
            <table>
                <tr>
                    <th>Coverage Metric</th>
                    <th>Count</th>
                </tr>
                <tr>
                    <td>Total Collectors</td>
                    <td><?php echo $totalCollectors; ?></td>
                </tr>
                <tr>
                    <td>Collectors Assigned to at Least One Division</td>
                    <td><?php echo $collectorsWithDivision; ?></td>
                </tr>
                <tr>
                    <td>Collectors Without Division Assignment</td>
                    <td><?php echo $collectorsWithoutDivision; ?></td>
                </tr>
            </table>

            <h3>Communication Center</h3>
            <p class="small-muted">Send updates to all users, community members, or garbage collectors.</p>

            <?php if ($messageFeedback !== '') { ?>
                <p class="badge <?php echo $messageFeedbackType; ?>"><?php echo htmlspecialchars($messageFeedback); ?></p>
            <?php } ?>

            <form action="dashboard.php" method="POST">
                <input type="hidden" name="action" value="send_announcement">

                <label for="audience">Send To</label>
                <select id="audience" name="audience" required>
                    <option value="">Select audience</option>
                    <option value="all_users">All Users</option>
                    <option value="community_member">Community Members</option>
                    <option value="garbage_collector">Garbage Collectors</option>
                </select>

                <label for="title">Title</label>
                <input id="title" type="text" name="title" maxlength="180" required>

                <label for="message">Message</label>
                <textarea id="message" name="message" required></textarea>

                <button type="submit">Send Message</button>
            </form>

            </section>
        </div>
    </main>
</body>

</html>