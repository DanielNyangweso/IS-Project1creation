<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/communication.php");

requireAnyRole(['admin', 'account_admin', 'operations_admin', 'communications_admin']);
ensureCommunicationTables($conn);

$currentRole = (string) ($_SESSION['role'] ?? '');
$canManageUsers = in_array($currentRole, ['admin', 'account_admin'], true);
$canManageOperations = in_array($currentRole, ['admin', 'operations_admin'], true);
$canCommunicate = in_array($currentRole, ['admin', 'communications_admin'], true);

function ensureUsersIsActiveColumn(mysqli $conn): void
{
    $columnCheck = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'is_active'");

    if (!$columnCheck || mysqli_num_rows($columnCheck) === 0) {
        mysqli_query(
            $conn,
            "ALTER TABLE users
            ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1"
        );
    }
}

function fetchCount(mysqli $conn, string $sql): int
{
    $result = mysqli_query($conn, $sql);

    if (!$result || mysqli_num_rows($result) !== 1) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return (int) ($row['total'] ?? 0);
}

ensureUsersIsActiveColumn($conn);

$messageFeedback = '';
$messageFeedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'send_announcement') {
        $audience = trim($_POST['audience'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $senderUserId = (int) $_SESSION['user_id'];

        if (!$canCommunicate) {
            $messageFeedback = 'Access denied for communication actions.';
            $messageFeedbackType = 'rejected';
        } elseif ($audience === '' || $title === '' || $message === '') {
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

$userCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM users");
$activeUserCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM users WHERE is_active='1'");
$disabledUserCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM users WHERE is_active='0'");

$communityCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM users WHERE role='community_member'");
$collectorCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM users WHERE role='garbage_collector'");
$officerCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM users WHERE role='environmental_officer'");
$adminCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM users WHERE role='admin'");

$reportCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM reports");
$pendingReportCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM reports WHERE status='Pending'");
$activeReportCount = fetchCount(
    $conn,
    "SELECT COUNT(*) AS total
    FROM reports
    WHERE status='Officer Assigned'
    OR status='Collector Assigned'
    OR status='Collected'
    OR status='Collected Awaiting Delivery'
    OR status='Delivery Reported'
    OR status='Completed Awaiting Verification'"
);
$closedReportCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM reports WHERE status='Closed'");
$rejectedReportCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM reports WHERE status='Rejected'");

$activePickupPointCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM pickup_points WHERE is_active='1'");
$morningDutyPendingCount = fetchCount(
    $conn,
    "SELECT COUNT(*) AS total FROM morning_duty_assignments WHERE status='Pending'"
);
$taskPendingCount = fetchCount($conn, "SELECT COUNT(*) AS total FROM pickup_tasks WHERE status='Pending Collection'");
$taskCompletedCount = fetchCount(
    $conn,
    "SELECT COUNT(*) AS total
    FROM pickup_tasks
    WHERE status='Collected' OR status='Delivered'"
);

$unreadNotifications = getUnreadNotificationCount($conn, (int) $_SESSION['user_id'], (string) $_SESSION['role']);
$adminNavLinks = getAdminNavLinks((string) $_SESSION['role']);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Administrator Home</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <?php foreach ($adminNavLinks as $link) { ?>
                        <a class="btn<?php echo !empty($link['isDanger']) ? ' btn-danger' : ''; ?>" href="<?php echo htmlspecialchars($link['href']); ?>"><?php echo htmlspecialchars($link['label']); ?></a>
                    <?php } ?>
                </div>
            </aside>

            <section class="card content-panel">
                <h1>Administrator Home</h1>

            <h3>Welcome <?php echo $_SESSION['fullname']; ?></h3>
            <p class="small-muted">System statistics overview</p>

            <div class="metrics">
                <div class="metric">
                    <span class="label">Total Users</span>
                    <span class="value"><?php echo $userCount; ?></span>
                </div>
                <div class="metric">
                    <span class="label">Unread Notifications</span>
                    <span class="value"><?php echo $unreadNotifications; ?></span>
                </div>
                <?php if ($canManageOperations) { ?>
                    <div class="metric">
                        <span class="label">Total Reports</span>
                        <span class="value"><?php echo $reportCount; ?></span>
                    </div>
                    <div class="metric">
                        <span class="label">Reports In Progress</span>
                        <span class="value"><?php echo $activeReportCount; ?></span>
                    </div>
                <?php } ?>
            </div>

            <?php if ($canManageUsers || $canManageOperations) { ?>
                <div class="stats-grid">
                    <?php if ($canManageUsers) { ?>
                        <section class="stats-card">
                            <h4>User Accounts</h4>
                            <table>
                                <tr><th>Metric</th><th>Count</th></tr>
                                <tr><td>Active Accounts</td><td><?php echo $activeUserCount; ?></td></tr>
                                <tr><td>Disabled Accounts</td><td><?php echo $disabledUserCount; ?></td></tr>
                                <tr><td>Community Members</td><td><?php echo $communityCount; ?></td></tr>
                                <tr><td>Garbage Collectors</td><td><?php echo $collectorCount; ?></td></tr>
                                <tr><td>Environmental Officers</td><td><?php echo $officerCount; ?></td></tr>
                                <tr><td>Administrators</td><td><?php echo $adminCount; ?></td></tr>
                            </table>
                        </section>
                    <?php } ?>

                    <?php if ($canManageOperations) { ?>
                        <section class="stats-card">
                            <h4>Report Pipeline</h4>
                            <table>
                                <tr><th>Metric</th><th>Count</th></tr>
                                <tr><td>Total Reports</td><td><?php echo $reportCount; ?></td></tr>
                                <tr><td>Pending Review</td><td><?php echo $pendingReportCount; ?></td></tr>
                                <tr><td>In Progress</td><td><?php echo $activeReportCount; ?></td></tr>
                                <tr><td>Closed</td><td><?php echo $closedReportCount; ?></td></tr>
                                <tr><td>Rejected</td><td><?php echo $rejectedReportCount; ?></td></tr>
                            </table>
                        </section>

                        <section class="stats-card">
                            <h4>Operations Snapshot</h4>
                            <table>
                                <tr><th>Metric</th><th>Count</th></tr>
                                <tr><td>Active Pickup Points</td><td><?php echo $activePickupPointCount; ?></td></tr>
                                <tr><td>Pending Morning Duty</td><td><?php echo $morningDutyPendingCount; ?></td></tr>
                                <tr><td>Pending Pickup Tasks</td><td><?php echo $taskPendingCount; ?></td></tr>
                                <tr><td>Completed Pickup Tasks</td><td><?php echo $taskCompletedCount; ?></td></tr>
                            </table>
                        </section>
                    <?php } ?>
                </div>
            <?php } ?>

            <?php if ($canCommunicate) { ?>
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
            <?php } ?>

            </section>
        </div>
    </main>
</body>

</html>