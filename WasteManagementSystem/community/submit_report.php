<?php
session_start();

include("../config/auth.php");
include("../config/pickup_points.php");

requireRole('community_member');

$kiberaDivisions = getKiberaDivisions();
$divisionRoadLandmarkMap = getKiberaDivisionRoadLandmarkMap();
?>

<!DOCTYPE html>
<html>

<head>
    <title>Submit Waste Report</title>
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
                    <a class="btn btn-danger" href="../logout.php">Logout</a>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>Submit Waste Report</h2>
                <p class="small-muted">Select the division first, then choose the road and landmark for faster field response.</p>

            <form action="save_report.php" method="POST" enctype="multipart/form-data">

                <label for="image">Upload Image</label>
                <input id="image" type="file" name="image" required>

                <label for="location">Kibera Division</label>
                <select id="location" name="location" required>
                    <option value="">Select Kibera Division</option>
                    <?php foreach ($kiberaDivisions as $division) { ?>
                        <option value="<?php echo htmlspecialchars($division); ?>"><?php echo htmlspecialchars($division); ?></option>
                    <?php } ?>
                </select>

                <label for="road_name">Road</label>
                <select id="road_name" name="road_name" required>
                    <option value="">Select division first</option>
                </select>

                <label for="landmark_name">Landmark</label>
                <select id="landmark_name" name="landmark_name" required>
                    <option value="">Select road first</option>
                </select>

                <label for="description">Description</label>
                <textarea id="description" name="description" required></textarea>

                <button type="submit">Submit Report</button>

            </form>

            </section>
        </div>
    </main>

    <script>
        (function () {
            var divisionSelect = document.getElementById('location');
            var roadSelect = document.getElementById('road_name');
            var landmarkSelect = document.getElementById('landmark_name');
            var divisionRoadLandmarkMap = <?php echo json_encode($divisionRoadLandmarkMap); ?>;

            if (!divisionSelect || !roadSelect || !landmarkSelect) {
                return;
            }

            function setSelectOptions(selectElement, values, placeholderText) {
                selectElement.innerHTML = '';

                var placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = placeholderText;
                selectElement.appendChild(placeholder);

                values.forEach(function (value) {
                    var option = document.createElement('option');
                    option.value = value;
                    option.textContent = value;
                    selectElement.appendChild(option);
                });
            }

            function updateLandmarks() {
                var division = divisionSelect.value;
                var road = roadSelect.value;

                if (!division || !road || !divisionRoadLandmarkMap[division] || !divisionRoadLandmarkMap[division][road]) {
                    setSelectOptions(landmarkSelect, [], 'Select road first');
                    return;
                }

                setSelectOptions(landmarkSelect, divisionRoadLandmarkMap[division][road], 'Select landmark');
            }

            function updateRoads() {
                var selected = divisionSelect.value;
                var roads = [];

                if (selected && divisionRoadLandmarkMap[selected]) {
                    roads = Object.keys(divisionRoadLandmarkMap[selected]);
                }

                setSelectOptions(roadSelect, roads, roads.length > 0 ? 'Select road' : 'Select division first');
                updateLandmarks();
            }

            divisionSelect.addEventListener('change', function () {
                updateRoads();
            });

            roadSelect.addEventListener('change', updateLandmarks);

            updateRoads();
        })();
    </script>

</body>

</html>