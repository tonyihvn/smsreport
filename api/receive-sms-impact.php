<?php
/**
 * SMS Impact API - Receive and update SMS impact data
 * 
 * Endpoint: POST /api/receive-sms-impact.php
 * 
 * Required fields:
 * - pepfar_id (string) - Unique identifier
 * - facility_datim_code (string) - DATIM facility code
 * 
 * Optional fields:
 * - last_sms_sent_date (datetime) - Last SMS sent date
 * - last_visit_date (datetime) - Last visit date
 * - remarks (string) - Any remarks or notes
 * 
 * Authentication:
 * - X-API-Key header (facility API key)
 * 
 * Response:
 * - 201 Created: New record created
 * - 200 OK: Existing record updated
 * - 400 Bad Request: Missing required fields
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

// Validate required fields
if (empty($data['pepfar_id']) || empty($data['facility_datim_code'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Missing required fields: pepfar_id, facility_datim_code',
        'code' => 'MISSING_FIELDS'
    ]);
    exit;
}

$pepfarId = $data['pepfar_id'];
$facilityCode = $data['facility_datim_code'];
$lastSmsSentDate = $data['last_sms_sent_date'] ?? null;
$lastVisitDate = $data['last_visit_date'] ?? null;
$remarks = $data['remarks'] ?? null;

// Verify facility DATIM code matches API key's facility
if ($facilityCode !== $facility['facility_datim_code']) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Facility DATIM code does not match API key',
        'code' => 'FACILITY_MISMATCH',
        'sent_code' => $facilityCode,
        'authorized_code' => $facility['facility_datim_code']
    ]);
    exit;
}

try {
    // Check if record exists
    $stmt = $db->prepare("SELECT id FROM sms_impact WHERE pepfar_id = ?");
    $stmt->execute([$pepfarId]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        // UPDATE existing record
        $stmt = $db->prepare("
            UPDATE sms_impact 
            SET facility_datim_code = ?,
                last_sms_sent_date = COALESCE(?, last_sms_sent_date),
                last_visit_date = COALESCE(?, last_visit_date),
                remarks = COALESCE(?, remarks),
                last_sync = NOW(),
                updated_at = NOW()
            WHERE pepfar_id = ?
        ");
        
        $stmt->execute([
            $facilityCode,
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
            'action' => 'update'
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
            'action' => 'create'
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
