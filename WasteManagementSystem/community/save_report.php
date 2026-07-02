<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/communication.php");

requireRole('community_member');
ensureCommunicationTables($conn);

$user_id = $_SESSION['user_id'];
$pageTitle = "Report Submission";
$message = "Unable to submit report. Please try again.";
$isSuccess = false;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $message = "Invalid request method.";
} else {
    $location = trim($_POST['location'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($location === '' || $description === '') {
        $message = "Location and description are required.";
    } elseif (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $message = "Image upload failed. Please choose an image and try again.";
    } else {
        $image = basename($_FILES['image']['name']);
        $temp_name = $_FILES['image']['tmp_name'];
        $targetPath = "../uploads/" . $image;

        if (!move_uploaded_file($temp_name, $targetPath)) {
            $message = "Could not save uploaded image. Please try again.";
        } else {
            $escapedLocation = mysqli_real_escape_string($conn, $location);
            $escapedDescription = mysqli_real_escape_string($conn, $description);
            $escapedImage = mysqli_real_escape_string($conn, $image);

            $sql = "INSERT INTO reports
            (user_id,image,location,description)
            VALUES
            ('$user_id','$escapedImage','$escapedLocation','$escapedDescription')";

            if (mysqli_query($conn, $sql)) {
                $reportId = (int) mysqli_insert_id($conn);
                createRoleNotification(
                    $conn,
                    'New Community Waste Report',
                    "A new waste report #$reportId has been submitted at $location and needs risk assessment.",
                    (int) $user_id,
                    'environmental_officer',
                    'waste_report',
                    $reportId
                );
                createRoleNotification(
                    $conn,
                    'New Community Waste Report',
                    "A new waste report #$reportId has been submitted at $location and needs risk assessment.",
                    (int) $user_id,
                    'admin',
                    'waste_report',
                    $reportId
                );
                $isSuccess = true;
                $pageTitle = "Report Submitted";
                $message = "Your waste report has been submitted successfully and is now pending review.";
            } else {
                $message = "Database error while saving the report.";
            }
        }
    }
}

?>

<!DOCTYPE html>
<html>

<head>
    <title><?php echo $pageTitle; ?></title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card center">
            <h2><?php echo $pageTitle; ?></h2>

            <?php if ($isSuccess) { ?>
                <p class="badge approved"><?php echo htmlspecialchars($message); ?></p>
            <?php } else { ?>
                <p class="badge rejected"><?php echo htmlspecialchars($message); ?></p>
            <?php } ?>

            <div class="inline-actions" style="justify-content: center;">
                <a class="btn" href="submit_report.php">Submit Another Report</a>
                <a class="btn" href="my_reports.php">View My Reports</a>
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>