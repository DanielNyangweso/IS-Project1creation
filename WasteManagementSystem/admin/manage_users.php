<?php

session_start();

include("../config/db.php");
include("../config/auth.php");

requireAnyRole(['admin', 'account_admin']);

function ensureUsersIsActiveColumn(mysqli $conn): void
{
    $columnCheck = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'is_active'");

    if (!$columnCheck || mysqli_num_rows($columnCheck) === 0) {
        mysqli_query(
            $conn,
            "ALTER TABLE users
            ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1"
        );
    }
}

ensureUsersIsActiveColumn($conn);

$feedback = '';
$feedbackType = 'approved';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = (int) ($_POST['user_id'] ?? 0);

    if ($action === 'create_user') {
        $fullname = trim($_POST['fullname'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $role = $_POST['role'] ?? '';
        $allowedCreateRoles = [
            'community_member',
            'garbage_collector',
            'environmental_officer',
            'admin',
            'account_admin',
            'operations_admin',
            'communications_admin'
        ];

        if ($fullname === '' || $email === '' || $password === '' || $confirmPassword === '' || $role === '') {
            $feedback = 'All account creation fields are required.';
            $feedbackType = 'rejected';
        } elseif (!preg_match('/^\S+\s+\S+.*$/', $fullname)) {
            $feedback = 'Please enter at least two names for the new user.';
            $feedbackType = 'rejected';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strpos($email, '@') === false) {
            $feedback = 'Please provide a valid email address with the @ symbol.';
            $feedbackType = 'rejected';
        } elseif (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
            $feedback = 'Password must be 8+ chars with an uppercase letter and a symbol.';
            $feedbackType = 'rejected';
        } elseif ($password !== $confirmPassword) {
            $feedback = 'Passwords do not match.';
            $feedbackType = 'rejected';
        } elseif (!in_array($role, $allowedCreateRoles, true)) {
            $feedback = 'Invalid role selected for account creation.';
            $feedbackType = 'rejected';
        } else {
            $escapedName = mysqli_real_escape_string($conn, $fullname);
            $escapedEmail = mysqli_real_escape_string($conn, $email);
            $escapedRole = mysqli_real_escape_string($conn, $role);
            $escapedPassword = mysqli_real_escape_string($conn, password_hash($password, PASSWORD_DEFAULT));

            $existingStmt = mysqli_prepare(
                $conn,
                "SELECT id, role, email FROM users WHERE LOWER(TRIM(email)) = ? LIMIT 1"
            );

            if ($existingStmt === false) {
                $feedback = 'Unable to validate email uniqueness right now.';
                $feedbackType = 'rejected';
            } else {
                mysqli_stmt_bind_param($existingStmt, 's', $email);
                mysqli_stmt_execute($existingStmt);
                mysqli_stmt_bind_result($existingStmt, $existingId, $existingRole, $existingEmail);
                mysqli_stmt_store_result($existingStmt);

                if (mysqli_stmt_num_rows($existingStmt) > 0) {
                    mysqli_stmt_fetch($existingStmt);
                    $feedback = 'An account with that email already exists (User ID: ' . (int) $existingId . ', Role: ' . $existingRole . ', Stored Email: ' . $existingEmail . ').';
                    $feedbackType = 'rejected';
                } else {
                $insertSql = "INSERT INTO users(fullname, email, password, role)
                VALUES('$escapedName', '$escapedEmail', '$escapedPassword', '$escapedRole')";

                if (mysqli_query($conn, $insertSql)) {
                    $feedback = 'User account created successfully.';
                } else {
                    $feedback = 'Unable to create user account.';
                    $feedbackType = 'rejected';
                }
            }

                mysqli_stmt_close($existingStmt);
            }
        }
    } elseif ($userId <= 0) {
        $feedback = 'Invalid user selected.';
        $feedbackType = 'rejected';
    } elseif ($action === 'toggle_account_status') {
        $newStatus = $_POST['new_status'] ?? '';
        $allowedStatuses = ['0', '1'];

        if (!in_array($newStatus, $allowedStatuses, true)) {
            $feedback = 'Invalid account status requested.';
            $feedbackType = 'rejected';
        } elseif (isset($_SESSION['user_id']) && $userId === (int) $_SESSION['user_id'] && $newStatus === '0') {
            $feedback = 'You cannot disable your own admin account.';
            $feedbackType = 'rejected';
        } else {
            $updateSql = "UPDATE users SET is_active='$newStatus' WHERE id='$userId'";

            if (mysqli_query($conn, $updateSql)) {
                $feedback = $newStatus === '0' ? 'Account disabled successfully.' : 'Account enabled successfully.';
            } else {
                $feedback = 'Unable to update account status.';
                $feedbackType = 'rejected';
            }
        }
    }
}

$searchTerm = trim($_GET['search'] ?? '');

$page = (int) ($_GET['page'] ?? 1);
if ($page < 1) {
    $page = 1;
}

$usersPerPage = 10;
$whereClauses = ['1=1'];

if ($searchTerm !== '') {
    $escapedSearch = mysqli_real_escape_string($conn, $searchTerm);
    $whereClauses[] = "(fullname LIKE '%$escapedSearch%' OR email LIKE '%$escapedSearch%')";
}

$whereSql = implode(' AND ', $whereClauses);

$countResult = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total_users FROM users WHERE $whereSql"
);

