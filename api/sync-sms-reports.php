<?php
/**
 * SMS Live247 API v5.0 Sync Script
 * Fetches sent SMS messages and stores in database
 * Can be run manually or via cron job
 * Usage: php api/sync-sms-reports.php [--page=1] [--limit=10]
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/db-functions.php';
require_once __DIR__ . '/facility-map.php';

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

// Parse command line arguments
$options = getopt('', ['page::', 'limit::', 'help::']);
$start_page = isset($options['page']) ? (int)$options['page'] : 1;
$max_pages = isset($options['limit']) ? (int)$options['limit'] : null;

if (isset($options['help'])) {
    echo "SMS Live247 API v5.0 Sync Script\n";
    echo "Usage: php sync-sms-reports.php [options]\n\n";
    echo "Options:\n";
    echo "  --page=N    Start from page N (default: 1)\n";
    echo "  --limit=N   Fetch maximum N pages (default: all)\n";
    echo "  --help      Show this help message\n";
    exit(0);
}

// Configuration
$api_base_url = getenv('API_BASE_URL') ?: 'https://api.smslive247.com/api/v5';
$api_auth = getenv('smslive247_auth');
$page_size = (int)(getenv('API_PAGE_SIZE') ?: 500);
$timeout = (int)(getenv('API_TIMEOUT') ?: 60);

if (!$api_auth) {
    die("Error: smslive247_auth not set in .env\n");
}

echo "SMS Live247 API v5.0 Sync\n";
echo "=========================\n\n";
echo "Start Time: " . date('Y-m-d H:i:s') . "\n";
echo "API Base URL: $api_base_url\n";
echo "Page Size: $page_size\n";
echo "Start Page: $start_page\n";
if ($max_pages) echo "Max Pages: $max_pages\n";
echo "\n";

$start_time = microtime(true);
$start_datetime = date('Y-m-d H:i:s');

$log_data = [
    'sync_type' => php_sapi_name() === 'cli' ? 'automatic' : 'manual',
    'start_time' => $start_datetime,
    'records_fetched' => 0,
    'records_created' => 0,
    'records_updated' => 0,
    'records_skipped' => 0,
    'status' => 'running',
];

try {
    $client = new Client([
        'timeout' => $timeout,
        'connect_timeout' => $timeout,
    ]);

    $current_page = $start_page;
    $total_records = 0;
    $total_created = 0;
    $total_updated = 0;
    $total_skipped = 0;
    $facility_map = include __DIR__ . '/facility-map.php';

    // Reverse map: facility name => DATIM code
    $name_to_code = array_flip($facility_map);

    while (true) {
        // Check page limit
        if ($max_pages && ($current_page - $start_page) >= $max_pages) {
            echo "✓ Reached maximum page limit of $max_pages\n";
            break;
        }

        echo "[Page $current_page] Fetching sent SMS messages...\n";

        try {
            // Get date range from settings
            $data_fetch_period = (int)(getSetting('data_fetch_period_days', '7'));
            if ($data_fetch_period === 0) $data_fetch_period = 7; // Default to 7 days

            if ($data_fetch_period > 0 && $data_fetch_period != 999) {
                // Use period-based date range
                $date_to = date('Y-m-d H:i:s');
                $date_from = date('Y-m-d H:i:s', strtotime("-$data_fetch_period days"));
            } else {
                // Use custom start date if provided
                $custom_start = getSetting('data_fetch_start_date', null);
                if ($custom_start) {
                    $date_from = date('Y-m-d H:i:s', strtotime($custom_start));
                } else {
                    $date_from = date('Y-m-d H:i:s', strtotime('-7 days'));
                }
                $date_to = date('Y-m-d H:i:s');
            }

            $response = $client->get("$api_base_url/sms/batch", [
                'headers' => [
                    'Authorization' => $api_auth,
                    'Accept' => 'application/json',
                ],
                'query' => [
                    'PageNumber' => $current_page,
                    'PageSize' => $page_size,
                    'DateFrom' => $date_from,
                    'DateTo' => $date_to,
                ],
            ]);

            $response_code = $response->getStatusCode();
            $data = json_decode($response->getBody(), true);

            if ($response_code !== 200) {
                throw new Exception("API returned status code $response_code");
            }

            if (!is_array($data) || empty($data)) {
                echo "✓ No more data available. Stopping.\n";
                break;
            }

            $page_count = count($data);
            echo "  Received $page_count batch records\n";

            // Process each batch
            foreach ($data as $batch) {
                $total_records++;

                try {
                    // Extract facility DATIM code from message text
                    $message_text = $batch['messageText'] ?? '';
                    $facility_datim_code = extractDatimCode($message_text);

                    // If facility code not found in message, try to parse it
                    if (!$facility_datim_code && preg_match('/([A-Za-z0-9]{11})/', $message_text, $matches)) {
                        $datim_code = $matches[1];
                        // Verify it's in our facility map
                        if (isset($facility_map[$datim_code])) {
                            $facility_datim_code = $datim_code;
                        }
                    }

                    // Store in smslive247_reports table first
                    $report_id = upsertSmsLive247Report($batch);

                    // Upsert facility if code found
                    if ($facility_datim_code && isset($facility_map[$facility_datim_code])) {
                        upsertFacility(
                            $facility_datim_code,
                            $facility_map[$facility_datim_code]
                        );
                    }

                    // Upsert SMS message to main table
                    $msg_id = upsertSmsMessage($batch, $facility_datim_code);

                    if ($msg_id) {
                        // Check if it was created or updated
                        // For simplicity, we'll count based on presence of ID
                        $existing = $db->prepare('SELECT id FROM sms_messages WHERE message_id = ? AND updated_at > DATE_SUB(NOW(), INTERVAL 5 SECOND)');
                        $existing->execute([$batch['batchID']]);

                        if ($existing->rowCount() > 0) {
                            $total_updated++;
                        } else {
                            $total_created++;
                        }
                    } else {
                        $total_skipped++;
                    }

                } catch (Exception $e) {
                    $total_skipped++;
                    error_log("Error processing batch: " . $e->getMessage());
                }
            }

            $log_data['last_page_fetched'] = $current_page;
            $log_data['records_fetched'] += $page_count;

            echo "  ✓ Processed $page_count records (Created: $total_created, Updated: $total_updated, Skipped: $total_skipped)\n\n";

            // Continue to next page
            $current_page++;

            // Rate limiting - be nice to the API
            usleep(500000); // 500ms delay between requests

        } catch (RequestException $e) {
            $error_msg = $e->getMessage();
            if ($e->hasResponse()) {
                $error_msg .= " (Response: " . $e->getResponse()->getBody() . ")";
                $log_data['api_response_code'] = $e->getResponse()->getStatusCode();
            }

            echo "✗ API Error: $error_msg\n";
            $log_data['error_message'] = $error_msg;
            $log_data['status'] = 'partial';
            break;

        } catch (Exception $e) {
            echo "✗ Error: " . $e->getMessage() . "\n";
            $log_data['error_message'] = $e->getMessage();
            $log_data['status'] = 'error';
            break;
        }
    }

    // Update log data
    $log_data['records_created'] = $total_created;
    $log_data['records_updated'] = $total_updated;
    $log_data['records_skipped'] = $total_skipped;
    $log_data['records_fetched'] = $total_records;

    if ($log_data['status'] === 'running') {
        $log_data['status'] = 'success';
    }

    // Calculate duration
    $end_time = microtime(true);
    $duration = ceil($end_time - $start_time);
    $log_data['duration_seconds'] = $duration;
    $log_data['end_time'] = date('Y-m-d H:i:s');

    // Log the sync operation
    logSync($log_data);

    // Update last sync date
    setSetting('last_sync_date', date('Y-m-d H:i:s'));

    echo "\n=== Sync Summary ===\n";
    echo "Status: " . strtoupper($log_data['status']) . "\n";
    echo "Total Records: $total_records\n";
    echo "Created: $total_created\n";
    echo "Updated: $total_updated\n";
    echo "Skipped: $total_skipped\n";
    echo "Duration: {$duration}s\n";
    echo "End Time: " . date('Y-m-d H:i:s') . "\n";

    if ($log_data['status'] === 'success') {
        echo "\n✓ Sync completed successfully!\n";
        exit(0);
    } else {
        echo "\n⚠ Sync completed with warnings/errors.\n";
        if (!empty($log_data['error_message'])) {
            echo "Error: " . $log_data['error_message'] . "\n";
        }
        exit(1);
    }

} catch (Exception $e) {
    echo "\n✗ Fatal Error: " . $e->getMessage() . "\n";

    $log_data['status'] = 'error';
    $log_data['error_message'] = $e->getMessage();
    $log_data['end_time'] = date('Y-m-d H:i:s');
    $log_data['duration_seconds'] = ceil(microtime(true) - $start_time);

    logSync($log_data);

    exit(1);
}
