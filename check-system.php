<?php
/**
 * SMS Report System - Diagnostic Check
 * Run this to verify everything is working
 */

// Start with clean output
header('Content-Type: text/plain; charset=utf-8');
?>
╔═══════════════════════════════════════════════════════════════════════════════╗
║                   SMS REPORT SYSTEM - DIAGNOSTIC CHECK                       ║
╚═══════════════════════════════════════════════════════════════════════════════╝

Running diagnostics...

═══════════════════════════════════════════════════════════════════════════════
1. SYSTEM ENVIRONMENT
═══════════════════════════════════════════════════════════════════════════════

<?php
echo "PHP Version: " . phpversion() . "\n";
echo "Operating System: " . php_uname() . "\n";
echo "Current Working Directory: " . getcwd() . "\n";
echo "Server: " . ($_SERVER['SERVER_SOFTWARE'] ?? 'Unknown') . "\n";
echo "\n";
?>

═══════════════════════════════════════════════════════════════════════════════
2. DATABASE CONNECTION
═══════════════════════════════════════════════════════════════════════════════

<?php
try {
    require_once __DIR__ . '/config/database.php';
    echo "✓ Database connection: OK\n";
    echo "  Connected to: " . ($_ENV['DB_HOST'] ?? 'configured database') . "\n";
    
    // Check if tables exist
    $tables = ['users', 'facilities', 'sent_messages', 'sms_impact'];
    foreach ($tables as $table) {
        $result = $db->query("SHOW TABLES LIKE '$table'");
        $exists = $result && $result->rowCount() > 0 ? '✓' : '✗';
        echo "  $exists Table '$table'\n";
    }
} catch (Exception $e) {
    echo "✗ Database connection FAILED\n";
    echo "  Error: " . $e->getMessage() . "\n";
}
echo "\n";
?>

═══════════════════════════════════════════════════════════════════════════════
3. API ENDPOINTS
═══════════════════════════════════════════════════════════════════════════════

<?php
$endpoints = [
    '/api/receive-sms-impact.php' => 'SMS Impact Submit API',
    '/api/receive-sms-impact-debug.php' => 'SMS Impact Debug API',
    '/api/get-sms-impact.php' => 'SMS Impact Retrieval API',
    '/api/get-facilities.php' => 'Facilities List API',
    '/api/get-users.php' => 'Users List API',
];

foreach ($endpoints as $endpoint => $description) {
    $file = __DIR__ . $endpoint;
    $exists = file_exists($file) ? '✓' : '✗';
    echo "$exists $description\n  Path: $endpoint\n";
}
echo "\n";
?>

═══════════════════════════════════════════════════════════════════════════════
4. DASHBOARD FILES
═══════════════════════════════════════════════════════════════════════════════

<?php
$files = [
    'dashboard.php' => 'Main Dashboard',
    'sms-impact-report.php' => 'SMS Impact Report',
    'login-simple.php' => 'Login Page',
    'index-simple.php' => 'Home Page',
];

foreach ($files as $file => $description) {
    $path = __DIR__ . '/' . $file;
    $exists = file_exists($path) ? '✓' : '✗';
    $size = file_exists($path) ? round(filesize($path) / 1024, 1) . 'KB' : 'N/A';
    echo "$exists $description ($size)\n";
}
echo "\n";
?>

═══════════════════════════════════════════════════════════════════════════════
5. CONFIGURATION
═══════════════════════════════════════════════════════════════════════════════

<?php
try {
    require_once __DIR__ . '/config/database.php';
    
    // Check facilities
    $result = $db->query("SELECT COUNT(*) as count FROM facilities");
    $count = $result->fetch()['count'];
    echo "✓ Facilities configured: $count\n";
    
    // Check users
    $result = $db->query("SELECT COUNT(*) as count FROM users");
    $count = $result->fetch()['count'];
    echo "✓ Users configured: $count\n";
    
    // Check SMS Impact records
    $result = $db->query("SELECT COUNT(*) as count FROM sms_impact");
    $count = $result->fetch()['count'];
    echo "✓ SMS Impact records: $count\n";
    
} catch (Exception $e) {
    echo "✗ Configuration check failed: " . $e->getMessage() . "\n";
}
echo "\n";
?>

