<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/report_workflow.php");
include("../config/communication.php");

requireRole('garbage_collector');
ensureReportWorkflowSchema($conn);
ensureCommunicationTables($conn);

$collectorId = (int) $_SESSION['user_id'];
$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reportId = (int) ($_POST['report_id'] ?? 0);

    if ($reportId <= 0) {
        $feedback = 'Invalid report selected.';
        $feedbackType = 'rejected';
    } elseif ($action === 'submit_collection') {
        $collectionNote = trim($_POST['collection_note'] ?? '');

        if ($collectionNote === '') {
            $feedback = 'Collection note is required.';
            $feedbackType = 'rejected';
        } else {
            $checkResult = mysqli_query(
                $conn,
                "SELECT report_id, status FROM reports
                WHERE report_id='$reportId' AND collector_user_id='$collectorId'
                LIMIT 1"
            );

            if (!$checkResult || mysqli_num_rows($checkResult) !== 1) {
                $feedback = 'This report is not assigned to you.';
                $feedbackType = 'rejected';
            } else {
                $report = mysqli_fetch_assoc($checkResult);
                if ($report['status'] !== 'Collector Assigned') {
                    $feedback = 'Collection report can only be submitted when status is Collector Assigned.';
                    $feedbackType = 'rejected';
                } else {
                    $escapedNote = mysqli_real_escape_string($conn, $collectionNote);
                    $updateSql = "UPDATE reports
                    SET status='Collected Awaiting Delivery',
                        collection_completed_at=NOW(),
                        collection_note='$escapedNote'
                    WHERE report_id='$reportId'";

                    if (mysqli_query($conn, $updateSql)) {
                        createRoleNotification(
                            $conn,
                            'Collection Report Submitted',
                            "Collector user #$collectorId submitted a collection report for case #$reportId.",
                            $collectorId,
                            'environmental_officer',
                            'waste_report',
                            $reportId
                        );
                        createRoleNotification(
                            $conn,
                            'Collection Report Submitted',
                            "Collector user #$collectorId submitted a collection report for case #$reportId.",
                            $collectorId,
                            'admin',
                            'waste_report',
                            $reportId
                        );
                        $feedback = 'Collection report submitted to the environmental officer.';
                    } else {
                        $feedback = 'Unable to submit collection report.';
                        $feedbackType = 'rejected';
                    }
                }
            }
        }
    } elseif ($action === 'submit_delivery') {
        $deliveryNote = trim($_POST['delivery_note'] ?? '');

        if ($deliveryNote === '') {
            $feedback = 'Delivery note is required.';
            $feedbackType = 'rejected';
        } elseif (!isset($_FILES['delivery_proof']) || $_FILES['delivery_proof']['error'] !== UPLOAD_ERR_OK) {
            $feedback = 'Please upload delivery proof.';
            $feedbackType = 'rejected';
        } else {
            $checkResult = mysqli_query(
                $conn,
                "SELECT report_id, status FROM reports
                WHERE report_id='$reportId' AND collector_user_id='$collectorId'
                LIMIT 1"
            );

            if (!$checkResult || mysqli_num_rows($checkResult) !== 1) {
                $feedback = 'This report is not assigned to you.';
                $feedbackType = 'rejected';
            } else {
                $report = mysqli_fetch_assoc($checkResult);
                if ($report['status'] !== 'Collected Awaiting Delivery') {
                    $feedback = 'Delivery report can only be submitted after collection is logged.';
                    $feedbackType = 'rejected';
                } else {
                    $deliveryProof = basename($_FILES['delivery_proof']['name']);
                    $tempName = $_FILES['delivery_proof']['tmp_name'];
                    $targetPath = "../uploads/" . $deliveryProof;

                    if (!move_uploaded_file($tempName, $targetPath)) {
                        $feedback = 'Could not save delivery proof image.';
                        $feedbackType = 'rejected';
                    } else {
                        $escapedProof = mysqli_real_escape_string($conn, $deliveryProof);
                        $escapedNote = mysqli_real_escape_string($conn, $deliveryNote);
                        $updateSql = "UPDATE reports
                        SET status='Delivery Reported',
                            delivered_at=NOW(),
                            delivery_note='$escapedNote',
                            delivery_proof='$escapedProof',
                            cleanup_completed_at=NOW(),
                            after_image='$escapedProof'
                        WHERE report_id='$reportId'";

                        if (mysqli_query($conn, $updateSql)) {
                            createRoleNotification(
                                $conn,
                                'Delivery to Dumpsite Reported',
                                "Collector user #$collectorId reported dumpsite delivery for case #$reportId.",
                                $collectorId,
                                'environmental_officer',
                                'waste_report',
                                $reportId
                            );
                            createRoleNotification(
                                $conn,
                                'Delivery to Dumpsite Reported',
                                "Collector user #$collectorId reported dumpsite delivery for case #$reportId.",
                                $collectorId,
                                'admin',
                                'waste_report',
                                $reportId
                            );
                            $feedback = 'Delivery report submitted to the environmental officer for verification.';
                        } else {
                            $feedback = 'Unable to submit delivery report.';
                            $feedbackType = 'rejected';
                        }
                    }
                }
            }
        }
    }
}

