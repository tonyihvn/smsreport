-- SMS Report Database Schema
-- Create database if it doesn't exist
CREATE DATABASE IF NOT EXISTS smsreportdb;
USE smsreportdb;

-- Facilities table - maps DATIM codes to facility names
CREATE TABLE IF NOT EXISTS facilities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    datim_code VARCHAR(11) UNIQUE NOT NULL COMMENT '11-character DATIM code from message',
    facility_name VARCHAR(255) NOT NULL,
    region VARCHAR(100),
    district VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_datim_code (datim_code)
);

-- SMS Messages table - merged data from all sources
CREATE TABLE IF NOT EXISTS sms_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id VARCHAR(100) UNIQUE NOT NULL COMMENT 'Unique message ID (same across all sources)',
    source VARCHAR(50) DEFAULT 'unknown' COMMENT 'smslive247, openmrs, or other',
    batch_id VARCHAR(100),
    facility_id INT,
    facility_datim_code VARCHAR(11),
    sender_id VARCHAR(100),
    mobile_number VARCHAR(20),
    message_text LONGTEXT,
    submit_date DATETIME,
    delivery_date DATETIME COMMENT 'When SMS was actually delivered',
    charged BOOLEAN DEFAULT FALSE,
    status VARCHAR(50),
    cost DECIMAL(10, 2),
    gateway_reference VARCHAR(255) COMMENT 'Reference from SMS gateway',
    last_appointment_attended DATE COMMENT 'Date of last appointment attended by patient/client',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (facility_id) REFERENCES facilities(id) ON DELETE SET NULL,
    INDEX idx_message_id (message_id),
    INDEX idx_source (source),
    INDEX idx_batch_id (batch_id),
    INDEX idx_facility_id (facility_id),
    INDEX idx_facility_datim_code (facility_datim_code),
    INDEX idx_submit_date (submit_date),
    INDEX idx_delivery_date (delivery_date),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at),
    INDEX idx_last_appointment_attended (last_appointment_attended)
);

-- SMS Live247 API reports table - raw data from SMS Live247
CREATE TABLE IF NOT EXISTS smslive247_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id VARCHAR(100) UNIQUE NOT NULL COMMENT 'Message ID from SMS Live247 API',
    batch_id VARCHAR(100),
    sender_id VARCHAR(100),
    mobile_number VARCHAR(20),
    message_text LONGTEXT,
    submit_date DATETIME,
    delivery_date DATETIME,
    charged BOOLEAN DEFAULT FALSE,
    status VARCHAR(50),
    cost DECIMAL(10, 2),
    api_response LONGTEXT COMMENT 'Full API response for reference',
    synced_to_main BOOLEAN DEFAULT FALSE COMMENT 'Whether synced to sms_messages table',
    synced_at TIMESTAMP NULL COMMENT 'When data was merged to sms_messages',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_message_id (message_id),
    INDEX idx_batch_id (batch_id),
    INDEX idx_mobile_number (mobile_number),
    INDEX idx_submit_date (submit_date),
    INDEX idx_status (status),
    INDEX idx_synced_to_main (synced_to_main)
);

-- OpenMRS SMS submissions table - data submitted from OpenMRS servers
CREATE TABLE IF NOT EXISTS openmrs_sms_submissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id VARCHAR(100) NOT NULL COMMENT 'Message ID from OpenMRS',
    external_id VARCHAR(255) COMMENT 'External/session ID from OpenMRS',
    facility_id INT,
    facility_datim_code VARCHAR(11),
    sender_id VARCHAR(100),
    mobile_number VARCHAR(20),
    message_text LONGTEXT,
    patient_uuid VARCHAR(255) COMMENT 'OpenMRS patient UUID',
    submit_date DATETIME,
    delivery_date DATETIME,
    status VARCHAR(50),
    delivery_status VARCHAR(50) COMMENT 'Delivery status from OpenMRS',
    error_message TEXT COMMENT 'Any error reported by OpenMRS',
    attempt_count INT DEFAULT 1 COMMENT 'Number of submission attempts',
    synced_to_main BOOLEAN DEFAULT FALSE COMMENT 'Whether synced to sms_messages table',
    synced_at TIMESTAMP NULL COMMENT 'When data was merged to sms_messages',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (facility_id) REFERENCES facilities(id) ON DELETE SET NULL,
    INDEX idx_message_id (message_id),
    INDEX idx_external_id (external_id),
    INDEX idx_mobile_number (mobile_number),
    INDEX idx_patient_uuid (patient_uuid),
    INDEX idx_submit_date (submit_date),
    INDEX idx_status (status),
    INDEX idx_synced_to_main (synced_to_main),
    UNIQUE KEY unique_message_id_submission (message_id)
);

