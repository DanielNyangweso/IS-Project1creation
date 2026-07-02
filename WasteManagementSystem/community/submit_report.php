<?php
session_start();

include("../config/auth.php");

requireRole('community_member');
?>

<!DOCTYPE html>
<html>

<head>
    <title>Submit Waste Report</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Submit Waste Report</h2>

            <form action="save_report.php" method="POST" enctype="multipart/form-data">

                <label for="image">Upload Image</label>
                <input id="image" type="file" name="image" required>

                <label for="location">Location</label>
                <input id="location" type="text" name="location" required>

                <label for="description">Description</label>
                <textarea id="description" name="description" required></textarea>

                <button type="submit">Submit Report</button>

            </form>

            <div class="inline-actions">
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>

</body>

</html>