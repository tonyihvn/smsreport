<?php
/**
 * External Update API Endpoint
 * Allows external systems to update SMS messages table
 * Authentication: Basic Auth with username: facilityuser, password: @@FacilitySMS22
 *
 * Endpoint: POST /api/external-update.php
 *
 * Request Headers:
 *   Authorization: Basic <base64_encoded_credentials>
 *   Content-Type: application/json
 *
 * Request Body Examples:
 *
 * 1. Update last_appointment_attended:
 *    {
 *      "action": "update_appointment",
 *      "mobile_number": "0780123456",
 *      "last_appointment_attended": "2026-10-14",
 *      "facility_datim_code": "XXXXXXHWMZA"
 *    }
 *
 * 2. Bulk update appointments:
 *    {
 *      "action": "bulk_update_appointments",
 *      "records": [
 *        {
 *          "mobile_number": "0780123456",
 *          "last_appointment_attended": "2026-10-14",
 *          "facility_datim_code": "XXXXXXHWMZA"
 *        },
 *        {
 *          "mobile_number": "0780654321",
 *          "last_appointment_attended": "2026-10-12",
 *          "facility_datim_code": "YYYYYHWMZA"
 *        }
 *      ]
 *    }
 *
 * 3. Get patient retention data:
 *    {
 *      "action": "get_retention_data",
 *      "facility_datim_code": "XXXXXXHWMZA" (optional)
 *    }
 */

// Set JSON response header
header('Content-Type: application/json');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/db-functions.php';

// API Credentials
const API_USERNAME = 'facilityuser';
const API_PASSWORD = '@@FacilitySMS22';

// Authenticate
if (!authenticate()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized', 'message' => 'Invalid credentials']);
    exit;
}

// Only allow POST and GET
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? ($_GET['action'] ?? null);

if (!$action) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing action parameter']);
    exit;
}

// Route to appropriate handler
switch ($action) {
    case 'update_appointment':
        handleUpdateAppointment($input);
        break;

    case 'bulk_update_appointments':
        handleBulkUpdateAppointments($input);
        break;

    case 'get_retention_data':
        handleGetRetentionData($input);
        break;

    case 'get_sms_messages':
        handleGetSmsMessages($input);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action', 'supported_actions' => [
            'update_appointment',
            'bulk_update_appointments',
            'get_retention_data',
            'get_sms_messages'
        ]]);
        exit;
}

/**
 * Authenticate using Basic Auth
 */
function authenticate() {
    if (!isset($_SERVER['HTTP_AUTHORIZATION'])) {
        return false;
    }

    $auth_header = $_SERVER['HTTP_AUTHORIZATION'];

    if (strpos($auth_header, 'Basic ') === 0) {
        $credentials = base64_decode(substr($auth_header, 6));
        list($username, $password) = explode(':', $credentials, 2);

        return $username === API_USERNAME && $password === API_PASSWORD;
    }

    return false;
}

/**
 * Update single appointment date
 */
function handleUpdateAppointment($input) {
    global $db;

    // Validate required fields
    $mobile_number = $input['mobile_number'] ?? null;
    $last_appointment_attended = $input['last_appointment_attended'] ?? null;
    $facility_datim_code = $input['facility_datim_code'] ?? null;

    if (!$mobile_number || !$last_appointment_attended) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing required fields: mobile_number, last_appointment_attended']);
        exit;
    }

    // Validate date format
    if (!isValidDate($last_appointment_attended)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid date format. Use YYYY-MM-DD']);
        exit;
    }

    try {
        // Update sms_messages
        $stmt = $db->prepare('UPDATE sms_messages
                            SET last_appointment_attended = ?
                            WHERE mobile_number = ?
                            AND (facility_datim_code = ? OR ? IS NULL)');

        if (!$stmt) {
            throw new Exception('Database error: ' . $db->error);
        }

        $stmt->bind_param('ssss', $last_appointment_attended, $mobile_number, $facility_datim_code, $facility_datim_code);

        if (!$stmt->execute()) {
            throw new Exception('Execute failed: ' . $stmt->error);
        }

        $affected_rows = $db->affected_rows;

        // Update patient_retention table
        updatePatientRetention($mobile_number, $facility_datim_code, $last_appointment_attended);

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Appointment updated successfully',
            'affected_rows' => $affected_rows,
            'mobile_number' => $mobile_number,
            'last_appointment_attended' => $last_appointment_attended
        ]);

        $stmt->close();

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Update failed', 'details' => $e->getMessage()]);
    }
}

