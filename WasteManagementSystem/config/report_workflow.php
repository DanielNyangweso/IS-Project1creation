<?php

function ensureReportWorkflowSchema(mysqli $conn): void
{
    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS rewards (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            points INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_rewards_user (user_id)
        )"
    );

    mysqli_query(
        $conn,
        "CREATE TABLE IF NOT EXISTS report_reward_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            report_id INT NOT NULL,
            user_id INT NOT NULL,
            reward_type VARCHAR(40) NOT NULL,
            points INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_reward (report_id, user_id, reward_type)
        )"
    );

    ensureReportColumn($conn, 'risk_level', "VARCHAR(12) NOT NULL DEFAULT 'Unrated'");
    ensureReportColumn($conn, 'route_mode', "VARCHAR(30) NULL");
    ensureReportColumn($conn, 'assigned_user_id', 'INT NULL');
    ensureReportColumn($conn, 'collector_user_id', 'INT NULL');
    ensureReportColumn($conn, 'cleanup_completed_at', 'DATETIME NULL');
    ensureReportColumn($conn, 'cleanup_verified_at', 'DATETIME NULL');
    ensureReportColumn($conn, 'collection_completed_at', 'DATETIME NULL');
    ensureReportColumn($conn, 'delivered_at', 'DATETIME NULL');
    ensureReportColumn($conn, 'after_image', 'VARCHAR(255) NULL');
    ensureReportColumn($conn, 'delivery_proof', 'VARCHAR(255) NULL');
    ensureReportColumn($conn, 'collection_note', 'TEXT NULL');
    ensureReportColumn($conn, 'delivery_note', 'TEXT NULL');
    ensureReportColumn($conn, 'verification_note', 'TEXT NULL');
}

function ensureReportColumn(mysqli $conn, string $columnName, string $definition): void
{
    $escapedColumn = mysqli_real_escape_string($conn, $columnName);

    $checkResult = mysqli_query(
        $conn,
        "SHOW COLUMNS FROM reports LIKE '$escapedColumn'"
    );

    if ($checkResult && mysqli_num_rows($checkResult) === 0) {
        mysqli_query(
            $conn,
            "ALTER TABLE reports ADD COLUMN $columnName $definition"
        );
    }
}

function normalizeRiskLevel(string $riskLevel): string
{
    $value = strtolower(trim($riskLevel));

    if ($value === 'high') {
        return 'High';
    }

    if ($value === 'medium') {
        return 'Medium';
    }

    return 'Low';
}

