<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/report_workflow.php");
include("../config/communication.php");
include("../config/pickup_points.php");

requireRole('garbage_collector');
ensureReportWorkflowSchema($conn);
ensureCommunicationTables($conn);
ensurePickupPointTables($conn);

$collectorId = (int) $_SESSION['user_id'];
backfillCollectorPickupTasksFromReports($conn, $collectorId);
$feedback = '';
$feedbackType = 'approved';

$viewMode = $_GET['view_mode'] ?? 'all';
$dailyDate = $_GET['daily_date'] ?? date('Y-m-d');
$weeklyWeek = $_GET['weekly_week'] ?? date('o-\WW');
$monthlyMonth = $_GET['monthly_month'] ?? date('Y-m');
$yearlyYear = (int) ($_GET['yearly_year'] ?? date('Y'));
$downloadMonthly = isset($_GET['download_monthly']) && $_GET['download_monthly'] === '1';

$allowedModes = ['all', 'daily', 'weekly', 'monthly', 'yearly'];
if (!in_array($viewMode, $allowedModes, true)) {
    $viewMode = 'all';
}

$unreadNotifications = getUnreadNotificationCount($conn, $collectorId, 'garbage_collector');

$whereParts = [
    "(r.collector_user_id='$collectorId' OR (r.collector_user_id IS NULL AND r.assigned_user_id='$collectorId'))",
    "(r.status='Officer Assigned' OR r.status='Collector Assigned' OR r.status='Collected' OR r.status='Collected Awaiting Delivery' OR r.status='Completed Awaiting Verification' OR r.status='Delivery Reported' OR r.status='Closed')"
];
$filterSummary = 'Showing all assigned reports.';

if ($viewMode === 'daily') {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dailyDate) === 1) {
        $escapedDate = mysqli_real_escape_string($conn, $dailyDate);
        $whereParts[] = "DATE(r.created_at)='$escapedDate'";
        $filterSummary = 'Daily view for ' . $dailyDate . '.';
    }
} elseif ($viewMode === 'weekly') {
    if (preg_match('/^(\d{4})-W(\d{2})$/', $weeklyWeek, $matches) === 1) {
        $isoYear = (int) $matches[1];
        $isoWeek = (int) $matches[2];
        if ($isoWeek >= 1 && $isoWeek <= 53) {
            $yearWeek = (int) sprintf('%04d%02d', $isoYear, $isoWeek);
            $whereParts[] = "YEARWEEK(r.created_at, 3)='$yearWeek'";
            $filterSummary = 'Weekly view for ' . $weeklyWeek . '.';
        }
    }
} elseif ($viewMode === 'monthly') {
    if (preg_match('/^(\d{4})-(\d{2})$/', $monthlyMonth, $matches) === 1) {
        $monthYear = (int) $matches[1];
        $monthNumber = (int) $matches[2];
        if ($monthNumber >= 1 && $monthNumber <= 12) {
            $whereParts[] = "YEAR(r.created_at)='$monthYear'";
            $whereParts[] = "MONTH(r.created_at)='$monthNumber'";
            $filterSummary = 'Monthly view for ' . $monthlyMonth . '.';
        }
    }
} elseif ($viewMode === 'yearly') {
    if ($yearlyYear >= 2000 && $yearlyYear <= 2100) {
        $whereParts[] = "YEAR(r.created_at)='$yearlyYear'";
        $filterSummary = 'Yearly view for ' . $yearlyYear . '.';
    }
}

$yearResult = mysqli_query(
    $conn,
    "SELECT DISTINCT YEAR(r.created_at) AS report_year
    FROM reports r
    WHERE (r.collector_user_id='$collectorId' OR (r.collector_user_id IS NULL AND r.assigned_user_id='$collectorId'))
    ORDER BY report_year DESC"
);

$yearOptions = [];
if ($yearResult) {
    while ($yearRow = mysqli_fetch_assoc($yearResult)) {
        if (!empty($yearRow['report_year'])) {
            $yearOptions[] = (int) $yearRow['report_year'];
        }
    }
}

if (!in_array((int) date('Y'), $yearOptions, true)) {
    $yearOptions[] = (int) date('Y');
}
rsort($yearOptions);

