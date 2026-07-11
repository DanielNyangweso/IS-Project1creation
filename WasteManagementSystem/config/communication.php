<?php

function ensureCommunicationTables(mysqli $conn): void
{
    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS workflow_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(180) NOT NULL,
            message TEXT NOT NULL,
            sender_user_id INT NOT NULL,
            recipient_user_id INT NULL,
            recipient_role VARCHAR(40) NULL,
            related_type VARCHAR(40) NULL,
            related_id INT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )"
    );
}

function createRoleNotification(
    mysqli $conn,
    string $title,
    string $message,
    int $senderUserId,
    string $recipientRole,
    ?string $relatedType = null,
    ?int $relatedId = null
): bool {
    $escapedTitle = mysqli_real_escape_string($conn, $title);
    $escapedMessage = mysqli_real_escape_string($conn, $message);
    $escapedRole = mysqli_real_escape_string($conn, $recipientRole);
    $escapedRelatedType = $relatedType === null ? 'NULL' : "'" . mysqli_real_escape_string($conn, $relatedType) . "'";
    $escapedRelatedId = $relatedId === null ? 'NULL' : (string) $relatedId;

    $sql = "INSERT INTO workflow_notifications(
        title, message, sender_user_id, recipient_role, related_type, related_id
    ) VALUES(
        '$escapedTitle', '$escapedMessage', '$senderUserId', '$escapedRole', $escapedRelatedType, $escapedRelatedId
    )";

    return mysqli_query($conn, $sql) === true;
}

function createBroadcastNotification(
    mysqli $conn,
    string $title,
    string $message,
    int $senderUserId,
    ?string $relatedType = null,
    ?int $relatedId = null
): bool {
    $escapedTitle = mysqli_real_escape_string($conn, $title);
    $escapedMessage = mysqli_real_escape_string($conn, $message);
    $escapedRelatedType = $relatedType === null ? 'NULL' : "'" . mysqli_real_escape_string($conn, $relatedType) . "'";
    $escapedRelatedId = $relatedId === null ? 'NULL' : (string) $relatedId;

    $sql = "INSERT INTO workflow_notifications(
        title, message, sender_user_id, recipient_user_id, recipient_role, related_type, related_id
    ) VALUES(
        '$escapedTitle', '$escapedMessage', '$senderUserId', NULL, NULL, $escapedRelatedType, $escapedRelatedId
    )";

    return mysqli_query($conn, $sql) === true;
}

function createUserNotification(
    mysqli $conn,
    string $title,
    string $message,
    int $senderUserId,
    int $recipientUserId,
    ?string $relatedType = null,
    ?int $relatedId = null
): bool {
    $escapedTitle = mysqli_real_escape_string($conn, $title);
    $escapedMessage = mysqli_real_escape_string($conn, $message);
    $escapedRelatedType = $relatedType === null ? 'NULL' : "'" . mysqli_real_escape_string($conn, $relatedType) . "'";
    $escapedRelatedId = $relatedId === null ? 'NULL' : (string) $relatedId;

    $sql = "INSERT INTO workflow_notifications(
        title, message, sender_user_id, recipient_user_id, related_type, related_id
    ) VALUES(
        '$escapedTitle', '$escapedMessage', '$senderUserId', '$recipientUserId', $escapedRelatedType, $escapedRelatedId
    )";

    return mysqli_query($conn, $sql) === true;
}

function getUnreadNotificationCount(mysqli $conn, int $userId, string $userRole): int
{
    $escapedRole = mysqli_real_escape_string($conn, $userRole);

    $result = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS total FROM workflow_notifications
        WHERE is_read='0' AND (
            recipient_user_id='$userId' OR
            (recipient_user_id IS NULL AND recipient_role='$escapedRole') OR
            (recipient_user_id IS NULL AND recipient_role IS NULL)
        )"
    );

    if (!$result || mysqli_num_rows($result) !== 1) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return (int) ($row['total'] ?? 0);
}

?>
