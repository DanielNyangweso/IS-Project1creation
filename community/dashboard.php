<?php

session_start();

include("../config/db.php");
include("../config/auth.php");
include("../config/communication.php");

requireRole('community_member');
ensureCommunicationTables($conn);

$user_id = $_SESSION['user_id'];

$result = mysqli_query(
    $conn,
    "SELECT SUM(points) AS total_points
FROM rewards
WHERE user_id='$user_id'"
);

$data = mysqli_fetch_assoc($result);

$points = $data['total_points'];

if ($points == NULL) {
    $points = 0;
}

$currentUserId = (int) $_SESSION['user_id'];

$leaderboardResult = mysqli_query(
    $conn,
    "SELECT u.id, u.fullname, u.email,
    COALESCE(SUM(r.points), 0) AS total_points,
    COUNT(r.id) AS reward_entries
    FROM users u
    LEFT JOIN rewards r ON r.user_id = u.id
    WHERE u.role = 'community_member'
    GROUP BY u.id, u.fullname, u.email
    ORDER BY total_points DESC, u.fullname ASC"
);

$leaders = [];

if ($leaderboardResult) {
    while ($row = mysqli_fetch_assoc($leaderboardResult)) {
        $leaders[] = $row;
    }
}

$currentRank = null;
$currentPoints = 0;
$totalMembers = count($leaders);
$rank = 0;
$previousPoints = null;

foreach ($leaders as $index => $member) {
    $memberPoints = (int) $member['total_points'];

    if ($previousPoints === null || $memberPoints !== $previousPoints) {
        $rank = $index + 1;
        $previousPoints = $memberPoints;
    }

    if ((int) $member['id'] === $currentUserId) {
        $currentRank = $rank;
        $currentPoints = $memberPoints;
        break;
    }
}

$unreadNotifications = getUnreadNotificationCount($conn, (int) $_SESSION['user_id'], 'community_member');
$loginSuccessMessage = popFlashMessage('flash_success');

?>

<!DOCTYPE html>
<html>

<head>
    <title>Community Overview</title>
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

            <section class="card content-panel">
                <h1>Community Overview & Leaderboard</h1>

                <?php if ($loginSuccessMessage !== '') { ?>
                    <p class="badge approved"><?php echo htmlspecialchars($loginSuccessMessage); ?></p>
                <?php } ?>

                <h3>Welcome <?php echo $_SESSION['fullname']; ?></h3>

                <div class="metrics">
                    <div class="metric">
                        <span class="label">Points</span>
                        <span class="value"><?php echo $points; ?></span>
                    </div>
                    <div class="metric">
                        <span class="label">Unread Notifications</span>
                        <span class="value"><?php echo $unreadNotifications; ?></span>
                    </div>
                </div>

                <h2>Community Leaderboard</h2>
                <p class="small-muted">Rankings are based on total points earned from successful reports.</p>
                <p id="liveStatus" class="small-muted leaderboard-live-bar">Live updates every 15 seconds.</p>

                <div class="metrics">
                    <div class="metric">
                        <span class="label">Your Rank</span>
                        <span id="yourRankValue" class="value"><?php echo $currentRank === null ? '-' : '#' . $currentRank; ?></span>
                    </div>
                    <div class="metric">
                        <span class="label">Your Points</span>
                        <span id="yourPointsValue" class="value"><?php echo $currentPoints; ?></span>
                    </div>
                    <div class="metric">
                        <span class="label">Community Members Ranked</span>
                        <span id="memberCountValue" class="value"><?php echo $totalMembers; ?></span>
                    </div>
                </div>

                <table>
                    <tr>
                        <th>Rank</th>
                        <th>Member</th>
                        <th>Email</th>
                        <th>Total Points</th>
                        <th>Reward Entries</th>
                    </tr>
                    <tbody id="leaderboardBody">
                        <?php
                        $rank = 0;
                        $previousPoints = null;

                        foreach ($leaders as $index => $member) {
                            $memberPoints = (int) $member['total_points'];

                            if ($previousPoints === null || $memberPoints !== $previousPoints) {
                                $rank = $index + 1;
                                $previousPoints = $memberPoints;
                            }

                            $isCurrentUser = (int) $member['id'] === $currentUserId;
                            ?>

                            <tr<?php echo $isCurrentUser ? ' class="me-row"' : ''; ?>>
                                <td><span class="rank-chip">#<?php echo $rank; ?></span></td>
                                <td><?php echo htmlspecialchars($member['fullname']); ?><?php echo $isCurrentUser ? ' (You)' : ''; ?></td>
                                <td><?php echo htmlspecialchars($member['email']); ?></td>
                                <td><strong><?php echo $memberPoints; ?></strong></td>
                                <td><?php echo (int) $member['reward_entries']; ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </section>
        </div>
    </main>

    <script>
        (function () {
            var yourRankValue = document.getElementById('yourRankValue');
            var yourPointsValue = document.getElementById('yourPointsValue');
            var memberCountValue = document.getElementById('memberCountValue');
            var leaderboardBody = document.getElementById('leaderboardBody');
            var liveStatus = document.getElementById('liveStatus');

            function escapeHtml(text) {
                return String(text)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function renderRows(leaders) {
                if (!Array.isArray(leaders) || leaders.length === 0) {
                    leaderboardBody.innerHTML = '<tr><td colspan="5" class="small-muted center">No community members found.</td></tr>';
                    return;
                }

                var rows = leaders.map(function (member) {
                    var rowClass = member.is_current_user ? ' class="me-row"' : '';
                    var nameLabel = escapeHtml(member.fullname) + (member.is_current_user ? ' (You)' : '');

                    return '<tr' + rowClass + '>' +
                        '<td><span class="rank-chip">#' + member.rank + '</span></td>' +
                        '<td>' + nameLabel + '</td>' +
                        '<td>' + escapeHtml(member.email) + '</td>' +
                        '<td><strong>' + Number(member.total_points) + '</strong></td>' +
                        '<td>' + Number(member.reward_entries) + '</td>' +
                        '</tr>';
                }).join('');

                leaderboardBody.innerHTML = rows;
            }

            function setLiveStatus(message, isError) {
                liveStatus.textContent = message;
                liveStatus.classList.toggle('live-error', !!isError);
            }

            function refreshLeaderboard() {
                fetch('leaderboard_data.php', {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    cache: 'no-store'
                })
                    .then(function (response) {
                        if (!response.ok) {
                            throw new Error('Request failed with status ' + response.status);
                        }

                        return response.json();
                    })
                    .then(function (data) {
                        yourRankValue.textContent = data.current_user.rank === null ? '-' : '#' + data.current_user.rank;
                        yourPointsValue.textContent = Number(data.current_user.points);
                        memberCountValue.textContent = Number(data.total_members);
                        renderRows(data.leaders);

                        var time = new Date(data.generated_at);
                        setLiveStatus('Live updates every 15 seconds. Last synced at ' + time.toLocaleTimeString() + '.', false);
                    })
                    .catch(function () {
                        setLiveStatus('Live updates paused. Could not sync leaderboard right now.', true);
                    });
            }

            setInterval(refreshLeaderboard, 15000);
            refreshLeaderboard();
        })();
    </script>
</body>

</html>