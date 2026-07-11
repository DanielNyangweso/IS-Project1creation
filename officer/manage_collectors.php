<?php

session_start();

include('../config/db.php');
include('../config/auth.php');
include('../config/pickup_points.php');
include('../config/communication.php');

requireRole('environmental_officer');
ensurePickupPointTables($conn);
ensureCommunicationTables($conn);

$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_collector') {
        $fullname = trim($_POST['fullname'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $division = trim($_POST['division_name'] ?? '');

        if ($fullname === '' || $email === '' || $password === '' || $confirmPassword === '' || $division === '') {
            $feedback = 'All collector account fields are required.';
            $feedbackType = 'rejected';
        } elseif (!preg_match('/^\S+\s+\S+.*$/', $fullname)) {
            $feedback = 'Please enter at least two names for the collector.';
            $feedbackType = 'rejected';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strpos($email, '@') === false) {
            $feedback = 'Please provide a valid collector email address with the @ symbol.';
            $feedbackType = 'rejected';
        } elseif (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
            $feedback = 'Collector password must be 8+ chars with an uppercase letter and a symbol.';
            $feedbackType = 'rejected';
        } elseif ($password !== $confirmPassword) {
            $feedback = 'Collector passwords do not match.';
            $feedbackType = 'rejected';
        } elseif (!isValidSouthBDivision($division)) {
            $feedback = 'Please choose a valid South B zone.';
            $feedbackType = 'rejected';
        } else {
            $existingStmt = mysqli_prepare(
                $conn,
                "SELECT id, role, email FROM users WHERE LOWER(TRIM(email)) = ? LIMIT 1"
            );

            if ($existingStmt === false) {
                $feedback = 'Unable to validate email uniqueness right now.';
                $feedbackType = 'rejected';
            } else {
                mysqli_stmt_bind_param($existingStmt, 's', $email);
                mysqli_stmt_execute($existingStmt);
                mysqli_stmt_bind_result($existingStmt, $existingId, $existingRole, $existingEmail);
                mysqli_stmt_store_result($existingStmt);

                if (mysqli_stmt_num_rows($existingStmt) > 0) {
                    mysqli_stmt_fetch($existingStmt);
                    $feedback = 'A user with this email already exists (User ID: ' . (int) $existingId . ', Role: ' . $existingRole . ', Stored Email: ' . $existingEmail . ').';
                    $feedbackType = 'rejected';
                } else {
                    $escapedName = mysqli_real_escape_string($conn, $fullname);
                    $escapedEmail = mysqli_real_escape_string($conn, $email);
                    $escapedPassword = mysqli_real_escape_string($conn, password_hash($password, PASSWORD_DEFAULT));

                    $createSql = "INSERT INTO users(fullname, email, password, role)
                    VALUES('$escapedName', '$escapedEmail', '$escapedPassword', 'garbage_collector')";

                    if (mysqli_query($conn, $createSql)) {
                        $collectorId = (int) mysqli_insert_id($conn);
                        $assigned = assignCollectorToDivision($conn, $collectorId, $division, (int) $_SESSION['user_id']);

                        if ($assigned) {
                            $feedback = 'Collector account created and assigned to division successfully.';
                        } else {
                            $feedback = 'Collector account created, but division assignment failed.';
                            $feedbackType = 'pending';
                        }
                    } else {
                        $feedback = 'Unable to create collector account.';
                        $feedbackType = 'rejected';
                    }
                }

                mysqli_stmt_close($existingStmt);
            }
        }
    } elseif ($action === 'update_collector_division') {
        $collectorId = (int) ($_POST['collector_user_id'] ?? 0);
        $division = trim($_POST['division_name'] ?? '');

        if ($collectorId <= 0 || !isValidSouthBDivision($division)) {
            $feedback = 'Please select a collector and a valid division.';
            $feedbackType = 'rejected';
        } elseif (replaceCollectorDivisionAssignment($conn, $collectorId, $division, (int) $_SESSION['user_id'])) {
            $feedback = 'Collector division updated successfully.';
        } else {
            $feedback = 'Unable to update collector division.';
            $feedbackType = 'rejected';
        }
    } elseif ($action === 'assign_morning_duty') {
        $collectorId = (int) ($_POST['collector_user_id'] ?? 0);
        $pickupPointId = (int) ($_POST['pickup_point_id'] ?? 0);
        $dutyStartDate = trim($_POST['duty_start_date'] ?? date('Y-m-d'));
        $dutyEndDate = trim($_POST['duty_end_date'] ?? $dutyStartDate);
        $note = trim($_POST['duty_note'] ?? '');

        if ($collectorId <= 0 || $pickupPointId <= 0 || $dutyStartDate === '' || $dutyEndDate === '') {
            $feedback = 'Collector, pickup point, start date, and end date are required.';
            $feedbackType = 'rejected';
        } else {
            $startDate = DateTime::createFromFormat('Y-m-d', $dutyStartDate);
            $endDate = DateTime::createFromFormat('Y-m-d', $dutyEndDate);

            if (
                !$startDate || !$endDate ||
                $startDate->format('Y-m-d') !== $dutyStartDate ||
                $endDate->format('Y-m-d') !== $dutyEndDate
            ) {
                $feedback = 'Please provide valid duty start and end dates.';
                $feedbackType = 'rejected';
                $startDate = null;
                $endDate = null;
            } elseif ($endDate < $startDate) {
                $feedback = 'Duty end date cannot be earlier than start date.';
                $feedbackType = 'rejected';
                $startDate = null;
                $endDate = null;
            }

            $pointResult = mysqli_query(
                $conn,
                "SELECT id, point_name, zone_name
                FROM pickup_points
                WHERE id='$pickupPointId' AND is_active='1'
                LIMIT 1"
            );

            if (!$pointResult || mysqli_num_rows($pointResult) !== 1) {
                $feedback = 'Invalid pickup point selected.';
                $feedbackType = 'rejected';
            } elseif (!$startDate || !$endDate) {
                // Validation feedback already set above.
            } else {
                $point = mysqli_fetch_assoc($pointResult);
                $division = (string) ($point['zone_name'] ?? '');

                if (!isCollectorAssignedToDivision($conn, $collectorId, $division)) {
                    $feedback = 'Selected collector is not assigned to the pickup point division.';
                    $feedbackType = 'rejected';
                } else {
                    $dayCount = (int) $startDate->diff($endDate)->format('%a') + 1;

                    if ($dayCount > 31) {
                        $feedback = 'Duty range is too long. Please assign up to 31 days at a time.';
                        $feedbackType = 'rejected';
                    } else {
                        $assignedCount = 0;
                        $cursor = clone $startDate;

                        while ($cursor <= $endDate) {
                            $cursorDate = $cursor->format('Y-m-d');

                            if (assignMorningDuty($conn, $collectorId, $pickupPointId, $cursorDate, (int) $_SESSION['user_id'], $note)) {
                                $assignedCount++;
                            }

                            $cursor->modify('+1 day');
                        }

                        if ($assignedCount > 0) {
                            createUserNotification(
                                $conn,
                                'Morning Duty Assignment',
                                "You are assigned morning duty from $dutyStartDate to $dutyEndDate at {$point['point_name']} ({$point['zone_name']}). Collect set-out litter before 08:00.",
                                (int) $_SESSION['user_id'],
                                $collectorId,
                                'morning_duty',
                                0
                            );

                            $feedback = 'Morning duty assigned successfully for ' . $assignedCount . ' day(s).';
                        } else {
                            $feedback = 'Unable to assign morning duty.';
                            $feedbackType = 'rejected';
                        }
                    }
                }
            }
        }
    }
}

