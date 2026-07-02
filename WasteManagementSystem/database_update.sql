-- Waste Management System database update script
-- Run this script in phpMyAdmin SQL tab or MySQL CLI

USE waste_management;

-- Ensure role column supports all role values.
ALTER TABLE users
MODIFY COLUMN role VARCHAR(50) NOT NULL;

UPDATE users
SET role='community_member'
WHERE role IS NULL OR role='';

-- Cleanup events and notifications
CREATE TABLE IF NOT EXISTS cleanup_events (
	id INT AUTO_INCREMENT PRIMARY KEY,
	title VARCHAR(150) NOT NULL,
	location VARCHAR(200) NOT NULL,
	details TEXT NOT NULL,
	event_date DATE NOT NULL,
	registration_deadline DATE NOT NULL,
	status VARCHAR(20) NOT NULL DEFAULT 'Scheduled',
	created_by INT NOT NULL,
	created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS cleanup_notifications (
	id INT AUTO_INCREMENT PRIMARY KEY,
	title VARCHAR(150) NOT NULL,
	message TEXT NOT NULL,
	event_id INT NULL,
	target_role VARCHAR(40) NOT NULL DEFAULT 'community_member',
	created_by INT NOT NULL,
	created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS cleanup_participants (
	id INT AUTO_INCREMENT PRIMARY KEY,
	event_id INT NOT NULL,
	user_id INT NOT NULL,
	joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
	attended TINYINT(1) NOT NULL DEFAULT 0,
	points_awarded TINYINT(1) NOT NULL DEFAULT 0,
	awarded_at DATETIME NULL,
	UNIQUE KEY unique_event_user (event_id, user_id)
);

-- Pickup points and collection workflow
CREATE TABLE IF NOT EXISTS pickup_points (
	id INT AUTO_INCREMENT PRIMARY KEY,
	point_name VARCHAR(120) NOT NULL,
	zone_name VARCHAR(120) NOT NULL,
	location_note VARCHAR(255) NOT NULL,
	sorting_rules TEXT NOT NULL,
	is_active TINYINT(1) NOT NULL DEFAULT 1,
	created_by INT NOT NULL,
	created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pickup_tasks (
	id INT AUTO_INCREMENT PRIMARY KEY,
	pickup_point_id INT NOT NULL,
	collector_user_id INT NOT NULL,
	scheduled_date DATE NOT NULL,
	status VARCHAR(30) NOT NULL DEFAULT 'Pending Collection',
	collector_note TEXT NULL,
	updated_at DATETIME NULL,
	created_by INT NOT NULL,
	created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pickup_sorting_logs (
	id INT AUTO_INCREMENT PRIMARY KEY,
	pickup_task_id INT NOT NULL,
	pickup_point_id INT NOT NULL,
	logged_by INT NOT NULL,
	organic_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
	recyclable_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
	residual_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
	hazardous_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
	contamination_level VARCHAR(20) NOT NULL DEFAULT 'Low',
	note TEXT NULL,
	logged_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS workflow_notifications (
	id INT AUTO_INCREMENT PRIMARY KEY,
	title VARCHAR(180) NOT NULL,
	message TEXT NOT NULL,
	sender_user_id INT NOT NULL,
	recipient_user_id INT NULL,
	recipient_role VARCHAR(40) NULL,
	related_type VARCHAR(40) NULL,
	related_id INT NULL,
	is_read TINYINT(1) NOT NULL DEFAULT 0,
	created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE reports ADD COLUMN IF NOT EXISTS collector_user_id INT NULL;
ALTER TABLE reports ADD COLUMN IF NOT EXISTS collection_completed_at DATETIME NULL;
ALTER TABLE reports ADD COLUMN IF NOT EXISTS delivered_at DATETIME NULL;
ALTER TABLE reports ADD COLUMN IF NOT EXISTS delivery_proof VARCHAR(255) NULL;
ALTER TABLE reports ADD COLUMN IF NOT EXISTS collection_note TEXT NULL;
ALTER TABLE reports ADD COLUMN IF NOT EXISTS delivery_note TEXT NULL;

DROP PROCEDURE IF EXISTS add_index_if_missing;

DELIMITER $$
CREATE PROCEDURE add_index_if_missing(
	IN p_table VARCHAR(64),
	IN p_index VARCHAR(64),
	IN p_cols VARCHAR(255)
)
BEGIN
	IF NOT EXISTS (
		SELECT 1
		FROM information_schema.statistics
		WHERE table_schema = DATABASE()
		  AND table_name = p_table
		  AND index_name = p_index
	) THEN
		SET @index_sql = CONCAT(
			'CREATE INDEX ',
			p_index,
			' ON ',
			p_table,
			'(',
			p_cols,
			')'
		);
		PREPARE stmt FROM @index_sql;
		EXECUTE stmt;
		DEALLOCATE PREPARE stmt;
	END IF;
END $$
DELIMITER ;

CALL add_index_if_missing('cleanup_events', 'idx_cleanup_events_event_date', 'event_date');
CALL add_index_if_missing('cleanup_events', 'idx_cleanup_events_created_by', 'created_by');

CALL add_index_if_missing('cleanup_notifications', 'idx_cleanup_notifications_event_id', 'event_id');
CALL add_index_if_missing('cleanup_notifications', 'idx_cleanup_notifications_target_role', 'target_role');
CALL add_index_if_missing('cleanup_notifications', 'idx_cleanup_notifications_created_at', 'created_at');

CALL add_index_if_missing('cleanup_participants', 'idx_cleanup_participants_event_id', 'event_id');
CALL add_index_if_missing('cleanup_participants', 'idx_cleanup_participants_user_id', 'user_id');

CALL add_index_if_missing('pickup_points', 'idx_pickup_points_zone', 'zone_name');
CALL add_index_if_missing('pickup_tasks', 'idx_pickup_tasks_collector', 'collector_user_id');
CALL add_index_if_missing('pickup_tasks', 'idx_pickup_tasks_point', 'pickup_point_id');
CALL add_index_if_missing('pickup_tasks', 'idx_pickup_tasks_date', 'scheduled_date');
CALL add_index_if_missing('pickup_sorting_logs', 'idx_pickup_sorting_logs_task', 'pickup_task_id');
CALL add_index_if_missing('pickup_sorting_logs', 'idx_pickup_sorting_logs_point', 'pickup_point_id');
CALL add_index_if_missing('workflow_notifications', 'idx_workflow_notifications_user', 'recipient_user_id');
CALL add_index_if_missing('workflow_notifications', 'idx_workflow_notifications_role', 'recipient_role');
CALL add_index_if_missing('workflow_notifications', 'idx_workflow_notifications_read', 'is_read');
CALL add_index_if_missing('reports', 'idx_reports_collector_user', 'collector_user_id');

DROP PROCEDURE IF EXISTS add_index_if_missing;

-- Done.
