<?php

session_start();

include("config/db.php");
include("config/communication.php");

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: login.php?error=Please+log+in+first");
    exit;
}

ensureCommunicationTables($conn);

$userId = (int) $_SESSION['user_id'];
$userRole = (string) $_SESSION['role'];
$feedback = '';
$escapedRole = mysqli_real_escape_string($conn, $userRole);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_all_read') {
        mysqli_query(
            $conn,
            "UPDATE workflow_notifications
            SET is_read='1'
            WHERE is_read='0' AND (
                recipient_user_id='$userId' OR
                (recipient_user_id IS NULL AND recipient_role='$escapedRole') OR
                (recipient_user_id IS NULL AND recipient_role IS NULL)
            )"
        );

        $feedback = 'All notifications marked as read.';
    } elseif ($action === 'clear_notifications') {
        mysqli_query(
            $conn,
            "DELETE wn FROM workflow_notifications wn
            LEFT JOIN reports r ON wn.related_type='waste_report' AND wn.related_id = r.report_id
            WHERE (
                wn.recipient_user_id='$userId' OR
                (wn.recipient_user_id IS NULL AND wn.recipient_role='$escapedRole') OR
                (wn.recipient_user_id IS NULL AND wn.recipient_role IS NULL)
            )
            AND (
                wn.title <> 'New Waste Collection Assignment' OR
                wn.related_type <> 'waste_report' OR
                r.collector_user_id='$userId' OR
                ((r.collector_user_id IS NULL OR r.collector_user_id='0') AND r.assigned_user_id='$userId')
            )"
        );

        $feedback = 'Notifications cleared successfully.';
    } elseif ($action === 'mark_read') {
        $notificationId = (int) ($_POST['notification_id'] ?? 0);
        if ($notificationId > 0) {
            mysqli_query(
                $conn,
                "UPDATE workflow_notifications
                SET is_read='1'
                WHERE id='$notificationId' AND (
                    recipient_user_id='$userId' OR
                    (recipient_user_id IS NULL AND recipient_role='$escapedRole') OR
                    (recipient_user_id IS NULL AND recipient_role IS NULL)
                )"
            );

            $feedback = 'Notification marked as read.';
        }
    }
}

$notifications = mysqli_query(
    $conn,
    "SELECT wn.*, u.fullname AS sender_name
    FROM workflow_notifications wn
    LEFT JOIN users u ON u.id = wn.sender_user_id
    LEFT JOIN reports r ON wn.related_type='waste_report' AND wn.related_id = r.report_id
    WHERE (
        wn.recipient_user_id='$userId' OR
        (wn.recipient_user_id IS NULL AND wn.recipient_role='$escapedRole') OR
        (wn.recipient_user_id IS NULL AND wn.recipient_role IS NULL)
    )
    AND (
        wn.title <> 'New Waste Collection Assignment' OR
        wn.related_type <> 'waste_report' OR
        r.collector_user_id='$userId' OR
        ((r.collector_user_id IS NULL OR r.collector_user_id='0') AND r.assigned_user_id='$userId')
    )
    ORDER BY wn.created_at DESC"
);

$backLink = 'index.php';
if (
    $userRole === 'admin' ||
    $userRole === 'account_admin' ||
    $userRole === 'operations_admin' ||
    $userRole === 'communications_admin'
) {
    $backLink = 'admin/dashboard.php';
} elseif ($userRole === 'environmental_officer') {
    $backLink = 'officer/dashboard.php';
} elseif ($userRole === 'garbage_collector') {
    $backLink = 'garbage_collector/dashboard.php';
} elseif ($userRole === 'community_member') {
    $backLink = 'community/dashboard.php';
}

