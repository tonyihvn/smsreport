<?php
/**
 * Send SMS CLI Script
 * Usage: php send-sms-cli.php <phone_number> <message> [sender_id]
 *
 * Examples:
 *   php send-sms-cli.php +2347067973091 "Hello World"
 *   php send-sms-cli.php +2347067973091 "Your appointment is tomorrow" "reminder"
 */

// Suppress errors display but log them
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Check if running from CLI
if (php_sapi_name() !== 'cli') {
    die("This script must be run from the command line\n");
}

// Parse command line arguments
$args = array_slice($argv, 1);

if (count($args) < 2) {
    echo "Send SMS CLI Script\n";
    echo "==================\n\n";
    echo "Usage: php send-sms-cli.php <phone_number> <message> [sender_id] [gateway]\n\n";
    echo "Arguments:\n";
    echo "  phone_number  - Recipient phone number (e.g., +2347067973091)\n";
    echo "  message       - Message text to send\n";
    echo "  sender_id     - Sender ID (optional, defaults to 'reminder')\n";
    echo "  gateway       - Gateway to use (optional: 'smslive247' or 'smartsms')\n\n";
    echo "Examples:\n";
    echo "  php send-sms-cli.php +2347067973091 \"Hello World\"\n";
    echo "  php send-sms-cli.php +2347067973091 \"Hello\" \"clinic\"\n";
    echo "  php send-sms-cli.php +2347067973091 \"Hello\" \"clinic\" \"smartsms\"\n";
    exit(1);
}

$phone_number = $args[0];
$message_text = $args[1];
$sender_id = $args[2] ?? 'reminder';
$gateway = $args[3] ?? null;

// Load database and functions
try {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/includes/db-functions.php';
} catch (Exception $e) {
    echo "Error: Failed to load configuration - " . $e->getMessage() . "\n";
    exit(1);
}

echo "Sending SMS...\n";
echo "  To: $phone_number\n";
echo "  Message: " . substr($message_text, 0, 50) . (strlen($message_text) > 50 ? '...' : '') . "\n";
echo "  Sender ID: $sender_id\n";
if ($gateway) {
    echo "  Gateway: " . ucfirst(str_replace('smartsms', 'SmartSMS', $gateway)) . "\n";
} else {
    echo "  Gateway: Using configured gateway\n";
}
echo "\n";

// Send the SMS
$result = sendSms($phone_number, $message_text, $sender_id, $gateway);

if ($result['success']) {
    echo "✓ SMS sent successfully!\n\n";
    echo "Details:\n";
    echo "  Gateway: " . ucfirst(str_replace('smartsms', 'SmartSMS', $result['gateway'] ?? 'unknown')) . "\n";
    echo "  Message ID: " . ($result['message_id'] ?? 'N/A') . "\n";
    echo "  Batch ID: " . ($result['batch_id'] ?? 'N/A') . "\n";
    echo "  Phone Number: " . ($result['phone_number'] ?? 'N/A') . "\n";
    echo "  Credits Charged: " . ($result['credits_charged'] ?? 'N/A') . "\n";
    echo "  Credit Balance: " . ($result['credit_balance'] ?? 'N/A') . "\n";
    echo "  Status: " . ($result['status'] ?? 'sent') . "\n";
    echo "  Duration: " . ($result['duration_ms'] ?? 'N/A') . " ms\n";
    exit(0);
} else {
    echo "✗ Failed to send SMS\n\n";
    echo "Error: " . ($result['error'] ?? 'Unknown error') . "\n";
    if (isset($result['http_code'])) {
        echo "HTTP Code: " . $result['http_code'] . "\n";
    }
    if (isset($result['response'])) {
        echo "API Response: " . json_encode($result['response'], JSON_PRETTY_PRINT) . "\n";
    }
    exit(1);
}
