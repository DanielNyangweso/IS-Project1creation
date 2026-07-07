<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireRole('community_member');

header('Content-Type: application/json; charset=utf-8');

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

if ($leaderboardResult === false) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Unable to load leaderboard data.'
    ]);
    exit;
}

$leaders = [];

while ($row = mysqli_fetch_assoc($leaderboardResult)) {
    $leaders[] = $row;
}

$rank = 0;
$previousPoints = null;
$currentRank = null;
$currentPoints = 0;
$payloadLeaders = [];

foreach ($leaders as $index => $member) {
    $points = (int) $member['total_points'];

    if ($previousPoints === null || $points !== $previousPoints) {
        $rank = $index + 1;
        $previousPoints = $points;
    }

    $memberId = (int) $member['id'];
    $isCurrentUser = $memberId === $currentUserId;

    if ($isCurrentUser) {
        $currentRank = $rank;
        $currentPoints = $points;
    }

    $payloadLeaders[] = [
        'id' => $memberId,
        'rank' => $rank,
        'fullname' => $member['fullname'],
        'email' => $member['email'],
        'total_points' => $points,
        'reward_entries' => (int) $member['reward_entries'],
        'is_current_user' => $isCurrentUser
    ];
}

echo json_encode([
    'generated_at' => gmdate('c'),
    'total_members' => count($payloadLeaders),
    'current_user' => [
        'rank' => $currentRank,
        'points' => $currentPoints
    ],
    'leaders' => $payloadLeaders
]);

?>