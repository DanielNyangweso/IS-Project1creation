<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/report_workflow.php");
include("../config/communication.php");

requireRole('environmental_officer');
ensureReportWorkflowSchema($conn);
ensureCommunicationTables($conn);

$feedback = '';
$feedbackType = 'approved';
$officerId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reportId = (int) ($_POST['report_id'] ?? 0);

    if ($reportId <= 0) {
        $feedback = 'Invalid report selected.';
        $feedbackType = 'rejected';
    } elseif ($action === 'route_report') {
        $riskLevel = normalizeRiskLevel($_POST['risk_level'] ?? 'Low');
        $reportResult = mysqli_query(
            $conn,
            "SELECT report_id, user_id, location
            FROM reports
            WHERE report_id='$reportId'
            LIMIT 1"
        );

        if (!$reportResult || mysqli_num_rows($reportResult) !== 1) {
            $feedback = 'Invalid report selected.';
            $feedbackType = 'rejected';
        } else {
            $report = mysqli_fetch_assoc($reportResult);
            $reporterId = (int) $report['user_id'];
            $location = $report['location'];

            $sql = "UPDATE reports
            SET risk_level='$riskLevel',
                route_mode='officer_assigned',
                status='Officer Assigned',
                volunteer_open_until=NULL,
                assigned_user_id=NULL,
                collector_user_id=NULL,
                collection_completed_at=NULL,
                delivered_at=NULL,
                collection_note=NULL,
                delivery_note=NULL,
                delivery_proof=NULL
            WHERE report_id='$reportId'";

            if (mysqli_query($conn, $sql)) {
                $riskNotice = "Your waste report #$reportId at $location has been reviewed. Risk level: $riskLevel.";

                if ($riskLevel === 'Low' || $riskLevel === 'Medium') {
                    $riskNotice .= ' The team may prioritize urgent high-risk locations first, but your report is now tracked for follow-up.';
                } else {
                    $riskNotice .= ' This case is high priority and will be assigned immediately.';
                }

                createUserNotification(
                    $conn,
                    'Report Reviewed by Officer',
                    $riskNotice,
                    $officerId,
                    $reporterId,
                    'waste_report',
                    $reportId
                );

                $feedback = 'Risk level saved and reporter notified.';
            } else {
                $feedback = 'Unable to route report.';
                $feedbackType = 'rejected';
            }
        }
    } elseif ($action === 'assign_collector') {
        $collectorId = (int) ($_POST['collector_user_id'] ?? 0);

        if ($collectorId <= 0) {
            $feedback = 'Please select a garbage collector.';
            $feedbackType = 'rejected';
        } else {
            $collectorResult = mysqli_query(
                $conn,
                "SELECT id, fullname FROM users
                WHERE id='$collectorId' AND role='garbage_collector'
                LIMIT 1"
            );

            $reportResult = mysqli_query(
                $conn,
                "SELECT report_id, user_id, location, risk_level
                FROM reports
                WHERE report_id='$reportId'
                LIMIT 1"
            );

            if (!$collectorResult || mysqli_num_rows($collectorResult) !== 1 || !$reportResult || mysqli_num_rows($reportResult) !== 1) {
                $feedback = 'Invalid collector or report selected.';
                $feedbackType = 'rejected';
            } else {
                $collector = mysqli_fetch_assoc($collectorResult);
                $report = mysqli_fetch_assoc($reportResult);
                $reporterId = (int) $report['user_id'];
                $collectorName = $collector['fullname'];
                $location = $report['location'];
                $riskLevel = $report['risk_level'];

                $sql = "UPDATE reports
                SET status='Collector Assigned',
                    route_mode='officer_assigned',
                    assigned_user_id='$collectorId',
                    collector_user_id='$collectorId'
                WHERE report_id='$reportId'";

                if (mysqli_query($conn, $sql)) {
                    createUserNotification(
                        $conn,
                        'New Waste Collection Assignment',
                        "You have been assigned report #$reportId at $location (risk: $riskLevel). Submit collection and delivery reports after cleanup.",
                        $officerId,
                        $collectorId,
                        'waste_report',
                        $reportId
                    );

                    createUserNotification(
                        $conn,
                        'Collector Assigned to Your Report',
                        "Report #$reportId has been assigned to collector $collectorName. You can monitor status updates in My Reports.",
                        $officerId,
                        $reporterId,
                        'waste_report',
                        $reportId
                    );

                    createRoleNotification(
                        $conn,
                        'Collector Assignment Update',
                        "Officer assigned collector $collectorName to report #$reportId.",
                        $officerId,
                        'admin',
                        'waste_report',
                        $reportId
                    );

                    $feedback = 'Collector assigned and notifications sent.';
                } else {
                    $feedback = 'Could not assign collector.';
                    $feedbackType = 'rejected';
                }
            }
        }
    } elseif ($action === 'verify_completion') {
        $verificationNote = trim($_POST['verification_note'] ?? 'Cleanup verified by officer.');
        $escapedNote = mysqli_real_escape_string($conn, $verificationNote);

        $reportResult = mysqli_query(
            $conn,
            "SELECT report_id, user_id, collector_user_id, risk_level, status
            FROM reports
            WHERE report_id='$reportId'
            LIMIT 1"
        );

        if (!$reportResult || mysqli_num_rows($reportResult) !== 1) {
            $feedback = 'Invalid report selected.';
            $feedbackType = 'rejected';
        } else {
            $report = mysqli_fetch_assoc($reportResult);
            $reporterId = (int) $report['user_id'];
            $collectorId = (int) ($report['collector_user_id'] ?? 0);
            $riskLevel = (string) ($report['risk_level'] ?? 'Low');

            if ($report['status'] !== 'Delivery Reported' && $report['status'] !== 'Completed Awaiting Verification') {
                $feedback = 'This report is not yet ready for final verification.';
                $feedbackType = 'rejected';
            } else {
                $sql = "UPDATE reports
                SET status='Closed', cleanup_verified_at=NOW(), verification_note='$escapedNote'
                WHERE report_id='$reportId'";

                if (mysqli_query($conn, $sql)) {
                    $rewardResult = awardReportRewards($conn, $reportId, $officerId);
                    $reporterPoints = getReporterRiskPoints($riskLevel);

                    if (!$rewardResult) {
                        $feedback = 'Cleanup verified, but point reward logging failed.';
                        $feedbackType = 'pending';
                    } else {
                        $collectorNotice = '';
                        if ($collectorId > 0) {
                            createUserNotification(
                                $conn,
                                'Cleanup and Delivery Verified',
                                "Your work on report #$reportId has been verified by the officer.",
                                $officerId,
                                $collectorId,
                                'waste_report',
                                $reportId
                            );
                            $collectorNotice = ' The assigned collector has also been credited.';
                        }

                        createUserNotification(
                            $conn,
                            'Cleanup Successful - Points Awarded',
                            "Report #$reportId has been successfully closed. You earned $reporterPoints points based on $riskLevel risk.$collectorNotice",
                            $officerId,
                            $reporterId,
                            'waste_report',
                            $reportId
                        );

                        $feedback = 'Cleanup verified, reporter notified, and rewards distributed.';
                    }
                } else {
                    $feedback = 'Unable to verify cleanup.';
                    $feedbackType = 'rejected';
                }
            }
        }
    } elseif ($action === 'reject_report') {
        $reportResult = mysqli_query(
            $conn,
            "SELECT user_id FROM reports WHERE report_id='$reportId' LIMIT 1"
        );

        if (mysqli_query($conn, "UPDATE reports SET status='Rejected' WHERE report_id='$reportId'")) {
            if ($reportResult && mysqli_num_rows($reportResult) === 1) {
                $report = mysqli_fetch_assoc($reportResult);
                createUserNotification(
                    $conn,
                    'Waste Report Decision',
                    "Report #$reportId was reviewed and cannot be acted on currently. You may submit another report if conditions worsen.",
                    $officerId,
                    (int) $report['user_id'],
                    'waste_report',
                    $reportId
                );
            }

            $feedback = 'Report rejected and reporter notified.';
        } else {
            $feedback = 'Unable to reject report.';
            $feedbackType = 'rejected';
        }
    }
}

