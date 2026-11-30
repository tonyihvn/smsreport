<?php
/**
 * SMS Impact Debug & Test Tool
 * Use this to diagnose sync issues
 */

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Receive test data from OpenMRS
    $input = json_decode(file_get_contents('php://input'), true);
    
    $response = [
        'received_at' => date('Y-m-d H:i:s'),
        'debug' => [
            'received_data' => $input,
            'issues' => [],
            'success' => true
        ]
    ];
    
    // Validate received data
    if (empty($input['pepfar_id'])) {
        $response['debug']['issues'][] = 'Missing pepfar_id - Patient may not have PEPFAR ID in OpenMRS';
        $response['debug']['success'] = false;
    }
    
    if (empty($input['facility_datim_code'])) {
        $response['debug']['issues'][] = 'Missing facility_datim_code - Facility not configured with DATIM code';
        $response['debug']['success'] = false;
    }
    
    // Check database connection
    try {
        require_once __DIR__ . '/config/database.php';
        $response['debug']['database'] = 'Connected ✓';
        
        // If data is valid, try to insert
        if (!empty($input['pepfar_id']) && !empty($input['facility_datim_code'])) {
            $stmt = $db->prepare("
                INSERT INTO sms_impact (
                    pepfar_id, facility_datim_code, remarks, last_sync
                ) VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    facility_datim_code = ?,
                    remarks = ?,
                    last_sync = NOW()
            ");
            
            $stmt->execute([
                $input['pepfar_id'],
                $input['facility_datim_code'],
                $input['remarks'] ?? 'Synced from OpenMRS',
                $input['facility_datim_code'],
                $input['remarks'] ?? 'Synced from OpenMRS'
            ]);
            
            $response['status'] = 'SUCCESS';
            $response['message'] = 'Record inserted/updated successfully';
            http_response_code(200);
        }
        
    } catch (Exception $e) {
        $response['debug']['database_error'] = $e->getMessage();
        http_response_code(500);
    }
    
    echo json_encode($response, JSON_PRETTY_PRINT);
    
} else {
    // GET request - show debug info
    echo json_encode([
        'status' => 'SMS Impact Debug Tool Active',
        'endpoint' => '/api/receive-sms-impact-debug.php',
        'method' => 'POST',
        'instructions' => [
            'Send POST request with JSON body',
            'Include: pepfar_id, facility_datim_code, remarks (optional)',
            'Example:' => [
                'pepfar_id' => 'NAS90017151',
                'facility_datim_code' => 'wp753KYAdno',
                'remarks' => 'Test from OpenMRS'
            ]
        ],
        'test_curl' => 'curl -X POST http://localhost:8000/api/receive-sms-impact-debug.php -H "Content-Type: application/json" -d \'{"pepfar_id":"TEST","facility_datim_code":"wp753KYAdno"}\''
    ], JSON_PRETTY_PRINT);
}
