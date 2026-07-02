<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireRole(string $role): void
{
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        header("Location: ../login.php?error=Please+log+in+first");
        exit;
    }

    if ($_SESSION['role'] !== $role) {
        header("Location: ../login.php?error=Access+denied+for+this+section");
        exit;
    }
}

?>