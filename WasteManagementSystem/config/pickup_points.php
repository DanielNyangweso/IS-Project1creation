<?php

function getKiberaDivisions(): array
{
    return ['Kibera North', 'Kibera Central', 'Kibera South'];
}

function getCollectionScheduleWeekdays(): array
{
    // ISO weekdays: 1=Mon ... 7=Sun
    return [1, 2, 4, 6];
}

function getCollectionScheduleDayNames(): array
{
    return ['Monday', 'Tuesday', 'Thursday', 'Saturday'];
}

function isAllowedCollectionDate(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        return false;
    }

    $weekday = (int) $dt->format('N');
    return in_array($weekday, getCollectionScheduleWeekdays(), true);
}

function getKiberaDivisionRoadLandmarkMap(): array
{
    return [
        'Kibera North' => [
            'DC Grounds Road' => ['DC Grounds Gate', 'Chief Camp Junction', 'Kamukunji Field Corner'],
            'Sarangombe Access Road' => ['Sarangombe Health Post', 'Sarangombe Bridge', 'Sarangombe Mosque Junction']
        ],
        'Kibera Central' => [
            'Toi Market Road' => ['Toi Market Main Gate', 'Toi Stage', 'Karanja Road Junction'],
            'Laini Saba Road' => ['Laini Saba Chief Camp', 'Laini Saba Playground', 'Laini Saba Water Point']
        ],
        'Kibera South' => [
            'Olympic Road' => ['Olympic Primary School Gate', 'Olympic Stage', 'Olympic Health Centre'],
            'Mashimoni Road' => ['Mashimoni Bus Stop', 'Mashimoni Bridge', 'Mashimoni Community Hall']
        ]
    ];
}

function getKiberaPickupPointBlueprint(): array
{
    return [
        [
            'point_name' => 'Kibera North Pickup Point',
            'zone_name' => 'Kibera North',
            'location_note' => 'Near DC Grounds access road',
            'sorting_rules' => 'Organic | Recyclable | Residual | Hazardous'
        ],
        [
            'point_name' => 'Kibera Central Pickup Point',
            'zone_name' => 'Kibera Central',
            'location_note' => 'Near Toi Market pedestrian stage',
            'sorting_rules' => 'Organic | Recyclable | Residual | Hazardous'
        ],
        [
            'point_name' => 'Kibera South Pickup Point',
            'zone_name' => 'Kibera South',
            'location_note' => 'Near Olympic area main junction',
            'sorting_rules' => 'Organic | Recyclable | Residual | Hazardous'
        ]
    ];
}

function isValidKiberaDivision(string $location): bool
{
    return in_array($location, getKiberaDivisions(), true);
}

function isValidKiberaRoadForDivision(string $division, string $road): bool
{
    $map = getKiberaDivisionRoadLandmarkMap();
    return isset($map[$division]) && array_key_exists($road, $map[$division]);
}

function isValidKiberaLandmarkForRoad(string $division, string $road, string $landmark): bool
{
    $map = getKiberaDivisionRoadLandmarkMap();

    if (!isset($map[$division]) || !isset($map[$division][$road])) {
        return false;
    }

    return in_array($landmark, $map[$division][$road], true);
}

