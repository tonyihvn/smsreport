-- SMS Report Database - Simplified Schema
-- Only 3 tables: users, facilities, sent_messages

CREATE DATABASE IF NOT EXISTS smsreportdb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE smsreportdb;

-- Disable foreign key checks to allow dropping tables
SET FOREIGN_KEY_CHECKS = 0;

-- Drop existing tables if they exist
DROP TABLE IF EXISTS sent_messages;
DROP TABLE IF EXISTS sms_messages;
DROP TABLE IF EXISTS smslive247_reports;
DROP TABLE IF EXISTS openmrs_sms_submissions;
DROP TABLE IF EXISTS patient_retention;
DROP TABLE IF EXISTS sms_send_log;
DROP TABLE IF EXISTS sms_sync_log;
DROP TABLE IF EXISTS sync_logs;
DROP TABLE IF EXISTS facilities;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS app_settings;

-- Re-enable foreign key checks
SET FOREIGN_KEY_CHECKS = 1;

-- Settings table - for storing app configuration
CREATE TABLE app_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value LONGTEXT,
    description VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_setting_key (setting_key)
);

-- Users table - for application authentication
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL COMMENT 'Bcrypt hashed password',
    facility_datim_code VARCHAR(11) COMMENT 'Associated facility DATIM code (NULL for admin)',
    api_key VARCHAR(255) UNIQUE COMMENT 'API key for external facility access',
    role VARCHAR(50) DEFAULT 'user' COMMENT 'admin, facility, viewer',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_api_key (api_key)
);

INSERT INTO app_settings (setting_key, setting_value, description) VALUES
('last_sync_date', '2026-01-01 00:00:00', 'Last successful API sync timestamp'),
('sync_interval_minutes', '60', 'Minutes between automatic syncs'),
('api_page_size', '500', 'Number of records to fetch per API call'),
('enable_auto_sync', '1', 'Enable automatic background sync (1=yes, 0=no)'),
('facility_datim_suffix', 'F:', 'Prefix for facility DATIM code in message text'),
('current_gateway', 'smslive247', 'Default gateway used for sending and syncing')
ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value);

-- Facilities table - maps DATIM codes to facility names
CREATE TABLE facilities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    datim_code VARCHAR(11) UNIQUE NOT NULL COMMENT '11-character DATIM code',
    facility_name VARCHAR(255) NOT NULL,
    region VARCHAR(100),
    district VARCHAR(100),
    contact_email VARCHAR(255),
    contact_phone VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_datim_code (datim_code)
);

-- Sent Messages table - SMS messages sent from facilities
CREATE TABLE sent_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id_pk VARCHAR(100) UNIQUE NOT NULL COMMENT 'Unique message identifier from facility',
    pepfar_id VARCHAR(100) COMMENT 'PEPFAR identifier if applicable',
    patient_id VARCHAR(100) COMMENT 'Patient/Client identifier',
    facility_datim_code VARCHAR(11) NOT NULL COMMENT 'Source facility DATIM code',
    facility_id INT COMMENT 'Reference to facilities table',
    message_body LONGTEXT,
    date_sent DATETIME,
    gateway_id VARCHAR(100) COMMENT 'SMS gateway identifier',
    message_id VARCHAR(100) COMMENT 'Message ID from gateway',
    delivery_status VARCHAR(50) COMMENT 'pending, sent, delivered, failed',
    remarks TEXT,
    phone_number VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (facility_id) REFERENCES facilities(id) ON DELETE SET NULL,
    INDEX idx_message_id_pk (message_id_pk),
    INDEX idx_facility_datim_code (facility_datim_code),
    INDEX idx_facility_id (facility_id),
    INDEX idx_patient_id (patient_id),
    INDEX idx_date_sent (date_sent),
    INDEX idx_delivery_status (delivery_status)
);

INSERT INTO users (username, password, role, is_active) VALUES
('admin', '$2y$12$lV7SEuxGOsCfbEeAR3qNtuIk10MO/ngQHmY1jEdUrDAlUgmCyqSf6', 'admin', TRUE);