$pendingResult = mysqli_query(
    $conn,
    "SELECT r.*, u.fullname AS reporter_name
    FROM reports r
    INNER JOIN users u ON u.id = r.user_id
    WHERE status='Pending'
    ORDER BY report_id DESC"
);

$collectorsResult = mysqli_query(
    $conn,
    "SELECT id, fullname FROM users WHERE role='garbage_collector' ORDER BY fullname ASC"
);

$inProgressResult = mysqli_query(
    $conn,
    "SELECT r.*, reporter.fullname AS reporter_name, collector.fullname AS collector_name
    FROM reports r
    LEFT JOIN users reporter ON reporter.id = r.user_id
    LEFT JOIN users collector ON collector.id = r.collector_user_id
    WHERE r.status='Officer Assigned' OR r.status='Collector Assigned' OR r.status='Collected Awaiting Delivery'
    ORDER BY r.report_id DESC"
);

$awaitingVerificationResult = mysqli_query(
    $conn,
    "SELECT r.*, reporter.fullname AS reporter_name, collector.fullname AS collector_name
    FROM reports r
    LEFT JOIN users reporter ON reporter.id = r.user_id
    LEFT JOIN users collector ON collector.id = r.collector_user_id
    WHERE r.status='Delivery Reported' OR r.status='Completed Awaiting Verification'
    ORDER BY r.delivered_at DESC, r.cleanup_completed_at DESC"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Verify and Manage Collection Reports</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Verify and Manage Collection Reports</h2>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <h3>Pending Review</h3>

            <table>
                <tr>
                    <th>ID</th>
                    <th>Reporter</th>
                    <th>Image</th>
                    <th>Location</th>
                    <th>Description</th>
                    <th>Risk Routing</th>
                </tr>

                <?php

                while ($row = mysqli_fetch_assoc($pendingResult)) {

                    ?>

                    <tr>

                        <td>
                            <?php echo $row['report_id']; ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($row['reporter_name']); ?>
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
                            <form action="verify_reports.php" method="POST">
                                <input type="hidden" name="action" value="route_report">
                                <input type="hidden" name="report_id" value="<?php echo $row['report_id']; ?>">
                                <label for="risk_level_<?php echo $row['report_id']; ?>">Risk Level</label>
                                <select id="risk_level_<?php echo $row['report_id']; ?>" name="risk_level" required>
                                    <option value="Low">Low</option>
                                    <option value="Medium">Medium</option>
                                    <option value="High">High</option>
                                </select>
                                <div class="inline-actions">
                                    <button type="submit">Save Risk and Notify Reporter</button>
                                </div>
                            </form>
                            <form action="verify_reports.php" method="POST" style="margin-top: 8px;"
                                onsubmit="return confirm('Reject this report?');">
                                <input type="hidden" name="action" value="reject_report">
                                <input type="hidden" name="report_id" value="<?php echo $row['report_id']; ?>">
                                <button type="submit" class="btn-danger">Reject</button>
                            </form>
                        </td>

                    </tr>

                    <?php
                }
                ?>

            </table>

            <h3>Officer Review and Collector Assignment</h3>
            <table>
                <tr>
                    <th>ID</th>
                    <th>Reporter</th>
                    <th>Location</th>
                    <th>Risk</th>
                    <th>Status</th>
                    <th>Current Collector</th>
                    <th>Action</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($inProgressResult)) { ?>
                    <?php $reportId = (int) $row['report_id']; ?>
                    <tr>
                        <td><?php echo $row['report_id']; ?></td>
                        <td><?php echo htmlspecialchars($row['reporter_name'] ?? 'Unknown'); ?></td>
                        <td><?php echo htmlspecialchars($row['location']); ?></td>
                        <td><span class="badge pending"><?php echo htmlspecialchars($row['risk_level'] ?? 'Low'); ?></span></td>
                        <td><span class="badge pending"><?php echo htmlspecialchars($row['status']); ?></span></td>
                        <td><?php echo htmlspecialchars($row['collector_name'] ?? 'Not Assigned'); ?></td>
                        <td>
                            <form action="verify_reports.php" method="POST" style="display: inline-flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <input type="hidden" name="action" value="assign_collector">
                                <input type="hidden" name="report_id" value="<?php echo $reportId; ?>">
                                <select name="collector_user_id" style="width: auto; margin-bottom: 0; min-width: 180px;" required>
                                    <option value="">Select Collector</option>
                                    <?php if ($collectorsResult) { mysqli_data_seek($collectorsResult, 0); } ?>
                                    <?php while ($collector = $collectorsResult ? mysqli_fetch_assoc($collectorsResult) : null) { ?>
                                        <option value="<?php echo (int) $collector['id']; ?>">
                                            <?php echo htmlspecialchars($collector['fullname']); ?>
                                        </option>
                                    <?php } ?>
                                </select>
                                <button type="submit">Assign / Reassign Collector</button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            <h3>Delivery Reports Awaiting Final Verification</h3>
            <table>
                <tr>
                    <th>ID</th>
                    <th>Reporter</th>
                    <th>Location</th>
                    <th>Collector</th>
                    <th>Status</th>
                    <th>Collection Note</th>
                    <th>Delivery Proof</th>
                    <th>Verify</th>
                </tr>
                <?php while ($row = mysqli_fetch_assoc($awaitingVerificationResult)) { ?>
                    <tr>
                        <td><?php echo $row['report_id']; ?></td>
                        <td><?php echo htmlspecialchars($row['reporter_name'] ?? 'Unknown'); ?></td>
                        <td><?php echo htmlspecialchars($row['location']); ?></td>
                        <td><?php echo htmlspecialchars($row['collector_name'] ?? 'Not Assigned'); ?></td>
                        <td><span class="badge pending"><?php echo htmlspecialchars($row['status']); ?></span></td>
                        <td><?php echo htmlspecialchars($row['collection_note'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($row['delivery_proof'] ?? $row['after_image'] ?? 'Not provided'); ?></td>
                        <td>
                            <form action="verify_reports.php" method="POST">
                                <input type="hidden" name="action" value="verify_completion">
                                <input type="hidden" name="report_id" value="<?php echo $row['report_id']; ?>">
                                <textarea name="verification_note"
                                    required>Cleanup and delivery verified by officer.</textarea>
                                <button type="submit">Verify Delivery and Close</button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
            </table>

            <div class="inline-actions">
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>