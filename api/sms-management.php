<?php
/**
 * SMS Data Management API
 * Handle bulk SMS deletion and facility management
 */

session_start();

// Check authentication
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/db-functions.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? $_POST['action'] ?? null;

switch ($action) {
    case 'delete_sms_bulk':
        handleBulkDeleteSms();
        break;

    case 'delete_facility':
        handleDeleteFacility();
        break;

    case 'update_facility':
        handleUpdateFacility();
        break;

    case 'get_sms_stats':
        handleGetSmsStats();
        break;

    case 'get_gateway_status':
        handleGetGatewayStatus();
        break;

    case 'test_gateway_connection':
        handleTestGatewayConnection();
        break;

    case 'sync_pending_reports':
        handleSyncPendingReports();
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
        exit;
}

/**
 * Handle bulk SMS deletion
 */
function handleBulkDeleteSms() {
    global $db;

    $data = json_decode(file_get_contents('php://input'), true);
    $message_ids = $data['message_ids'] ?? [];
    $filters = $data['filters'] ?? [];

    if (empty($message_ids) && empty($filters)) {
        http_response_code(400);
        echo json_encode(['error' => 'No message IDs or filters provided']);
        exit;
    }

    try {
        $db->beginTransaction();

        $deleted = 0;

        if (!empty($message_ids)) {
            // Delete by specific message IDs
            $placeholders = implode(',', array_fill(0, count($message_ids), '?'));
            $stmt = $db->prepare("DELETE FROM sms_messages WHERE message_id IN ($placeholders)");
            $stmt->execute($message_ids);
            $deleted = $db->query("SELECT ROW_COUNT() as count")->fetch()['count'] ?? 0;
        } elseif (!empty($filters)) {
            // Delete by filters
            $where = [];
            $params = [];

            if (!empty($filters['status'])) {
                $where[] = 'status = ?';
                $params[] = $filters['status'];
            }

            if (!empty($filters['facility_id'])) {
                $where[] = 'facility_id = ?';
                $params[] = $filters['facility_id'];
            }

            if (!empty($filters['before_date'])) {
                $where[] = 'submit_date < ?';
                $params[] = $filters['before_date'];
            }

            if (!empty($filters['source'])) {
                $where[] = "source LIKE ?";
                $params[] = '%' . $filters['source'] . '%';
            }

            if (!empty($where)) {
                $where_clause = implode(' AND ', $where);
                $stmt = $db->prepare("DELETE FROM sms_messages WHERE $where_clause");
                $stmt->execute($params);
                $deleted = $db->query("SELECT ROW_COUNT() as count")->fetch()['count'] ?? 0;
            }
        }

        $db->commit();

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => "Deleted $deleted SMS records",
            'deleted_count' => $deleted
        ]);

    } catch (Exception $e) {
        $db->rollBack();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * Handle facility deletion
 */
function handleDeleteFacility() {
    global $db;

    $facility_id = $_POST['facility_id'] ?? null;

    if (!$facility_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Facility ID required']);
        exit;
    }

    try {
        $db->beginTransaction();

        // Delete SMS messages linked to facility
        $stmt = $db->prepare('DELETE FROM sms_messages WHERE facility_id = ?');
        $stmt->execute([$facility_id]);

        // Delete patient retention data
        $stmt = $db->prepare('DELETE FROM patient_retention WHERE facility_id = ?');
        $stmt->execute([$facility_id]);

        // Delete facility
        $stmt = $db->prepare('DELETE FROM facilities WHERE id = ?');
        $stmt->execute([$facility_id]);

        $db->commit();

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Facility and associated data deleted'
        ]);

    } catch (Exception $e) {
        $db->rollBack();
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * Handle facility update
 */
function handleUpdateFacility() {
    global $db;

    $data = json_decode(file_get_contents('php://input'), true);
    $facility_id = $data['facility_id'] ?? null;
    $facility_name = $data['facility_name'] ?? null;
    $region = $data['region'] ?? null;
    $district = $data['district'] ?? null;

    if (!$facility_id || !$facility_name) {
        http_response_code(400);
        echo json_encode(['error' => 'Facility ID and name required']);
        exit;
    }

    try {
        $stmt = $db->prepare('UPDATE facilities SET facility_name = ?, region = ?, district = ? WHERE id = ?');
        $stmt->execute([$facility_name, $region, $district, $facility_id]);

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Facility updated successfully'
        ]);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * Get SMS statistics
 */
function handleGetSmsStats() {
    global $db;

    try {
        $stats = [
            'total_messages' => 0,
            'by_status' => [],
            'by_source' => [],
            'by_facility' => []
        ];

        // Total messages
        $result = $db->query('SELECT COUNT(*) as total FROM sms_messages');
        $stats['total_messages'] = $result->fetch()['total'] ?? 0;

        // By status
        $result = $db->query('SELECT status, COUNT(*) as count FROM sms_messages GROUP BY status');
        $stats['by_status'] = $result->fetchAll();

        // By source
        $result = $db->query('SELECT source, COUNT(*) as count FROM sms_messages GROUP BY source');
        $stats['by_source'] = $result->fetchAll();

        // By facility
        $result = $db->query('SELECT f.facility_name, COUNT(sm.id) as count FROM sms_messages sm LEFT JOIN facilities f ON sm.facility_id = f.id GROUP BY sm.facility_id');
        $stats['by_facility'] = $result->fetchAll();

        http_response_code(200);
        echo json_encode(['success' => true, 'data' => $stats]);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * Get gateway connection status
 */
function handleGetGatewayStatus() {
    try {
        $gateway = getSetting('current_gateway', 'smslive247');
        $gateway_url = getSetting('gateway_url_' . $gateway);
        $gateway_auth = getSetting('gateway_auth_' . $gateway);

        $status = [
            'current_gateway' => $gateway,
            'configured' => !empty($gateway_url) && !empty($gateway_auth),
            'last_sync' => getSetting('last_sync_date'),
            'sync_interval' => (int)getSetting('sync_interval_minutes', 60)
        ];

        http_response_code(200);
        echo json_encode(['success' => true, 'data' => $status]);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
}

/**
 * Test gateway connection
 */
function handleTestGatewayConnection() {
    $gateway = $_POST['gateway'] ?? getSetting('current_gateway', 'smslive247');
    $api_url = $_POST['api_url'] ?? getSetting('gateway_url_' . $gateway);
    $api_key = $_POST['api_key'] ?? getSetting('gateway_auth_' . $gateway);

    if (!$api_url || !$api_key) {
        http_response_code(400);
        echo json_encode(['error' => 'API URL and key required']);
        exit;
    }

    try {
        $result = testGatewayConnection($gateway, $api_url, $api_key);

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'connected' => $result['connected'],
            'message' => $result['message'],
            'response_time' => $result['response_time'] ?? null
        ]);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

/**
 * Sync all pending sent-message delivery reports from the configured gateways
 */
function handleSyncPendingReports() {
    $gateway = $_POST['gateway'] ?? $_GET['gateway'] ?? null;
    $message_id = $_POST['message_id'] ?? $_GET['message_id'] ?? null;

    $result = syncGatewayPendingDeliveryReports($gateway, $message_id);

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'data' => $result,
    ]);
}

/**
 * Test gateway connection (helper function)
 */
function testGatewayConnection($gateway, $api_url, $api_key) {
    $start_time = microtime(true);

    try {
        if ($gateway === 'smslive247') {
            // Test SMS Live247 connection using /sms/batch endpoint
            $test_url = $api_url;
            if (!str_ends_with($test_url, '/sms/batch')) {
                $test_url = rtrim($test_url, '/') . '/sms/batch';
            }

            // Get date range from settings
            $data_fetch_period = (int)(getSetting('data_fetch_period_days', '7'));
            if ($data_fetch_period === 0) $data_fetch_period = 7;

            if ($data_fetch_period > 0) {
                $date_to = date('Y-m-d H:i:s');
                $date_from = date('Y-m-d H:i:s', strtotime("-$data_fetch_period days"));
            } else {
                $custom_start = getSetting('data_fetch_start_date', null);
                if ($custom_start) {
                    $date_from = date('Y-m-d H:i:s', strtotime($custom_start));
                } else {
                    $date_from = date('Y-m-d H:i:s', strtotime('-7 days'));
                }
                $date_to = date('Y-m-d H:i:s');
            }

            $query = '?PageNumber=1&PageSize=1&DateFrom=' . urlencode($date_from) . '&DateTo=' . urlencode($date_to);
            $ch = curl_init($test_url . $query);

            // SMS Live247 uses raw token in Authorization header (not Bearer)
            $auth_header = 'Authorization: ' . $api_key;

            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                $auth_header,
                'Accept: application/json'
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch, CURLOPT_VERBOSE, false);

            $response = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $content_type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $curl_error = curl_error($ch);
            curl_close($ch);

            $response_time = round((microtime(true) - $start_time) * 1000, 2);

            // Check for curl errors
            if ($curl_error) {
                return [
                    'connected' => false,
                    'message' => 'Connection error: ' . $curl_error,
                    'response_time' => $response_time . 'ms',
                    'http_code' => $http_code
                ];
            }

            // Check HTTP status codes
            if ($http_code === 401) {
                return [
                    'connected' => false,
                    'message' => 'Authentication failed - Invalid API token (HTTP 401). Ensure you\'re using the correct API token (UUID format) from SMS Live247.',
                    'response_time' => $response_time . 'ms',
                    'http_code' => $http_code
                ];
            }

            if ($http_code === 403) {
                return [
                    'connected' => false,
                    'message' => 'Access denied - Check API key permissions (HTTP 403)',
                    'response_time' => $response_time . 'ms',
                    'http_code' => $http_code
                ];
            }

            if ($http_code === 400) {
                return [
                    'connected' => false,
                    'message' => 'Bad request (HTTP 400) - Check API URL format. Should end with /sms',
                    'response_time' => $response_time . 'ms',
                    'http_code' => $http_code
                ];
            }

            if ($http_code !== 200) {
                return [
                    'connected' => false,
                    'message' => 'HTTP Error ' . $http_code . ' - Check gateway API URL: ' . $test_url,
                    'response_time' => $response_time . 'ms',
                    'http_code' => $http_code
                ];
            }

            // Success with HTTP 200
            return [
                'connected' => true,
                'message' => 'Connected successfully! SMS Live247 API is responsive.',
                'response_time' => $response_time . 'ms',
                'http_code' => $http_code
            ];
        } else {
            return [
                'connected' => false,
                'message' => 'Unknown gateway: ' . $gateway
            ];
        }

    } catch (Exception $e) {
        return [
            'connected' => false,
            'message' => 'Error: ' . $e->getMessage()
        ];
    }
}
