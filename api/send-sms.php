<?php
/**
 * Send SMS API Endpoint
 * Allows sending SMS messages via SMS Live247 gateway
 *
 * Usage:
 * POST /api/send-sms.php
 * {
 *   "phone_number": "+2347067973091",
 *   "message_text": "Your appointment is tomorrow",
 *   "sender_id": "reminder"  (optional, defaults to "reminder")
 * }
 */

session_start();

header('Content-Type: application/json');

// Check authentication
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Check request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed. Use POST.']);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/db-functions.php';

// Get request data
$input = json_decode(file_get_contents('php://input'), true);

$phone_number = $input['phone_number'] ?? $_POST['phone_number'] ?? null;
$message_text = $input['message_text'] ?? $_POST['message_text'] ?? null;
$sender_id = $input['sender_id'] ?? $_POST['sender_id'] ?? 'reminder';
$gateway = $input['gateway'] ?? $_POST['gateway'] ?? null; // Allow user to specify gateway

// Validate required fields
if (!$phone_number) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'phone_number is required']);
    exit;
}

if (!$message_text) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'message_text is required']);
    exit;
}

// Send SMS
$result = sendSms($phone_number, $message_text, $sender_id, $gateway);

if ($result['success']) {
    http_response_code(200);
    echo json_encode($result);
} else {
    http_response_code(400);
    echo json_encode($result);
}
