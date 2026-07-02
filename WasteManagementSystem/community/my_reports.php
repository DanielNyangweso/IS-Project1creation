<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/report_workflow.php");

requireRole('community_member');
ensureReportWorkflowSchema($conn);
expireVolunteerWindows($conn);

$user_id = $_SESSION['user_id'];

$sql = "SELECT r.*, c.fullname AS collector_name
FROM reports r
LEFT JOIN users c ON c.id = r.collector_user_id
WHERE r.user_id='$user_id'
ORDER BY r.report_id DESC";

$result = mysqli_query($conn, $sql);

?>

<!DOCTYPE html>
<html>

<head>
    <title>My Reports</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>My Reports</h2>

            <table>
                <tr>
                    <th>ID</th>
                    <th>Image</th>
                    <th>Location</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th>Risk</th>
                    <th>Collector</th>
                    <th>Collection Time</th>
                    <th>Delivery Time</th>
                    <th>Officer Note</th>
                </tr>

                <?php

                while ($row = mysqli_fetch_assoc($result)) {

                    $statusClass = 'pending';
                    if ($row['status'] === 'Rejected') {
                        $statusClass = 'rejected';
                    } elseif ($row['status'] === 'Closed') {
                        $statusClass = 'approved';
                    }

                    ?>

                    <tr>

                        <td>
                            <?php echo $row['report_id']; ?>
                        </td>

                        <td>
                            <?php echo $row['image']; ?>
                        </td>

                        <td>
                            <?php echo $row['location']; ?>
                        </td>

                        <td>
                            <?php echo $row['description']; ?>
                        </td>

                        <td>
                            <span class="badge <?php echo $statusClass; ?>"><?php echo $row['status']; ?></span>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($row['risk_level'] ?? 'Unrated'); ?>
                        </td>

                        <td><?php echo htmlspecialchars($row['collector_name'] ?? 'Not assigned yet'); ?></td>

                        <td><?php echo htmlspecialchars($row['collection_completed_at'] ?? 'Pending'); ?></td>

                        <td><?php echo htmlspecialchars($row['delivered_at'] ?? 'Pending'); ?></td>

                        <td><?php echo htmlspecialchars($row['verification_note'] ?? 'Pending'); ?></td>

                    </tr>

                    <?php

                }

                ?>

            </table>

            <div class="inline-actions">
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>