function seedKiberaPickupPoints(mysqli $conn): void
{
    $blueprint = getKiberaPickupPointBlueprint();

    foreach ($blueprint as $point) {
        $name = mysqli_real_escape_string($conn, $point['point_name']);
        $zone = mysqli_real_escape_string($conn, $point['zone_name']);
        $location = mysqli_real_escape_string($conn, $point['location_note']);
        $rules = mysqli_real_escape_string($conn, $point['sorting_rules']);

        $existing = mysqli_query(
            $conn,
            "SELECT id FROM pickup_points
            WHERE point_name='$name' AND zone_name='$zone'
            ORDER BY id ASC
            LIMIT 1"
        );

        if ($existing && mysqli_num_rows($existing) === 1) {
            continue;
        } else {
            mysqli_query(
                $conn,
                "INSERT INTO pickup_points(point_name, zone_name, location_note, sorting_rules, is_active, created_by)
                VALUES('$name', '$zone', '$location', '$rules', '1', '0')"
            );
        }
    }
}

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

    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS collector_division_assignments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            collector_user_id INT NOT NULL,
            division_name VARCHAR(80) NOT NULL,
            assigned_by INT NOT NULL,
            assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_collector_division (collector_user_id, division_name),
            INDEX idx_collector_division_name (division_name)
        )"
    );

    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS community_collection_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            pickup_point_id INT NOT NULL,
            collector_user_id INT NOT NULL,
            division_name VARCHAR(80) NOT NULL,
            road_name VARCHAR(120) NOT NULL,
            landmark_name VARCHAR(160) NOT NULL,
            scheduled_date DATE NOT NULL,
            set_out_time TIME NOT NULL,
            request_note TEXT NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'Scheduled',
            linked_task_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_collection_requests_user (user_id),
            INDEX idx_collection_requests_date (scheduled_date),
            INDEX idx_collection_requests_collector (collector_user_id)
        )"
    );

    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS morning_duty_assignments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            collector_user_id INT NOT NULL,
            pickup_point_id INT NOT NULL,
            duty_date DATE NOT NULL,
            set_out_deadline TIME NOT NULL DEFAULT '08:00:00',
            status VARCHAR(20) NOT NULL DEFAULT 'Pending',
            note TEXT NULL,
            assigned_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_morning_duty (collector_user_id, pickup_point_id, duty_date),
            INDEX idx_morning_duty_collector_date (collector_user_id, duty_date),
            INDEX idx_morning_duty_point_date (pickup_point_id, duty_date)
        )"
    );

    seedKiberaPickupPoints($conn);
}

function assignMorningDuty(
    mysqli $conn,
    int $collectorUserId,
    int $pickupPointId,
    string $dutyDate,
    int $assignedBy,
    string $note = ''
): bool {
    if ($collectorUserId <= 0 || $pickupPointId <= 0 || $assignedBy <= 0) {
        return false;
    }

    $date = DateTime::createFromFormat('Y-m-d', $dutyDate);
    if (!$date || $date->format('Y-m-d') !== $dutyDate) {
        return false;
    }

    $collectorCheck = mysqli_query(
        $conn,
        "SELECT id FROM users
        WHERE id='$collectorUserId' AND role='garbage_collector'
        LIMIT 1"
    );

    if (!$collectorCheck || mysqli_num_rows($collectorCheck) !== 1) {
        return false;
    }

    $pointCheck = mysqli_query(
        $conn,
        "SELECT id FROM pickup_points
        WHERE id='$pickupPointId' AND is_active='1'
        LIMIT 1"
    );

    if (!$pointCheck || mysqli_num_rows($pointCheck) !== 1) {
        return false;
    }

    $dateEscaped = mysqli_real_escape_string($conn, $dutyDate);
    $noteEscaped = mysqli_real_escape_string($conn, $note);

    $sql = "INSERT INTO morning_duty_assignments(
        collector_user_id, pickup_point_id, duty_date, set_out_deadline, status, note, assigned_by
    ) VALUES(
        '$collectorUserId', '$pickupPointId', '$dateEscaped', '08:00:00', 'Pending', '$noteEscaped', '$assignedBy'
    ) ON DUPLICATE KEY UPDATE
        set_out_deadline=VALUES(set_out_deadline),
        note=VALUES(note),
        assigned_by=VALUES(assigned_by),
        status='Pending'";

    return mysqli_query($conn, $sql) === true;
}

function markMorningDutyCompleted(mysqli $conn, int $assignmentId, int $collectorUserId): bool
{
    if ($assignmentId <= 0 || $collectorUserId <= 0) {
        return false;
    }

    $sql = "UPDATE morning_duty_assignments
    SET status='Completed'
    WHERE id='$assignmentId' AND collector_user_id='$collectorUserId'";

    return mysqli_query($conn, $sql) === true && mysqli_affected_rows($conn) >= 0;
}

