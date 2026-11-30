<?php
/**
 * OpenMRS SMS Submission API
 * Receives SMS submission data from OpenMRS servers
 *
 * Endpoint: POST /api/openmrs-sms-submission.php
 *
 * Authentication: Basic Auth (facilityuser / @@FacilitySMS22)
 *
 * Request Body (Single SMS):
 * {
 *   "message_id": "MSG-12345",
 *   "external_id": "OPENMRS-SESSION-ID",
 *   "facility_datim_code": "XXXXXXHWMZA",
 *   "sender_id": "SMS",
 *   "mobile_number": "0780123456",
 *   "message_text": "Your appointment is scheduled for tomorrow",
 *   "patient_uuid": "550e8400-e29b-41d4-a716-446655440000",
 *   "submit_date": "2026-10-14 10:30:00",
 *   "delivery_date": "2026-10-14 10:31:00",
 *   "status": "DELIVERED",
 *   "delivery_status": "success"
 * }
 *
 * Request Body (Bulk SMS):
 * {
 *   "bulk": true,
 *   "records": [
 *     { ... },
 *     { ... }
 *   ]
 * }
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Methods: POST, OPTIONS');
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

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

// Handle bulk or single submission
if (!empty($input['bulk']) && is_array($input['records'])) {
    handleBulkSubmission($input['records']);
} else {
    handleSingleSubmission($input);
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
 * Handle single SMS submission
 */
function handleSingleSubmission($data) {
    global $db;

    // Validate required fields
    $required_fields = ['message_id', 'mobile_number', 'message_text', 'submit_date'];
    foreach ($required_fields as $field) {
        if (empty($data[$field])) {
            http_response_code(400);
            echo json_encode(['error' => "Missing required field: $field"]);
            exit;
        }
    }

    try {
        // Get facility ID if DATIM code provided
        $facility_id = null;
        $facility_datim_code = $data['facility_datim_code'] ?? null;

        if ($facility_datim_code) {
            $facility = getFacilityByDatimCode($facility_datim_code);
            $facility_id = $facility ? $facility['id'] : null;
        }

        // Insert into openmrs_sms_submissions
        $stmt = $db->prepare('INSERT INTO openmrs_sms_submissions
            (message_id, external_id, facility_id, facility_datim_code, sender_id,
             mobile_number, message_text, patient_uuid, submit_date, delivery_date,
             status, delivery_status, error_message)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            external_id = VALUES(external_id),
            delivery_date = VALUES(delivery_date),
            status = VALUES(status),
            delivery_status = VALUES(delivery_status),
            error_message = VALUES(error_message),
            attempt_count = attempt_count + 1,
            updated_at = CURRENT_TIMESTAMP');

        $message_id = $data['message_id'];
        $external_id = $data['external_id'] ?? null;
        $sender_id = $data['sender_id'] ?? 'SMS';
        $mobile_number = $data['mobile_number'];
        $message_text = $data['message_text'];
        $patient_uuid = $data['patient_uuid'] ?? null;
        $submit_date = $data['submit_date'];
        $delivery_date = $data['delivery_date'] ?? null;
        $status = $data['status'] ?? 'SUBMITTED';
        $delivery_status = $data['delivery_status'] ?? null;
        $error_message = $data['error_message'] ?? null;

        $stmt->bind_param('ssissssssssss',
            $message_id, $external_id, $facility_id, $facility_datim_code, $sender_id,
            $mobile_number, $message_text, $patient_uuid, $submit_date, $delivery_date,
            $status, $delivery_status, $error_message
        );

        if (!$stmt->execute()) {
            throw new Exception('Execute failed: ' . $stmt->error);
        }

        // Merge to main sms_messages table
        mergeToMainTable($message_id, 'openmrs');

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'SMS submission received and processed',
            'message_id' => $message_id,
            'status' => 'received',
            'merged' => true
        ]);

        $stmt->close();

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Submission failed', 'details' => $e->getMessage()]);
    }
}

/**
 * Handle bulk SMS submissions
 */
