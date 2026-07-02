<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/cleanup_events.php");
include("../config/communication.php");

requireRole('environmental_officer');
ensureCleanupEventTables($conn);
ensureCommunicationTables($conn);

$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_event') {
        $title = trim($_POST['title'] ?? 'Community Cleanup Event');
        $location = trim($_POST['location'] ?? '');
        $details = trim($_POST['details'] ?? '');
        $eventDate = trim($_POST['event_date'] ?? '');

        if ($location === '' || $details === '' || $eventDate === '') {
            $feedback = 'Location, details, and event date are required.';
            $feedbackType = 'rejected';
        } elseif (!isBiweeklyScheduleValid($conn, $eventDate)) {
            $feedback = 'Event date must be at least 14 days after the latest scheduled cleanup.';
            $feedbackType = 'rejected';
        } else {
            $escapedTitle = mysqli_real_escape_string($conn, $title);
            $escapedLocation = mysqli_real_escape_string($conn, $location);
            $escapedDetails = mysqli_real_escape_string($conn, $details);
            $escapedEventDate = mysqli_real_escape_string($conn, $eventDate);
            $registrationDeadline = date('Y-m-d', strtotime($eventDate . ' -1 day'));

            $insertSql = "INSERT INTO cleanup_events(title, location, details, event_date, registration_deadline, created_by)
            VALUES('$escapedTitle', '$escapedLocation', '$escapedDetails', '$escapedEventDate', '$registrationDeadline', '" . (int) $_SESSION['user_id'] . "')";

            if (mysqli_query($conn, $insertSql)) {
                $eventId = (int) mysqli_insert_id($conn);
                $message = "A community cleanup event is scheduled for $eventDate at $location. Join now to participate and earn 20 points after attendance is confirmed.";
                createCleanupNotification($conn, 'New Community Cleanup Event', $message, $eventId, (int) $_SESSION['user_id']);
                createRoleNotification($conn, 'New Cleanup Event', $message, (int) $_SESSION['user_id'], 'community_member', 'cleanup_event', $eventId);
                createRoleNotification($conn, 'Collection Planning Alert', "Prepare collection plans for cleanup event #$eventId at $location on $eventDate.", (int) $_SESSION['user_id'], 'garbage_collector', 'cleanup_event', $eventId);
                createRoleNotification($conn, 'Cleanup Event Created', "Officer scheduled cleanup event #$eventId for $eventDate at $location.", (int) $_SESSION['user_id'], 'admin', 'cleanup_event', $eventId);
                $feedback = 'Cleanup event created and all community members have been notified.';
            } else {
                $feedback = 'Unable to create cleanup event.';
                $feedbackType = 'rejected';
            }
        }
    } elseif ($action === 'send_notification') {
        $title = trim($_POST['notify_title'] ?? 'Community Cleanup Notice');
        $message = trim($_POST['notify_message'] ?? '');
        $eventIdInput = (int) ($_POST['event_id'] ?? 0);
        $eventId = $eventIdInput > 0 ? $eventIdInput : null;
        $targetRole = trim($_POST['target_role'] ?? 'community_member');
        $allowedTargetRoles = ['community_member', 'garbage_collector', 'environmental_officer', 'admin'];

        if ($message === '') {
            $feedback = 'Notification message cannot be empty.';
            $feedbackType = 'rejected';
        } elseif (!in_array($targetRole, $allowedTargetRoles, true)) {
            $feedback = 'Invalid target role selected.';
            $feedbackType = 'rejected';
        } elseif (createCleanupNotification($conn, $title, $message, $eventId, (int) $_SESSION['user_id'], $targetRole)) {
            createRoleNotification($conn, $title, $message, (int) $_SESSION['user_id'], $targetRole, 'announcement', $eventId);
            $feedback = 'Mass notification sent successfully.';
        } else {
            $feedback = 'Unable to send notification.';
            $feedbackType = 'rejected';
        }
    } elseif ($action === 'award_participant') {
        $participantId = (int) ($_POST['participant_id'] ?? 0);

        if ($participantId <= 0) {
            $feedback = 'Invalid participant selected.';
            $feedbackType = 'rejected';
        } elseif (awardCleanupParticipant($conn, $participantId)) {
            $feedback = 'Attendance confirmed and 20 points awarded.';
        } else {
            $feedback = 'Could not award points (already awarded or invalid participant).';
            $feedbackType = 'rejected';
        }
    }
}

$suggestedDate = getSuggestedCleanupDate($conn);

$events = mysqli_query(
    $conn,
    "SELECT e.*, u.fullname AS creator_name,
    (SELECT COUNT(*) FROM cleanup_participants cp WHERE cp.event_id = e.id) AS participant_count
    FROM cleanup_events e
    LEFT JOIN users u ON u.id = e.created_by
    ORDER BY e.event_date DESC"
);