function cleanupDuplicateActivePickupPoints(mysqli $conn): void
{
    $duplicates = mysqli_query(
        $conn,
        "SELECT point_name, zone_name, location_note, MIN(id) AS keep_id, COUNT(*) AS total_rows
        FROM pickup_points
        WHERE is_active='1'
        GROUP BY point_name, zone_name, location_note
        HAVING COUNT(*) > 1"
    );

    if (!$duplicates) {
        return;
    }

    while ($dup = mysqli_fetch_assoc($duplicates)) {
        $name = mysqli_real_escape_string($conn, (string) ($dup['point_name'] ?? ''));
        $zone = mysqli_real_escape_string($conn, (string) ($dup['zone_name'] ?? ''));
        $location = mysqli_real_escape_string($conn, (string) ($dup['location_note'] ?? ''));
        $keepId = (int) ($dup['keep_id'] ?? 0);

        if ($keepId <= 0) {
            continue;
        }

        mysqli_query(
            $conn,
            "UPDATE pickup_points
            SET is_active='0'
            WHERE point_name='$name'
            AND zone_name='$zone'
            AND location_note='$location'
            AND is_active='1'
            AND id <> '$keepId'"
        );
    }
}

function assignCollectorToDivision(mysqli $conn, int $collectorUserId, string $divisionName, int $assignedBy): bool
{
    if ($collectorUserId <= 0 || !isValidKiberaDivision($divisionName)) {
        return false;
    }

    $division = mysqli_real_escape_string($conn, $divisionName);

    $collectorCheck = mysqli_query(
        $conn,
        "SELECT id FROM users WHERE id='$collectorUserId' AND role='garbage_collector' LIMIT 1"
    );

    if (!$collectorCheck || mysqli_num_rows($collectorCheck) !== 1) {
        return false;
    }

    $sql = "INSERT INTO collector_division_assignments(collector_user_id, division_name, assigned_by)
    VALUES('$collectorUserId', '$division', '$assignedBy')
    ON DUPLICATE KEY UPDATE assigned_by=VALUES(assigned_by), assigned_at=CURRENT_TIMESTAMP";

    return mysqli_query($conn, $sql) === true;
}

function replaceCollectorDivisionAssignment(mysqli $conn, int $collectorUserId, string $divisionName, int $assignedBy): bool
{
    if ($collectorUserId <= 0 || !isValidKiberaDivision($divisionName)) {
        return false;
    }

    if (!mysqli_query($conn, "DELETE FROM collector_division_assignments WHERE collector_user_id='$collectorUserId'")) {
        return false;
    }

    return assignCollectorToDivision($conn, $collectorUserId, $divisionName, $assignedBy);
}

function isCollectorAssignedToDivision(mysqli $conn, int $collectorUserId, string $divisionName): bool
{
    if ($collectorUserId <= 0 || !isValidKiberaDivision($divisionName)) {
        return false;
    }

    $division = mysqli_real_escape_string($conn, $divisionName);
    $result = mysqli_query(
        $conn,
        "SELECT id FROM collector_division_assignments
        WHERE collector_user_id='$collectorUserId' AND division_name='$division'
        LIMIT 1"
    );

    return $result && mysqli_num_rows($result) === 1;
}

function getLeastLoadedCollectorIdForDivisionDate(mysqli $conn, string $divisionName, string $scheduledDate): int
{
    if (!isValidKiberaDivision($divisionName)) {
        return 0;
    }

    $date = mysqli_real_escape_string($conn, $scheduledDate);
    $division = mysqli_real_escape_string($conn, $divisionName);

    $result = mysqli_query(
        $conn,
        "SELECT u.id, COUNT(pt.id) AS task_count
        FROM users u
        INNER JOIN collector_division_assignments cda
            ON cda.collector_user_id = u.id
            AND cda.division_name = '$division'
        LEFT JOIN pickup_tasks pt
            ON pt.collector_user_id = u.id
            AND pt.scheduled_date = '$date'
        WHERE u.role='garbage_collector'
        GROUP BY u.id
        ORDER BY task_count ASC, u.id ASC
        LIMIT 1"
    );

    if (!$result || mysqli_num_rows($result) !== 1) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return (int) ($row['id'] ?? 0);
}

function getLeastLoadedCollectorIdForDate(mysqli $conn, string $scheduledDate): int
{
    $date = mysqli_real_escape_string($conn, $scheduledDate);

    $result = mysqli_query(
        $conn,
        "SELECT u.id, COUNT(pt.id) AS task_count
        FROM users u
        LEFT JOIN pickup_tasks pt
            ON pt.collector_user_id = u.id
            AND pt.scheduled_date = '$date'
        WHERE u.role='garbage_collector'
        GROUP BY u.id
        ORDER BY task_count ASC, u.id ASC
        LIMIT 1"
    );

    if (!$result || mysqli_num_rows($result) !== 1) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return (int) ($row['id'] ?? 0);
}

