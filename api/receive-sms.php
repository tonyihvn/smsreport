<?php
/**
 * SMS Message Receiver API
 * Endpoint for OpenMRS facilities to submit SMS messages
 * 
 * POST /api/receive-sms.php
 * 
 * Authorization: API Key in header
 * X-API-Key: your_api_key_here
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';

// Get request method
$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Method not allowed. Use POST.'
    ]);
    exit;
}

try {
    // 1. Validate API Key from header
    $api_key = $_SERVER['HTTP_X_API_KEY'] ?? null;
    
    if (!$api_key) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'error' => 'Missing API Key. Include X-API-Key header.'
        ]);
        exit;
    }
    
    // 2. Verify API key and get facility
    $stmt = $db->prepare("SELECT id, facility_datim_code FROM users WHERE api_key = ? AND role = 'facility' AND is_active = 1");
    $stmt->execute([$api_key]);
    $user = $stmt->fetch();
    
    if (!$user) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'error' => 'Invalid or inactive API key.'
        ]);
        exit;
    }
    
    // 3. Parse JSON body
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'Invalid JSON payload.'
        ]);
        exit;
    }
    
    // 4. Validate required fields
    $required = ['message_id_pk', 'facility_datim_code', 'message_body', 'date_sent', 'phone_number'];
    $missing = [];
    
    foreach ($required as $field) {
        if (empty($data[$field])) {
            $missing[] = $field;
        }
    }
    
    if (!empty($missing)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'Missing required fields: ' . implode(', ', $missing),
            'required_fields' => $required
        ]);
        exit;
    }
    
    // 5. Verify facility_datim_code matches user's facility
    if ($data['facility_datim_code'] !== $user['facility_datim_code']) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => 'Facility DATIM code does not match authorized facility.',
            'authorized_facility' => $user['facility_datim_code'],
            'provided_facility' => $data['facility_datim_code']
        ]);
        exit;
    }
    
    // 6. Check if message already exists and handle UPSERT
    $check = $db->prepare("SELECT id FROM sent_messages WHERE message_id_pk = ?");
    $check->execute([$data['message_id_pk']]);
    $existing = $check->fetch();
    
    // Get facility ID
    $facility_stmt = $db->prepare("SELECT id FROM facilities WHERE datim_code = ?");
    $facility_stmt->execute([$data['facility_datim_code']]);
    $facility = $facility_stmt->fetch();
    
    $facility_id = $facility ? $facility['id'] : null;
    
    if ($existing) {
        // UPDATE existing message
        $delivery_status = $data['delivery_status'] ?? 'pending';

        $update = $db->prepare("
            UPDATE sent_messages SET
                pepfar_id = ?,
                patient_id = ?,
                message_body = ?,
                date_sent = ?,
                gateway_id = ?,
                message_id = ?,
                delivery_status = ?,
                remarks = ?,
                phone_number = ?,
                updated_at = NOW()
            WHERE message_id_pk = ?
        ");
        
        $update->execute([
            $data['pepfar_id'] ?? null,
            $data['patient_id'] ?? null,
            $data['message_body'],
            $data['date_sent'],
            $data['gateway_id'] ?? null,
            $data['message_id'] ?? null,
            $delivery_status,
            $data['remarks'] ?? null,
            $data['phone_number'],
            $data['message_id_pk']
        ]);

        if (strtolower((string)$delivery_status) === 'sent') {
            $gateway_id = $data['gateway_id'] ?? null;
            if (!empty($gateway_id) && !empty($data['message_id'])) {
                syncGatewayPendingDeliveryReports($gateway_id, $data['message_id']);
            }
        }
        
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Message updated successfully',
            'action' => 'update',
            'data' => [
                'id' => $existing['id'],
                'message_id_pk' => $data['message_id_pk'],
                'facility_datim_code' => $data['facility_datim_code'],
                'phone_number' => $data['phone_number'],
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ]);
        
    } else {
        // INSERT new message
        $delivery_status = $data['delivery_status'] ?? 'pending';

        $insert = $db->prepare("
            INSERT INTO sent_messages (
                message_id_pk, pepfar_id, patient_id, facility_datim_code, facility_id,
                message_body, date_sent, gateway_id, message_id, delivery_status, remarks, phone_number
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $insert->execute([
            $data['message_id_pk'],
            $data['pepfar_id'] ?? null,
            $data['patient_id'] ?? null,
            $data['facility_datim_code'],
            $facility_id,
            $data['message_body'],
            $data['date_sent'],
            $data['gateway_id'] ?? null,
            $data['message_id'] ?? null,
            $delivery_status,
            $data['remarks'] ?? null,
            $data['phone_number']
        ]);
        
        if (strtolower((string)$delivery_status) === 'sent') {
            $gateway_id = $data['gateway_id'] ?? null;
            if (!empty($gateway_id) && !empty($data['message_id'])) {
                syncGatewayPendingDeliveryReports($gateway_id, $data['message_id']);
            }
        }
        
        $message_id = $db->lastInsertId();
        
        http_response_code(201);
        echo json_encode([
            'success' => true,
            'message' => 'Message received successfully',
            'action' => 'create',
            'data' => [
                'id' => $message_id,
                'message_id_pk' => $data['message_id_pk'],
                'facility_datim_code' => $data['facility_datim_code'],
                'phone_number' => $data['phone_number'],
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ]);
    }
    
    exit;
    
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Server error'
    ]);
}
?>
