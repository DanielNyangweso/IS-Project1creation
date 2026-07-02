<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireRole('environmental_officer');

$report_id = $_GET['id'];

$getReport = mysqli_query(
    $conn,
    "SELECT * FROM reports WHERE report_id='$report_id'"
);

$report = mysqli_fetch_assoc($getReport);

$user_id = $report['user_id'];

mysqli_query(
    $conn,
    "UPDATE reports
SET status='Approved'
WHERE report_id='$report_id'"
);

mysqli_query(
    $conn,
    "INSERT INTO rewards(user_id,points)
VALUES('$user_id',10)"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Report Approved</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card center">
            <h2>Report Approved</h2>
            <p>10 points were awarded to the reporting user.</p>

            <div class="inline-actions" style="justify-content: center;">
                <a class="btn" href="verify_reports.php">Back to Pending Reports</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>