function cleanupDuplicateDisabledPickupPoints(mysqli $conn): void
{
    $duplicates = mysqli_query(
        $conn,
        "SELECT
            LOWER(TRIM(point_name)) AS normalized_name,
            LOWER(TRIM(zone_name)) AS normalized_zone,
            LOWER(TRIM(REPLACE(REPLACE(location_note, '\\r', ' '), '\\n', ' '))) AS normalized_location,
            MIN(id) AS keep_id,
            COUNT(*) AS total_rows
        FROM pickup_points
        WHERE is_active='0'
        GROUP BY normalized_name, normalized_zone, normalized_location
        HAVING COUNT(*) > 1"
    );

    if (!$duplicates) {
        return;
    }

    while ($dup = mysqli_fetch_assoc($duplicates)) {
        $name = mysqli_real_escape_string($conn, (string) ($dup['normalized_name'] ?? ''));
        $zone = mysqli_real_escape_string($conn, (string) ($dup['normalized_zone'] ?? ''));
        $location = mysqli_real_escape_string($conn, (string) ($dup['normalized_location'] ?? ''));
        $keepId = (int) ($dup['keep_id'] ?? 0);

        if ($keepId <= 0) {
            continue;
        }

        mysqli_query(
            $conn,
            "DELETE FROM pickup_points
            WHERE LOWER(TRIM(point_name))='$name'
            AND LOWER(TRIM(zone_name))='$zone'
            AND LOWER(TRIM(REPLACE(REPLACE(location_note, '\\r', ' '), '\\n', ' ')))='$location'
            AND is_active='0'
            AND id <> '$keepId'"
        );
    }
}

