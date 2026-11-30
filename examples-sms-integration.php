<?php
/**
 * SMS Sending - Integration Examples
 * Real-world usage scenarios for the sendSms() function
 *
 * These examples show how to integrate SMS sending into your workflows
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/db-functions.php';

// ============================================================
// Example 1: Send SMS to a Single Patient
// ============================================================
function example_send_single_patient() {
    echo "\n--- Example 1: Send SMS to Single Patient ---\n";

    $phone = '+2347067973091';
    $message = 'Your appointment is tomorrow at 2 PM. Please confirm by replying YES';
    $sender = 'clinic';

    $result = sendSms($phone, $message, $sender);

    if ($result['success']) {
        echo "✓ SMS sent to $phone\n";
        echo "  Message ID: " . $result['message_id'] . "\n";
        echo "  Credits: " . $result['credits_charged'] . "\n";
    } else {
        echo "✗ Failed to send SMS: " . $result['error'] . "\n";
    }

    return $result;
}

// ============================================================
// Example 2: Bulk Send SMS to Multiple Patients
// ============================================================
function example_bulk_send_patients() {
    echo "\n--- Example 2: Bulk Send SMS ---\n";

    global $db;

    // Get all patients who haven't received SMS this month
    $patients = getPatientRetentionData([
        'retention_status' => 'active'
    ]);

    $sent_count = 0;
    $failed_count = 0;

    foreach ($patients as $patient) {
        $message = "Hello " . ($patient['patient_name'] ?? 'there') .
                   ". It's time for your clinic visit. Call us to book an appointment.";

        $result = sendSms(
            $patient['mobile_number'],
            $message,
            'clinic'
        );

        if ($result['success']) {
            $sent_count++;
            echo ".";
        } else {
            $failed_count++;
            echo "F";
        }

        // Add small delay to avoid rate limiting
        usleep(100000); // 100ms delay
    }

    echo "\n\nResults:\n";
    echo "  Sent: $sent_count\n";
    echo "  Failed: $failed_count\n";
}

// ============================================================
// Example 3: Send SMS and Update Patient Record
// ============================================================
function example_send_and_update_patient($patient_id, $phone, $message) {
    echo "\n--- Example 3: Send SMS and Update Patient ---\n";

    global $db;

    // Send the SMS
    $result = sendSms($phone, $message, 'clinic');

    if ($result['success']) {
        // Update patient record with SMS info
        $stmt = $db->prepare('UPDATE patient_retention SET
            last_sms_sent = NOW(),
            last_sms_message_id = ?,
            total_sms_received = total_sms_received + 1
            WHERE id = ?');

        $stmt->execute([
            $result['message_id'],
            $patient_id
        ]);

        echo "✓ SMS sent and patient record updated\n";
        return true;
    } else {
        echo "✗ Failed to send SMS: " . $result['error'] . "\n";
        return false;
    }
}

// ============================================================
// Example 4: Send SMS with Error Handling and Retry
// ============================================================
function example_send_with_retry($phone, $message, $max_retries = 3) {
    echo "\n--- Example 4: Send SMS with Retry Logic ---\n";

    for ($attempt = 1; $attempt <= $max_retries; $attempt++) {
        echo "Attempt $attempt/$max_retries...\n";

        $result = sendSms($phone, $message, 'reminder');

        if ($result['success']) {
            echo "✓ SMS sent successfully on attempt $attempt\n";
            return $result;
        }

        // Check error type
        if (isset($result['http_code'])) {
            if ($result['http_code'] >= 500) {
                // Server error - retry
                echo "  Server error (HTTP " . $result['http_code'] . "), retrying...\n";
                sleep(2 * $attempt); // Exponential backoff
                continue;
            } else {
                // Client error - don't retry
                echo "✗ Client error (HTTP " . $result['http_code'] . "): " . $result['error'] . "\n";
                return $result;
            }
        }

        // Generic error - retry
        echo "  Error: " . $result['error'] . ", retrying...\n";
        sleep(2 * $attempt);
    }

    echo "✗ Failed after $max_retries attempts\n";
    return ['success' => false, 'error' => 'Max retries exceeded'];
}

// ============================================================
// Example 5: Scheduled SMS for Facility Defaulters
// ============================================================
function example_send_reminder_to_defaulters() {
    echo "\n--- Example 5: Send SMS to Defaulters ---\n";

    // Get facilities without SMS this month
    $current_month = date('Y-m');
    $defaulters = getFacilitiesWithoutSmsThisMonth($current_month);

    echo "Found " . count($defaulters) . " facilities without SMS this month\n";

    $sent = 0;
    foreach ($defaulters as $facility) {
        $message = "Reminder: Please submit your monthly SMS report for " .
                   $facility['facility_name'];

        $result = sendSms($facility['mobile_number'] ?? '+234XXXXXXXXXX', $message, 'admin');

        if ($result['success']) {
            $sent++;
            echo "✓ Sent reminder to " . $facility['facility_name'] . "\n";
        }
    }

    echo "\nTotal sent: $sent\n";
}

// ============================================================
// Example 6: Send SMS Based on Data Query
// ============================================================
function example_send_based_on_data_query() {
    echo "\n--- Example 6: SMS Based on Database Query ---\n";

    global $db;

    // Get patients whose appointments are tomorrow
    $query = "SELECT * FROM patient_retention
              WHERE DATE_ADD(last_appointment_attended, INTERVAL 1 DAY) = CURDATE()";

    $stmt = $db->query($query);
    $appointments_tomorrow = $stmt->fetchAll();

    echo "Found " . count($appointments_tomorrow) . " patients with appointments tomorrow\n";

    foreach ($appointments_tomorrow as $patient) {
        $message = "Reminder: You have an appointment tomorrow. " .
                   "Please come early. Call if you cannot make it.";

        $result = sendSms($patient['mobile_number'], $message, 'clinic');

        if ($result['success']) {
            echo "✓ Reminder sent to " . $patient['patient_name'] . "\n";
        }
    }
}

// ============================================================
// Example 7: Query SMS Send Log for Analytics
// ============================================================
function example_analyze_sms_logs() {
    echo "\n--- Example 7: Analyze SMS Logs ---\n";

    global $db;

    // Get statistics for today
    $today_stats = $db->query("SELECT
        COUNT(*) as total_sent,
        SUM(CASE WHEN http_code = 200 THEN 1 ELSE 0 END) as successful,
        SUM(CASE WHEN http_code != 200 THEN 1 ELSE 0 END) as failed,
        AVG(duration_ms) as avg_duration
        FROM sms_send_log
        WHERE DATE(created_at) = CURDATE()")->fetch();

    echo "SMS Statistics for Today:\n";
    echo "  Total sent: " . ($today_stats['total_sent'] ?? 0) . "\n";
    echo "  Successful: " . ($today_stats['successful'] ?? 0) . "\n";
    echo "  Failed: " . ($today_stats['failed'] ?? 0) . "\n";
    echo "  Avg duration: " . number_format($today_stats['avg_duration'] ?? 0, 2) . "ms\n";

    // Get recent failures
    $failures = $db->query("SELECT *
        FROM sms_send_log
        WHERE http_code != 200
        ORDER BY created_at DESC
        LIMIT 5")->fetchAll();

    if (!empty($failures)) {
        echo "\nRecent failures:\n";
        foreach ($failures as $failure) {
            echo "  • " . $failure['phone_number'] . " - HTTP " . $failure['http_code'] . "\n";
        }
    }
}

// ============================================================
// Example 8: SMS with Logging and Error Tracking
// ============================================================
function example_send_with_logging($phone, $message) {
    echo "\n--- Example 8: Send SMS with Detailed Logging ---\n";

    global $db;

    $timestamp = date('Y-m-d H:i:s');

    // Log send attempt
    error_log("[$timestamp] SMS send attempt: $phone");

    $result = sendSms($phone, $message, 'clinic');

    // Detailed logging based on result
    if ($result['success']) {
        error_log("[$timestamp] SMS sent successfully - Message ID: " . $result['message_id']);
        echo "✓ SMS logged and sent\n";
    } else {
        error_log("[$timestamp] SMS send failed - Error: " . $result['error']);
        echo "✗ SMS send failed (check error logs)\n";
    }

    return $result;
}

// ============================================================
// Example 9: Send SMS with Batch Processing
// ============================================================
function example_batch_send_with_progress($phone_numbers, $message) {
    echo "\n--- Example 9: Batch Send with Progress ---\n";

    $total = count($phone_numbers);
    $sent = 0;
    $failed = 0;

    echo "Processing $total phone numbers...\n";

    foreach ($phone_numbers as $index => $phone) {
        $progress = $index + 1;
        echo "[$progress/$total] Sending to $phone... ";

        $result = sendSms($phone, $message, 'clinic');

        if ($result['success']) {
            echo "✓\n";
            $sent++;
        } else {
            echo "✗ " . substr($result['error'], 0, 30) . "\n";
            $failed++;
        }

        // Batch pause every 50 messages
        if ($progress % 50 == 0) {
            echo "  Pausing before next batch...\n";
            sleep(2);
        }
    }

    echo "\n--- Summary ---\n";
    echo "Sent: $sent\n";
    echo "Failed: $failed\n";
    echo "Success rate: " . number_format(($sent / $total) * 100, 1) . "%\n";
}

// ============================================================
// USAGE: Run examples
// ============================================================

if (php_sapi_name() === 'cli' && !empty($argv[1])) {
    $example_num = $argv[1];

    switch ($example_num) {
        case 1:
            example_send_single_patient();
            break;
        case 2:
            example_bulk_send_patients();
            break;
        case 3:
            example_send_and_update_patient(1, '+2347067973091', 'Test message');
            break;
        case 4:
            example_send_with_retry('+2347067973091', 'Test message');
            break;
        case 5:
            example_send_reminder_to_defaulters();
            break;
        case 6:
            example_send_based_on_data_query();
            break;
        case 7:
            example_analyze_sms_logs();
            break;
        case 8:
            example_send_with_logging('+2347067973091', 'Test message');
            break;
        case 9:
            $phones = ['+2347067973091', '+2348123456789', '+2349876543210'];
            example_batch_send_with_progress($phones, 'Test message');
            break;
        default:
            echo "Usage: php examples-sms-integration.php <example_number>\n\n";
            echo "Available examples:\n";
            echo "  1 - Send SMS to single patient\n";
            echo "  2 - Bulk send SMS to multiple patients\n";
            echo "  3 - Send SMS and update patient record\n";
            echo "  4 - Send with retry logic\n";
            echo "  5 - Send reminder to defaulters\n";
            echo "  6 - Send based on data query\n";
            echo "  7 - Analyze SMS logs\n";
            echo "  8 - Send with detailed logging\n";
            echo "  9 - Batch send with progress\n\n";
            echo "Example: php examples-sms-integration.php 1\n";
    }
}
?>