$participants = mysqli_query(
    $conn,
    "SELECT cp.id AS participant_id, cp.attended, cp.points_awarded, cp.joined_at,
    ce.title, ce.location, ce.event_date,
    u.fullname, u.email
    FROM cleanup_participants cp
    INNER JOIN cleanup_events ce ON ce.id = cp.event_id
    INNER JOIN users u ON u.id = cp.user_id
    ORDER BY ce.event_date DESC, cp.joined_at DESC"
);

$eventOptions = mysqli_query(
    $conn,
    "SELECT id, title, event_date, location FROM cleanup_events ORDER BY event_date DESC"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Cleanup Event Coordination</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Cleanup Event Coordination</h2>
            <p class="small-muted">Plan every-two-week cleanup activities, send mass notices, and award 20 points after
                participation is confirmed.</p>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <h3>Create Next Cleanup Event</h3>
            <form action="manage_cleanup.php" method="POST">
                <input type="hidden" name="action" value="create_event">

                <label for="title">Event Title</label>
                <input id="title" type="text" name="title" value="Community Cleanup Event" required>

                <label for="location">Cleanup Location</label>
                <input id="location" type="text" name="location" placeholder="Example: Block C Waterway" required>

                <label for="details">Details / Instructions</label>
                <textarea id="details" name="details" required></textarea>

                <label for="event_date">Event Date</label>
                <input id="event_date" type="date" name="event_date" value="<?php echo $suggestedDate; ?>"
                    min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" required>

                <button type="submit">Create Event + Notify Everyone</button>
            </form>

            <h3>Send Mass Notification</h3>
            <form action="manage_cleanup.php" method="POST">
                <input type="hidden" name="action" value="send_notification">

                <label for="event_id">Related Event (optional)</label>
                <select id="event_id" name="event_id">
                    <option value="0">General Announcement</option>
                    <?php while ($event = mysqli_fetch_assoc($eventOptions)) { ?>
                        <option value="<?php echo $event['id']; ?>">
                            <?php echo htmlspecialchars($event['title'] . ' - ' . $event['event_date'] . ' (' . $event['location'] . ')'); ?>
                        </option>
                    <?php } ?>
                </select>

                <label for="notify_title">Notification Title</label>
                <input id="notify_title" type="text" name="notify_title" value="Community Cleanup Notice" required>

                <label for="target_role">Target Role</label>
                <select id="target_role" name="target_role" required>
                    <option value="community_member">Community Members</option>
                    <option value="garbage_collector">Garbage Collectors</option>
                    <option value="environmental_officer">Environmental Officers</option>
                    <option value="admin">Administrators</option>
                </select>

                <label for="notify_message">Message to Community Members</label>
                <textarea id="notify_message" name="notify_message" required></textarea>

                <button type="submit">Send Notification</button>
            </form>

            <h3>Cleanup Events</h3>
            <table>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Location</th>
                    <th>Event Date</th>
                    <th>Participants</th>
                    <th>Created By</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($events)) { ?>
                    <tr>
                        <td><?php echo $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['title']); ?></td>
                        <td><?php echo htmlspecialchars($row['location']); ?></td>
                        <td><?php echo htmlspecialchars($row['event_date']); ?></td>
                        <td><?php echo (int) $row['participant_count']; ?></td>
                        <td><?php echo htmlspecialchars($row['creator_name'] ?? 'N/A'); ?></td>
                    </tr>
                <?php } ?>
            </table>

            <h3>Participants and Rewards</h3>
            <table>
                <tr>
                    <th>Participant</th>
                    <th>Email</th>
                    <th>Event</th>
                    <th>Location</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($participants)) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['fullname']); ?></td>
                        <td><?php echo htmlspecialchars($row['email']); ?></td>
                        <td><?php echo htmlspecialchars($row['title'] . ' (' . $row['event_date'] . ')'); ?></td>
                        <td><?php echo htmlspecialchars($row['location']); ?></td>
                        <td>
                            <?php if ((int) $row['points_awarded'] === 1): ?>
                                <span class="badge approved">20 points awarded</span>
                            <?php elseif ((int) $row['attended'] === 1): ?>
                                <span class="badge pending">Attended, pending reward</span>
                            <?php else: ?>
                                <span class="badge pending">Joined</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int) $row['points_awarded'] === 0) { ?>
                                <form action="manage_cleanup.php" method="POST">
                                    <input type="hidden" name="action" value="award_participant">
                                    <input type="hidden" name="participant_id" value="<?php echo $row['participant_id']; ?>">
                                    <button type="submit">Mark Attended + Award 20</button>
                                </form>
                            <?php } else { ?>
                                <span class="small-muted">Completed</span>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            <div class="inline-actions">
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn" href="verify_reports.php">Verify Reports</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>