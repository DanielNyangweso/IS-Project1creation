<?php

function ensureCleanupEventTables(mysqli $conn): void
{
    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS cleanup_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            location VARCHAR(200) NOT NULL,
            details TEXT NOT NULL,
            event_date DATE NOT NULL,
            registration_deadline DATE NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Scheduled',
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )"
    );

    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS cleanup_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            message TEXT NOT NULL,
            event_id INT NULL,
            target_role VARCHAR(40) NOT NULL DEFAULT 'community_member',
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )"
    );

    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS cleanup_participants (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_id INT NOT NULL,
            user_id INT NOT NULL,
            joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            attended TINYINT(1) NOT NULL DEFAULT 0,
            points_awarded TINYINT(1) NOT NULL DEFAULT 0,
            awarded_at DATETIME NULL,
            UNIQUE KEY unique_event_user (event_id, user_id)
        )"
    );
}

function getSuggestedCleanupDate(mysqli $conn): string
{
    $result = mysqli_query($conn, "SELECT MAX(event_date) AS last_event_date FROM cleanup_events");

    if ($result && mysqli_num_rows($result) === 1) {
        $row = mysqli_fetch_assoc($result);
        if (!empty($row['last_event_date'])) {
            $timestamp = strtotime($row['last_event_date'] . ' +14 days');
            return date('Y-m-d', $timestamp);
        }
    }

    return date('Y-m-d', strtotime('+14 days'));
}

function isBiweeklyScheduleValid(mysqli $conn, string $eventDate): bool
{
    $escapedDate = mysqli_real_escape_string($conn, $eventDate);
    $result = mysqli_query(
        $conn,
        "SELECT MAX(event_date) AS last_event_date FROM cleanup_events WHERE event_date <= '$escapedDate'"
    );

    if (!$result || mysqli_num_rows($result) !== 1) {
        return true;
    }

    $row = mysqli_fetch_assoc($result);
    if (empty($row['last_event_date'])) {
        return true;
    }

    $previousDate = strtotime($row['last_event_date']);
    $newDate = strtotime($eventDate);

    if ($newDate <= $previousDate) {
        return false;
    }

    $diffDays = (int) floor(($newDate - $previousDate) / 86400);
    return $diffDays >= 14;
}

function createCleanupNotification(
    mysqli $conn,
    string $title,
    string $message,
    ?int $eventId,
    int $createdBy,
    string $targetRole = 'community_member'
): bool {
    $escapedTitle = mysqli_real_escape_string($conn, $title);
    $escapedMessage = mysqli_real_escape_string($conn, $message);
    $escapedRole = mysqli_real_escape_string($conn, $targetRole);
    $escapedEventId = $eventId === null ? 'NULL' : (string) $eventId;

    $sql = "INSERT INTO cleanup_notifications(title, message, event_id, target_role, created_by)
    VALUES('$escapedTitle', '$escapedMessage', $escapedEventId, '$escapedRole', '$createdBy')";

    return mysqli_query($conn, $sql) === true;
}

function joinCleanupEvent(mysqli $conn, int $eventId, int $userId): bool
{
    $sql = "INSERT IGNORE INTO cleanup_participants(event_id, user_id)
    VALUES('$eventId', '$userId')";

    return mysqli_query($conn, $sql) === true;
}

function awardCleanupParticipant(mysqli $conn, int $participantId): bool
{
    $participantResult = mysqli_query(
        $conn,
        "SELECT * FROM cleanup_participants WHERE id='$participantId' LIMIT 1"
    );

    if (!$participantResult || mysqli_num_rows($participantResult) !== 1) {
        return false;
    }

    $participant = mysqli_fetch_assoc($participantResult);

    if ((int) $participant['points_awarded'] === 1) {
        return false;
    }

    $userId = (int) $participant['user_id'];

    mysqli_begin_transaction($conn);

    try {
        $updateSql = "UPDATE cleanup_participants
        SET attended='1', points_awarded='1', awarded_at=NOW()
        WHERE id='$participantId' AND points_awarded='0'";

        mysqli_query($conn, $updateSql);

        if (mysqli_affected_rows($conn) !== 1) {
            mysqli_rollback($conn);
            return false;
        }

        mysqli_query(
            $conn,
            "INSERT INTO rewards(user_id, points)
            VALUES('$userId', '20')"
        );

        mysqli_commit($conn);
        return true;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        return false;
    }
}

?>