/**
 * Bulk update appointments
 */
function handleBulkUpdateAppointments($input) {
    global $db;

    $records = $input['records'] ?? [];

    if (!is_array($records) || empty($records)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid records format. Expected array of records']);
        exit;
    }

    $results = [
        'total' => count($records),
        'successful' => 0,
        'failed' => 0,
        'errors' => []
    ];

    try {
        // Start transaction
        $db->begin_transaction();

        foreach ($records as $index => $record) {
            $mobile_number = $record['mobile_number'] ?? null;
            $last_appointment_attended = $record['last_appointment_attended'] ?? null;
            $facility_datim_code = $record['facility_datim_code'] ?? null;

            // Validate record
            if (!$mobile_number || !$last_appointment_attended) {
                $results['failed']++;
                $results['errors'][] = "Record $index: Missing required fields";
                continue;
            }

            if (!isValidDate($last_appointment_attended)) {
                $results['failed']++;
                $results['errors'][] = "Record $index: Invalid date format";
                continue;
            }

            // Update record
            $stmt = $db->prepare('UPDATE sms_messages
                                SET last_appointment_attended = ?
                                WHERE mobile_number = ?
                                AND (facility_datim_code = ? OR ? IS NULL)');

            if ($stmt) {
                $stmt->bind_param('ssss', $last_appointment_attended, $mobile_number, $facility_datim_code, $facility_datim_code);

                if ($stmt->execute()) {
                    $results['successful']++;
                    updatePatientRetention($mobile_number, $facility_datim_code, $last_appointment_attended);
                } else {
                    $results['failed']++;
                    $results['errors'][] = "Record $index: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $results['failed']++;
                $results['errors'][] = "Record $index: Database error";
            }
        }

        // Commit transaction
        $db->commit();

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Bulk update completed',
            'results' => $results
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Bulk update failed', 'details' => $e->getMessage()]);
    }
}

/**
 * Get patient retention data
 */
function handleGetRetentionData($input) {
    global $db;

    try {
        $facility_datim_code = $input['facility_datim_code'] ?? null;

        $query = 'SELECT * FROM patient_retention WHERE 1=1';
        $params = [];
        $types = '';

        if ($facility_datim_code) {
            $query .= ' AND facility_datim_code = ?';
            $params[] = $facility_datim_code;
            $types .= 's';
        }

        $query .= ' ORDER BY last_appointment_attended DESC LIMIT 1000';

        $stmt = $db->prepare($query);

        if ($params) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $data = $result->fetch_all(MYSQLI_ASSOC);

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'count' => count($data),
            'data' => $data
        ]);

        $stmt->close();

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to retrieve retention data', 'details' => $e->getMessage()]);
    }
}

/**
 * Get SMS messages
 */
function handleGetSmsMessages($input) {
    global $db;

    try {
        $mobile_number = $input['mobile_number'] ?? null;
        $facility_datim_code = $input['facility_datim_code'] ?? null;
        $limit = min((int)($input['limit'] ?? 100), 1000);

        $query = 'SELECT * FROM sms_messages WHERE 1=1';
        $params = [];
        $types = '';

        if ($mobile_number) {
            $query .= ' AND mobile_number = ?';
            $params[] = $mobile_number;
            $types .= 's';
        }

        if ($facility_datim_code) {
            $query .= ' AND facility_datim_code = ?';
            $params[] = $facility_datim_code;
            $types .= 's';
        }

        $query .= ' ORDER BY submit_date DESC LIMIT ' . $limit;

        $stmt = $db->prepare($query);

        if ($params) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $data = $result->fetch_all(MYSQLI_ASSOC);

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'count' => count($data),
            'data' => $data
        ]);

        $stmt->close();

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to retrieve SMS messages', 'details' => $e->getMessage()]);
    }
}

