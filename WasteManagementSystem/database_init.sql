-- Waste Management System base schema bootstrap
-- Safe to run multiple times.

CREATE DATABASE IF NOT EXISTS waste_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE waste_management;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fullname VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL DEFAULT 'community_member',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_email (email)
);

CREATE TABLE IF NOT EXISTS reports (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    image VARCHAR(255) NULL,
    location VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    status VARCHAR(60) NOT NULL DEFAULT 'Pending',
    risk_level VARCHAR(12) NOT NULL DEFAULT 'Unrated',
    route_mode VARCHAR(30) NULL,
    volunteer_open_until DATETIME NULL,
    assigned_user_id INT NULL,
    collector_user_id INT NULL,
    cleanup_completed_at DATETIME NULL,
    cleanup_verified_at DATETIME NULL,
    collection_completed_at DATETIME NULL,
    delivered_at DATETIME NULL,
    after_image VARCHAR(255) NULL,
    delivery_proof VARCHAR(255) NULL,
    collection_note TEXT NULL,
    delivery_note TEXT NULL,
    verification_note TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reports_user (user_id),
    INDEX idx_reports_status (status),
    INDEX idx_reports_collector (collector_user_id)
);

CREATE TABLE IF NOT EXISTS rewards (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    points INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rewards_user (user_id)
);

-- Local fallback admin account for first login.
-- Email: admin@waste.local
-- Password: Admin@123
INSERT INTO users (fullname, email, password, role)
SELECT 'System Admin', 'admin@waste.local', 'Admin@123', 'admin'
WHERE NOT EXISTS (
    SELECT 1 FROM users WHERE email = 'admin@waste.local'
);
