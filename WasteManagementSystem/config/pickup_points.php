<?php

function ensurePickupPointTables(mysqli $conn): void
{
    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS pickup_points (
            id INT AUTO_INCREMENT PRIMARY KEY,
            point_name VARCHAR(120) NOT NULL,
            zone_name VARCHAR(120) NOT NULL,
            location_note VARCHAR(255) NOT NULL,
            sorting_rules TEXT NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )"
    );

    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS pickup_tasks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            pickup_point_id INT NOT NULL,
            collector_user_id INT NOT NULL,
            scheduled_date DATE NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'Pending Collection',
            collector_note TEXT NULL,
            updated_at DATETIME NULL,
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )"
    );

    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS pickup_sorting_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            pickup_task_id INT NOT NULL,
            pickup_point_id INT NOT NULL,
            logged_by INT NOT NULL,
            organic_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            recyclable_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            residual_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            hazardous_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
            contamination_level VARCHAR(20) NOT NULL DEFAULT 'Low',
            note TEXT NULL,
            logged_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )"
    );
}

function createPickupPoint(
    mysqli $conn,
    string $pointName,
    string $zoneName,
    string $locationNote,
    string $sortingRules,
    int $createdBy
): bool {
    $name = mysqli_real_escape_string($conn, $pointName);
    $zone = mysqli_real_escape_string($conn, $zoneName);
    $location = mysqli_real_escape_string($conn, $locationNote);
    $rules = mysqli_real_escape_string($conn, $sortingRules);

    $sql = "INSERT INTO pickup_points(point_name, zone_name, location_note, sorting_rules, created_by)
    VALUES('$name', '$zone', '$location', '$rules', '$createdBy')";

    return mysqli_query($conn, $sql) === true;
}

function createPickupTask(
    mysqli $conn,
    int $pickupPointId,
    int $collectorUserId,
    string $scheduledDate,
    int $createdBy
): bool {
    $date = mysqli_real_escape_string($conn, $scheduledDate);

    $sql = "INSERT INTO pickup_tasks(pickup_point_id, collector_user_id, scheduled_date, created_by)
    VALUES('$pickupPointId', '$collectorUserId', '$date', '$createdBy')";

    return mysqli_query($conn, $sql) === true;
}

function updatePickupTaskStatus(
    mysqli $conn,
    int $taskId,
    int $collectorUserId,
    string $newStatus,
    string $collectorNote
): bool {
    $allowed = ['Pending Collection', 'Collected', 'Delivered'];

    if (!in_array($newStatus, $allowed, true)) {
        return false;
    }

    $status = mysqli_real_escape_string($conn, $newStatus);
    $note = mysqli_real_escape_string($conn, $collectorNote);

    $sql = "UPDATE pickup_tasks
    SET status='$status', collector_note='$note', updated_at=NOW()
    WHERE id='$taskId' AND collector_user_id='$collectorUserId'";

    return mysqli_query($conn, $sql) === true && mysqli_affected_rows($conn) >= 0;
}

function logSortingForTask(
    mysqli $conn,
    int $taskId,
    int $pickupPointId,
    int $loggedBy,
    float $organicKg,
    float $recyclableKg,
    float $residualKg,
    float $hazardousKg,
    string $contaminationLevel,
    string $note
): bool {
    $allowedLevels = ['Low', 'Medium', 'High'];

    if (!in_array($contaminationLevel, $allowedLevels, true)) {
        return false;
    }

    $taskResult = mysqli_query(
        $conn,
        "SELECT pickup_point_id, collector_user_id FROM pickup_tasks WHERE id='$taskId' LIMIT 1"
    );

    if (!$taskResult || mysqli_num_rows($taskResult) !== 1) {
        return false;
    }

    $task = mysqli_fetch_assoc($taskResult);

    if ((int) $task['collector_user_id'] !== $loggedBy) {
        return false;
    }

    if ((int) $task['pickup_point_id'] !== $pickupPointId) {
        return false;
    }

    $organic = number_format(max(0, $organicKg), 2, '.', '');
    $recyclable = number_format(max(0, $recyclableKg), 2, '.', '');
    $residual = number_format(max(0, $residualKg), 2, '.', '');
    $hazardous = number_format(max(0, $hazardousKg), 2, '.', '');
    $level = mysqli_real_escape_string($conn, $contaminationLevel);
    $noteEscaped = mysqli_real_escape_string($conn, $note);

    $sql = "INSERT INTO pickup_sorting_logs(
        pickup_task_id, pickup_point_id, logged_by,
        organic_kg, recyclable_kg, residual_kg, hazardous_kg,
        contamination_level, note
    ) VALUES(
        '$taskId', '$pickupPointId', '$loggedBy',
        '$organic', '$recyclable', '$residual', '$hazardous',
        '$level', '$noteEscaped'
    )";

    return mysqli_query($conn, $sql) === true;
}

?>