if ($downloadMonthly) {
    if (preg_match('/^(\d{4})-(\d{2})$/', $monthlyMonth, $monthlyMatches) !== 1) {
        $monthlyMonth = date('Y-m');
        $monthlyMatches = [null, date('Y'), date('m')];
    }

    $downloadYear = (int) $monthlyMatches[1];
    $downloadMonth = (int) $monthlyMatches[2];
    if ($downloadMonth < 1 || $downloadMonth > 12) {
        $downloadMonth = (int) date('m');
    }

    $downloadSql = "SELECT r.report_id, r.created_at, r.location, r.status,
    COALESCE(r.risk_level, 'Unrated') AS risk_level,
    COALESCE(reporter.fullname, 'Unknown') AS reporter_name,
    COALESCE(r.collection_note, 'Pending') AS collection_note,
    COALESCE(r.delivery_note, 'Pending') AS delivery_note,
    COALESCE(r.delivered_at, 'Pending') AS delivered_at
    FROM reports r
    LEFT JOIN users reporter ON reporter.id = r.user_id
    WHERE (r.collector_user_id='$collectorId' OR (r.collector_user_id IS NULL AND r.assigned_user_id='$collectorId'))
    AND YEAR(r.created_at)='$downloadYear'
    AND MONTH(r.created_at)='$downloadMonth'
    ORDER BY r.report_id DESC";

    $downloadResult = mysqli_query($conn, $downloadSql);
    $downloadMonthLabel = sprintf('%04d-%02d', $downloadYear, $downloadMonth);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="collector-monthly-report-' . $downloadMonthLabel . '.csv"');

    $output = fopen('php://output', 'w');
    fputcsv($output, [
        'Report ID',
        'Reported On',
        'Reporter',
        'Location',
        'Status',
        'Risk',
        'Collection Note',
        'Delivery Note',
        'Delivered At'
    ]);

    if ($downloadResult) {
        while ($downloadRow = mysqli_fetch_assoc($downloadResult)) {
            fputcsv($output, [
                $downloadRow['report_id'],
                $downloadRow['created_at'],
                $downloadRow['reporter_name'],
                $downloadRow['location'],
                $downloadRow['status'],
                $downloadRow['risk_level'],
                $downloadRow['collection_note'],
                $downloadRow['delivery_note'],
                $downloadRow['delivered_at']
            ]);
        }
    }

    fclose($output);
    exit;
}

function buildUploadImageUrl($imageValue)
{
    $imageValue = trim((string) $imageValue);

    if ($imageValue === '') {
        return '';
    }

    $normalized = str_replace('\\', '/', $imageValue);

    if (strpos($normalized, '../uploads/') === 0) {
        $filename = substr($normalized, strlen('../uploads/'));
    } elseif (strpos($normalized, 'uploads/') === 0) {
        $filename = substr($normalized, strlen('uploads/'));
    } else {
        $filename = basename($normalized);
    }

    return '../uploads/' . rawurlencode($filename);
}

