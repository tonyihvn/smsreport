<?php
/**
 * SMS Impact API - Receive and update SMS impact data
 * MODIFIED: Now accepts empty pepfar_id and facility_datim_code
 * 
 * Endpoint: POST /api/receive-sms-impact.php
 * 
 * Fields:
 * - pepfar_id (optional now) - Unique identifier
 * - facility_datim_code (optional now) - DATIM facility code
 * - last_sms_sent_date (optional) - Last SMS sent date
 * - last_visit_date (optional) - Last visit date
 * - remarks (optional) - Any remarks or notes
 * 
 * Authentication:
 * - X-API-Key header (facility API key)
 * 
 * Response:
 * - 201 Created: New record created
 * - 200 OK: Existing record updated
 * - 400 Bad Request: Invalid JSON
 * - 401 Unauthorized: Invalid API key
 * - 500 Server Error: Database error
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';

// Get API key from header
$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? null;

if (!$apiKey) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Missing X-API-Key header',
        'code' => 'MISSING_API_KEY'
    ]);
    exit;
}

// Verify API key and get facility
try {
    $stmt = $db->prepare("
        SELECT u.id, u.facility_datim_code 
        FROM users u 
        WHERE u.api_key = ? AND u.role = 'facility' AND u.is_active = 1
    ");
    $stmt->execute([$apiKey]);
    $facility = $stmt->fetch();
    
    if (!$facility) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid API key',
            'code' => 'INVALID_API_KEY'
        ]);
        exit;
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
    exit;
}

// Get request data
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid JSON',
        'code' => 'INVALID_JSON'
    ]);
    exit;
}

// Extract values - NOW ALLOWS EMPTY VALUES
$pepfarId = trim($data['pepfar_id'] ?? '');
$facilityCode = trim($data['facility_datim_code'] ?? '') ?: $facility['facility_datim_code'];
$lastSmsSentDate = $data['last_sms_sent_date'] ?? null;
$lastVisitDate = $data['last_visit_date'] ?? null;
$remarks = $data['remarks'] ?? null;

// Log warnings for missing data
$warnings = [];
if (empty($pepfarId)) {
    $warnings[] = 'Empty pepfar_id - Patient may not have PEPFAR ID assigned in OpenMRS';
}
if (empty($facilityCode)) {
    $warnings[] = 'Empty facility_datim_code - Facility may not have DATIM code configured in OpenMRS';
}

try {
    // If we have pepfar_id, use UPSERT logic
    if (!empty($pepfarId)) {
        // Check if record exists
        $stmt = $db->prepare("SELECT id FROM sms_impact WHERE pepfar_id = ?");
        $stmt->execute([$pepfarId]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            // UPDATE existing record
            $stmt = $db->prepare("
                UPDATE sms_impact 
                SET facility_datim_code = COALESCE(?, facility_datim_code),
                    last_sms_sent_date = COALESCE(?, last_sms_sent_date),
                    last_visit_date = COALESCE(?, last_visit_date),
                    remarks = COALESCE(?, remarks),
                    last_sync = NOW(),
                    updated_at = NOW()
                WHERE pepfar_id = ?
            ");
            
            $stmt->execute([
                !empty($facilityCode) ? $facilityCode : null,
                $lastSmsSentDate,
                $lastVisitDate,
                $remarks,
                $pepfarId
            ]);
            
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'message' => 'SMS impact record updated',
                'code' => 'RECORD_UPDATED',
                'pepfar_id' => $pepfarId,
                'facility_datim_code' => $facilityCode ?: '(empty)',
                'action' => 'update',
                'warnings' => !empty($warnings) ? $warnings : null
            ]);
            
        } else {
            // INSERT new record
            $stmt = $db->prepare("
                INSERT INTO sms_impact (
                    pepfar_id,
                    facility_datim_code,
                    last_sms_sent_date,
                    last_visit_date,
                    remarks,
                    last_sync
                ) VALUES (?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $pepfarId,
                $facilityCode,
                $lastSmsSentDate,
                $lastVisitDate,
                $remarks
            ]);
            
            http_response_code(201);
            echo json_encode([
                'success' => true,
                'message' => 'SMS impact record created',
                'code' => 'RECORD_CREATED',
                'pepfar_id' => $pepfarId,
                'facility_datim_code' => $facilityCode ?: '(empty)',
                'action' => 'create',
                'warnings' => !empty($warnings) ? $warnings : null
            ]);
        }
    } else {
        // No pepfar_id - can only insert, not update
        $stmt = $db->prepare("
            INSERT INTO sms_impact (
                pepfar_id,
                facility_datim_code,
                last_sms_sent_date,
                last_visit_date,
                remarks,
                last_sync
            ) VALUES (?, ?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([
            $pepfarId,
            $facilityCode,
            $lastSmsSentDate,
            $lastVisitDate,
            $remarks
        ]);
        
        http_response_code(201);
        echo json_encode([
            'success' => true,
            'message' => 'SMS impact record created (empty pepfar_id)',
            'code' => 'RECORD_CREATED_PARTIAL',
            'pepfar_id' => '(empty)',
            'facility_datim_code' => $facilityCode ?: '(empty)',
            'action' => 'create',
            'warnings' => $warnings
        ]);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage(),
        'code' => 'DB_ERROR'
    ]);
}
