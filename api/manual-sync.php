<?php
/**
 * Manual Sync Endpoint
 * AJAX endpoint to trigger manual SMS sync
 * Called by: POST /api/manual-sync.php
 */

session_start();

// Check authentication
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/db-functions.php';

header('Content-Type: application/json');

$action = $_POST['action'] ?? $_GET['action'] ?? 'status';

switch ($action) {
    case 'start':
        // Start a manual sync in background
        startManualSync();
        break;

    case 'status':
        // Get current sync status
        getSyncStatus();
        break;

    case 'latest':
        // Get latest sync log
        getLatestSync();
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
        exit;
}

function startManualSync() {
    try {
        // Log the start of manual sync
        $log_data = [
            'sync_type' => 'manual',
            'start_time' => date('Y-m-d H:i:s'),
            'status' => 'running',
        ];
        $log_id = logSync($log_data);

        // Start background process (platform dependent)
        $command = sprintf(
            '%s %s %s',
            PHP_BINARY,
            escapeshellarg(__DIR__ . '/sync-sms-reports.php'),
            '> /dev/null 2>&1 &'
        );

        if (PHP_OS_FAMILY === 'Windows') {
            // Windows: use popen with cmd
            $command = sprintf(
                'start /B %s %s',
                PHP_BINARY,
                escapeshellarg(__DIR__ . '/sync-sms-reports.php')
            );
            popen($command, 'r');
        } else {
            // Unix: use shell_exec or proc_open
            shell_exec($command);
        }

        echo json_encode([
            'status' => 'started',
            'message' => 'Sync process started in background',
            'log_id' => $log_id
        ]);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function getSyncStatus() {
    try {
        global $db;

        // Get latest running sync
        $stmt = $db->query('SELECT * FROM sync_logs WHERE status IN ("running", "pending") ORDER BY sync_date DESC LIMIT 1');
        $running = $stmt->fetch();

        if ($running) {
            echo json_encode([
                'status' => 'syncing',
                'current_sync' => $running,
                'message' => 'Sync in progress...'
            ]);
        } else {
            $latest = getLatestSyncLog();
            if ($latest) {
                echo json_encode([
                    'status' => 'idle',
                    'last_sync' => $latest,
                    'last_sync_time' => $latest['sync_date'] ?? 'Never',
                    'message' => 'Ready for sync'
                ]);
            } else {
                echo json_encode([
                    'status' => 'idle',
                    'message' => 'No sync history. Run your first sync.',
                    'last_sync_time' => 'Never'
                ]);
            }
        }

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function getLatestSync() {
    try {
        $latest = getLatestSyncLog();

        if ($latest) {
            echo json_encode([
                'success' => true,
                'sync' => $latest,
                'records_fetched' => $latest['records_fetched'] ?? 0,
                'records_created' => $latest['records_created'] ?? 0,
                'records_updated' => $latest['records_updated'] ?? 0,
                'sync_date' => $latest['sync_date'] ?? 'Never',
                'duration_seconds' => $latest['duration_seconds'] ?? 0
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'No sync history found'
            ]);
        }

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}
