<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/report_workflow.php");

requireRole('admin');
ensureReportWorkflowSchema($conn);

$feedback = '';
$feedbackType = 'approved';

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reportId = (int) ($_POST['report_id'] ?? 0);

    if ($reportId <= 0) {
        $feedback = 'Invalid report selected.';
        $feedbackType = 'rejected';
    }
}

$searchTerm = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status_filter'] ?? 'all');
$riskFilter = trim($_GET['risk_filter'] ?? 'all');

$allowedStatusFilters = [
    'all',
    'Pending',
    'Officer Assigned',
    'Collector Assigned',
    'Collected Awaiting Delivery',
    'Collected',
    'Completed Awaiting Verification',
    'Closed',
    'Rejected'
];

if (!in_array($statusFilter, $allowedStatusFilters, true)) {
    $statusFilter = 'all';
}

$allowedRiskFilters = ['all', 'Low', 'Medium', 'High', 'Unrated'];
if (!in_array($riskFilter, $allowedRiskFilters, true)) {
    $riskFilter = 'all';
}

$whereParts = ['1=1'];

if ($searchTerm !== '') {
    $escapedSearch = mysqli_real_escape_string($conn, $searchTerm);
    $whereParts[] = "(
        r.location LIKE '%$escapedSearch%' OR
        r.description LIKE '%$escapedSearch%' OR
        reporter.fullname LIKE '%$escapedSearch%' OR
        collector.fullname LIKE '%$escapedSearch%'
    )";
}

if ($statusFilter !== 'all') {
    if ($statusFilter === 'Collected') {
        $whereParts[] = "(r.status='Collected' OR r.status='Delivery Reported')";
    } else {
        $escapedStatusFilter = mysqli_real_escape_string($conn, $statusFilter);
        $whereParts[] = "r.status='$escapedStatusFilter'";
    }
}

if ($riskFilter !== 'all') {
    if ($riskFilter === 'Unrated') {
        $whereParts[] = "(r.risk_level IS NULL OR r.risk_level='Unrated' OR r.risk_level='')";
    } else {
        $escapedRiskFilter = mysqli_real_escape_string($conn, $riskFilter);
        $whereParts[] = "r.risk_level='$escapedRiskFilter'";
    }
}

$reportQuery =
    "SELECT r.*, reporter.fullname AS reporter_name, collector.fullname AS collector_name
    FROM reports r
    LEFT JOIN users reporter ON reporter.id = r.user_id
    LEFT JOIN users collector ON collector.id = r.collector_user_id
    WHERE " . implode(' AND ', $whereParts) . "
    ORDER BY r.report_id DESC";

$downloadCsv = isset($_GET['download']) && $_GET['download'] === '1';