$totalUsers = 0;
if ($countResult && mysqli_num_rows($countResult) === 1) {
    $countRow = mysqli_fetch_assoc($countResult);
    $totalUsers = (int) ($countRow['total_users'] ?? 0);
}

$totalPages = max(1, (int) ceil($totalUsers / $usersPerPage));
if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $usersPerPage;

$result = mysqli_query(
    $conn,
    "SELECT * FROM users
    WHERE $whereSql
    ORDER BY id ASC
    LIMIT $usersPerPage OFFSET $offset"
);

$baseQueryParams = [];
if ($searchTerm !== '') {
    $baseQueryParams['search'] = $searchTerm;
}

$adminNavLinks = getAdminNavLinks((string) $_SESSION['role']);

function buildUserListPageLink(array $baseQueryParams, int $page): string
{
    $query = $baseQueryParams;
    $query['page'] = $page;
    return 'manage_users.php?' . http_build_query($query);
}

?>

<!DOCTYPE html>
<html>

<head>
    <title>Manage Users</title>
    <link rel="stylesheet" href="../css/theme.css">
    <style>
        .user-filters {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 10px;
            margin: 12px 0;
        }

        .table-tools {
            margin-top: 16px;
        }

        .pager {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 10px 0;
            flex-wrap: wrap;
        }

        .row-actions {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
    </style>
</head>

<body>
    <main class="page">
        <div class="with-sidebar">
            <aside class="card sidebar-nav">
                <div class="nav-links">
                    <?php foreach ($adminNavLinks as $link) { ?>
                        <a class="btn<?php echo !empty($link['isDanger']) ? ' btn-danger' : ''; ?>" href="<?php echo htmlspecialchars($link['href']); ?>"><?php echo htmlspecialchars($link['label']); ?></a>
                    <?php } ?>
                </div>
            </aside>

            <section class="card content-panel">
                <h2>User Accounts</h2>

            <?php if ($feedback !== '') { ?>
                <p class="badge <?php echo $feedbackType; ?>"><?php echo htmlspecialchars($feedback); ?></p>
            <?php } ?>

            <?php if ($page === 1) { ?>
                <h3>Create User Account</h3>
                <form id="createUserForm" class="js-account-requirements" action="manage_users.php" method="POST" novalidate>
                    <input type="hidden" name="action" value="create_user">

                    <label for="fullname">Full Name</label>
                    <input id="fullname" type="text" name="fullname" required>
                    <p class="field-error hidden" data-error-for="fullname"></p>

                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" required>
                    <p class="field-error hidden" data-error-for="email"></p>

                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" minlength="8" required>
                    <div class="requirements-box" aria-live="polite">
                        <p class="small-muted">Password requirements:</p>
                        <ul class="requirements-list">
                            <li class="req-missing" data-req="length">At least 8 characters</li>
                            <li class="req-missing" data-req="upper">At least one uppercase letter</li>
                            <li class="req-missing" data-req="symbol">At least one symbol (for example: ! @ # $)</li>
                        </ul>
                    </div>
                    <p class="field-error hidden" data-error-for="password"></p>

                    <label for="confirm_password">Confirm Password</label>
                    <input id="confirm_password" type="password" name="confirm_password" minlength="8" required>
                    <p class="field-error hidden" data-error-for="confirm_password"></p>

                    <label for="role">Role</label>
                    <select id="role" name="role" required>
                        <option value="community_member">Community Member</option>
                        <option value="garbage_collector">Garbage Collector</option>
                        <option value="environmental_officer">Environmental Officer</option>
                        <option value="admin">Administrator</option>
                        <option value="account_admin">Account Admin</option>
                        <option value="operations_admin">Operations Admin</option>
                        <option value="communications_admin">Communications Admin</option>
                    </select>

                    <button type="submit">Create User</button>
                </form>
            <?php } ?>

            <div class="table-tools">
                <h3>Existing Users</h3>
                <form action="manage_users.php" method="GET">
                    <div class="user-filters">
                        <div>
                            <label for="search">Search Name or Email</label>
                            <input id="search" type="text" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>" placeholder="Type name or email">
                        </div>
                    </div>
                    <div class="inline-actions">
                        <button type="submit">Apply Filter</button>
                        <a class="btn" href="manage_users.php">Reset</a>
                    </div>
                </form>
                <p class="small-muted">Showing <?php echo (int) $totalUsers; ?> user(s), page <?php echo (int) $page; ?> of <?php echo (int) $totalPages; ?>.</p>
            </div>

            <div class="pager">
                <?php if ($page > 1) { ?>
                    <a class="btn" href="<?php echo htmlspecialchars(buildUserListPageLink($baseQueryParams, $page - 1)); ?>">Previous</a>
                <?php } ?>
                <?php if ($page < $totalPages) { ?>
                    <a class="btn" href="<?php echo htmlspecialchars(buildUserListPageLink($baseQueryParams, $page + 1)); ?>">Next</a>
                <?php } ?>
            </div>

            <table>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>

                <?php
                $hasRows = false;
                while ($row = mysqli_fetch_assoc($result)) {
                    $hasRows = true;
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
                            <?php
                            $isActive = (int) ($row['is_active'] ?? 1) === 1;
                            ?>
                            <span class="badge <?php echo $isActive ? 'approved' : 'rejected'; ?>"><?php echo $isActive ? 'Active' : 'Disabled'; ?></span>
                        </td>

                        <td>
                            <?php if ($isActive) { ?>
                                <form class="row-actions" action="manage_users.php" method="POST"
                                    onsubmit="return confirm('Disable this account? The user will not be able to log in.');">
                                    <input type="hidden" name="action" value="toggle_account_status">
                                    <input type="hidden" name="user_id" value="<?php echo $row['id']; ?>">
                                    <input type="hidden" name="new_status" value="0">
                                    <button type="submit" class="btn-danger">Disable Account</button>
                                </form>
                            <?php } else { ?>
                                <form class="row-actions" action="manage_users.php" method="POST">
                                    <input type="hidden" name="action" value="toggle_account_status">
                                    <input type="hidden" name="user_id" value="<?php echo $row['id']; ?>">
                                    <input type="hidden" name="new_status" value="1">
                                    <button type="submit">Enable Account</button>
                                </form>
                            <?php } ?>
                        </td>

                    </tr>

                    <?php
                }

                if (!$hasRows) {
                    ?>
                    <tr>
                        <td colspan="6" class="small-muted center">No users found for the selected filters.</td>
                    </tr>
                    <?php

                }

                ?>

            </table>

            </section>
        </div>
    </main>
    <script src="../js/account-form-validation.js"></script>
</body>

</html>