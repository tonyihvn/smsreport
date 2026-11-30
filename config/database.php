<?php
/**
 * Database Configuration
 * Connects to MySQL database for SMS reporting
 */

// Suppress all errors and warnings
error_reporting(0);
ini_set('display_errors', 0);

// Load environment variables from .env file
try {
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (file_exists($autoload)) {
        require_once $autoload;
        $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
        $dotenv->load();
    }
} catch (Exception $e) {
    // .env file not found or error loading, continue with defaults
}

try {
    $db_host = getenv('DB_HOST') ?: '127.0.0.1';
    $db_user = getenv('DB_USER') ?: 'root';
    $db_pass = getenv('DB_PASS') ?: '@@IHVNPass1word22';
    $db_name = getenv('DB_NAME') ?: 'smsreportdb';
    $db_port = getenv('DB_PORT') ?: 3306;

    // Create PDO connection
    $db = new PDO(
        "mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

/**
 * Get a database setting value
 * @param string $key Setting key
 * @param mixed $default Default value if not found
 * @return mixed Setting value
 */
function getSetting($key, $default = null) {
    global $db;
    try {
        $stmt = $db->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
        $stmt->execute([$key]);
        $result = $stmt->fetch();
        return $result ? $result['setting_value'] : $default;
    } catch (Exception $e) {
        return $default;
    }
}

/**
 * Set a database setting value
 * @param string $key Setting key
 * @param mixed $value Setting value
 * @return bool Success status
 */
function setSetting($key, $value) {
    global $db;
    try {
        $stmt = $db->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
                             ON DUPLICATE KEY UPDATE setting_value = ?');
        return $stmt->execute([$key, $value, $value]);
    } catch (Exception $e) {
        error_log("Error setting: $key - " . $e->getMessage());
        return false;
    }
}
