<?php

function ensureUserSafeWordColumn($conn)
{
    $columnExists = false;
    $result = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'safe_word_hash'");

    if ($result && mysqli_num_rows($result) > 0) {
        $columnExists = true;
    }

    if ($columnExists) {
        return true;
    }

    return mysqli_query($conn, "ALTER TABLE users ADD COLUMN safe_word_hash VARCHAR(255) NULL AFTER password") === true;
}

function ensurePasswordResetTable($conn)
{
    $sql = "CREATE TABLE IF NOT EXISTS password_resets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_password_resets_user_id (user_id),
        UNIQUE KEY uq_password_resets_token_hash (token_hash),
        CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    return mysqli_query($conn, $sql) === true;
}

function createPasswordResetToken($conn, $email, $safeWord)
{
    $email = strtolower(trim((string) $email));
    $safeWord = trim((string) $safeWord);

    if ($email === '' || $safeWord === '') {
        return '';
    }

    if (!ensureUserSafeWordColumn($conn)) {
        return '';
    }

    $userStmt = mysqli_prepare($conn, "SELECT id, safe_word_hash FROM users WHERE LOWER(TRIM(email)) = ? LIMIT 1");
    if ($userStmt === false) {
        return '';
    }

    mysqli_stmt_bind_param($userStmt, 's', $email);
    mysqli_stmt_execute($userStmt);
    mysqli_stmt_bind_result($userStmt, $userId, $safeWordHash);
    $found = mysqli_stmt_fetch($userStmt);
    mysqli_stmt_close($userStmt);

    if (!$found || (int) $userId <= 0) {
        return '';
    }

    $safeWordHash = (string) ($safeWordHash ?? '');
    if ($safeWordHash === '' || !password_verify($safeWord, $safeWordHash)) {
        return '';
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $userId = (int) $userId;

    mysqli_query(
        $conn,
        "UPDATE password_resets SET used_at=NOW() WHERE user_id='$userId' AND used_at IS NULL"
    );

    $insertStmt = mysqli_prepare(
        $conn,
        "INSERT INTO password_resets(user_id, token_hash, expires_at) VALUES(?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
    );

    if ($insertStmt === false) {
        return '';
    }

    mysqli_stmt_bind_param($insertStmt, 'is', $userId, $tokenHash);
    $ok = mysqli_stmt_execute($insertStmt);
    mysqli_stmt_close($insertStmt);

    if (!$ok) {
        return '';
    }

    return $token;
}

function getValidPasswordResetRecord($conn, $token)
{
    $token = trim((string) $token);

    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        return null;
    }

    $tokenHash = hash('sha256', $token);

    $stmt = mysqli_prepare(
        $conn,
        "SELECT pr.id, pr.user_id, u.email
        FROM password_resets pr
        INNER JOIN users u ON u.id = pr.user_id
        WHERE pr.token_hash = ?
        AND pr.used_at IS NULL
        AND pr.expires_at >= NOW()
        LIMIT 1"
    );

    if ($stmt === false) {
        return null;
    }

    mysqli_stmt_bind_param($stmt, 's', $tokenHash);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_bind_result($stmt, $resetId, $userId, $email);

    $row = null;
    if (mysqli_stmt_fetch($stmt)) {
        $row = [
            'reset_id' => (int) $resetId,
            'user_id' => (int) $userId,
            'email' => (string) $email
        ];
    }

    mysqli_stmt_close($stmt);

    return $row;
}

function completePasswordReset($conn, $resetId, $userId, $passwordHash)
{
    $resetId = (int) $resetId;
    $userId = (int) $userId;

    if ($resetId <= 0 || $userId <= 0 || trim((string) $passwordHash) === '') {
        return false;
    }

    mysqli_begin_transaction($conn);

    $updateUserStmt = mysqli_prepare($conn, "UPDATE users SET password=? WHERE id=? LIMIT 1");
    if ($updateUserStmt === false) {
        mysqli_rollback($conn);
        return false;
    }

    mysqli_stmt_bind_param($updateUserStmt, 'si', $passwordHash, $userId);
    $userUpdated = mysqli_stmt_execute($updateUserStmt);
    mysqli_stmt_close($updateUserStmt);

    if (!$userUpdated) {
        mysqli_rollback($conn);
        return false;
    }

    $consumeStmt = mysqli_prepare(
        $conn,
        "UPDATE password_resets SET used_at=NOW() WHERE id=? AND user_id=? AND used_at IS NULL LIMIT 1"
    );

    if ($consumeStmt === false) {
        mysqli_rollback($conn);
        return false;
    }

    mysqli_stmt_bind_param($consumeStmt, 'ii', $resetId, $userId);
    $consumed = mysqli_stmt_execute($consumeStmt);
    $affected = mysqli_stmt_affected_rows($consumeStmt);
    mysqli_stmt_close($consumeStmt);

    if (!$consumed || $affected !== 1) {
        mysqli_rollback($conn);
        return false;
    }

    mysqli_commit($conn);
    return true;
}

?>