$collectorsResult = mysqli_query(
    $conn,
    "SELECT u.id, u.fullname, u.email,
    COALESCE(GROUP_CONCAT(cda.division_name ORDER BY cda.division_name SEPARATOR ', '), 'Unassigned') AS divisions
    FROM users u
    LEFT JOIN collector_division_assignments cda ON cda.collector_user_id = u.id
    WHERE u.role='garbage_collector'
    GROUP BY u.id, u.fullname, u.email
    ORDER BY u.fullname ASC"
);

$collectors = [];
if ($collectorsResult) {
    while ($collector = mysqli_fetch_assoc($collectorsResult)) {
        $collectors[] = $collector;
    }
}

$divisionOptions = getSouthBDivisions();

$pickupPointsResult = mysqli_query(
    $conn,
    "SELECT id, point_name, zone_name, location_note
    FROM pickup_points
    WHERE is_active='1'
    ORDER BY zone_name ASC, point_name ASC"
);

$pickupPoints = [];
if ($pickupPointsResult) {
    while ($point = mysqli_fetch_assoc($pickupPointsResult)) {
        $pickupPoints[] = $point;
    }
}

$morningDutyResult = mysqli_query(
    $conn,
    "SELECT
        u.fullname AS collector_name,
        pp.point_name,
        pp.zone_name,
        MIN(mda.duty_date) AS start_date,
        MAX(mda.duty_date) AS end_date,
        COUNT(*) AS total_days,
        SUM(CASE WHEN mda.status='Pending' THEN 1 ELSE 0 END) AS pending_days,
        SUM(CASE WHEN mda.status='Completed' THEN 1 ELSE 0 END) AS completed_days
    FROM morning_duty_assignments mda
    INNER JOIN users u ON u.id = mda.collector_user_id
    INNER JOIN pickup_points pp ON pp.id = mda.pickup_point_id
    WHERE mda.duty_date >= CURDATE()
    GROUP BY mda.collector_user_id, mda.pickup_point_id, u.fullname, pp.point_name, pp.zone_name
    ORDER BY start_date ASC, pp.zone_name ASC, u.fullname ASC"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Manage Collectors</title>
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
                <h2>Manage Collectors</h2>
                <p class="small-muted">Create garbage collector accounts and assign each collector to a South B zone.</p>

                <?php if ($feedback !== '') { ?>
                    <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
                <?php } ?>

                <h3>Create Garbage Collector Account</h3>
                <form id="createCollectorForm" class="js-account-requirements" action="manage_collectors.php" method="POST" novalidate>
                    <input type="hidden" name="action" value="create_collector">

                    <label for="fullname">Full Name</label>
                    <input id="fullname" type="text" name="fullname" required>
                    <p class="field-error hidden" data-error-for="fullname"></p>

                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" required>
                    <p class="field-error hidden" data-error-for="email"></p>

                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" minlength="8" required>
                    <div class="requirements-box" aria-live="polite">
                        <p class="small-muted">Password requirements:</p>
                        <ul class="requirements-list">
                            <li class="req-missing" data-req="length">At least 8 characters</li>
                            <li class="req-missing" data-req="upper">At least one uppercase letter</li>
                            <li class="req-missing" data-req="symbol">At least one symbol (for example: ! @ # $)</li>
                        </ul>
                    </div>
                    <p class="field-error hidden" data-error-for="password"></p>

                    <label for="confirm_password">Confirm Password</label>
                    <input id="confirm_password" type="password" name="confirm_password" minlength="8" required>
                    <p class="field-error hidden" data-error-for="confirm_password"></p>

                    <label for="division_name_create">Primary Division</label>
                    <select id="division_name_create" name="division_name" required>
                        <option value="">Select Division</option>
                        <?php foreach ($divisionOptions as $division) { ?>
                            <option value="<?php echo htmlspecialchars($division); ?>"><?php echo htmlspecialchars($division); ?></option>
                        <?php } ?>
                    </select>

                    <button type="submit">Create Collector</button>
                </form>

                <h3>Collector Division Coverage</h3>
                <table>
                    <tr>
                        <th>Collector</th>
                        <th>Email</th>
                        <th>Assigned Divisions</th>
                        <th>Update Division</th>
                    </tr>
                    <?php foreach ($collectors as $collector) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($collector['fullname']); ?></td>
                            <td><?php echo htmlspecialchars($collector['email']); ?></td>
                            <td><?php echo htmlspecialchars($collector['divisions']); ?></td>
                            <td>
                                <form action="manage_collectors.php" method="POST" style="display: inline-flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                    <input type="hidden" name="action" value="update_collector_division">
                                    <input type="hidden" name="collector_user_id" value="<?php echo (int) $collector['id']; ?>">
                                    <select name="division_name" style="width: auto; margin-bottom: 0; min-width: 180px;" required>
                                        <option value="">Select Division</option>
                                        <?php foreach ($divisionOptions as $division) { ?>
                                            <option value="<?php echo htmlspecialchars($division); ?>"><?php echo htmlspecialchars($division); ?></option>
                                        <?php } ?>
                                    </select>
                                    <button type="submit">Save</button>
                                </form>
                            </td>
                        </tr>
                    <?php } ?>
                </table>

                <h3>Assign Morning Duty (Before 8:00 AM)</h3>
                <form action="manage_collectors.php" method="POST">
                    <input type="hidden" name="action" value="assign_morning_duty">

                    <label for="collector_user_id_duty">Collector</label>
                    <select id="collector_user_id_duty" name="collector_user_id" required>
                        <option value="">Select Collector</option>
                        <?php foreach ($collectors as $collector) { ?>
                            <option value="<?php echo (int) $collector['id']; ?>"><?php echo htmlspecialchars($collector['fullname'] . ' (' . $collector['divisions'] . ')'); ?></option>
                        <?php } ?>
                    </select>

                    <label for="pickup_point_id_duty">Pickup Point</label>
                    <select id="pickup_point_id_duty" name="pickup_point_id" required>
                        <option value="">Select Pickup Point</option>
                        <?php foreach ($pickupPoints as $point) { ?>
                            <option value="<?php echo (int) $point['id']; ?>"><?php echo htmlspecialchars($point['point_name'] . ' - ' . $point['zone_name']); ?></option>
                        <?php } ?>
                    </select>

                    <label for="duty_start_date">Duty Start Date</label>
                    <input id="duty_start_date" type="date" name="duty_start_date" value="<?php echo htmlspecialchars(date('Y-m-d')); ?>" required>

                    <label for="duty_end_date">Duty End Date</label>
                    <input id="duty_end_date" type="date" name="duty_end_date" value="<?php echo htmlspecialchars(date('Y-m-d')); ?>" required>

                    <label for="duty_note">Duty Note (optional)</label>
                    <textarea id="duty_note" name="duty_note"></textarea>

                    <button type="submit">Assign Morning Duty</button>
                </form>

                <h3>Upcoming Morning Duty Assignments</h3>
                <p class="small-muted">Grouped summary to keep scheduling manageable when assigning multiple collectors and dates.</p>
                <table>
                    <tr>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Collector</th>
                        <th>Pickup Point</th>
                        <th>Division</th>
                        <th>Total Days</th>
                        <th>Pending</th>
                        <th>Completed</th>
                    </tr>
                    <?php if ($morningDutyResult && mysqli_num_rows($morningDutyResult) > 0) { ?>
                        <?php while ($duty = mysqli_fetch_assoc($morningDutyResult)) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars($duty['start_date']); ?></td>
                                <td><?php echo htmlspecialchars($duty['end_date']); ?></td>
                                <td><?php echo htmlspecialchars($duty['collector_name']); ?></td>
                                <td><?php echo htmlspecialchars($duty['point_name']); ?></td>
                                <td><?php echo htmlspecialchars($duty['zone_name']); ?></td>
                                <td><?php echo (int) $duty['total_days']; ?></td>
                                <td><?php echo (int) $duty['pending_days']; ?></td>
                                <td><?php echo (int) $duty['completed_days']; ?></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr>
                            <td colspan="8" class="small-muted">No upcoming morning duty assignments.</td>
                        </tr>
                    <?php } ?>
                </table>
            </section>
        </div>
    </main>
    <script src="../js/account-form-validation.js"></script>
</body>

</html>


