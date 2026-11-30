#!/usr/bin/env php
<?php
/**
 * SmartSMS Integration Migration
 * Adds gateway column to sms_send_log table for tracking which gateway sent each message
 *
 * Usage: php database/migrate-smartsms.php
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "\n╔════════════════════════════════════════════════════════════╗\n";
echo "║  SmartSMS Integration Database Migration                   ║\n";
echo "╚════════════════════════════════════════════════════════════╝\n\n";

$db_host = getenv('DB_HOST') ?: '127.0.0.1';
$db_user = getenv('DB_USER') ?: 'root';
$db_pass = getenv('DB_PASS') ?: '@@IHVNPass1word22';
$db_name = getenv('DB_NAME') ?: 'smsreportdb';
$db_port = getenv('DB_PORT') ?: 3306;

try {
    echo "[1/3] Connecting to database...\n";
    $db = new PDO(
        "mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    echo "✓ Connected\n\n";

    // Check if gateway column already exists
    echo "[2/3] Checking sms_send_log table...\n";
    $columns = $db->query("DESCRIBE sms_send_log")->fetchAll();
    $column_names = array_column($columns, 'Field');

    if (in_array('gateway', $column_names)) {
        echo "✓ Gateway column already exists\n\n";
    } else {
        echo "Adding gateway column...\n";
        try {
            $db->exec("ALTER TABLE sms_send_log
                      ADD COLUMN gateway VARCHAR(50) DEFAULT 'smslive247' COMMENT 'Gateway used (smslive247, smartsms)'
                      AFTER duration_ms");
            echo "✓ Added gateway column\n\n";
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'Duplicate column') === false) {
                echo "✓ Column already exists\n\n";
            } else {
                throw $e;
            }
        }
    }

    // Add index if it doesn't exist
    echo "[3/3] Adding indexes...\n";
    try {
        $db->exec("ALTER TABLE sms_send_log ADD INDEX idx_gateway (gateway)");
        echo "✓ Added gateway index\n";
    } catch (Exception $e) {
        if (strpos($e->getMessage(), 'Duplicate key name') === false) {
            echo "✓ Index already exists\n";
        }
    }

    // Verify
    echo "\n╔════════════════════════════════════════════════════════════╗\n";
    echo "║  Verification                                              ║\n";
    echo "╚════════════════════════════════════════════════════════════╝\n\n";

    $describe = $db->query("DESCRIBE sms_send_log")->fetchAll();
    $has_gateway = false;

    foreach ($describe as $col) {
        if ($col['Field'] === 'gateway') {
            $has_gateway = true;
            echo "✓ gateway column: " . $col['Type'] . "\n";
        }
    }

    if (!$has_gateway) {
        echo "✗ gateway column not found\n";
        exit(1);
    }

    echo "\n✓ Migration completed successfully!\n";
    echo "\nNext steps:\n";
    echo "  1. Configure SmartSMS Solutions in Gateway Configuration\n";
    echo "  2. Go to 'Sent Messages' page to view all messages\n";
    echo "  3. Messages will show which gateway was used\n";

} catch (Exception $e) {
    echo "\n✗ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
?>