$navLinks = [];
if ($userRole === 'admin') {
    $navLinks = [
        ['href' => 'admin/dashboard.php', 'label' => 'Home'],
        ['href' => 'admin/manage_users.php', 'label' => 'Manage Users'],
        ['href' => 'admin/view_reports.php', 'label' => 'View Reports'],
        ['href' => 'admin/manage_pickup_points.php', 'label' => 'Manage Pickup Points'],
    ];
} elseif ($userRole === 'account_admin') {
    $navLinks = [
        ['href' => 'admin/dashboard.php', 'label' => 'Home'],
        ['href' => 'admin/manage_users.php', 'label' => 'Manage Users'],
    ];
} elseif ($userRole === 'operations_admin') {
    $navLinks = [
        ['href' => 'admin/dashboard.php', 'label' => 'Home'],
        ['href' => 'admin/view_reports.php', 'label' => 'View Reports'],
        ['href' => 'admin/manage_pickup_points.php', 'label' => 'Manage Pickup Points'],
    ];
} elseif ($userRole === 'communications_admin') {
    $navLinks = [
        ['href' => 'admin/dashboard.php', 'label' => 'Home'],
    ];
} elseif ($userRole === 'environmental_officer') {
    $navLinks = [
        ['href' => 'officer/dashboard.php', 'label' => 'Home'],
        ['href' => 'officer/verify_reports.php', 'label' => 'Verify Waste Reports'],
        ['href' => 'officer/manage_collectors.php', 'label' => 'Manage Collectors'],
        ['href' => 'officer/manage_pickup_points.php', 'label' => 'Manage Pickup Points'],
    ];
} elseif ($userRole === 'garbage_collector') {
    $navLinks = [
        ['href' => 'garbage_collector/dashboard.php', 'label' => 'Home'],
        ['href' => 'garbage_collector/report_collections.php', 'label' => 'Area Collection Reports'],
        ['href' => 'garbage_collector/pickup_tasks.php', 'label' => 'View Tasks'],
    ];
} elseif ($userRole === 'community_member') {
    $navLinks = [
        ['href' => 'community/dashboard.php', 'label' => 'Community Home'],
        ['href' => 'community/submit_report.php', 'label' => 'Submit Report'],
        ['href' => 'community/my_reports.php', 'label' => 'My Reports'],
        ['href' => 'community/pickup_points.php', 'label' => 'Pickup Points'],
    ];
}

?>

<!DOCTYPE html>
<html>

<head>
    <title>Notifications</title>
    <link rel="stylesheet" href="css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <?php foreach ($navLinks as $link) { ?>
                        <a class="btn" href="<?php echo htmlspecialchars($link['href']); ?>"><?php echo htmlspecialchars($link['label']); ?></a>
                    <?php } ?>
                    <a class="btn" href="notifications.php">Notifications</a>
                    <a class="btn btn-danger" href="logout.php">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Notifications</h2>

            <?php if ($feedback !== '') { ?>
                <p class="badge approved"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <form action="notifications.php" method="POST" style="margin-bottom: 10px;">
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit">Mark All as Read</button>
            </form>

            <form action="notifications.php" method="POST" style="margin-bottom: 10px;"
                onsubmit="return confirm('Clear all notifications from this list?');">
                <input type="hidden" name="action" value="clear_notifications">
                <button type="submit" class="btn-danger">Clear Notifications</button>
            </form>

            <table>
                <tr>
                    <th>Status</th>
                    <th>Title</th>
                    <th>Message</th>
                    <th>Sender</th>
                    <th>Time</th>
                    <th>Action</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($notifications)) { ?>
                    <tr>
                        <td>
                            <?php if ((int) $row['is_read'] === 1) { ?>
                                <span class="badge approved">Read</span>
                            <?php } else { ?>
                                <span class="badge pending">Unread</span>
                            <?php } ?>
                        </td>
                        <td><?php echo htmlspecialchars($row['title']); ?></td>
                        <td><?php echo htmlspecialchars($row['message']); ?></td>
                        <td><?php echo htmlspecialchars($row['sender_name'] ?? 'System'); ?></td>
                        <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                        <td>
                            <?php if ((int) $row['is_read'] === 0) { ?>
                                <form action="notifications.php" method="POST">
                                    <input type="hidden" name="action" value="mark_read">
                                    <input type="hidden" name="notification_id" value="<?php echo (int) $row['id']; ?>">
                                    <button type="submit">Mark Read</button>
                                </form>
                            <?php } else { ?>
                                <span class="small-muted">Done</span>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            </section>
        </div>
    </main>
</body>

</html>
