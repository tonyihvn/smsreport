<?php
/**
 * Direct API Test - Test receive-sms-impact.php endpoint
 * No database errors, just raw API testing
 */

header('Content-Type: application/json');

require_once __DIR__ . '/config/database.php';

// Get first facility user's API key
try {
    $stmt = $db->prepare("
        SELECT u.id, u.username, u.facility_datim_code, u.api_key 
        FROM users u 
        WHERE u.role = 'facility' AND u.api_key IS NOT NULL 
        LIMIT 1
    ");
    $stmt->execute();
    $user = $stmt->fetch();
    
    if (!$user) {
        http_response_code(500);
        echo json_encode([
            'status' => 'ERROR',
            'message' => 'No facility users with API keys found',
            'action' => 'Create a facility user and assign an API key'
        ]);
        exit;
    }
    
    $apiKey = $user['api_key'];
    $facilityDatim = $user['facility_datim_code'];
    
    // Test 1: Test with valid data
    echo json_encode([
        'status' => 'READY_TO_TEST',
        'message' => 'API is ready. Use these details to test:',
        'server_info' => [
            'ip' => gethostbyname(gethostname()),
            'port' => 8000,
            'hostname' => gethostname()
        ],
        'facility_info' => [
            'username' => $user['username'],
            'datim_code' => $facilityDatim,
            'api_key' => $apiKey
        ],
        'test_commands' => [
            'test_1_valid' => [
                'description' => 'Test with valid data',
                'url' => 'POST http://10.10.81.95:8000/api/receive-sms-impact.php',
                'headers' => [
                    'X-API-Key: ' . $apiKey,
                    'Content-Type: application/json'
                ],
                'payload' => [
                    'pepfar_id' => 'NAS90017151',
                    'facility_datim_code' => $facilityDatim,
                    'remarks' => 'Test from diagnostics'
                ],
                'expected_response' => 'HTTP 201 with success:true'
            ],
            'test_2_empty' => [
                'description' => 'Test with empty fields (lenient endpoint)',
                'url' => 'POST http://10.10.81.95:8000/api/receive-sms-impact-lenient.php',
                'headers' => [
                    'X-API-Key: ' . $apiKey,
                    'Content-Type: application/json'
                ],
                'payload' => [
                    'pepfar_id' => '',
                    'facility_datim_code' => '',
                    'remarks' => 'Test empty fields'
                ],
                'expected_response' => 'HTTP 201 with warnings'
            ]
        ],
        'curl_examples' => [
            'curl -X POST http://10.10.81.95:8000/api/receive-sms-impact.php -H "X-API-Key: ' . $apiKey . '" -H "Content-Type: application/json" -d ' . "'" . json_encode(['pepfar_id' => 'TEST', 'facility_datim_code' => $facilityDatim]) . "'"
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'ERROR',
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
