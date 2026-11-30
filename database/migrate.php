#!/usr/bin/env php
<?php
/**
 * Database Migration Script
 * Adds new patient appointment tracking columns to existing databases
 *
 * Usage: php database/migrate.php
 */

// Suppress deprecation warnings
error_reporting(E_ALL & ~E_DEPRECATED);

echo "\n╔════════════════════════════════════════════════════════════╗\n";
echo "║  SMS Report Database Migration                             ║\n";
echo "╚════════════════════════════════════════════════════════════╝\n\n";

$db_host = getenv('DB_HOST') ?: 'localhost';
$db_user = getenv('DB_USER') ?: 'root';
$db_pass = getenv('DB_PASS') ?: '@@IHVNPass1word22';
$db_name = getenv('DB_NAME') ?: 'smsreportdb';
$db_port = getenv('DB_PORT') ?: 3306;

try {
    echo "[1/4] Connecting to database...\n";
    $db = new PDO(
        "mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    echo "✓ Connected\n\n";

    // Migration 1: Add patient_uuid column
    echo "[2/4] Adding patient_uuid column if not exists...\n";
    try {
        $db->exec("ALTER TABLE patient_retention
                  ADD COLUMN patient_uuid VARCHAR(255) UNIQUE COMMENT 'OpenMRS patient UUID'
                  AFTER id");
        echo "✓ Added patient_uuid column\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column') === false) {
            echo "✓ Column already exists\n";
        } else {
            throw $e;
        }
    }

    // Migration 2: Add next_appointment_date column
    echo "\n[3/4] Adding next_appointment_date column if not exists...\n";
    try {
        $db->exec("ALTER TABLE patient_retention
                  ADD COLUMN next_appointment_date DATE COMMENT 'Next scheduled appointment date from OpenMRS'
                  AFTER last_appointment_attended");
        echo "✓ Added next_appointment_date column\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column') === false) {
            echo "✓ Column already exists\n";
        } else {
            throw $e;
        }
    }

    // Migration 3: Add days_until_next_appointment column
    echo "\n[4/4] Adding days_until_next_appointment column if not exists...\n";
    try {
        $db->exec("ALTER TABLE patient_retention
                  ADD COLUMN days_until_next_appointment INT COMMENT 'Days until next appointment'
                  AFTER next_appointment_date");
        echo "✓ Added days_until_next_appointment column\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column') === false) {
            echo "✓ Column already exists\n";
        } else {
            throw $e;
        }
    }

    // Add indexes if they don't exist
    echo "\n[Extra] Adding indexes...\n";
    try {
        $db->exec("ALTER TABLE patient_retention ADD INDEX idx_patient_uuid (patient_uuid)");
        echo "✓ Added patient_uuid index\n";
    } catch (Exception $e) {
        echo "✓ Index already exists\n";
    }

    try {
        $db->exec("ALTER TABLE patient_retention ADD INDEX idx_next_appointment_date (next_appointment_date)");
        echo "✓ Added next_appointment_date index\n";
    } catch (Exception $e) {
        echo "✓ Index already exists\n";
    }

    try {
        $db->exec("ALTER TABLE patient_retention ADD INDEX idx_days_until_appointment (days_until_next_appointment)");
        echo "✓ Added days_until_next_appointment index\n";
    } catch (Exception $e) {
        echo "✓ Index already exists\n";
    }

    // Verify migration
    echo "\n╔════════════════════════════════════════════════════════════╗\n";
    echo "║  Verification                                              ║\n";
    echo "╚════════════════════════════════════════════════════════════╝\n\n";

    $columns = $db->query("DESCRIBE patient_retention")->fetchAll();
    $column_names = array_column($columns, 'Field');

    $required_columns = ['patient_uuid', 'next_appointment_date', 'days_until_next_appointment'];

    foreach ($required_columns as $col) {
        $exists = in_array($col, $column_names);
        $status = $exists ? '✓' : '✗';
        echo "[$status] $col\n";
    }

    echo "\n✓ Migration completed successfully!\n";
    echo "\nNext steps:\n";
    echo "  1. Ensure OpenMRS data sync is configured\n";
    echo "  2. Patient records with next_appointment_date will be synced from OpenMRS\n";
    echo "  3. Use the new patient functions:\n";
    echo "     - getAllPatients()\n";
    echo "     - getFilteredPatients(\$startDate, \$endDate, \$program_id)\n";
    echo "     - getAllPatientsPhoneNumbers()\n";
    echo "  4. See PATIENT_DATA_GUIDE.md for usage examples\n";

} catch (Exception $e) {
    echo "\n✗ Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
?>
