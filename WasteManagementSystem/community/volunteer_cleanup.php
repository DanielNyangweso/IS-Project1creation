<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/report_workflow.php");

requireRole('community_member');
ensureReportWorkflowSchema($conn);
expireVolunteerWindows($conn);

$userId = (int) $_SESSION['user_id'];
$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reportId = (int) ($_POST['report_id'] ?? 0);

    if ($action === 'apply' && $reportId > 0) {
        [$ok, $message] = applyToCleanup($conn, $reportId, $userId);
        $feedback = $message;
        $feedbackType = $ok ? 'approved' : 'rejected';
    } elseif ($action === 'submit_completion' && $reportId > 0) {
        $note = trim($_POST['completion_note'] ?? '');

        if ($note === '') {
            $feedback = 'Completion note is required.';
            $feedbackType = 'rejected';
        } elseif (!isset($_FILES['after_image']) || $_FILES['after_image']['error'] !== UPLOAD_ERR_OK) {
            $feedback = 'Please upload an after-cleanup image.';
            $feedbackType = 'rejected';
        } else {
            $reportResult = mysqli_query(
                $conn,
                "SELECT assigned_user_id, status FROM reports WHERE report_id='$reportId' LIMIT 1"
            );

            if (!$reportResult || mysqli_num_rows($reportResult) !== 1) {
                $feedback = 'Invalid report selected.';
                $feedbackType = 'rejected';
            } else {
                $report = mysqli_fetch_assoc($reportResult);
                $assignedUser = (int) ($report['assigned_user_id'] ?? 0);

                if ($assignedUser !== $userId || $report['status'] !== 'In Progress') {
                    $feedback = 'You are not assigned to complete this cleanup.';
                    $feedbackType = 'rejected';
                } else {
                    $afterImage = basename($_FILES['after_image']['name']);
                    $tempName = $_FILES['after_image']['tmp_name'];
                    $targetPath = "../uploads/" . $afterImage;

                    if (!move_uploaded_file($tempName, $targetPath)) {
                        $feedback = 'Could not save completion image.';
                        $feedbackType = 'rejected';
                    } else {
                        $escapedImage = mysqli_real_escape_string($conn, $afterImage);
                        $escapedNote = mysqli_real_escape_string($conn, $note);

                        $sql = "UPDATE reports
                        SET status='Completed Awaiting Verification',
                            cleanup_completed_at=NOW(),
                            after_image='$escapedImage',
                            verification_note='$escapedNote'
                        WHERE report_id='$reportId'";

                        if (mysqli_query($conn, $sql)) {
                            $feedback = 'Cleanup completion submitted and awaiting officer verification.';
                        } else {
                            $feedback = 'Unable to submit cleanup completion.';
                            $feedbackType = 'rejected';
                        }
                    }
                }
            }
        }
    }
}

$openReports = mysqli_query(
    $conn,
    "SELECT r.*, 
    (SELECT COUNT(*) FROM cleanup_applications ca WHERE ca.report_id = r.report_id) AS application_count,
    (SELECT COUNT(*) FROM cleanup_applications ca2 WHERE ca2.report_id = r.report_id AND ca2.user_id = '$userId') AS applied_by_me
    FROM reports r
    WHERE r.status='Open for Volunteers'
    ORDER BY r.volunteer_open_until ASC"
);

$assignedReports = mysqli_query(
    $conn,
    "SELECT * FROM reports
    WHERE assigned_user_id='$userId' AND (status='In Progress' OR status='Completed Awaiting Verification' OR status='Closed')
    ORDER BY report_id DESC"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Volunteer Cleanup Cases</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Volunteer Cleanup Cases</h2>
            <p class="small-muted">Apply for low-risk cleanup tasks during the active participation window.</p>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <h3>Open for Volunteers</h3>
            <table>
                <tr>
                    <th>Report ID</th>
                    <th>Location</th>
                    <th>Description</th>
                    <th>Risk</th>
                    <th>Apply Until</th>
                    <th>Applications</th>
                    <th>Action</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($openReports)) { ?>
                    <tr>
                        <td><?php echo $row['report_id']; ?></td>
                        <td><?php echo htmlspecialchars($row['location']); ?></td>
                        <td><?php echo htmlspecialchars($row['description']); ?></td>
                        <td><span class="badge pending"><?php echo htmlspecialchars($row['risk_level']); ?></span></td>
                        <td><?php echo htmlspecialchars($row['volunteer_open_until']); ?></td>
                        <td><?php echo (int) $row['application_count']; ?></td>
                        <td>
                            <?php if ((int) $row['applied_by_me'] > 0) { ?>
                                <span class="badge approved">Applied</span>
                            <?php } else { ?>
                                <form action="volunteer_cleanup.php" method="POST">
                                    <input type="hidden" name="action" value="apply">
                                    <input type="hidden" name="report_id" value="<?php echo $row['report_id']; ?>">
                                    <button type="submit">Apply</button>
                                </form>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            <h3>My Assigned Cleanup Tasks</h3>
            <table>
                <tr>
                    <th>Report ID</th>
                    <th>Location</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($assignedReports)) { ?>
                    <tr>
                        <td><?php echo $row['report_id']; ?></td>
                        <td><?php echo htmlspecialchars($row['location']); ?></td>
                        <td>
                            <span class="badge pending"><?php echo htmlspecialchars($row['status']); ?></span>
                        </td>
                        <td>
                            <?php if ($row['status'] === 'In Progress') { ?>
                                <form action="volunteer_cleanup.php" method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="submit_completion">
                                    <input type="hidden" name="report_id" value="<?php echo $row['report_id']; ?>">
                                    <label for="after_image_<?php echo $row['report_id']; ?>">After-Cleanup Image</label>
                                    <input id="after_image_<?php echo $row['report_id']; ?>" type="file" name="after_image"
                                        required>
                                    <label for="completion_note_<?php echo $row['report_id']; ?>">Completion Note</label>
                                    <textarea id="completion_note_<?php echo $row['report_id']; ?>" name="completion_note"
                                        required></textarea>
                                    <button type="submit">Submit Completion</button>
                                </form>
                            <?php } else { ?>
                                <span class="small-muted">No action required</span>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            <div class="inline-actions">
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn" href="my_reports.php">View My Reports</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>