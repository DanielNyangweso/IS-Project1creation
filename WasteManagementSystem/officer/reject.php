<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireRole('environmental_officer');

$report_id = $_GET['id'];

mysqli_query(
    $conn,
    "UPDATE reports
SET status='Rejected'
WHERE report_id='$report_id'"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Report Rejected</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card center">
            <h2>Report Rejected</h2>
            <p>The selected report has been marked as rejected.</p>

            <div class="inline-actions" style="justify-content: center;">
                <a class="btn" href="verify_reports.php">Back to Pending Reports</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>