function handleBulkSubmission($records) {
    global $db;

    if (!is_array($records) || empty($records)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid records format']);
        exit;
    }

    $results = [
        'total' => count($records),
        'successful' => 0,
        'failed' => 0,
        'merged' => 0,
        'errors' => []
    ];

    try {
        $db->begin_transaction();

        foreach ($records as $index => $record) {
            if (empty($record['message_id']) || empty($record['mobile_number']) || empty($record['message_text'])) {
                $results['failed']++;
                $results['errors'][] = "Record $index: Missing required fields";
                continue;
            }

            $facility_id = null;
            $facility_datim_code = $record['facility_datim_code'] ?? null;

            if ($facility_datim_code) {
                $facility = getFacilityByDatimCode($facility_datim_code);
                $facility_id = $facility ? $facility['id'] : null;
            }

            $stmt = $db->prepare('INSERT INTO openmrs_sms_submissions
                (message_id, external_id, facility_id, facility_datim_code, sender_id,
                 mobile_number, message_text, patient_uuid, submit_date, delivery_date,
                 status, delivery_status, error_message)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                external_id = VALUES(external_id),
                delivery_date = VALUES(delivery_date),
                status = VALUES(status),
                delivery_status = VALUES(delivery_status),
                error_message = VALUES(error_message),
                attempt_count = attempt_count + 1,
                updated_at = CURRENT_TIMESTAMP');

            $message_id = $record['message_id'];
            $external_id = $record['external_id'] ?? null;
            $sender_id = $record['sender_id'] ?? 'SMS';
            $mobile_number = $record['mobile_number'];
            $message_text = $record['message_text'];
            $patient_uuid = $record['patient_uuid'] ?? null;
            $submit_date = $record['submit_date'] ?? date('Y-m-d H:i:s');
            $delivery_date = $record['delivery_date'] ?? null;
            $status = $record['status'] ?? 'SUBMITTED';
            $delivery_status = $record['delivery_status'] ?? null;
            $error_message = $record['error_message'] ?? null;

            $stmt->bind_param('ssissssssssss',
                $message_id, $external_id, $facility_id, $facility_datim_code, $sender_id,
                $mobile_number, $message_text, $patient_uuid, $submit_date, $delivery_date,
                $status, $delivery_status, $error_message
            );

            if ($stmt->execute()) {
                $results['successful']++;
                if (mergeToMainTable($message_id, 'openmrs')) {
                    $results['merged']++;
                }
            } else {
                $results['failed']++;
                $results['errors'][] = "Record $index: " . $stmt->error;
            }

            $stmt->close();
        }

        $db->commit();

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Bulk submission processed',
            'results' => $results
        ]);

    } catch (Exception $e) {
        $db->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Bulk submission failed', 'details' => $e->getMessage()]);
    }
}

/**
 * Merge data from source tables to main sms_messages table
 * Checks if message already exists and merges data intelligently
 */
