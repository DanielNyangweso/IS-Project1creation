<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/report_workflow.php");

requireRole('community_member');
ensureReportWorkflowSchema($conn);

$user_id = (int) $_SESSION['user_id'];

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

$whereParts = ["r.user_id='$user_id'"];
$filterSummary = 'Showing all reports.';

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
    "SELECT DISTINCT YEAR(created_at) AS report_year
    FROM reports
    WHERE user_id='$user_id'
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

$sql = "SELECT r.*, c.fullname AS collector_name
FROM reports r
LEFT JOIN users c ON c.id = r.collector_user_id
WHERE " . implode(' AND ', $whereParts) . "
ORDER BY r.report_id DESC";

$result = mysqli_query($conn, $sql);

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

    $downloadSql = "SELECT r.report_id, r.created_at, r.location, r.description, r.status,
    COALESCE(r.risk_level, 'Unrated') AS risk_level,
    COALESCE(c.fullname, 'Not assigned yet') AS collector_name,
    COALESCE(r.collection_completed_at, 'Pending') AS collection_completed_at,
    COALESCE(r.delivered_at, 'Pending') AS delivered_at,
    COALESCE(r.verification_note, 'Pending') AS verification_note
    FROM reports r
    LEFT JOIN users c ON c.id = r.collector_user_id
    WHERE r.user_id='$user_id'
    AND YEAR(r.created_at)='$downloadYear'
    AND MONTH(r.created_at)='$downloadMonth'
    ORDER BY r.report_id DESC";

    $downloadResult = mysqli_query($conn, $downloadSql);
    $downloadMonthLabel = sprintf('%04d-%02d', $downloadYear, $downloadMonth);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="monthly-report-' . $downloadMonthLabel . '.csv"');

    $output = fopen('php://output', 'w');
    fputcsv($output, [
        'Report ID',
        'Reported On',
        'Location',
        'Description',
        'Status',
        'Risk',
        'Collector',
        'Collection Time',
        'Delivery Time',
        'Officer Note'
    ]);

    if ($downloadResult) {
        while ($downloadRow = mysqli_fetch_assoc($downloadResult)) {
            fputcsv($output, [
                $downloadRow['report_id'],
                $downloadRow['created_at'],
                $downloadRow['location'],
                $downloadRow['description'],
                $downloadRow['status'],
                $downloadRow['risk_level'],
                $downloadRow['collector_name'],
                $downloadRow['collection_completed_at'],
                $downloadRow['delivered_at'],
                $downloadRow['verification_note']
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

$monthlyDownloadQuery = http_build_query([
    'monthly_month' => $monthlyMonth,
    'download_monthly' => 1
]);

?>

<!DOCTYPE html>
<html>

<head>
    <title>My Reports</title>
    <link rel="stylesheet" href="../css/theme.css">
    <style>
        .report-filters {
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
                    <a class="btn" href="dashboard.php">Community Home</a>
                    <a class="btn" href="submit_report.php">Submit Report</a>
                    <a class="btn" href="my_reports.php">My Reports</a>
                    <a class="btn" href="pickup_points.php">Pickup Points</a>
                    <a class="btn" href="../notifications.php">Notifications</a>
                    <a class="btn btn-danger" href="../logout.php">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>My Reports</h2>
                <p class="small-muted filter-summary"><?php echo htmlspecialchars($filterSummary); ?></p>
                <p class="small-muted">Monthly reports can be downloaded using the selected month.</p>

                <form class="no-print" action="my_reports.php" method="GET">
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
                        <a class="btn" href="my_reports.php">Reset</a>
                        <a class="btn" href="my_reports.php?<?php echo htmlspecialchars($monthlyDownloadQuery); ?>">Download Report</a>
                    </div>
                </form>

            <table>
                <tr>
                    <th>ID</th>
                    <th>Reported On</th>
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

                        <td>
                            <?php echo htmlspecialchars($row['created_at'] ?? 'N/A'); ?>
                        </td>

                        <td>
                            <?php
                            $imageUrl = buildUploadImageUrl($row['image'] ?? '');
                            if ($imageUrl !== '') {
                                ?>
                                <a href="<?php echo htmlspecialchars($imageUrl); ?>" target="_blank" rel="noopener">
                                    <img src="<?php echo htmlspecialchars($imageUrl); ?>" alt="Report image" style="width: 84px; height: 84px; object-fit: cover; border-radius: 8px;">
                                </a>
                            <?php } else { ?>
                                <span class="small-muted">No image</span>
                            <?php } ?>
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

                if (!$hasRows) {
                    ?>
                    <tr>
                        <td colspan="11" class="small-muted center">No reports found for the selected view.</td>
                    </tr>
                    <?php
                }

                ?>

            </table>

            </section>
        </div>
    </main>

    <script>
        (function () {
            var modeSelect = document.getElementById('view_mode');
            var dailyWrap = document.getElementById('daily_wrap');
            var weeklyWrap = document.getElementById('weekly_wrap');
            var monthlyWrap = document.getElementById('monthly_wrap');
            var yearlyWrap = document.getElementById('yearly_wrap');

            if (!modeSelect || !dailyWrap || !weeklyWrap || !monthlyWrap || !yearlyWrap) {
                return;
            }

            function updateVisibility() {
                var mode = modeSelect.value;

                dailyWrap.style.display = mode === 'daily' ? 'block' : 'none';
                weeklyWrap.style.display = mode === 'weekly' ? 'block' : 'none';
                monthlyWrap.style.display = mode === 'monthly' ? 'block' : 'none';
                yearlyWrap.style.display = mode === 'yearly' ? 'block' : 'none';
            }

            modeSelect.addEventListener('change', updateVisibility);
            updateVisibility();
        })();

    </script>
</body>

</html>