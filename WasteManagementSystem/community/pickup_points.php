<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/pickup_points.php");

requireRole('community_member');
ensurePickupPointTables($conn);

$points = mysqli_query(
    $conn,
    "SELECT * FROM pickup_points WHERE is_active='1' ORDER BY zone_name ASC, point_name ASC"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Pickup Points and Sorting Guide</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Pickup Points and Sorting Guide</h2>
            <p class="small-muted">Use your nearest pickup point in the selected area and sort waste correctly before
                handover.</p>

            <table>
                <tr>
                    <th>Pickup Point</th>
                    <th>Zone</th>
                    <th>Location</th>
                    <th>Sorting Categories</th>
                </tr>
                <?php while ($point = mysqli_fetch_assoc($points)) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($point['point_name']); ?></td>
                        <td><?php echo htmlspecialchars($point['zone_name']); ?></td>
                        <td><?php echo htmlspecialchars($point['location_note']); ?></td>
                        <td><?php echo htmlspecialchars($point['sorting_rules']); ?></td>
                    </tr>
                <?php } ?>
            </table>

            <div class="inline-actions">
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn" href="cleanup_events.php">Cleanup Events and Notifications</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>