function mergeToMainTable($message_id, $source = 'openmrs') {
    global $db;

    try {
        // Check if message exists in main table
        $check_stmt = $db->prepare('SELECT id, source FROM sms_messages WHERE message_id = ?');
        $check_stmt->execute([$message_id]);
        $existing = $check_stmt->fetch();
        $check_stmt->close();

        if ($source === 'openmrs') {
            // Get data from openmrs_sms_submissions
            $source_stmt = $db->prepare('SELECT
                os.*,
                f.id as facility_id,
                f.facility_name
                FROM openmrs_sms_submissions os
                LEFT JOIN facilities f ON os.facility_datim_code = f.datim_code
                WHERE os.message_id = ?');

            $source_stmt->execute([$message_id]);
            $source_data = $source_stmt->fetch();
            $source_stmt->close();

            if (!$source_data) {
                return false;
            }

            if ($existing) {
                // Merge: Update existing record with OpenMRS data (don't overwrite, just fill gaps)
                $update_stmt = $db->prepare('UPDATE sms_messages SET
                    delivery_date = COALESCE(delivery_date, ?),
                    status = COALESCE(?, status),
                    source = CONCAT(source, ",openmrs"),
                    updated_at = CURRENT_TIMESTAMP
                    WHERE message_id = ?');

                $delivery_date = $source_data['delivery_date'] ?? null;
                $status = $source_data['status'] ?? null;

                $update_stmt->bind_param('sss', $delivery_date, $status, $message_id);
                $result = $update_stmt->execute();
                $update_stmt->close();
            } else {
                // Insert new record from OpenMRS data
                $insert_stmt = $db->prepare('INSERT INTO sms_messages
                    (message_id, source, facility_id, facility_datim_code, sender_id,
                     mobile_number, message_text, submit_date, delivery_date, status, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');

                $insert_stmt->bind_param('sssisssssss',
                    $message_id,
                    $source,
                    $source_data['facility_id'],
                    $source_data['facility_datim_code'],
                    $source_data['sender_id'],
                    $source_data['mobile_number'],
                    $source_data['message_text'],
                    $source_data['submit_date'],
                    $source_data['delivery_date'],
                    $source_data['status']
                );

                $result = $insert_stmt->execute();
                $insert_stmt->close();
            }

            // Mark as synced
            if ($result) {
                $sync_stmt = $db->prepare('UPDATE openmrs_sms_submissions SET synced_to_main = 1, synced_at = NOW() WHERE message_id = ?');
                $sync_stmt->execute([$message_id]);
                $sync_stmt->close();
                return true;
            }

        } elseif ($source === 'smslive247') {
            // Similar logic for SMS Live247 data
            $source_stmt = $db->prepare('SELECT
                sr.*,
                f.id as facility_id
                FROM smslive247_reports sr
                LEFT JOIN facilities f ON sr.batch_id = f.datim_code
                WHERE sr.message_id = ?');

            $source_stmt->execute([$message_id]);
            $source_data = $source_stmt->fetch();
            $source_stmt->close();

            if (!$source_data) {
                return false;
            }

            if ($existing) {
                // Merge update
                $update_stmt = $db->prepare('UPDATE sms_messages SET
                    cost = COALESCE(cost, ?),
                    delivery_date = COALESCE(delivery_date, ?),
                    charged = COALESCE(charged, ?),
                    status = COALESCE(?, status),
                    source = CONCAT(source, ",smslive247"),
                    updated_at = CURRENT_TIMESTAMP
                    WHERE message_id = ?');

                $cost = $source_data['cost'] ?? null;
                $delivery_date = $source_data['delivery_date'] ?? null;
                $charged = $source_data['charged'] ?? false;
                $status = $source_data['status'] ?? null;

                $update_stmt->bind_param('ddsss', $cost, $delivery_date, $charged, $status, $message_id);
                $result = $update_stmt->execute();
                $update_stmt->close();
            } else {
                // Insert new record
                $insert_stmt = $db->prepare('INSERT INTO sms_messages
                    (message_id, source, batch_id, sender_id, mobile_number,
                     message_text, submit_date, delivery_date, charged, status, cost, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');

                $insert_stmt->bind_param('sssssssssi',
                    $message_id,
                    $source,
                    $source_data['batch_id'],
                    $source_data['sender_id'],
                    $source_data['mobile_number'],
                    $source_data['message_text'],
                    $source_data['submit_date'],
                    $source_data['delivery_date'],
                    $source_data['charged'],
                    $source_data['status'],
                    $source_data['cost']
                );

                $result = $insert_stmt->execute();
                $insert_stmt->close();
            }

            if ($result) {
                $sync_stmt = $db->prepare('UPDATE smslive247_reports SET synced_to_main = 1, synced_at = NOW() WHERE message_id = ?');
                $sync_stmt->execute([$message_id]);
                $sync_stmt->close();
                return true;
            }
        }

        return false;

    } catch (Exception $e) {
        error_log("Error merging to main table: " . $e->getMessage());
        return false;
    }
}

/**
 * Get facility by DATIM code (helper function)
 */
function getFacilityByDatimCode($datim_code) {
    global $db;
    try {
        $stmt = $db->prepare('SELECT id, facility_name FROM facilities WHERE datim_code = ?');
        $stmt->execute([$datim_code]);
        $result = $stmt->fetch();
        $stmt->close();
        return $result;
    } catch (Exception $e) {
        error_log("Error getting facility: " . $e->getMessage());
        return null;
    }
}
