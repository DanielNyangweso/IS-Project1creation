<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/pickup_points.php");

requireAnyRole(['admin', 'operations_admin']);
ensurePickupPointTables($conn);
cleanupDuplicateDisabledPickupPoints($conn);

$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $pickupPointId = (int) ($_POST['pickup_point_id'] ?? 0);

    if ($action === 'update_point_location') {
        $locationNote = trim($_POST['location_note'] ?? '');

        if ($pickupPointId <= 0 || $locationNote === '') {
            $feedback = 'Pickup point and location are required.';
            $feedbackType = 'rejected';
        } else {
            $escapedLocation = mysqli_real_escape_string($conn, $locationNote);
            $updated = mysqli_query(
                $conn,
                "UPDATE pickup_points
                SET location_note='$escapedLocation'
                WHERE id='$pickupPointId'
                LIMIT 1"
            );

            if ($updated) {
                $feedback = 'Pickup point location updated successfully.';
            } else {
                $feedback = 'Unable to update pickup point location.';
                $feedbackType = 'rejected';
            }
        }
    } elseif ($action === 'toggle_point_status') {
        $newStatus = (int) ($_POST['new_status'] ?? -1);

        if ($pickupPointId <= 0 || ($newStatus !== 0 && $newStatus !== 1)) {
            $feedback = 'Invalid pickup point status request.';
            $feedbackType = 'rejected';
        } else {
            $updated = mysqli_query(
                $conn,
                "UPDATE pickup_points
                SET is_active='$newStatus'
                WHERE id='$pickupPointId'
                LIMIT 1"
            );

            if ($updated) {
                $feedback = $newStatus === 1 ? 'Pickup point enabled.' : 'Pickup point disabled.';
            } else {
                $feedback = 'Unable to update pickup point status.';
                $feedbackType = 'rejected';
            }
        }
    }
}

$pickupPoints = mysqli_query(
    $conn,
    "SELECT pp.*, u.fullname AS creator_name
    FROM pickup_points pp
    LEFT JOIN users u ON u.id = pp.created_by
    ORDER BY pp.zone_name ASC, pp.id ASC"
);

$collectors = mysqli_query(
    $conn,
    "SELECT id, fullname, email FROM users WHERE role='garbage_collector' ORDER BY fullname ASC"
);

$pointOptions = mysqli_query(
    $conn,
    "SELECT id, point_name, zone_name FROM pickup_points WHERE is_active='1' ORDER BY point_name ASC"
);

$tasks = mysqli_query(
    $conn,
    "SELECT pt.*, pp.point_name, pp.zone_name, u.fullname AS collector_name
    FROM pickup_tasks pt
    INNER JOIN pickup_points pp ON pp.id = pt.pickup_point_id
    INNER JOIN users u ON u.id = pt.collector_user_id
    ORDER BY pt.scheduled_date DESC, pt.id DESC"
);

$adminNavLinks = getAdminNavLinks((string) $_SESSION['role']);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Manage Pickup Points</title>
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
                <h2>Manage Pickup Points and Collection</h2>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <h3>Pickup Points</h3>
            <table>
                <tr>
                    <th>ID</th>
                    <th>Point Name</th>
                    <th>Zone</th>
                    <th>Location</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($pickupPoints)) { ?>
                    <tr>
                        <td><?php echo (int) $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['point_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['zone_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['location_note']); ?></td>
                        <td>
                            <?php if ((int) $row['is_active'] === 1) { ?>
                                <span class="badge approved">Active</span>
                            <?php } else { ?>
                                <span class="badge rejected">Disabled</span>
                            <?php } ?>
                        </td>
                        <td>
                            <form action="manage_pickup_points.php" method="POST" style="display: inline-flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <input type="hidden" name="action" value="update_point_location">
                                <input type="hidden" name="pickup_point_id" value="<?php echo (int) $row['id']; ?>">
                                <input type="text" name="location_note" value="<?php echo htmlspecialchars($row['location_note']); ?>" style="width: 220px; margin-bottom: 0;" required>
                                <button type="submit">Save Location</button>
                            </form>

                            <?php if ((int) $row['is_active'] === 1) { ?>
                                <form action="manage_pickup_points.php" method="POST" style="display: inline-flex; margin-top: 8px;"
                                    onsubmit="return confirm('Disable this pickup point?');">
                                    <input type="hidden" name="action" value="toggle_point_status">
                                    <input type="hidden" name="pickup_point_id" value="<?php echo (int) $row['id']; ?>">
                                    <input type="hidden" name="new_status" value="0">
                                    <button type="submit" class="btn-danger">Disable Point</button>
                                </form>
                            <?php } else { ?>
                                <form action="manage_pickup_points.php" method="POST" style="display: inline-flex; margin-top: 8px;">
                                    <input type="hidden" name="action" value="toggle_point_status">
                                    <input type="hidden" name="pickup_point_id" value="<?php echo (int) $row['id']; ?>">
                                    <input type="hidden" name="new_status" value="1">
                                    <button type="submit">Enable Point</button>
                                </form>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            <h3>Assigned Pickup Tasks</h3>
            <table>
                <tr>
                    <th>Task ID</th>
                    <th>Pickup Point</th>
                    <th>Zone</th>
                    <th>Collector</th>
                    <th>Scheduled Date</th>
                    <th>Status</th>
                </tr>
                <?php while ($task = mysqli_fetch_assoc($tasks)) { ?>
                    <tr>
                        <td><?php echo (int) $task['id']; ?></td>
                        <td><?php echo htmlspecialchars($task['point_name']); ?></td>
                        <td><?php echo htmlspecialchars($task['zone_name']); ?></td>
                        <td><?php echo htmlspecialchars($task['collector_name']); ?></td>
                        <td><?php echo htmlspecialchars($task['scheduled_date']); ?></td>
                        <td><span class="badge pending"><?php echo htmlspecialchars($task['status']); ?></span></td>
                    </tr>
                <?php } ?>
            </table>

            </section>
        </div>
    </main>
</body>

</html>