function normalizeLegacyLocationLabel($locationValue)
{
    $locationText = (string) $locationValue;

    // Keep historical records readable after area migration from Kibera to South B.
    return str_ireplace('Kibera', 'South B', $locationText);
}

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
                WHERE report_id='$reportId' AND (
                    collector_user_id='$collectorId' OR
                    (collector_user_id IS NULL AND assigned_user_id='$collectorId')
                )
                LIMIT 1"
            );

            if (!$checkResult || mysqli_num_rows($checkResult) !== 1) {
                $feedback = 'This report is not assigned to you.';
                $feedbackType = 'rejected';
            } else {
                $report = mysqli_fetch_assoc($checkResult);
                if ($report['status'] !== 'Collector Assigned' && $report['status'] !== 'Officer Assigned') {
                    $feedback = 'Collection report can only be submitted when status is Collector Assigned or Officer Assigned.';
                    $feedbackType = 'rejected';
                } else {
                    $escapedNote = mysqli_real_escape_string($conn, $collectionNote);
                    $updateSql = "UPDATE reports
                    SET status='Collected',
                        collector_user_id='$collectorId',
                        collection_completed_at=NOW(),
                        collection_note='$escapedNote'
                    WHERE report_id='$reportId'";

                    if (mysqli_query($conn, $updateSql)) {
                        syncPickupTaskStatusForReport(
                            $conn,
                            $collectorId,
                            $reportId,
                            'Collected',
                            "Collection submitted for report #$reportId"
                        );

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
                        $feedback = 'Collection report submitted. Now upload proof of cleanup in the last column.';
                    } else {
                        $feedback = 'Unable to submit collection report.';
                        $feedbackType = 'rejected';
                    }
                }
            }
        }
    } elseif ($action === 'submit_cleanup_proof') {
        if (!isset($_FILES['proof_cleanup']) || $_FILES['proof_cleanup']['error'] !== UPLOAD_ERR_OK) {
            $feedback = 'Proof of cleanup image is required.';
            $feedbackType = 'rejected';
        } else {
            $checkResult = mysqli_query(
                $conn,
                "SELECT report_id, status FROM reports
                WHERE report_id='$reportId' AND (
                    collector_user_id='$collectorId' OR
                    (collector_user_id IS NULL AND assigned_user_id='$collectorId')
                )
                LIMIT 1"
            );

            if (!$checkResult || mysqli_num_rows($checkResult) !== 1) {
                $feedback = 'This report is not assigned to you.';
                $feedbackType = 'rejected';
            } else {
                $report = mysqli_fetch_assoc($checkResult);

                $currentStatus = (string) ($report['status'] ?? '');
                $canSubmitFromCollectedState = $currentStatus === 'Collected' || $currentStatus === 'Collected Awaiting Delivery';
                $canSubmitDirectly = $currentStatus === 'Collector Assigned' || $currentStatus === 'Officer Assigned';

                if (!$canSubmitFromCollectedState && !$canSubmitDirectly) {
                    $feedback = 'Cleanup proof can only be submitted for assigned or collected reports.';
                    $feedbackType = 'rejected';
                } else {
                    $proofCleanup = basename($_FILES['proof_cleanup']['name']);
                    $tempName = $_FILES['proof_cleanup']['tmp_name'];
                    $targetPath = "../uploads/" . $proofCleanup;

                    if (!move_uploaded_file($tempName, $targetPath)) {
                        $feedback = 'Could not save proof of cleanup image.';
                        $feedbackType = 'rejected';
                    } else {
                        $escapedProof = mysqli_real_escape_string($conn, $proofCleanup);

                        if ($canSubmitDirectly) {
                            $updateSql = "UPDATE reports
                            SET status='Completed Awaiting Verification',
                                collector_user_id='$collectorId',
                                collection_completed_at=NOW(),
                                collection_note=COALESCE(NULLIF(collection_note, ''), 'Cleanup completed and proof submitted directly by collector.'),
                                delivered_at=NOW(),
                                delivery_note='Cleanup completion proof submitted.',
                                delivery_proof='$escapedProof',
                                after_image='$escapedProof'
                            WHERE report_id='$reportId'";
                        } else {
                            $updateSql = "UPDATE reports
                            SET status='Completed Awaiting Verification',
                                collector_user_id='$collectorId',
                                delivered_at=NOW(),
                                delivery_note='Cleanup completion proof submitted.',
                                delivery_proof='$escapedProof',
                                after_image='$escapedProof'
                            WHERE report_id='$reportId'";
                        }

                        if (mysqli_query($conn, $updateSql)) {
                            syncPickupTaskStatusForReport(
                                $conn,
                                $collectorId,
                                $reportId,
                                'Delivered',
                                "Cleanup proof submitted for report #$reportId"
                            );

                            createRoleNotification(
                                $conn,
                                'Cleanup Proof Submitted',
                                "Collector user #$collectorId submitted cleanup proof for case #$reportId.",
                                $collectorId,
                                'environmental_officer',
                                'waste_report',
                                $reportId
                            );
                            createRoleNotification(
                                $conn,
                                'Cleanup Proof Submitted',
                                "Collector user #$collectorId submitted cleanup proof for case #$reportId.",
                                $collectorId,
                                'admin',
                                'waste_report',
                                $reportId
                            );
                            if ($canSubmitDirectly) {
                                $feedback = 'Collection note and cleanup proof submitted successfully.';
                            } else {
                                $feedback = 'Proof of cleanup submitted successfully.';
                            }
                        } else {
                            $feedback = 'Unable to submit cleanup proof.';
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
    WHERE " . implode(' AND ', $whereParts) . "
    ORDER BY r.report_id DESC"
);

$monthlyDownloadQuery = http_build_query([
    'monthly_month' => $monthlyMonth,
    'download_monthly' => 1
]);

?>

<!DOCTYPE html>
<html>
                    <th>Current Proof</th>
<head>
    <title>Area Collection Reports</title>
    <link rel="stylesheet" href="../css/theme.css">
    <style>
                    <th>Cleanup Proof Action</th>
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 10px;
            margin: 12px 0;
        }

        .filter-summary {
            margin-bottom: 10px;
        }
    </style>
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="dashboard.php">Home</a>
                    <a class="btn" href="report_collections.php">Area Collection Reports</a>
                    <a class="btn" href="pickup_tasks.php">View Tasks</a>
                    <a class="btn" href="../notifications.php">Notifications (<?php echo $unreadNotifications; ?>)</a>
                    <a class="btn btn-danger" href="<?php echo htmlspecialchars(appUrl('logout.php')); ?>">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
            <h2>Area Collection Reports</h2>
            <p class="small-muted filter-summary"><?php echo htmlspecialchars($filterSummary); ?></p>
            <p class="small-muted">Monthly reports can be downloaded using the selected month.</p>

            <form class="no-print" action="report_collections.php" method="GET">
                <div class="report-filters">
                    <div>
                        <label for="view_mode">View Type</label>
                        <select id="view_mode" name="view_mode">
                            <option value="all" <?php echo $viewMode === 'all' ? 'selected' : ''; ?>>All Reports</option>
                            <option value="daily" <?php echo $viewMode === 'daily' ? 'selected' : ''; ?>>Daily</option>
                            <option value="weekly" <?php echo $viewMode === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                            <option value="monthly" <?php echo $viewMode === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                            <option value="yearly" <?php echo $viewMode === 'yearly' ? 'selected' : ''; ?>>Yearly</option>
                        </select>
                    </div>

                    <div id="daily_wrap">
                        <label for="daily_date">Date</label>
                        <input id="daily_date" type="date" name="daily_date" value="<?php echo htmlspecialchars($dailyDate); ?>">
                    </div>

                    <div id="weekly_wrap">
                        <label for="weekly_week">Week</label>
                        <input id="weekly_week" type="week" name="weekly_week" value="<?php echo htmlspecialchars($weeklyWeek); ?>">
                    </div>

                    <div id="monthly_wrap">
                        <label for="monthly_month">Month</label>
                        <input id="monthly_month" type="month" name="monthly_month" value="<?php echo htmlspecialchars($monthlyMonth); ?>">
                    </div>

                    <div id="yearly_wrap">
                        <label for="yearly_year">Year</label>
                        <select id="yearly_year" name="yearly_year">
                            <?php foreach ($yearOptions as $optionYear) { ?>
                                <option value="<?php echo $optionYear; ?>" <?php echo $yearlyYear === $optionYear ? 'selected' : ''; ?>>
                                    <?php echo $optionYear; ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                </div>

                <div class="inline-actions">
                    <button type="submit">Apply View</button>
                    <a class="btn" href="report_collections.php">Reset</a>
                    <a class="btn" href="report_collections.php?<?php echo htmlspecialchars($monthlyDownloadQuery); ?>">Download Report</a>
                </div>
            </form>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <table>
                <tr>
                    <th>ID</th>
                    <th>Reporter</th>
                    <th>Reported Image</th>
                    <th>Uploaded Proof</th>
                    <th>Location</th>
                    <th>Risk</th>
                    <th>Status</th>
                    <th>Collection Stage</th>
                    <th>Cleanup Action</th>
                </tr>
                <?php
                $hasRows = false;
                while ($row = mysqli_fetch_assoc($assignedReports)) {
                    $hasRows = true;
                ?>
                    <tr>
                        <td><?php echo (int) $row['report_id']; ?></td>
                        <td><?php echo htmlspecialchars($row['reporter_name'] ?? 'Unknown'); ?></td>
                        <td>
                            <?php
                            $reportImageUrl = buildUploadImageUrl($row['image'] ?? '');
                            if ($reportImageUrl !== '') {
                                ?>
                                <a href="<?php echo htmlspecialchars($reportImageUrl); ?>" target="_blank" rel="noopener">
                                    <img src="<?php echo htmlspecialchars($reportImageUrl); ?>" alt="Reported waste image" style="width: 84px; height: 84px; object-fit: cover; border-radius: 8px;">
                                </a>
                            <?php } else { ?>
                                <span class="small-muted">No image</span>
                            <?php } ?>
                        </td>
                        <td>
                            <?php
                            $deliveryProofUrl = buildUploadImageUrl($row['delivery_proof'] ?? '');
                            if ($deliveryProofUrl !== '') {
                                ?>
                                <a href="<?php echo htmlspecialchars($deliveryProofUrl); ?>" target="_blank" rel="noopener">
                                    <img src="<?php echo htmlspecialchars($deliveryProofUrl); ?>" alt="Delivery proof image" style="width: 84px; height: 84px; object-fit: cover; border-radius: 8px;">
                                </a>
                            <?php } else { ?>
                                <span class="small-muted">No proof yet</span>
                            <?php } ?>
                        </td>
                        <td><?php echo htmlspecialchars(normalizeLegacyLocationLabel($row['location'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars($row['risk_level'] ?? 'Low'); ?></td>
                        <td>
                            <?php
                            $statusValue = (string) ($row['status'] ?? '');
                            $statusLabel = $statusValue;

                            if ($statusValue === 'Officer Assigned' || $statusValue === 'Collector Assigned') {
                                $statusLabel = 'Uncollected';
                            } elseif (
                                $statusValue === 'Collected' ||
                                $statusValue === 'Collected Awaiting Delivery' ||
                                $statusValue === 'Completed Awaiting Verification' ||
                                $statusValue === 'Delivery Reported'
                            ) {
                                $statusLabel = 'Collected';
                            }
                            ?>
                            <span class="badge pending"><?php echo htmlspecialchars($statusLabel); ?></span>
                        </td>
                        <td>
                            <?php if ($row['status'] === 'Collector Assigned' || $row['status'] === 'Officer Assigned') { ?>
                                <form action="report_collections.php" method="POST" enctype="multipart/form-data">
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
                            <?php if ($row['status'] === 'Collected' || $row['status'] === 'Collected Awaiting Delivery' || $row['status'] === 'Collector Assigned' || $row['status'] === 'Officer Assigned') { ?>
                                <form action="report_collections.php" method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="submit_cleanup_proof">
                                    <input type="hidden" name="report_id" value="<?php echo (int) $row['report_id']; ?>">
                                    <label for="proof_cleanup_<?php echo (int) $row['report_id']; ?>">Proof of Cleanup</label>
                                    <input id="proof_cleanup_<?php echo (int) $row['report_id']; ?>" type="file" name="proof_cleanup" accept="image/*" required>
                                    <button type="submit">Submit Proof</button>
                                </form>
                            <?php } else {
                                $deliveryProofUrl = buildUploadImageUrl($row['delivery_proof'] ?? '');
                                if ($deliveryProofUrl !== '') {
                                    ?>
                                    <a href="<?php echo htmlspecialchars($deliveryProofUrl); ?>" target="_blank" rel="noopener">
                                        <img src="<?php echo htmlspecialchars($deliveryProofUrl); ?>" alt="Cleanup proof image" style="width: 84px; height: 84px; object-fit: cover; border-radius: 8px;">
                                    </a>
                                    <div class="small-muted">Proof submitted</div>
                                <?php } else { ?>
                                    <span class="small-muted">No action required</span>
                                <?php }
                            } ?>
                        </td>
                    </tr>
                <?php } ?>
                <?php if (!$hasRows) { ?>
                    <tr>
                        <td colspan="9" class="small-muted center">No reports found for the selected view.</td>
                    </tr>
                <?php } ?>
            </table>

            </section>
        </div>
    </main>

    <script>
        (function () {
            var viewMode = document.getElementById('view_mode');
            var dailyWrap = document.getElementById('daily_wrap');
            var weeklyWrap = document.getElementById('weekly_wrap');
            var monthlyWrap = document.getElementById('monthly_wrap');
            var yearlyWrap = document.getElementById('yearly_wrap');

            if (!viewMode || !dailyWrap || !weeklyWrap || !monthlyWrap || !yearlyWrap) {
                return;
            }

            function setVisibility() {
                var mode = viewMode.value;

                dailyWrap.style.display = mode === 'daily' ? 'block' : 'none';
                weeklyWrap.style.display = mode === 'weekly' ? 'block' : 'none';
                monthlyWrap.style.display = mode === 'monthly' ? 'block' : 'none';
                yearlyWrap.style.display = mode === 'yearly' ? 'block' : 'none';
            }

            viewMode.addEventListener('change', setVisibility);
            setVisibility();
        })();
    </script>
</body>

</html>
