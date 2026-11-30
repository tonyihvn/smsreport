<?php
/**
 * SMS Data Consolidation Script
 * Merges SMS data from both SMS Live247 and OpenMRS sources to main sms_messages table
 * Run: php api/consolidate-sms-data.php
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/db-functions.php';

echo "SMS Data Consolidation\n";
echo "======================\n\n";
echo "Start Time: " . date('Y-m-d H:i:s') . "\n\n";

$start_time = microtime(true);

try {
    // Get unsynced SMS Live247 reports
    echo "[1/3] Processing SMS Live247 reports...\n";
    $smslive247_stmt = $GLOBALS['db']->query('SELECT COUNT(*) as total FROM smslive247_reports WHERE synced_to_main = 0');
    $smslive247_count = $smslive247_stmt->fetch()['total'];
    echo "  Found $smslive247_count unsynced SMS Live247 records\n";

    $smslive247_merged = 0;
    if ($smslive247_count > 0) {
        $smslive247_stmt = $GLOBALS['db']->query('SELECT message_id FROM smslive247_reports WHERE synced_to_main = 0 ORDER BY created_at DESC LIMIT 1000');
        $records = $smslive247_stmt->fetchAll();

        foreach ($records as $row) {
            if (mergeSmsLive247ToMain($row['message_id'])) {
                $smslive247_merged++;
            }
        }

        echo "  ✓ Merged $smslive247_merged records to main table\n\n";
    } else {
        echo "  ✓ No new SMS Live247 records to sync\n\n";
    }

    // Get unsynced OpenMRS submissions
    echo "[2/3] Processing OpenMRS submissions...\n";
    $openmrs_stmt = $GLOBALS['db']->query('SELECT COUNT(*) as total FROM openmrs_sms_submissions WHERE synced_to_main = 0');
    $openmrs_count = $openmrs_stmt->fetch()['total'];
    echo "  Found $openmrs_count unsynced OpenMRS records\n";

    $openmrs_merged = 0;
    if ($openmrs_count > 0) {
        $openmrs_stmt = $GLOBALS['db']->query('SELECT message_id FROM openmrs_sms_submissions WHERE synced_to_main = 0 ORDER BY created_at DESC LIMIT 1000');
        $records = $openmrs_stmt->fetchAll();

        foreach ($records as $row) {
            if (mergeOpenMrsToMain($row['message_id'])) {
                $openmrs_merged++;
            }
        }

        echo "  ✓ Merged $openmrs_merged records to main table\n\n";
    } else {
        echo "  ✓ No new OpenMRS records to sync\n\n";
    }

    // Summary statistics
    echo "[3/3] Consolidation Summary\n";
    $sms_stmt = $GLOBALS['db']->query('SELECT COUNT(*) as total FROM sms_messages');
    $total_messages = $sms_stmt->fetch()['total'];

    $source_stmt = $GLOBALS['db']->query('SELECT source, COUNT(*) as count FROM sms_messages GROUP BY source');
    $sources = $source_stmt->fetchAll();

    echo "  Total messages in main table: $total_messages\n";
    echo "  \n";
    echo "  Breakdown by source:\n";
    foreach ($sources as $src) {
        $source = $src['source'] ?? 'unknown';
        $count = $src['count'];
        echo "    - $source: $count\n";
    }

    // Calculate consolidation stats
    $end_time = microtime(true);
    $duration = ceil($end_time - $start_time);

    echo "\n=== Consolidation Complete ===\n";
    echo "Total SMS Live247 merged: $smslive247_merged\n";
    echo "Total OpenMRS merged: $openmrs_merged\n";
    echo "Total merged: " . ($smslive247_merged + $openmrs_merged) . "\n";
    echo "Duration: {$duration}s\n";
    echo "End Time: " . date('Y-m-d H:i:s') . "\n";

    // Log consolidation
    $log_data = [
        'source' => 'consolidation',
        'records_processed' => $smslive247_count + $openmrs_count,
        'records_merged' => $smslive247_merged + $openmrs_merged,
        'status' => 'success'
    ];
    logSmsSync($log_data);

    echo "\n✓ Consolidation completed successfully!\n";
    exit(0);

} catch (Exception $e) {
    echo "\n✗ Error: " . $e->getMessage() . "\n";

    $log_data = [
        'source' => 'consolidation',
        'status' => 'error',
        'error_message' => $e->getMessage()
    ];
    logSmsSync($log_data);

    exit(1);
}