function awardReportRewards(mysqli $conn, int $reportId, ?int $officerUserId = null): bool
{
    ensureReportWorkflowSchema($conn);

    $reportResult = mysqli_query(
        $conn,
        "SELECT report_id, user_id, assigned_user_id, collector_user_id, risk_level, route_mode
        FROM reports
        WHERE report_id='$reportId'
        LIMIT 1"
    );

    if (!$reportResult || mysqli_num_rows($reportResult) !== 1) {
        return false;
    }

    $report = mysqli_fetch_assoc($reportResult);
    $reporterId = (int) $report['user_id'];
    $collectorUserId = (int) ($report['collector_user_id'] ?? 0);
    $cleanupUserId = $collectorUserId > 0 ? $collectorUserId : (int) ($report['assigned_user_id'] ?? 0);
    $routeMode = (string) ($report['route_mode'] ?? '');

    $reporterPoints = getReporterRiskPoints((string) $report['risk_level']);
    $cleanupPoints = getCollectorRiskPoints((string) $report['risk_level']);

    mysqli_begin_transaction($conn);

    try {
        if (!hasRewardLog($conn, $reportId, $reporterId, 'risk_based_report')) {
            if (!mysqli_query(
                $conn,
                "INSERT INTO rewards(user_id, points) VALUES('$reporterId', '$reporterPoints')"
            )) {
                throw new Exception('Failed to insert reporter reward points.');
            }

            if (!mysqli_query(
                $conn,
                "INSERT INTO report_reward_logs(report_id, user_id, reward_type, points)
                VALUES('$reportId', '$reporterId', 'risk_based_report', '$reporterPoints')"
            )) {
                throw new Exception('Failed to log reporter reward entry.');
            }
        }

        if ($cleanupUserId > 0 && !hasRewardLog($conn, $reportId, $cleanupUserId, 'collector_cleanup_completion')) {
            if (!mysqli_query(
                $conn,
                "INSERT INTO rewards(user_id, points) VALUES('$cleanupUserId', '$cleanupPoints')"
            )) {
                throw new Exception('Failed to insert collector reward points.');
            }

            if (!mysqli_query(
                $conn,
                "INSERT INTO report_reward_logs(report_id, user_id, reward_type, points)
                VALUES('$reportId', '$cleanupUserId', 'collector_cleanup_completion', '$cleanupPoints')"
            )) {
                throw new Exception('Failed to log collector reward entry.');
            }
        } elseif ($cleanupUserId === 0 && $officerUserId !== null) {
            $officerId = (int) $officerUserId;

            if (
                $officerId > 0
                && $routeMode === 'officer_assigned'
                && ($report['risk_level'] === 'Medium' || $report['risk_level'] === 'High')
                && !hasRewardLog($conn, $reportId, $officerId, 'officer_risk_job')
            ) {
                $riskBonus = $report['risk_level'] === 'High' ? 10 : 5;
                $officerPoints = getCollectorRiskPoints((string) $report['risk_level']) + $riskBonus;

                if (!mysqli_query(
                    $conn,
                    "INSERT INTO rewards(user_id, points) VALUES('$officerId', '$officerPoints')"
                )) {
                    throw new Exception('Failed to insert officer reward points.');
                }

                if (!mysqli_query(
                    $conn,
                    "INSERT INTO report_reward_logs(report_id, user_id, reward_type, points)
                    VALUES('$reportId', '$officerId', 'officer_risk_job', '$officerPoints')"
                )) {
                    throw new Exception('Failed to log officer reward entry.');
                }
            }
        }

        mysqli_commit($conn);
        return true;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        return false;
    }
}

function awardReporterPointsOnReview(mysqli $conn, int $reportId): bool
{
    ensureReportWorkflowSchema($conn);

    $reportResult = mysqli_query(
        $conn,
        "SELECT report_id, user_id, risk_level
        FROM reports
        WHERE report_id='$reportId'
        LIMIT 1"
    );

    if (!$reportResult || mysqli_num_rows($reportResult) !== 1) {
        return false;
    }

    $report = mysqli_fetch_assoc($reportResult);
    $reporterId = (int) ($report['user_id'] ?? 0);

    if ($reporterId <= 0) {
        return false;
    }

    if (hasRewardLog($conn, $reportId, $reporterId, 'risk_based_report')) {
        return true;
    }

    $reporterPoints = getReporterRiskPoints((string) ($report['risk_level'] ?? 'Low'));

    mysqli_begin_transaction($conn);

    try {
        if (!mysqli_query(
            $conn,
            "INSERT INTO rewards(user_id, points) VALUES('$reporterId', '$reporterPoints')"
        )) {
            throw new Exception('Failed to insert reporter review points.');
        }

        if (!mysqli_query(
            $conn,
            "INSERT INTO report_reward_logs(report_id, user_id, reward_type, points)
            VALUES('$reportId', '$reporterId', 'risk_based_report', '$reporterPoints')"
        )) {
            throw new Exception('Failed to log reporter review reward.');
        }

        mysqli_commit($conn);
        return true;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        return false;
    }
}

function getReporterRiskPoints(string $riskLevel): int
{
    if ($riskLevel === 'High') {
        return 30;
    }

    if ($riskLevel === 'Medium') {
        return 20;
    }

    return 10;
}

function getCollectorRiskPoints(string $riskLevel): int
{
    if ($riskLevel === 'High') {
        return 35;
    }

    if ($riskLevel === 'Medium') {
        return 25;
    }

    return 15;
}

function hasRewardLog(mysqli $conn, int $reportId, int $userId, string $rewardType): bool
{
    $escapedType = mysqli_real_escape_string($conn, $rewardType);
    $result = mysqli_query(
        $conn,
        "SELECT id FROM report_reward_logs
        WHERE report_id='$reportId' AND user_id='$userId' AND reward_type='$escapedType'
        LIMIT 1"
    );

    return $result && mysqli_num_rows($result) === 1;
}

?>