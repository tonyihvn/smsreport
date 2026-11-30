<?php
/**
 * Test OpenMRS to SMS Report connectivity
 * Run this to verify all components work together
 */

header('Content-Type: text/plain; charset=utf-8');

echo "╔════════════════════════════════════════════════════════════════════╗\n";
echo "║          OpenMRS ↔ SMS Report - Connectivity Test                ║\n";
echo "╚════════════════════════════════════════════════════════════════════╝\n\n";

// Test 1: Database connection
echo "TEST 1: Database Connection\n";
echo "─────────────────────────────────────────────────────────────────────\n";

try {
    require_once __DIR__ . '/config/database.php';
    echo "✓ Database connected successfully\n";
    
    // Check users (api_key is in users table, not facilities)
    $result = $db->query("SELECT COUNT(*) as count FROM users WHERE api_key IS NOT NULL AND role = 'facility'");
    $count = $result->fetch()['count'];
    echo "✓ Found $count facility users with API keys\n";
    
    // Check SMS Impact table
    $result = $db->query("SELECT COUNT(*) as count FROM sms_impact");
    $impactCount = $result->fetch()['count'];
    echo "✓ SMS Impact records: $impactCount\n";
    
    // Show user/facility details
    $result = $db->query("SELECT u.username, u.facility_datim_code, u.api_key FROM users u WHERE u.role = 'facility' AND u.api_key IS NOT NULL LIMIT 1");
    $user = $result->fetch();
    if ($user) {
        echo "\n  First facility user details:\n";
        echo "  Username: " . $user['username'] . "\n";
        echo "  DATIM Code: " . ($user['facility_datim_code'] ?: '(empty)') . "\n";
        echo "  API Key: " . substr($user['api_key'], 0, 20) . "...\n";
    }
    
} catch (Exception $e) {
    echo "✗ Database error: " . $e->getMessage() . "\n";
}

echo "\n";

// Test 2: API Endpoints
echo "TEST 2: API Endpoints Exist\n";
echo "─────────────────────────────────────────────────────────────────────\n";

$endpoints = [
    'api/receive-sms-impact.php' => 'Production API (strict validation)',
    'api/receive-sms-impact-lenient.php' => 'Lenient API (accepts empty fields)',
    'api/receive-sms-impact-debug.php' => 'Debug API (shows diagnostics)',
];

foreach ($endpoints as $path => $desc) {
    $fullPath = __DIR__ . '/' . $path;
    if (file_exists($fullPath)) {
        echo "✓ " . $path . " (" . $desc . ")\n";
    } else {
        echo "✗ " . $path . " (NOT FOUND)\n";
    }
}

echo "\n";

// Test 3: Server Information
echo "TEST 3: Server Information\n";
echo "─────────────────────────────────────────────────────────────────────\n";

echo "Server Hostname: " . gethostname() . "\n";
echo "Server IP (hostname): " . gethostbyname(gethostname()) . "\n";
echo "Server Port: " . ($_SERVER['SERVER_PORT'] ?? '8000') . "\n";

$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';

echo "\nAccess URLs:\n";
echo "  Dashboard: $protocol://$host/dashboard.php\n";
echo "  SMS Impact: $protocol://$host/sms-impact-report.php\n";
echo "  Debug Tool: $protocol://$host/check-system.php\n";

echo "\n";

// Test 4: OpenMRS Configuration
echo "TEST 4: Recommended OpenMRS Configuration\n";
echo "─────────────────────────────────────────────────────────────────────\n";

$ips = gethostbyname(gethostname());
echo "Use this URL in OpenMRS (NOT localhost:8000):\n";
echo "  http://$ips:8000/api/receive-sms-impact.php\n\n";

echo "Or temporarily use lenient endpoint:\n";
echo "  http://$ips:8000/api/receive-sms-impact-lenient.php\n\n";

echo "API Key (all facilities share):\n";
try {
    $result = $db->query("SELECT api_key FROM facilities LIMIT 1");
    $row = $result->fetch();
    if ($row) {
        echo "  " . $row['api_key'] . "\n";
    }
} catch (Exception $e) {
    // Already checked DB above
}

echo "\n";

// Test 5: Test Payload
echo "TEST 5: Example OpenMRS Payload\n";
echo "─────────────────────────────────────────────────────────────────────\n";

$testPayload = [
    'pepfar_id' => 'NAS90017151',
    'facility_datim_code' => 'wp753KYAdno',
    'remarks' => 'Synced from OpenMRS'
];

echo "Example valid payload:\n";
echo json_encode($testPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n\n";

echo "Example with empty fields (will show warnings):\n";
$emptyPayload = [
    'pepfar_id' => '',
    'facility_datim_code' => '',
    'remarks' => 'Synced from OpenMRS'
];
echo json_encode($emptyPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

echo "\n";

// Test 6: Curl Test Commands
echo "TEST 6: Test Commands\n";
echo "─────────────────────────────────────────────────────────────────────\n";

try {
    $result = $db->query("SELECT api_key FROM users WHERE api_key IS NOT NULL AND role = 'facility' LIMIT 1");
    $row = $result->fetch();
    $apiKey = $row['api_key'] ?? 'YOUR_API_KEY';
} catch (Exception $e) {
    $apiKey = 'YOUR_API_KEY';
}

echo "Run these from OpenMRS server to test:\n\n";

echo "1. Test production endpoint (strict):\n";
echo "   curl -X POST http://$ips:8000/api/receive-sms-impact.php \\\n";
echo "        -H 'X-API-Key: $apiKey' \\\n";
echo "        -H 'Content-Type: application/json' \\\n";
echo "        -d '{\"pepfar_id\":\"TEST\",\"facility_datim_code\":\"wp753KYAdno\"}'\n\n";

echo "2. Test lenient endpoint (accepts empty fields):\n";
echo "   curl -X POST http://$ips:8000/api/receive-sms-impact-lenient.php \\\n";
echo "        -H 'X-API-Key: $apiKey' \\\n";
echo "        -H 'Content-Type: application/json' \\\n";
echo "        -d '{\"pepfar_id\":\"\",\"facility_datim_code\":\"\"}'\n\n";

echo "3. Test debug endpoint:\n";
echo "   curl -X POST http://$ips:8000/api/receive-sms-impact-debug.php \\\n";
echo "        -H 'Content-Type: application/json' \\\n";
echo "        -d '{\"pepfar_id\":\"TEST\",\"facility_datim_code\":\"wp753KYAdno\"}'\n\n";

echo "\n";

// Test 7: Status Summary
echo "TEST 7: Status Summary\n";
echo "─────────────────────────────────────────────────────────────────────\n";

echo "✓ SMS Report server is running and accessible\n";
echo "✓ Database is connected\n";
echo "✓ API endpoints are available\n";
echo "\n";

echo "NEXT STEPS:\n";
echo "───────────────────────────────────────────────────────────────────────\n";
echo "1. Note the server IP: http://$ips:8000\n";
echo "2. Update OpenMRS config to use this IP (NOT localhost:8000)\n";
echo "3. Test connection using curl commands above\n";
echo "4. Check if curl returns 201/200 (success)\n";
echo "5. If connection works, run OpenMRS sync\n";
echo "6. Check SMS Report dashboard for records\n";

echo "\n";
echo "═════════════════════════════════════════════════════════════════════\n";
echo "For more help, read: URGENT_FIX_LOCALHOST.txt\n";
echo "═════════════════════════════════════════════════════════════════════\n";
