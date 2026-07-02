<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/cleanup_events.php");

requireRole('community_member');
ensureCleanupEventTables($conn);

$userId = (int) $_SESSION['user_id'];
$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'join_event') {
        $eventId = (int) ($_POST['event_id'] ?? 0);

        if ($eventId <= 0) {
            $feedback = 'Invalid cleanup event selected.';
            $feedbackType = 'rejected';
        } elseif (joinCleanupEvent($conn, $eventId, $userId)) {
            if (mysqli_affected_rows($conn) === 0) {
                $feedback = 'You already joined this cleanup event.';
                $feedbackType = 'pending';
            } else {
                $feedback = 'You are now registered for the cleanup event.';
            }
        } else {
            $feedback = 'Unable to join cleanup event right now.';
            $feedbackType = 'rejected';
        }
    }
}

$events = mysqli_query(
    $conn,
    "SELECT ce.*, 
    (SELECT COUNT(*) FROM cleanup_participants cp WHERE cp.event_id = ce.id) AS participant_count,
    (SELECT COUNT(*) FROM cleanup_participants cp2 WHERE cp2.event_id = ce.id AND cp2.user_id = '$userId') AS joined_by_me
    FROM cleanup_events ce
    WHERE ce.event_date >= CURDATE()
    ORDER BY ce.event_date ASC"
);

$myParticipations = mysqli_query(
    $conn,
    "SELECT cp.attended, cp.points_awarded, cp.joined_at, ce.title, ce.location, ce.event_date
    FROM cleanup_participants cp
    INNER JOIN cleanup_events ce ON ce.id = cp.event_id
    WHERE cp.user_id = '$userId'
    ORDER BY ce.event_date DESC"
);

$notifications = mysqli_query(
    $conn,
    "SELECT cn.title, cn.message, cn.created_at, ce.event_date, ce.location
    FROM cleanup_notifications cn
    LEFT JOIN cleanup_events ce ON ce.id = cn.event_id
    WHERE cn.target_role='community_member'
    ORDER BY cn.created_at DESC
    LIMIT 10"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Cleanup Events and Notifications</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Cleanup Events and Notifications</h2>
            <p class="small-muted">Community cleanup events are planned every 2 weeks. Join any event and get 20 points
                after your attendance is confirmed.</p>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <h3>Latest Announcements</h3>
            <div class="notification-list">
                <?php while ($note = mysqli_fetch_assoc($notifications)) { ?>
                    <article class="notification-item">
                        <h4><?php echo htmlspecialchars($note['title']); ?></h4>
                        <p><?php echo htmlspecialchars($note['message']); ?></p>
                        <?php if (!empty($note['event_date'])) { ?>
                            <p class="small-muted">Event Date: <?php echo htmlspecialchars($note['event_date']); ?> at
                                <?php echo htmlspecialchars($note['location']); ?></p>
                        <?php } ?>
                        <p class="small-muted">Posted: <?php echo htmlspecialchars($note['created_at']); ?></p>
                    </article>
                <?php } ?>
            </div>

            <h3>Upcoming Cleanup Events</h3>
            <table>
                <tr>
                    <th>Title</th>
                    <th>Location</th>
                    <th>Date</th>
                    <th>Details</th>
                    <th>Participants</th>
                    <th>Action</th>
                </tr>
                <?php while ($event = mysqli_fetch_assoc($events)) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($event['title']); ?></td>
                        <td><?php echo htmlspecialchars($event['location']); ?></td>
                        <td><?php echo htmlspecialchars($event['event_date']); ?></td>
                        <td><?php echo htmlspecialchars($event['details']); ?></td>
                        <td><?php echo (int) $event['participant_count']; ?></td>
                        <td>
                            <?php if ((int) $event['joined_by_me'] > 0) { ?>
                                <span class="badge approved">Joined</span>
                            <?php } else { ?>
                                <form action="cleanup_events.php" method="POST">
                                    <input type="hidden" name="action" value="join_event">
                                    <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                    <button type="submit">Join Event</button>
                                </form>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            <h3>My Participation Status</h3>
            <table>
                <tr>
                    <th>Event</th>
                    <th>Location</th>
                    <th>Date</th>
                    <th>Joined On</th>
                    <th>Status</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($myParticipations)) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['title']); ?></td>
                        <td><?php echo htmlspecialchars($row['location']); ?></td>
                        <td><?php echo htmlspecialchars($row['event_date']); ?></td>
                        <td><?php echo htmlspecialchars($row['joined_at']); ?></td>
                        <td>
                            <?php
                            $statusClass = 'pending';
                            $statusText = 'Registered';

                            if ((int) $row['points_awarded'] === 1) {
                                $statusClass = 'approved';
                                $statusText = '20 points awarded';
                            } else {
                                if ((int) $row['attended'] === 1) {
                                    $statusText = 'Attended, pending reward';
                                }
                            }
                            ?>
                            <span class="badge <?php echo $statusClass; ?>"><?php echo $statusText; ?></span>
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