$assignedReports = mysqli_query(
    $conn,
    "SELECT r.*, reporter.fullname AS reporter_name
    FROM reports r
    LEFT JOIN users reporter ON reporter.id = r.user_id
    WHERE r.collector_user_id='$collectorId'
    AND (r.status='Collector Assigned' OR r.status='Collected Awaiting Delivery' OR r.status='Delivery Reported' OR r.status='Closed')
    ORDER BY r.report_id DESC"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Area Collection Reports</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Area Collection Reports</h2>
            <p class="small-muted">Submit collection completion and dumpsite delivery evidence for assigned community reports.</p>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <table>
                <tr>
                    <th>Report ID</th>
                    <th>Reporter</th>
                    <th>Location</th>
                    <th>Risk</th>
                    <th>Status</th>
                    <th>Collection Stage</th>
                    <th>Delivery Stage</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($assignedReports)) { ?>
                    <tr>
                        <td><?php echo (int) $row['report_id']; ?></td>
                        <td><?php echo htmlspecialchars($row['reporter_name'] ?? 'Unknown'); ?></td>
                        <td><?php echo htmlspecialchars($row['location']); ?></td>
                        <td><?php echo htmlspecialchars($row['risk_level'] ?? 'Low'); ?></td>
                        <td><span class="badge pending"><?php echo htmlspecialchars($row['status']); ?></span></td>
                        <td>
                            <?php if ($row['status'] === 'Collector Assigned') { ?>
                                <form action="report_collections.php" method="POST">
                                    <input type="hidden" name="action" value="submit_collection">
                                    <input type="hidden" name="report_id" value="<?php echo (int) $row['report_id']; ?>">
                                    <label for="collection_note_<?php echo (int) $row['report_id']; ?>">Collection Note</label>
                                    <textarea id="collection_note_<?php echo (int) $row['report_id']; ?>" name="collection_note" required></textarea>
                                    <button type="submit">Submit Collection Report</button>
                                </form>
                            <?php } else { ?>
                                <span class="small-muted"><?php echo htmlspecialchars($row['collection_note'] ?? 'Already submitted'); ?></span>
                            <?php } ?>
                        </td>
                        <td>
                            <?php if ($row['status'] === 'Collected Awaiting Delivery') { ?>
                                <form action="report_collections.php" method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="submit_delivery">
                                    <input type="hidden" name="report_id" value="<?php echo (int) $row['report_id']; ?>">
                                    <label for="delivery_proof_<?php echo (int) $row['report_id']; ?>">Delivery Proof Image</label>
                                    <input id="delivery_proof_<?php echo (int) $row['report_id']; ?>" type="file" name="delivery_proof" required>
                                    <label for="delivery_note_<?php echo (int) $row['report_id']; ?>">Delivery Note</label>
                                    <textarea id="delivery_note_<?php echo (int) $row['report_id']; ?>" name="delivery_note" required></textarea>
                                    <button type="submit">Submit Delivery Report</button>
                                </form>
                            <?php } else { ?>
                                <span class="small-muted"><?php echo htmlspecialchars($row['delivery_note'] ?? 'No action required'); ?></span>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            <div class="inline-actions">
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn" href="../notifications.php">Notifications</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>