-- SMS Data Sync Log - tracks merges from source tables to main
CREATE TABLE IF NOT EXISTS sms_sync_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sync_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    source VARCHAR(50) COMMENT 'Source of data (smslive247, openmrs)',
    records_processed INT DEFAULT 0,
    records_merged INT DEFAULT 0,
    records_skipped INT DEFAULT 0,
    status VARCHAR(50) COMMENT 'success, partial, error',
    error_message TEXT,
    details LONGTEXT COMMENT 'JSON details of sync operation',
    duration_seconds INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sync_date (sync_date),
    INDEX idx_source (source),
    INDEX idx_status (status)
);

-- Sync logs table - track API sync operations
CREATE TABLE IF NOT EXISTS sync_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sync_type VARCHAR(50) DEFAULT 'manual' COMMENT 'manual or automatic',
    sync_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    start_time DATETIME,
    end_time DATETIME,
    records_fetched INT DEFAULT 0,
    records_created INT DEFAULT 0,
    records_updated INT DEFAULT 0,
    records_skipped INT DEFAULT 0,
    last_page_fetched INT DEFAULT 0,
    status VARCHAR(50) DEFAULT 'pending' COMMENT 'pending, running, success, partial, error',
    error_message TEXT,
    api_response_code INT,
    duration_seconds INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sync_date (sync_date),
    INDEX idx_status (status)
);

-- Users table - for application authentication
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL COMMENT 'Bcrypt hashed password',
    role VARCHAR(50) DEFAULT 'user' COMMENT 'admin, user, viewer',
    is_active BOOLEAN DEFAULT TRUE,
    last_login DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username)
);

INSERT INTO users (username, password, role, is_active) VALUES
('admin', '$2y$12$lV7SEuxGOsCfbEeAR3qNtuIk10MO/ngQHmY1jEdUrDAlUgmCyqSf6', 'admin', TRUE)
ON DUPLICATE KEY UPDATE is_active = TRUE;

-- Settings table - for storing app configuration
CREATE TABLE IF NOT EXISTS app_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value LONGTEXT,
    description VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_setting_key (setting_key)
);

-- Insert default settings
INSERT INTO app_settings (setting_key, setting_value, description) VALUES
('last_sync_date', '2026-01-01 00:00:00', 'Last successful API sync timestamp'),
('sync_interval_minutes', '60', 'Minutes between automatic syncs'),
('api_page_size', '500', 'Number of records to fetch per API call'),
('enable_auto_sync', '1', 'Enable automatic background sync (1=yes, 0=no)'),
('facility_datim_suffix', 'F:', 'Prefix for facility DATIM code in message text')
ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value);

-- Patient Retention table - tracks clients who received SMS and their appointment history
CREATE TABLE IF NOT EXISTS patient_retention (
    id INT AUTO_INCREMENT PRIMARY KEY,
    patient_uuid VARCHAR(255) UNIQUE COMMENT 'OpenMRS patient UUID for external reference',
    mobile_number VARCHAR(20) NOT NULL,
    facility_id INT,
    facility_datim_code VARCHAR(11),
    facility_name VARCHAR(255),
    patient_name VARCHAR(255),
    last_sms_sent DATETIME,
    last_sms_message_id VARCHAR(100),
    last_appointment_attended DATE,
    next_appointment_date DATE COMMENT 'Next scheduled appointment date from OpenMRS',
    days_since_last_appointment INT,
    days_until_next_appointment INT COMMENT 'Days until next appointment',
    total_sms_received INT DEFAULT 0,
    sms_engagement_score DECIMAL(5, 2) COMMENT 'Score based on appointment attendance after SMS',
    retention_status VARCHAR(50) DEFAULT 'active' COMMENT 'active, inactive, defaulted',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_mobile_facility (mobile_number, facility_id),
    FOREIGN KEY (facility_id) REFERENCES facilities(id) ON DELETE SET NULL,
    INDEX idx_mobile_number (mobile_number),
    INDEX idx_facility_id (facility_id),
    INDEX idx_patient_uuid (patient_uuid),
    INDEX idx_last_appointment_attended (last_appointment_attended),
    INDEX idx_next_appointment_date (next_appointment_date),
    INDEX idx_retention_status (retention_status),
    INDEX idx_days_since_appointment (days_since_last_appointment),
    INDEX idx_days_until_appointment (days_until_next_appointment)
);

-- SMS Send Log - tracks outbound SMS sent via API
CREATE TABLE IF NOT EXISTS sms_send_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    phone_number VARCHAR(20) NOT NULL,
    sender_id VARCHAR(100),
    message_text LONGTEXT,
    http_code INT,
    api_response LONGTEXT COMMENT 'Full API response from gateway',
    duration_ms DECIMAL(10, 2) COMMENT 'API call duration in milliseconds',
    gateway VARCHAR(50) DEFAULT 'smslive247' COMMENT 'Gateway used (smslive247, smartsms)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_phone_number (phone_number),
    INDEX idx_created_at (created_at),
    INDEX idx_http_code (http_code),
    INDEX idx_gateway (gateway)
);
