<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/pickup_points.php");
include("../config/communication.php");

requireRole('environmental_officer');
ensurePickupPointTables($conn);
cleanupDuplicateActivePickupPoints($conn);
ensureCommunicationTables($conn);

$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_point') {
        $pointName = trim($_POST['point_name'] ?? '');
        $zoneName = trim($_POST['zone_name'] ?? '');
        $locationNote = trim($_POST['location_note'] ?? '');

        if ($pointName === '' || $zoneName === '' || $locationNote === '') {
            $feedback = 'Point name, zone, and location are required.';
            $feedbackType = 'rejected';
        } elseif (!isValidKiberaDivision($zoneName)) {
            $feedback = 'Please select a valid Kibera division.';
            $feedbackType = 'rejected';
        } else {
            $sortingRules = 'Organic | Recyclable | Residual | Hazardous';

            if (createPickupPoint($conn, $pointName, $zoneName, $locationNote, $sortingRules, (int) $_SESSION['user_id'])) {
                $feedback = 'Pickup point added successfully.';
            } else {
                $feedback = 'Unable to add pickup point.';
                $feedbackType = 'rejected';
            }
        }
    } elseif ($action === 'update_point_location') {
        $pointId = (int) ($_POST['pickup_point_id'] ?? 0);
        $locationNote = trim($_POST['location_note'] ?? '');

        if ($pointId <= 0 || $locationNote === '') {
            $feedback = 'Pickup point and new location are required.';
            $feedbackType = 'rejected';
        } else {
            $escapedLocation = mysqli_real_escape_string($conn, $locationNote);
            $updated = mysqli_query(
                $conn,
                "UPDATE pickup_points
                SET location_note='$escapedLocation'
                WHERE id='$pointId' AND is_active='1'
                LIMIT 1"
            );

            if ($updated) {
                $feedback = 'Pickup point location updated successfully.';
            } else {
                $feedback = 'Unable to update pickup point location.';
                $feedbackType = 'rejected';
            }
        }
    } elseif ($action === 'remove_point') {
        $pointId = (int) ($_POST['pickup_point_id'] ?? 0);

        if ($pointId <= 0) {
            $feedback = 'Invalid pickup point selected.';
            $feedbackType = 'rejected';
        } else {
            $updated = mysqli_query(
                $conn,
                "UPDATE pickup_points
                SET is_active='0'
                WHERE id='$pointId'
                LIMIT 1"
            );

            if ($updated) {
                $feedback = 'Pickup point removed from active list.';
            } else {
                $feedback = 'Unable to remove pickup point.';
                $feedbackType = 'rejected';
            }
        }
    }
}

$pickupPoints = mysqli_query(
    $conn,
    "SELECT pp.* FROM pickup_points pp WHERE pp.is_active='1' ORDER BY pp.id ASC"
);

$pickupPointRows = [];
if ($pickupPoints) {
    while ($pointRow = mysqli_fetch_assoc($pickupPoints)) {
        $pickupPointRows[] = $pointRow;
    }
}

$divisionOptions = getKiberaDivisions();

?>

<!DOCTYPE html>
<html>

<head>
    <title>Pickup Point Coordination</title>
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
                    <a class="btn btn-danger" href="../logout.php">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Pickup Point Coordination</h2>
                <p class="small-muted">Management of waste colllection within the kibera division.</p>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <h3>Add Pickup Point Location</h3>
            <form action="manage_pickup_points.php" method="POST">
                <input type="hidden" name="action" value="create_point">

                <label for="point_name">Point Name</label>
                <input id="point_name" type="text" name="point_name" required>

                <label for="zone_name">Zone</label>
                <select id="zone_name" name="zone_name" required>
                    <option value="">Select Division</option>
                    <?php foreach ($divisionOptions as $division) { ?>
                        <option value="<?php echo htmlspecialchars($division); ?>"><?php echo htmlspecialchars($division); ?></option>
                    <?php } ?>
                </select>

                <label for="location_note">Location</label>
                <input id="location_note" type="text" name="location_note" required>

                <button type="submit">Add Pickup Point</button>
            </form>

            <h3>Pickup Points</h3>
            <table>
                <tr>
                    <th>ID</th>
                    <th>Point Name</th>
                    <th>Zone</th>
                    <th>Location</th>
                    <th>Edit Location</th>
                    <th>Remove</th>
                </tr>
                <?php foreach ($pickupPointRows as $row) { ?>
                    <tr>
                        <td><?php echo (int) $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['point_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['zone_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['location_note']); ?></td>
                        <td>
                            <form action="manage_pickup_points.php" method="POST" style="display: inline-flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <input type="hidden" name="action" value="update_point_location">
                                <input type="hidden" name="pickup_point_id" value="<?php echo (int) $row['id']; ?>">
                                <input type="text" name="location_note" value="<?php echo htmlspecialchars($row['location_note']); ?>" style="width: 220px; margin-bottom: 0;" required>
                                <button type="submit">Save</button>
                            </form>
                        </td>
                        <td>
                            <form action="manage_pickup_points.php" method="POST" onsubmit="return confirm('Remove this pickup point from active locations?');">
                                <input type="hidden" name="action" value="remove_point">
                                <input type="hidden" name="pickup_point_id" value="<?php echo (int) $row['id']; ?>">
                                <button type="submit" class="btn-danger">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            </section>
        </div>
    </main>
</body>

</html>