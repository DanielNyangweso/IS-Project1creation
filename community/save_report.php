<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/communication.php");
include("../config/pickup_points.php");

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
    $roadName = trim($_POST['road_name'] ?? '');
    $landmarkName = trim($_POST['landmark_name'] ?? '');
    $specificLocation = trim($_POST['specific_location'] ?? '');
    $description = trim($_POST['description'] ?? '');

    $divisionPickupMap = [];
    foreach (getSouthBPickupPointBlueprint() as $point) {
        $divisionPickupMap[$point['zone_name']] = $point['point_name'] . ' - ' . $point['location_note'];
    }

    if ($location === '' || $roadName === '' || $landmarkName === '' || $specificLocation === '' || $description === '') {
        $message = "Division, road, landmark, specific location, and description are required.";
    } elseif (!isValidSouthBDivision($location)) {
        $message = "Please select a valid South B zone.";
    } elseif (!isValidSouthBRoadForDivision($location, $roadName)) {
        $message = "Please select a valid road for the chosen division.";
    } elseif (!isValidSouthBLandmarkForRoad($location, $roadName, $landmarkName)) {
        $message = "Please select a valid landmark for the chosen road.";
    } elseif (mb_strlen($specificLocation) > 180) {
        $message = "Specific location is too long. Please keep it under 180 characters.";
    } elseif (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $message = "Image upload failed. Please choose an image and try again.";
    } else {
        $image = basename($_FILES['image']['name']);
        $temp_name = $_FILES['image']['tmp_name'];
        $targetPath = "../uploads/" . $image;

        if (!move_uploaded_file($temp_name, $targetPath)) {
            $message = "Could not save uploaded image. Please try again.";
        } else {
            $pickupPoint = $divisionPickupMap[$location] ?? '';
            $locationLabel = $location . ' | Road: ' . $roadName . ' | Landmark: ' . $landmarkName . ' | Specific Location: ' . $specificLocation;

            if ($pickupPoint !== '') {
                $locationLabel .= ' | Nearest Pickup Point: ' . $pickupPoint;
            }

            $escapedLocation = mysqli_real_escape_string($conn, $locationLabel);
            $escapedDescription = mysqli_real_escape_string($conn, $description);
            $escapedImage = mysqli_real_escape_string($conn, $image);

            $duplicateResult = mysqli_query(
                $conn,
                "SELECT report_id FROM reports
                WHERE location='$escapedLocation'
                AND status IN (
                    'Pending',
                    'Officer Assigned',
                    'Collector Assigned',
                    'Collected',
                    'Collected Awaiting Delivery',
                    'Delivery Reported',
                    'Completed Awaiting Verification'
                )
                ORDER BY report_id DESC
                LIMIT 1"
            );

            if ($duplicateResult && mysqli_num_rows($duplicateResult) === 1) {
                $duplicate = mysqli_fetch_assoc($duplicateResult);
                $existingReportId = (int) ($duplicate['report_id'] ?? 0);

                $isSuccess = true;
                $pageTitle = 'Existing Case Found';
                $message = "A case for this area is already active (case #$existingReportId). Your location is already in the cleanup queue.";
            } else {

                $sql = "INSERT INTO reports
                (user_id,image,location,description)
                VALUES
                ('$user_id','$escapedImage','$escapedLocation','$escapedDescription')";

                if (mysqli_query($conn, $sql)) {
                    $reportId = (int) mysqli_insert_id($conn);
                    createRoleNotification(
                        $conn,
                        'New Community Waste Report',
                        "A new waste report #$reportId has been submitted at $locationLabel and needs risk assessment.",
                        (int) $user_id,
                        'environmental_officer',
                        'waste_report',
                        $reportId
                    );
                    createRoleNotification(
                        $conn,
                        'New Community Waste Report',
                        "A new waste report #$reportId has been submitted at $locationLabel and needs risk assessment.",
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
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <a class="btn" href="dashboard.php">Community Home</a>
                    <a class="btn" href="submit_report.php">Submit Report</a>
                    <a class="btn" href="my_reports.php">My Reports</a>
                    <a class="btn" href="pickup_points.php">Pickup Points</a>
                    <a class="btn" href="../notifications.php">Notifications</a>
                    <a class="btn btn-danger" href="<?php echo htmlspecialchars(appUrl('logout.php')); ?>">Logout</a>
                </div>
            </aside>

            <section class="card content-panel center">
                <h2><?php echo $pageTitle; ?></h2>

                <?php if ($isSuccess) { ?>
                    <p class="badge approved"><?php echo htmlspecialchars($message); ?></p>
                <?php } else { ?>
                    <p class="badge rejected"><?php echo htmlspecialchars($message); ?></p>
                <?php } ?>
            </section>
        </div>
    </main>
</body>

</html>