/**
 * Update patient retention table
 */
function updatePatientRetention($mobile_number, $facility_datim_code, $last_appointment_attended) {
    global $db;

    try {
        // First, get facility_id from facility_datim_code
        $facility_stmt = $db->prepare('SELECT id, facility_name FROM facilities WHERE datim_code = ?');
        $facility_stmt->bind_param('s', $facility_datim_code);
        $facility_stmt->execute();
        $facility_result = $facility_stmt->get_result();
        $facility = $facility_result->fetch_assoc();
        $facility_id = $facility['id'] ?? null;
        $facility_name = $facility['facility_name'] ?? null;
        $facility_stmt->close();

        // Get the latest SMS sent to this patient
        $sms_stmt = $db->prepare('SELECT id as last_sms_message_id, submit_date as last_sms_sent, message_text
                                 FROM sms_messages
                                 WHERE mobile_number = ?
                                 AND facility_datim_code = ?
                                 ORDER BY submit_date DESC LIMIT 1');
        $sms_stmt->bind_param('ss', $mobile_number, $facility_datim_code);
        $sms_stmt->execute();
        $sms_result = $sms_stmt->get_result();
        $sms_data = $sms_result->fetch_assoc();
        $sms_stmt->close();

        // Get total SMS count
        $count_stmt = $db->prepare('SELECT COUNT(*) as total_sms FROM sms_messages
                                   WHERE mobile_number = ?
                                   AND facility_datim_code = ?');
        $count_stmt->bind_param('ss', $mobile_number, $facility_datim_code);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $count_data = $count_result->fetch_assoc();
        $total_sms = $count_data['total_sms'] ?? 0;
        $count_stmt->close();

        // Calculate days since last appointment
        $days_since = null;
        if ($last_appointment_attended) {
            $appointment_date = new DateTime($last_appointment_attended);
            $today = new DateTime();
            $interval = $today->diff($appointment_date);
            $days_since = $interval->days;
        }

        // Determine retention status
        $retention_status = 'active';
        if ($days_since && $days_since > 90) {
            $retention_status = 'defaulted';
        } elseif ($days_since && $days_since > 30) {
            $retention_status = 'inactive';
        }

        // Upsert into patient_retention table
        $retention_stmt = $db->prepare('INSERT INTO patient_retention
                                       (mobile_number, facility_id, facility_datim_code, facility_name,
                                        last_sms_sent, last_sms_message_id, last_appointment_attended,
                                        days_since_last_appointment, total_sms_received, retention_status)
                                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                                       ON DUPLICATE KEY UPDATE
                                       last_sms_sent = VALUES(last_sms_sent),
                                       last_sms_message_id = VALUES(last_sms_message_id),
                                       last_appointment_attended = VALUES(last_appointment_attended),
                                       days_since_last_appointment = VALUES(days_since_last_appointment),
                                       total_sms_received = VALUES(total_sms_received),
                                       retention_status = VALUES(retention_status),
                                       updated_at = CURRENT_TIMESTAMP');

        $last_sms_sent = $sms_data['last_sms_sent'] ?? null;
        $last_sms_message_id = $sms_data['last_sms_message_id'] ?? null;

        $retention_stmt->bind_param('iisssissis',
            $mobile_number,
            $facility_id,
            $facility_datim_code,
            $facility_name,
            $last_sms_sent,
            $last_sms_message_id,
            $last_appointment_attended,
            $days_since,
            $total_sms,
            $retention_status
        );

        $retention_stmt->execute();
        $retention_stmt->close();

    } catch (Exception $e) {
        error_log("Error updating patient retention: " . $e->getMessage());
    }
}

/**
 * Validate date format (YYYY-MM-DD)
 */
function isValidDate($date) {
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false;
}