if ($downloadCsv) {
    $downloadResult = mysqli_query($conn, $reportQuery);

    if (!$downloadResult) {
        header('Location: view_reports.php?error=Unable+to+generate+report+download');
        exit;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="admin-reports-' . date('Ymd-His') . '.csv"');

    $output = fopen('php://output', 'w');
    fputcsv($output, [
        'Report ID',
        'Reporter',
        'Collector',
        'Location',
        'Description',
        'Status',
        'Risk Level',
        'Report Image',
        'Cleanup Proof',
        'Created At'
    ]);

    while ($row = mysqli_fetch_assoc($downloadResult)) {
        $statusLabel = (string) ($row['status'] ?? '');
        if ($statusLabel === 'Delivery Reported') {
            $statusLabel = 'Collected';
        }

        $reportImageUrl = buildUploadImageUrl($row['image'] ?? '');
        $deliveryProofUrl = buildUploadImageUrl($row['delivery_proof'] ?? $row['after_image'] ?? '');

        fputcsv($output, [
            (int) ($row['report_id'] ?? 0),
            (string) ($row['reporter_name'] ?? ('User #' . (int) ($row['user_id'] ?? 0))),
            (string) ($row['collector_name'] ?? 'Unassigned'),
            (string) ($row['location'] ?? ''),
            (string) ($row['description'] ?? ''),
            $statusLabel,
            (string) (($row['risk_level'] ?? '') !== '' ? $row['risk_level'] : 'Unrated'),
            $reportImageUrl,
            $deliveryProofUrl,
            (string) ($row['created_at'] ?? '')
        ]);
    }

    fclose($output);
    exit;
}

$result = mysqli_query(
    $conn,
    $reportQuery
);

$adminNavLinks = getAdminNavLinks((string) $_SESSION['role']);

?>

<!DOCTYPE html>
<html>

<head>
    <title>All Waste Reports</title>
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
                <h2>All Waste Reports</h2>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <form action="view_reports.php" method="GET" style="margin-bottom: 12px;">
                <div class="inline-actions">
                    <input type="text" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>" placeholder="Search location, description, or names" style="min-width: 240px;">
                    <select name="status_filter" style="width: auto; margin-bottom: 0; min-width: 180px;">
                        <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                        <option value="Pending" <?php echo $statusFilter === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="Officer Assigned" <?php echo $statusFilter === 'Officer Assigned' ? 'selected' : ''; ?>>Officer Assigned</option>
                        <option value="Collector Assigned" <?php echo $statusFilter === 'Collector Assigned' ? 'selected' : ''; ?>>Collector Assigned</option>
                        <option value="Collected Awaiting Delivery" <?php echo $statusFilter === 'Collected Awaiting Delivery' ? 'selected' : ''; ?>>Collected Awaiting Delivery</option>
                        <option value="Collected" <?php echo $statusFilter === 'Collected' ? 'selected' : ''; ?>>Collected</option>
                        <option value="Completed Awaiting Verification" <?php echo $statusFilter === 'Completed Awaiting Verification' ? 'selected' : ''; ?>>Completed Awaiting Verification</option>
                        <option value="Closed" <?php echo $statusFilter === 'Closed' ? 'selected' : ''; ?>>Closed</option>
                        <option value="Rejected" <?php echo $statusFilter === 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                    </select>
                    <select name="risk_filter" style="width: auto; margin-bottom: 0; min-width: 140px;">
                        <option value="all" <?php echo $riskFilter === 'all' ? 'selected' : ''; ?>>All Risks</option>
                        <option value="Low" <?php echo $riskFilter === 'Low' ? 'selected' : ''; ?>>Low</option>
                        <option value="Medium" <?php echo $riskFilter === 'Medium' ? 'selected' : ''; ?>>Medium</option>
                        <option value="High" <?php echo $riskFilter === 'High' ? 'selected' : ''; ?>>High</option>
                        <option value="Unrated" <?php echo $riskFilter === 'Unrated' ? 'selected' : ''; ?>>Unrated</option>
                    </select>
                    <button type="submit">Apply Filters</button>
                    <button type="submit" name="download" value="1">Download Report</button>
                    <a class="btn" href="view_reports.php">Reset</a>
                </div>
            </form>

            <table>
                <tr>
                    <th>ID</th>
                    <th>Reporter</th>
                    <th>Collector</th>
                    <th>Image</th>
                    <th>Cleanup Proof</th>
                    <th>Location</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th>Risk</th>
                </tr>

                <?php

                $hasRows = false;
                while ($row = mysqli_fetch_assoc($result)) {
                    $hasRows = true;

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

                        <td><?php echo htmlspecialchars($row['reporter_name'] ?? ('User #' . (int) $row['user_id'])); ?></td>

                        <td><?php echo htmlspecialchars($row['collector_name'] ?? 'Unassigned'); ?></td>

                        <td>
                            <?php
                            $reportImageUrl = buildUploadImageUrl($row['image'] ?? '');
                            if ($reportImageUrl !== '') {
                                ?>
                                <a href="<?php echo htmlspecialchars($reportImageUrl); ?>" target="_blank" rel="noopener">
                                    <img src="<?php echo htmlspecialchars($reportImageUrl); ?>" alt="Report image" style="width: 84px; height: 84px; object-fit: cover; border-radius: 8px;">
                                </a>
                            <?php } else { ?>
                                <span class="small-muted">No image</span>
                            <?php } ?>
                        </td>

                        <td>
                            <?php
                            $deliveryProofUrl = buildUploadImageUrl($row['delivery_proof'] ?? $row['after_image'] ?? '');
                            if ($deliveryProofUrl !== '') {
                                ?>
                                <a href="<?php echo htmlspecialchars($deliveryProofUrl); ?>" target="_blank" rel="noopener">
                                    <img src="<?php echo htmlspecialchars($deliveryProofUrl); ?>" alt="Cleanup proof" style="width: 84px; height: 84px; object-fit: cover; border-radius: 8px;">
                                </a>
                            <?php } else { ?>
                                <span class="small-muted">No proof</span>
                            <?php } ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($row['location']); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($row['description']); ?>
                        </td>

                        <td>
                            <?php
                            $statusLabel = (string) ($row['status'] ?? '');
                            if ($statusLabel === 'Delivery Reported') {
                                $statusLabel = 'Collected';
                            }
                            ?>
                            <span class="badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($statusLabel); ?></span>
                        </td>

                        <td><?php echo htmlspecialchars($row['risk_level'] ?? 'Unrated'); ?></td>

                    </tr>

                    <?php

                }

                if (!$hasRows) {
                    ?>
                    <tr>
                        <td colspan="9" class="small-muted center">No reports match the selected filters.</td>
                    </tr>
                    <?php
                }

                ?>

            </table>

            </section>
        </div>
    </main>
</body>

</html>