function createPickupPoint(
    mysqli $conn,
    string $pointName,
    string $zoneName,
    string $locationNote,
    string $sortingRules,
    int $createdBy
): bool {
    $name = mysqli_real_escape_string($conn, trim($pointName));
    $zone = mysqli_real_escape_string($conn, trim($zoneName));
    $location = mysqli_real_escape_string($conn, trim($locationNote));
    $rules = mysqli_real_escape_string($conn, $sortingRules);

    $normalizedName = mysqli_real_escape_string($conn, strtolower(trim($pointName)));
    $normalizedZone = mysqli_real_escape_string($conn, strtolower(trim($zoneName)));
    $normalizedLocation = mysqli_real_escape_string(
        $conn,
        strtolower(trim(str_replace(["\r", "\n"], ' ', $locationNote)))
    );

    // Prevent duplicate point entries when the same form is submitted repeatedly.
    $existingActive = mysqli_query(
        $conn,
        "SELECT id FROM pickup_points
        WHERE LOWER(TRIM(point_name))='$normalizedName'
        AND LOWER(TRIM(zone_name))='$normalizedZone'
        AND LOWER(TRIM(REPLACE(REPLACE(location_note, '\\r', ' '), '\\n', ' ')))='$normalizedLocation'
        AND is_active='1'
        LIMIT 1"
    );

    if ($existingActive && mysqli_num_rows($existingActive) === 1) {
        return true;
    }

    $existingInactive = mysqli_query(
        $conn,
        "SELECT id FROM pickup_points
        WHERE LOWER(TRIM(point_name))='$normalizedName'
        AND LOWER(TRIM(zone_name))='$normalizedZone'
        AND LOWER(TRIM(REPLACE(REPLACE(location_note, '\\r', ' '), '\\n', ' ')))='$normalizedLocation'
        AND is_active='0'
        ORDER BY id ASC
        LIMIT 1"
    );

    if ($existingInactive && mysqli_num_rows($existingInactive) === 1) {
        $existingRow = mysqli_fetch_assoc($existingInactive);
        $existingId = (int) ($existingRow['id'] ?? 0);

        if ($existingId > 0) {
            $reactivate = mysqli_query(
                $conn,
                "UPDATE pickup_points
                SET is_active='1', sorting_rules='$rules', created_by='$createdBy'
                WHERE id='$existingId'
                LIMIT 1"
            );

            return $reactivate === true;
        }
    }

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

function backfillCollectorPickupTasksFromReports(mysqli $conn, int $collectorUserId): int
{
    if ($collectorUserId <= 0) {
        return 0;
    }

    $reportResult = mysqli_query(
        $conn,
        "SELECT report_id, location, status, created_at
        FROM reports
        WHERE (
            collector_user_id='$collectorUserId' OR
            (collector_user_id IS NULL AND assigned_user_id='$collectorUserId')
        )
        AND status IN (
            'Collector Assigned',
            'Collected',
            'Collected Awaiting Delivery',
            'Delivery Reported',
            'Completed Awaiting Verification',
            'Closed'
        )
        ORDER BY report_id ASC"
    );

    if (!$reportResult) {
        return 0;
    }

    $createdCount = 0;

    while ($report = mysqli_fetch_assoc($reportResult)) {
        $reportId = (int) ($report['report_id'] ?? 0);
        $location = trim((string) ($report['location'] ?? ''));
        $reportStatus = (string) ($report['status'] ?? 'Collector Assigned');
        $createdAt = (string) ($report['created_at'] ?? '');

        if ($reportId <= 0 || $location === '') {
            continue;
        }

        $parts = explode('|', $location);
        $division = trim((string) ($parts[0] ?? ''));

        if (!isValidKiberaDivision($division)) {
            continue;
        }

        $escapedDivision = mysqli_real_escape_string($conn, $division);
        $pointResult = mysqli_query(
            $conn,
            "SELECT id FROM pickup_points
            WHERE zone_name='$escapedDivision' AND is_active='1'
            ORDER BY id ASC
            LIMIT 1"
        );

        if (!$pointResult || mysqli_num_rows($pointResult) !== 1) {
            continue;
        }

        $point = mysqli_fetch_assoc($pointResult);
        $pickupPointId = (int) ($point['id'] ?? 0);

        if ($pickupPointId <= 0) {
            continue;
        }

        $existsResult = mysqli_query(
            $conn,
            "SELECT id FROM pickup_tasks
            WHERE collector_user_id='$collectorUserId'
            AND collector_note LIKE '%report #$reportId%'
            LIMIT 1"
        );

        if ($existsResult && mysqli_num_rows($existsResult) > 0) {
            continue;
        }

        $scheduledDate = date('Y-m-d');
        if ($createdAt !== '') {
            $ts = strtotime($createdAt);
            if ($ts !== false) {
                $scheduledDate = date('Y-m-d', $ts);
            }
        }

        $taskStatus = 'Pending Collection';
        if ($reportStatus === 'Collected' || $reportStatus === 'Collected Awaiting Delivery') {
            $taskStatus = 'Collected';
        } elseif ($reportStatus === 'Delivery Reported' || $reportStatus === 'Completed Awaiting Verification' || $reportStatus === 'Closed') {
            $taskStatus = 'Delivered';
        }

        if (createPickupTask($conn, $pickupPointId, $collectorUserId, $scheduledDate, 0)) {
            $newTaskId = (int) mysqli_insert_id($conn);
            $taskNote = mysqli_real_escape_string($conn, "Backfilled from report #$reportId assignment");
            $taskStatusEscaped = mysqli_real_escape_string($conn, $taskStatus);

            mysqli_query(
                $conn,
                "UPDATE pickup_tasks
                SET collector_note='$taskNote', status='$taskStatusEscaped'
                WHERE id='$newTaskId'"
            );

            $createdCount++;
        }
    }

    return $createdCount;
}

function syncPickupTaskStatusForReport(
    mysqli $conn,
    int $collectorUserId,
    int $reportId,
    string $taskStatus,
    string $collectorNote = ''
): bool {
    if ($collectorUserId <= 0 || $reportId <= 0) {
        return false;
    }

    $allowed = ['Pending Collection', 'Collected', 'Delivered'];

    if (!in_array($taskStatus, $allowed, true)) {
        return false;
    }

    $statusEscaped = mysqli_real_escape_string($conn, $taskStatus);
    $noteEscaped = mysqli_real_escape_string($conn, $collectorNote);

    // Tasks created from assignments are tagged with "report #<id>" in notes.
    $sql = "UPDATE pickup_tasks
    SET status='$statusEscaped',
        collector_note=CASE
            WHEN collector_note IS NULL OR collector_note='' THEN '$noteEscaped'
            ELSE collector_note
        END,
        updated_at=NOW()
    WHERE collector_user_id='$collectorUserId'
    AND collector_note LIKE '%report #$reportId%'";

    return mysqli_query($conn, $sql) === true;
}

?>