═══════════════════════════════════════════════════════════════════════════════
6. ACCESS URLS
═══════════════════════════════════════════════════════════════════════════════

<?php
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';

$urls = [
    'Dashboard' => '/dashboard.php',
    'SMS Impact Report' => '/sms-impact-report.php',
    'Login' => '/login-simple.php',
    'API - SMS Impact Submit' => '/api/receive-sms-impact.php',
    'API - SMS Impact Debug' => '/api/receive-sms-impact-debug.php',
    'API - SMS Impact Get' => '/api/get-sms-impact.php',
];

foreach ($urls as $name => $path) {
    $url = "$protocol://$host$path";
    echo "• $name\n  $url\n";
}
echo "\n";
?>

═══════════════════════════════════════════════════════════════════════════════
7. NETWORK & CONNECTIVITY
═══════════════════════════════════════════════════════════════════════════════

<?php
echo "Your Server Information for OpenMRS Configuration:\n";
echo "────────────────────────────────────────────────────\n";

// Try to get local IP
$local_ips = gethostbyname(gethostname());
echo "Server Hostname: " . gethostname() . "\n";
echo "Local IP (approximate): " . $local_ips . "\n";

// Get server port
$port = $_SERVER['SERVER_PORT'] ?? '8000';
echo "Server Port: $port\n";

echo "\nOpenMRS Configuration URL:\n";
echo "http://" . $local_ips . ":$port/api/receive-sms-impact.php\n";
echo "\n";
?>

═══════════════════════════════════════════════════════════════════════════════
8. QUICK SETUP GUIDE
═══════════════════════════════════════════════════════════════════════════════

To start the SMS Report server:

1. Open Command Prompt in the smsreport folder

2. Run:
   php -S localhost:8000

3. Access at:
   http://localhost:8000

4. Login with:
   Username: admin
   Password: admin

═══════════════════════════════════════════════════════════════════════════════
9. OPENMRS INTEGRATION
═══════════════════════════════════════════════════════════════════════════════

To configure OpenMRS sync:

1. Update OpenMRS config with this URL:
   http://192.168.1.100:8000/api/receive-sms-impact.php
   (Replace 192.168.1.100 with your SMS Report server IP)

2. API Key (for authentication):
   8c523c520a9a9e9b8db11c2c6312ce6634452f6666eb1f682490af0857c3e387

3. Test with curl:
   curl -X POST http://192.168.1.100:8000/api/receive-sms-impact-debug.php \
        -H "Content-Type: application/json" \
        -d '{"pepfar_id":"TEST","facility_datim_code":"wp753KYAdno"}'

═══════════════════════════════════════════════════════════════════════════════
10. COMMON ISSUES & SOLUTIONS
═══════════════════════════════════════════════════════════════════════════════

Issue: "Connection refused: connect"
→ Make sure you're using server IP, not localhost:8000

Issue: Empty "facility_datim_code"
→ Add DATIM code to facilities in OpenMRS

Issue: Empty "pepfar_id"
→ Add PEPFAR ID to patients in OpenMRS

Issue: Page not loading
→ Check PHP is running: php -S localhost:8000

Issue: Database errors
→ Check config/database.php database credentials

Issue: Firewall blocking
→ Add PHP.exe to Windows Firewall allowed apps

═══════════════════════════════════════════════════════════════════════════════

Diagnostic check completed at <?php echo date('Y-m-d H:i:s'); ?>

For more help, see:
• OPENMRS_SYNC_ERRORS_EXPLAINED.txt
• OPENMRS_QUICK_FIX.txt
• OPENMRS_SMS_IMPACT_SYNC_FIX.txt

═══════════════════════════════════════════════════════════════════════════════
