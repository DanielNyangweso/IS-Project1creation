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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_all_read') {
        $escapedRole = mysqli_real_escape_string($conn, $userRole);
        mysqli_query(
            $conn,
            "UPDATE workflow_notifications
            SET is_read='1'
            WHERE is_read='0' AND (
                recipient_user_id='$userId' OR (recipient_user_id IS NULL AND recipient_role='$escapedRole')
            )"
        );

        $feedback = 'All notifications marked as read.';
    } elseif ($action === 'mark_read') {
        $notificationId = (int) ($_POST['notification_id'] ?? 0);
        if ($notificationId > 0) {
            $escapedRole = mysqli_real_escape_string($conn, $userRole);
            mysqli_query(
                $conn,
                "UPDATE workflow_notifications
                SET is_read='1'
                WHERE id='$notificationId' AND (
                    recipient_user_id='$userId' OR (recipient_user_id IS NULL AND recipient_role='$escapedRole')
                )"
            );

            $feedback = 'Notification marked as read.';
        }
    }
}

$escapedRole = mysqli_real_escape_string($conn, $userRole);
$notifications = mysqli_query(
    $conn,
    "SELECT wn.*, u.fullname AS sender_name
    FROM workflow_notifications wn
    LEFT JOIN users u ON u.id = wn.sender_user_id
    WHERE wn.recipient_user_id='$userId' OR (wn.recipient_user_id IS NULL AND wn.recipient_role='$escapedRole')
    ORDER BY wn.created_at DESC"
);

$backLink = 'index.php';
if ($userRole === 'admin') {
    $backLink = 'admin/dashboard.php';
} elseif ($userRole === 'environmental_officer') {
    $backLink = 'officer/dashboard.php';
} elseif ($userRole === 'garbage_collector') {
    $backLink = 'garbage_collector/dashboard.php';
} elseif ($userRole === 'community_member') {
    $backLink = 'community/dashboard.php';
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
        <section class="card">
            <h2>Notifications</h2>
            <p class="small-muted">Role and task communication updates across the system.</p>

            <?php if ($feedback !== '') { ?>
                <p class="badge approved"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <form action="notifications.php" method="POST" style="margin-bottom: 10px;">
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit">Mark All as Read</button>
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

            <div class="inline-actions">
                <a class="btn" href="<?php echo htmlspecialchars($backLink); ?>">Back to Dashboard</a>
                <a class="btn btn-danger" href="logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>
