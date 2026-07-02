<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/report_workflow.php");

requireRole('admin');
ensureReportWorkflowSchema($conn);
expireVolunteerWindows($conn);

$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reportId = (int) ($_POST['report_id'] ?? 0);

    if ($reportId <= 0) {
        $feedback = 'Invalid report selected.';
        $feedbackType = 'rejected';
    } elseif ($action === 'update_status') {
        $newStatus = $_POST['status'] ?? '';
        $allowedStatuses = [
            'Pending',
            'Officer Assigned',
            'Collector Assigned',
            'Collected Awaiting Delivery',
            'Delivery Reported',
            'Closed',
            'Rejected'
        ];

        if (!in_array($newStatus, $allowedStatuses, true)) {
            $feedback = 'Invalid status selected.';
            $feedbackType = 'rejected';
        } else {
            $escapedStatus = mysqli_real_escape_string($conn, $newStatus);
            $updateSql = "UPDATE reports SET status='$escapedStatus' WHERE report_id='$reportId'";

            if (mysqli_query($conn, $updateSql)) {
                $feedback = 'Report status updated successfully.';
            } else {
                $feedback = 'Unable to update report status.';
                $feedbackType = 'rejected';
            }
        }
    } elseif ($action === 'delete_report') {
        $deleteSql = "DELETE FROM reports WHERE report_id='$reportId'";

        if (mysqli_query($conn, $deleteSql)) {
            $feedback = 'Report deleted successfully.';
        } else {
            $feedback = 'Unable to delete report.';
            $feedbackType = 'rejected';
        }
    }
}

$result = mysqli_query(
    $conn,
    "SELECT * FROM reports"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>All Waste Reports</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>All Waste Reports</h2>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <table>
                <tr>
                    <th>ID</th>
                    <th>User ID</th>
                    <th>Location</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th>Actions</th>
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
                            <?php echo $row['user_id']; ?>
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
                            <form action="view_reports.php" method="POST"
                                style="display: inline-flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="report_id" value="<?php echo $row['report_id']; ?>">
                                <select name="status" style="width: auto; margin-bottom: 0; min-width: 150px;">
                                    <option value="Pending" <?php echo $row['status'] === 'Pending' ? 'selected' : ''; ?>>
                                        Pending</option>
                                    <option value="Officer Assigned" <?php echo $row['status'] === 'Officer Assigned' ? 'selected' : ''; ?>>Officer Assigned</option>
                                    <option value="Collector Assigned" <?php echo $row['status'] === 'Collector Assigned' ? 'selected' : ''; ?>>Collector Assigned</option>
                                    <option value="Collected Awaiting Delivery" <?php echo $row['status'] === 'Collected Awaiting Delivery' ? 'selected' : ''; ?>>Collected Awaiting Delivery</option>
                                    <option value="Delivery Reported" <?php echo $row['status'] === 'Delivery Reported' ? 'selected' : ''; ?>>Delivery Reported</option>
                                    <option value="Closed" <?php echo $row['status'] === 'Closed' ? 'selected' : ''; ?>>Closed
                                    </option>
                                    <option value="Rejected" <?php echo $row['status'] === 'Rejected' ? 'selected' : ''; ?>>
                                        Rejected</option>
                                </select>
                                <button type="submit">Save Status</button>
                            </form>

                            <form action="view_reports.php" method="POST" style="display: inline-flex; margin-top: 8px;"
                                onsubmit="return confirm('Delete this report? This action cannot be undone.');">
                                <input type="hidden" name="action" value="delete_report">
                                <input type="hidden" name="report_id" value="<?php echo $row['report_id']; ?>">
                                <button type="submit" class="btn-danger">Delete Report</button>
                            </form>
                        </td>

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