<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireRole('admin');

$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = (int) ($_POST['user_id'] ?? 0);

    if ($userId <= 0) {
        $feedback = 'Invalid user selected.';
        $feedbackType = 'rejected';
    } elseif ($action === 'update_role') {
        $newRole = $_POST['role'] ?? '';
        $allowedRoles = ['community_member', 'garbage_collector', 'environmental_officer', 'admin'];

        if (!in_array($newRole, $allowedRoles, true)) {
            $feedback = 'Invalid role selected.';
            $feedbackType = 'rejected';
        } else {
            $escapedRole = mysqli_real_escape_string($conn, $newRole);
            $updateSql = "UPDATE users SET role='$escapedRole' WHERE id='$userId'";

            if (mysqli_query($conn, $updateSql)) {
                $feedback = 'User role updated successfully.';
            } else {
                $feedback = 'Unable to update user role.';
                $feedbackType = 'rejected';
            }
        }
    } elseif ($action === 'delete_user') {
        if (isset($_SESSION['user_id']) && $userId === (int) $_SESSION['user_id']) {
            $feedback = 'You cannot delete your own admin account.';
            $feedbackType = 'rejected';
        } else {
            $deleteSql = "DELETE FROM users WHERE id='$userId'";

            if (mysqli_query($conn, $deleteSql)) {
                $feedback = 'User deleted successfully.';
            } else {
                $feedback = 'Unable to delete user.';
                $feedbackType = 'rejected';
            }
        }
    }
}

$result = mysqli_query(
    $conn,
    "SELECT * FROM users"
);

?>

<!DOCTYPE html>
<html>

<head>
    <title>Manage Users</title>
    <link rel="stylesheet" href="../css/theme.css">
</head>

<body>
    <main class="page">
        <section class="card">
            <h2>Manage Users</h2>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <table>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Actions</th>
                </tr>

                <?php

                while ($row = mysqli_fetch_assoc($result)) {

                    ?>

                    <tr>

                        <td>
                            <?php echo $row['id']; ?>
                        </td>

                        <td>
                            <?php echo $row['fullname']; ?>
                        </td>

                        <td>
                            <?php echo $row['email']; ?>
                        </td>

                        <td>
                            <?php echo $row['role']; ?>
                        </td>

                        <td>
                            <form action="manage_users.php" method="POST"
                                style="display: inline-flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <input type="hidden" name="action" value="update_role">
                                <input type="hidden" name="user_id" value="<?php echo $row['id']; ?>">
                                <select name="role" style="width: auto; margin-bottom: 0; min-width: 180px;">
                                    <option value="community_member" <?php echo $row['role'] === 'community_member' ? 'selected' : ''; ?>>Community Member</option>
                                    <option value="garbage_collector" <?php echo $row['role'] === 'garbage_collector' ? 'selected' : ''; ?>>Garbage Collector</option>
                                    <option value="environmental_officer" <?php echo $row['role'] === 'environmental_officer' ? 'selected' : ''; ?>>Environmental Officer</option>
                                    <option value="admin" <?php echo $row['role'] === 'admin' ? 'selected' : ''; ?>>
                                        Administrator</option>
                                </select>
                                <button type="submit">Save Role</button>
                            </form>

                            <form action="manage_users.php" method="POST" style="display: inline-flex; margin-top: 8px;"
                                onsubmit="return confirm('Delete this user? This action cannot be undone.');">
                                <input type="hidden" name="action" value="delete_user">
                                <input type="hidden" name="user_id" value="<?php echo $row['id']; ?>">
                                <button type="submit" class="btn-danger">Delete User</button>
                            </form>
                        </td>

                    </tr>

                    <?php

                }

                ?>

            </table>

            <div class="inline-actions">
                <a class="btn" href="dashboard.php">Back to Dashboard</a>
                <a class="btn btn-danger" href="../logout.php">Logout</a>
            </div>
        </section>
    </main>
</body>

</html>