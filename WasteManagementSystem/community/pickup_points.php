<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/pickup_points.php");
include("../config/communication.php");

requireRole('community_member');
ensurePickupPointTables($conn);
ensureCommunicationTables($conn);

$points = mysqli_query(
    $conn,
    "SELECT * FROM pickup_points WHERE is_active='1' ORDER BY zone_name ASC, point_name ASC"
);

$pickupPointRows = [];
if ($points) {
    while ($row = mysqli_fetch_assoc($points)) {
        $pickupPointRows[] = $row;
    }
}

$divisionOrder = ['Kibera North', 'Kibera Central', 'Kibera South'];
$divisionToPoint = [];
foreach ($pickupPointRows as $row) {
    $divisionToPoint[$row['zone_name']] = $row;
}

?>

<!DOCTYPE html>
<html>

<head>
    <title>Pickup Points Guide</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="dashboard.php">Community Home</a>
                    <a class="btn" href="submit_report.php">Submit Report</a>
                    <a class="btn" href="my_reports.php">My Reports</a>
                    <a class="btn" href="pickup_points.php">Pickup Points</a>
                    <a class="btn" href="../notifications.php">Notifications</a>
                    <a class="btn btn-danger" href="../logout.php">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Pickup Points Guide</h2>
                <p class="small-muted">Kibera is divided into three operational divisions (North, Central, South), each with a designated pickup point.</p>

            <h3>Kibera Division Map</h3>
            <div class="kibera-map" aria-label="Kibera divisions and pickup points">
                <?php foreach ($divisionOrder as $division) {
                    $point = $divisionToPoint[$division] ?? null;
                    ?>
                    <article class="kibera-division-card">
                        <h4><?php echo htmlspecialchars($division); ?></h4>
                        <p class="small-muted"><?php echo htmlspecialchars($point['point_name'] ?? 'Pickup point unavailable'); ?></p>
                        <p><?php echo htmlspecialchars($point['location_note'] ?? 'No location details available yet.'); ?></p>
                    </article>
                <?php } ?>
            </div>

            <table>
                <tr>
                    <th>Pickup Point</th>
                    <th>Zone</th>
                    <th>Location</th>
                </tr>
                <?php foreach ($pickupPointRows as $point) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($point['point_name']); ?></td>
                        <td><?php echo htmlspecialchars($point['zone_name']); ?></td>
                        <td><?php echo htmlspecialchars($point['location_note']); ?></td>
                    </tr>
                <?php } ?>
            </table>

            </section>
        </div>
    </main>
</body>

</html>