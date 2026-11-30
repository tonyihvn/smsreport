<?php
/**
 * Database Utility Functions
 * Common database operations for SMS reporting
 */

require_once __DIR__ . '/../config/database.php';

/**
 * Get facility by DATIM code
 * @param string $datim_code 11-character DATIM code
 * @return array Facility data or null
 */
function getFacilityByDatimCode($datim_code) {
    global $db;
    try {
        $stmt = $db->prepare('SELECT * FROM facilities WHERE datim_code = ?');
        $stmt->execute([$datim_code]);
        return $stmt->fetch();
    } catch (Exception $e) {
        error_log("Error getting facility: " . $e->getMessage());
        return null;
    }
}

/**
 * Insert or update facility
 * @param string $datim_code
 * @param string $facility_name
 * @param string $region
 * @param string $district
 * @return int Facility ID
 */
function upsertFacility($datim_code, $facility_name, $region = null, $district = null) {
    global $db;
    try {
        $stmt = $db->prepare('INSERT INTO facilities (datim_code, facility_name, region, district)
                             VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE facility_name = ?, region = ?, district = ?');
        $stmt->execute([$datim_code, $facility_name, $region, $district, $facility_name, $region, $district]);

        // Get the facility ID
        $facility = getFacilityByDatimCode($datim_code);
        return $facility ? $facility['id'] : null;
    } catch (Exception $e) {
        error_log("Error upserting facility: " . $e->getMessage());
        return null;
    }
}

/**
 * Insert or update SMS message
 * @param array $message_data Message data from API
 * @param string $facility_datim_code Extracted DATIM code
 * @return int Message ID
 */
function upsertSmsMessage($message_data, $facility_datim_code = null) {
    global $db;

    try {
        $facility_id = null;

        // Get facility ID if DATIM code provided
        if ($facility_datim_code) {
            $facility = getFacilityByDatimCode($facility_datim_code);
            $facility_id = $facility ? $facility['id'] : null;
        }

        // Handle both batch and individual message formats
        $message_id = $message_data['messageID'] ?? $message_data['batchID'] ?? null;
        $submit_date = $message_data['submitDate'] ?? $message_data['dateSubmitted'] ?? null;
        $status = $message_data['status'] ?? ($message_data['reports'][0]['status'] ?? null);
        $cost = $message_data['cost'] ?? $message_data['creditsCharged'] ?? 0;

        $stmt = $db->prepare('INSERT INTO sms_messages
            (message_id, batch_id, facility_id, facility_datim_code, sender_id, mobile_number,
             message_text, submit_date, charged, status, cost)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            batch_id = ?, facility_id = ?, facility_datim_code = ?, sender_id = ?,
            mobile_number = ?, message_text = ?, submit_date = ?, charged = ?, status = ?, cost = ?');

        $params = [
            $message_id,
            $message_data['batchID'] ?? null,
            $facility_id,
            $facility_datim_code,
            $message_data['senderID'] ?? null,
            $message_data['mobileNumber'] ?? null,
            $message_data['messageText'] ?? null,
            $submit_date,
            isset($message_data['charged']) ? ($message_data['charged'] ? 1 : 0) : 0,
            $status,
            $cost,
            // Duplicate key update parameters
            $message_data['batchID'] ?? null,
            $facility_id,
            $facility_datim_code,
            $message_data['senderID'] ?? null,
            $message_data['mobileNumber'] ?? null,
            $message_data['messageText'] ?? null,
            $submit_date,
            isset($message_data['charged']) ? ($message_data['charged'] ? 1 : 0) : 0,
            $status,
            $cost,
        ];

        $stmt->execute($params);
        return $db->lastInsertId();

    } catch (Exception $e) {
        error_log("Error upserting SMS message: " . $e->getMessage());
        return null;
    }
}

/**
 * Extract facility DATIM code from message text
 * Pattern: message text ends with "F:{11-char-code}"
 * @param string $message_text
 * @return string|null Extracted DATIM code or null
 */
function extractDatimCode($message_text) {
    if (preg_match('/F:([A-Za-z0-9]{11})$/', $message_text, $matches)) {
        return $matches[1];
    }
    return null;
}

/**
 * Get SMS messages with pagination and filtering
 * @param int $page Page number (1-based)
 * @param int $per_page Records per page
 * @param array $filters Optional filters: ['facility_id', 'status', 'start_date', 'end_date']
 * @return array ['data' => messages, 'total' => total count, 'pages' => total pages]
 */
function getSmsMessages($page = 1, $per_page = 50, $filters = []) {
    global $db;

    try {
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['facility_id'])) {
            $where[] = 'facility_id = ?';
            $params[] = $filters['facility_id'];
        }

        if (!empty($filters['facility_datim_code'])) {
            $where[] = 'facility_datim_code = ?';
            $params[] = $filters['facility_datim_code'];
        }

        if (!empty($filters['status'])) {
            $where[] = 'status = ?';
            $params[] = $filters['status'];
        }

        if (!empty($filters['start_date'])) {
            $where[] = 'submit_date >= ?';
            $params[] = $filters['start_date'];
        }

        if (!empty($filters['end_date'])) {
            $where[] = 'submit_date <= ?';
            $params[] = $filters['end_date'];
        }

        if (!empty($filters['search'])) {
            $where[] = '(message_text LIKE ? OR mobile_number LIKE ? OR sender_id LIKE ?)';
            $search = '%' . $filters['search'] . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        $where_clause = implode(' AND ', $where);

        // Get total count
        $count_stmt = $db->prepare("SELECT COUNT(*) as total FROM sms_messages WHERE $where_clause");
        $count_stmt->execute($params);
        $total = $count_stmt->fetch()['total'];
        $total_pages = ceil($total / $per_page);

        // Get paginated data
        $offset = ($page - 1) * $per_page;
        $query = "SELECT sm.*, f.facility_name FROM sms_messages sm
                  LEFT JOIN facilities f ON sm.facility_id = f.id
                  WHERE $where_clause
                  ORDER BY sm.submit_date DESC
                  LIMIT ? OFFSET ?";

        $params[] = $per_page;
        $params[] = $offset;

        $stmt = $db->prepare($query);
        $stmt->execute($params);

        return [
            'data' => $stmt->fetchAll(),
            'total' => $total,
            'pages' => $total_pages,
            'current_page' => $page,
            'per_page' => $per_page
        ];

    } catch (Exception $e) {
        error_log("Error getting SMS messages: " . $e->getMessage());
        return ['data' => [], 'total' => 0, 'pages' => 0];
    }
}

/**
 * Get all facilities
 * @return array Array of facilities
 */
function getAllFacilities() {
    global $db;

    try {
        $stmt = $db->query('SELECT * FROM facilities ORDER BY facility_name');
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Error getting facilities: " . $e->getMessage());
        return [];
    }
}

/**
 * Log sync operation
 * @param array $log_data Sync log details
 * @return int Log ID
 */
function logSync($log_data) {
    global $db;

    try {
        $stmt = $db->prepare('INSERT INTO sync_logs
            (sync_type, start_time, end_time, records_fetched, records_created,
             records_updated, records_skipped, last_page_fetched, status,
             error_message, api_response_code, duration_seconds)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');

        $stmt->execute([
            $log_data['sync_type'] ?? 'manual',
            $log_data['start_time'] ?? date('Y-m-d H:i:s'),
            $log_data['end_time'] ?? date('Y-m-d H:i:s'),
            $log_data['records_fetched'] ?? 0,
            $log_data['records_created'] ?? 0,
            $log_data['records_updated'] ?? 0,
            $log_data['records_skipped'] ?? 0,
            $log_data['last_page_fetched'] ?? 0,
            $log_data['status'] ?? 'success',
            $log_data['error_message'] ?? null,
            $log_data['api_response_code'] ?? null,
            $log_data['duration_seconds'] ?? 0,
        ]);

        return $db->lastInsertId();

    } catch (Exception $e) {
        error_log("Error logging sync: " . $e->getMessage());
        return null;
    }
}

/**
 * Get latest sync log
 * @return array Latest sync log or null
 */
function getLatestSyncLog() {
    global $db;

    try {
        $stmt = $db->query('SELECT * FROM sync_logs WHERE status = "success" ORDER BY sync_date DESC LIMIT 1');
        return $stmt->fetch();
    } catch (Exception $e) {
        error_log("Error getting latest sync log: " . $e->getMessage());
        return null;
    }
}

/**
 * Authenticate user by username and password
 * @param string $username Username
 * @param string $password Plain text password
 * @return array User data or null if authentication fails
 */
function authenticateUser($username, $password) {
    global $db;

    try {
        $stmt = $db->prepare('SELECT id, username, password, role, is_active FROM users WHERE username = ? AND is_active = 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Update last login
            $update = $db->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
            $update->execute([$user['id']]);

            return [
                'id' => $user['id'],
                'username' => $user['username'],
                'role' => $user['role']
            ];
        }

        return null;

    } catch (Exception $e) {
        error_log("Error authenticating user: " . $e->getMessage());
        return null;
    }
}

/**
 * Create or update user
 * @param string $username Username
 * @param string $password Plain text password
 * @param string $role User role (admin, user, viewer)
 * @return bool Success status
 */
function upsertUser($username, $password, $role = 'user') {
    global $db;

    try {
        $password_hash = password_hash($password, PASSWORD_BCRYPT);

        $stmt = $db->prepare('INSERT INTO users (username, password, role, is_active)
                             VALUES (?, ?, ?, 1)
                             ON DUPLICATE KEY UPDATE password = ?, role = ?');

        return $stmt->execute([$username, $password_hash, $role, $password_hash, $role]);

    } catch (Exception $e) {
        error_log("Error upserting user: " . $e->getMessage());
        return false;
    }
}

/**
 * Get user by ID
 * @param int $user_id User ID
 * @return array User data or null
 */
function getUserById($user_id) {
    global $db;

    try {
        $stmt = $db->prepare('SELECT id, username, role, is_active, last_login FROM users WHERE id = ?');
        $stmt->execute([$user_id]);
        return $stmt->fetch();

    } catch (Exception $e) {
        error_log("Error getting user: " . $e->getMessage());
        return null;
    }
}

/**
 * Get all users
 * @return array Array of users
 */
function getAllUsers() {
    global $db;

    try {
        $stmt = $db->query('SELECT id, username, role, is_active, last_login, created_at FROM users ORDER BY username');
        return $stmt->fetchAll();

    } catch (Exception $e) {
        error_log("Error getting users: " . $e->getMessage());
        return [];
    }
}


function getFacilityMonthlyStats($facility_id, $month = null) {
    global $db;

    if (!$month) {
        $month = date('Y-m');
    }

    try {
        $stmt = $db->prepare('SELECT
            COUNT(*) as total_messages,
            SUM(cost) as total_cost,
            SUM(CASE WHEN status = "DELIVERED" THEN 1 ELSE 0 END) as delivered,
            SUM(CASE WHEN status = "FAILED" THEN 1 ELSE 0 END) as failed,
            SUM(CASE WHEN status = "PENDING" THEN 1 ELSE 0 END) as pending,
            MAX(submit_date) as last_sent
            FROM sms_messages
            WHERE facility_id = ? AND DATE_FORMAT(submit_date, "%Y-%m") = ?');

        $stmt->execute([$facility_id, $month]);
        return $stmt->fetch();

    } catch (Exception $e) {
        error_log("Error getting facility stats: " . $e->getMessage());
        return null;
    }
}

/**
 * Get facilities without SMS sent this month
 * @param string $month Format: YYYY-MM
 * @return array Array of facilities
 */
function getFacilitiesWithoutSmsThisMonth($month = null) {
    global $db;

    if (!$month) {
        $month = date('Y-m');
    }

    try {
        $stmt = $db->prepare('SELECT f.*,
            COALESCE(MAX(sm.submit_date), NULL) as last_sent_date
            FROM facilities f
            LEFT JOIN sms_messages sm ON f.id = sm.facility_id
            AND DATE_FORMAT(sm.submit_date, "%Y-%m") = ?
            WHERE sm.id IS NULL
            GROUP BY f.id
            ORDER BY f.facility_name');

        $stmt->execute([$month]);
        return $stmt->fetchAll();

    } catch (Exception $e) {
        error_log("Error getting facilities without SMS: " . $e->getMessage());
        return [];
    }
}

/**
 * Get ALL real patients with their next appointment dates
 * @param int $limit Maximum records to return
 * @return array Array of patient records with next appointment info
 */
function getAllPatients($limit = 10000) {
    global $db;

    try {
        $query = "SELECT *,
                  DATEDIFF(next_appointment_date, CURDATE()) as days_until_next_appointment
                  FROM patient_retention
                  WHERE next_appointment_date IS NOT NULL
                  ORDER BY next_appointment_date ASC
                  LIMIT ?";

        $stmt = $db->prepare($query);
        $stmt->execute([$limit]);

        return $stmt->fetchAll();

    } catch (Exception $e) {
        error_log("Error getting all patients: " . $e->getMessage());
        return [];
    }
}

/**
 * Get patients filtered by appointment date range
 * @param string $startDate Start date (Y-m-d format)
 * @param string $endDate End date (Y-m-d format)
 * @param int $program_id Facility/program ID (optional)
 * @return array Array of patient records with appointments in the date range
 */
function getFilteredPatients($startDate, $endDate, $program_id = null) {
    global $db;

    try {
        $where = ['next_appointment_date IS NOT NULL'];
        $params = [];

        // Filter by date range
        $where[] = 'DATE(next_appointment_date) >= ?';
        $params[] = $startDate;

        $where[] = 'DATE(next_appointment_date) <= ?';
        $params[] = $endDate;

        // Filter by facility if provided
        if ($program_id) {
            $where[] = 'facility_id = ?';
            $params[] = $program_id;
        }

        $where_clause = implode(' AND ', $where);

        $query = "SELECT *,
                  DATEDIFF(next_appointment_date, CURDATE()) as days_until_next_appointment
                  FROM patient_retention
                  WHERE $where_clause
                  ORDER BY next_appointment_date ASC";

        $stmt = $db->prepare($query);
        $stmt->execute($params);

        return $stmt->fetchAll();

    } catch (Exception $e) {
        error_log("Error getting filtered patients: " . $e->getMessage());
        return [];
    }
}

/**
 * Get ALL patient phone numbers with their next appointment dates
 * For bulk SMS operations
 * @return array Array of phone numbers with patient and appointment info
 */
function getAllPatientsPhoneNumbers() {
    global $db;

    try {
        $query = "SELECT
                  mobile_number,
                  patient_name,
                  patient_uuid,
                  facility_name,
                  facility_datim_code,
                  next_appointment_date,
                  DATEDIFF(next_appointment_date, CURDATE()) as days_until_appointment,
                  retention_status
                  FROM patient_retention
                  WHERE mobile_number IS NOT NULL
                  AND next_appointment_date IS NOT NULL
                  AND next_appointment_date >= CURDATE()
                  ORDER BY next_appointment_date ASC";

        $stmt = $db->prepare($query);
        $stmt->execute();

        return $stmt->fetchAll();

    } catch (Exception $e) {
        error_log("Error getting all patient phone numbers: " . $e->getMessage());
        return [];
    }
}

/**
 * Get patient retention data with optional filters
 * @param array $filters Optional filters: ['facility_id', 'facility_datim_code', 'retention_status']
 * @param int $limit Maximum records to return
 * @return array Array of patient retention records
 */
function getPatientRetentionData($filters = [], $limit = 1000) {
    global $db;

    try {
        $where = ['1=1'];
        $params = [];

        if (!empty($filters['facility_id'])) {
            $where[] = 'facility_id = ?';
            $params[] = $filters['facility_id'];
        }

        if (!empty($filters['facility_datim_code'])) {
            $where[] = 'facility_datim_code = ?';
            $params[] = $filters['facility_datim_code'];
        }

        if (!empty($filters['retention_status'])) {
            $where[] = 'retention_status = ?';
            $params[] = $filters['retention_status'];
        }

        $where_clause = implode(' AND ', $where);

        $query = "SELECT * FROM patient_retention
                  WHERE $where_clause
                  ORDER BY next_appointment_date ASC, last_appointment_attended DESC
                  LIMIT ?";

        $params[] = $limit;

        $stmt = $db->prepare($query);
        $stmt->execute($params);

        return $stmt->fetchAll();

    } catch (Exception $e) {
        error_log("Error getting patient retention data: " . $e->getMessage());
        return [];
    }
}

/**
 * Get retention metrics for a facility
 * @param int|string $facility_id Facility ID or DATIM code
 * @return array Retention metrics
 */
function getFacilityRetentionMetrics($facility_id) {
    global $db;

    try {
        $where = 'facility_id = ?';
        if (strlen($facility_id) === 11) {
            $where = 'facility_datim_code = ?';
        }

        $stmt = $db->prepare("SELECT
            COUNT(*) as total_clients,
            SUM(CASE WHEN retention_status = 'active' THEN 1 ELSE 0 END) as active_clients,
            SUM(CASE WHEN retention_status = 'inactive' THEN 1 ELSE 0 END) as inactive_clients,
            SUM(CASE WHEN retention_status = 'defaulted' THEN 1 ELSE 0 END) as defaulted_clients,
            ROUND(AVG(total_sms_received), 2) as avg_sms_per_client,
            ROUND(AVG(sms_engagement_score), 2) as avg_engagement_score,
            SUM(CASE WHEN days_since_last_appointment <= 30 THEN 1 ELSE 0 END) as clients_recent_appointment
            FROM patient_retention
            WHERE $where");

        $stmt->execute([$facility_id]);
        return $stmt->fetch();

    } catch (Exception $e) {
        error_log("Error getting retention metrics: " . $e->getMessage());
        return null;
    }
}

/**
 * Send SMS via gateway API
 * @param string $phone_number Phone number (format: +234XXXXXXXXXX)
 * @param string $message_text Message content
 * @param string $sender_id Sender ID (e.g., "reminder")
 * @param string $gateway Gateway to use (default: smslive247)
 * @return array Response with status, message_id, and error details
 */
/**
 * Send SMS via gateway API
 * @param string $phone_number Phone number (format: +234XXXXXXXXXX or local format)
 * @param string $message_text Message content
 * @param string $sender_id Sender ID (e.g., "reminder")
 * @param string $gateway Gateway to use (default: smslive247)
 * @return array Response with status, message_id, and error details
 */
function sendSms($phone_number, $message_text, $sender_id = 'reminder', $gateway = null) {
    global $db;

    if (!$gateway) {
        $gateway = getSetting('current_gateway', 'smslive247');
    }

    // Route to appropriate gateway handler
    switch ($gateway) {
        case 'smartsms':
            return sendSmsSmartSMS($phone_number, $message_text, $sender_id);
        case 'smslive247':
            return sendSmsLive247($phone_number, $message_text, $sender_id);
        default:
            return ['success' => false, 'error' => 'Unsupported gateway: ' . $gateway];
    }
}

/**
 * Send SMS via SMS Live247
 */
function sendSmsLive247($phone_number, $message_text, $sender_id = 'reminder') {
    global $db;

    $gateway_url = getSetting('gateway_url_smslive247', 'https://api.smslive247.com/api/v5');
    $gateway_auth = getSetting('gateway_auth_smslive247');

    if (!$gateway_auth) {
        return ['success' => false, 'error' => 'SMS Live247 authentication token not configured'];
    }

    if (!$phone_number || !$message_text) {
        return ['success' => false, 'error' => 'Phone number and message text are required'];
    }

    $phone_number = preg_replace('/[^\d+]/', '', $phone_number);

    $sms_endpoint = rtrim($gateway_url, '/') . '/sms';

    $payload = [
        'senderID' => $sender_id,
        'messageText' => $message_text,
        'phoneNumber' => $phone_number
    ];

    $start_time = microtime(true);

    try {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $sms_endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Authorization: ' . $gateway_auth,
                'Content-Type: application/json',
                'Accept: application/json'
            ],
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true
        ]);

        $response_body = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        $duration = round((microtime(true) - $start_time) * 1000, 2);

        if ($curl_error) {
            $error_msg = "Curl error: $curl_error";
            error_log("SMS send error: $error_msg");
            return ['success' => false, 'error' => $error_msg, 'duration_ms' => $duration];
        }

        $response_data = json_decode($response_body, true);

        // Log SMS send attempt
        logSmsSend($phone_number, $sender_id, $message_text, $http_code, $response_body, $duration, 'smslive247');

        if ($http_code === 200 && isset($response_data['messageID'])) {
            return [
                'success' => true,
                'gateway' => 'smslive247',
                'message_id' => $response_data['messageID'],
                'batch_id' => $response_data['batchID'] ?? null,
                'phone_number' => $response_data['phoneNumber'] ?? $phone_number,
                'credits_charged' => $response_data['creditsCharged'] ?? null,
                'credit_balance' => $response_data['creditBalance'] ?? null,
                'duration_ms' => $duration,
                'http_code' => $http_code
            ];
        } else {
            $error_msg = $response_data['message'] ?? $response_data['error'] ?? 'API request failed with HTTP ' . $http_code;
            return [
                'success' => false,
                'gateway' => 'smslive247',
                'error' => $error_msg,
                'http_code' => $http_code,
                'duration_ms' => $duration,
                'response' => $response_data
            ];
        }

    } catch (Exception $e) {
        $error_msg = "Exception: " . $e->getMessage();
        error_log("SMS send exception: $error_msg");
        return ['success' => false, 'error' => $error_msg];
    }
}

/**
 * Send SMS via SmartSMS Solutions
 */
function sendSmsSmartSMS($phone_number, $message_text, $sender_id = 'reminder') {
    global $db;

    $gateway_url = getSetting('gateway_url_smartsms', 'https://api.smartsmssolutions.com/v1');
    $gateway_auth = getSetting('gateway_auth_smartsms');

    if (!$gateway_auth) {
        return ['success' => false, 'error' => 'SmartSMS authentication key not configured'];
    }

    if (!$phone_number || !$message_text) {
        return ['success' => false, 'error' => 'Phone number and message text are required'];
    }

    $phone_number = preg_replace('/[^\d+]/', '', $phone_number);
    // Add + if not present
    if (strpos($phone_number, '+') !== 0) {
        $phone_number = '+' . ltrim($phone_number, '0');
    }

    $sms_endpoint = rtrim($gateway_url, '/') . '/sms/send';

    // SmartSMS Solutions typical payload format
    $payload = [
        'recipient' => $phone_number,
        'message' => $message_text,
        'sender' => $sender_id
    ];

    $start_time = microtime(true);

    try {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $sms_endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'X-API-Key: ' . $gateway_auth,
                'Content-Type: application/json',
                'Accept: application/json'
            ],
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true
        ]);

        $response_body = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        $duration = round((microtime(true) - $start_time) * 1000, 2);

        if ($curl_error) {
            $error_msg = "Curl error: $curl_error";
            error_log("SmartSMS send error: $error_msg");
            return ['success' => false, 'error' => $error_msg, 'duration_ms' => $duration];
        }

        $response_data = json_decode($response_body, true);

        // Log SMS send attempt
        logSmsSend($phone_number, $sender_id, $message_text, $http_code, $response_body, $duration, 'smartsms');

        // Check for successful response (typical SmartSMS response)
        if ($http_code === 200 || $http_code === 201) {
            $message_id = $response_data['id'] ?? $response_data['messageId'] ?? $response_data['message_id'] ?? 'SMS_' . time();

            return [
                'success' => true,
                'gateway' => 'smartsms',
                'message_id' => $message_id,
                'phone_number' => $phone_number,
                'status' => $response_data['status'] ?? 'sent',
                'duration_ms' => $duration,
                'http_code' => $http_code
            ];
        } else {
            $error_msg = $response_data['message'] ?? $response_data['error'] ?? 'API request failed with HTTP ' . $http_code;
            return [
                'success' => false,
                'gateway' => 'smartsms',
                'error' => $error_msg,
                'http_code' => $http_code,
                'duration_ms' => $duration,
                'response' => $response_data
            ];
        }

    } catch (Exception $e) {
        $error_msg = "Exception: " . $e->getMessage();
        error_log("SmartSMS send exception: $error_msg");
        return ['success' => false, 'error' => $error_msg];
    }
}

/**
 * Log SMS send attempt to database
 */
function logSmsSend($phone_number, $sender_id, $message_text, $http_code, $api_response, $duration_ms, $gateway) {
    global $db;

    try {
        $stmt = $db->prepare('INSERT INTO sms_send_log
            (phone_number, sender_id, message_text, http_code, api_response, duration_ms, gateway)
            VALUES (?, ?, ?, ?, ?, ?, ?)');

        return $stmt->execute([
            $phone_number,
            $sender_id,
            $message_text,
            $http_code,
            $api_response,
            $duration_ms,
            $gateway
        ]);
    } catch (Exception $e) {
        error_log("Error logging SMS send: " . $e->getMessage());
        return false;
    }
}

/**
 * Get all configured gateway ids
 */
function getConfiguredGatewayIds() {
    global $db;

    try {
        $stmt = $db->query("SELECT setting_key FROM app_settings WHERE setting_key LIKE 'gateway_url_%' ORDER BY setting_key");
        $rows = $stmt->fetchAll();

        $gateways = [];
        foreach ($rows as $row) {
            if (preg_match('/^gateway_url_(.+)$/', $row['setting_key'], $matches)) {
                $gateways[] = $matches[1];
            }
        }

        if (empty($gateways)) {
            $gateways = ['smslive247'];
        }

        return array_values(array_unique($gateways));
    } catch (Exception $e) {
        error_log("Error loading gateways: " . $e->getMessage());
        return ['smslive247'];
    }
}

/**
 * Get configured settings for a gateway id
 */
function getGatewayConfig($gateway_id) {
    $gateway_id = trim((string)($gateway_id ?: getSetting('current_gateway', 'smslive247')));

    if ($gateway_id === '') {
        return null;
    }

    $gateway_url = getSetting('gateway_url_' . $gateway_id);
    $gateway_auth = getSetting('gateway_auth_' . $gateway_id);

    if (empty($gateway_url) || empty($gateway_auth)) {
        return null;
    }

    return [
        'gateway_id' => $gateway_id,
        'url' => $gateway_url,
        'auth' => $gateway_auth,
    ];
}

/**
 * Extract delivery status from gateway JSON response
 */
function extractGatewayDeliveryStatus($payload) {
    if (!is_array($payload)) {
        return null;
    }

    $status = $payload['status'] ?? $payload['delivery_status'] ?? $payload['deliveryStatus'] ?? null;
    if ($status === null && isset($payload['reports']) && is_array($payload['reports']) && !empty($payload['reports'])) {
        $status = $payload['reports'][0]['status'] ?? $payload['reports'][0]['delivery_status'] ?? $payload['reports'][0]['deliveryStatus'] ?? null;
    }

    if ($status === null && isset($payload['data']) && is_array($payload['data'])) {
        return extractGatewayDeliveryStatus($payload['data']);
    }

    if (is_string($status)) {
        $status = trim($status);
        return $status !== '' ? $status : null;
    }

    return null;
}

/**
 * Query a gateway for the delivery status of a sent message
 */
function fetchGatewayDeliveryStatus($gateway_id, $message_id) {
    $gateway_id = trim((string)$gateway_id);
    $message_id = trim((string)$message_id);

    if ($gateway_id === '' || $message_id === '') {
        return ['success' => false, 'error' => 'Gateway ID and message ID are required'];
    }

    $gateway = getGatewayConfig($gateway_id);
    if (!$gateway) {
        return ['success' => false, 'error' => 'Gateway configuration not found for gateway_id: ' . $gateway_id];
    }

    $base_url = rtrim($gateway['url'], '/');
    if (stripos($base_url, '/sms') === false) {
        $base_url = rtrim($base_url, '/') . '/sms';
    }

    $request_url = rtrim($base_url, '/') . '/' . ltrim($message_id, '/');

    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
    ];

    if (stripos($gateway_id, 'smslive247') !== false) {
        $headers[] = 'Authorization: ' . $gateway['auth'];
    } else {
        $headers[] = 'Authorization: Bearer ' . $gateway['auth'];
        $headers[] = 'X-API-Key: ' . $gateway['auth'];
    }

    $start_time = microtime(true);

    try {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $request_url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        $response_body = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        $duration_ms = round((microtime(true) - $start_time) * 1000, 2);

        if ($curl_error) {
            return [
                'success' => false,
                'error' => 'Gateway request error: ' . $curl_error,
                'http_code' => $http_code,
                'duration_ms' => $duration_ms,
            ];
        }

        $payload = json_decode($response_body, true);
        $carrier_status = extractGatewayDeliveryStatus($payload);

        if ($carrier_status === null) {
            return [
                'success' => false,
                'error' => 'No delivery status returned by gateway for ' . $message_id,
                'http_code' => $http_code,
                'response' => $payload,
                'duration_ms' => $duration_ms,
            ];
        }

        return [
            'success' => true,
            'status' => $carrier_status,
            'http_code' => $http_code,
            'response' => $payload,
            'duration_ms' => $duration_ms,
        ];
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Exception: ' . $e->getMessage(),
            'duration_ms' => round((microtime(true) - $start_time) * 1000, 2),
        ];
    }
}

/**
 * Sync all sent messages for a gateway or a specific message
 */
function syncGatewayPendingDeliveryReports($gateway_id = null, $message_id = null) {
    global $db;

    $query = "SELECT id, message_id, gateway_id FROM sent_messages WHERE LOWER(delivery_status) = 'sent' AND message_id IS NOT NULL AND TRIM(message_id) <> ''";
    $params = [];

    if (!empty($gateway_id)) {
        $query .= ' AND gateway_id = ?';
        $params[] = $gateway_id;
    }

    if (!empty($message_id)) {
        $query .= ' AND message_id = ?';
        $params[] = $message_id;
    }

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $updated = 0;
    $errors = [];

    foreach ($rows as $row) {
        $proxy_gateway_id = $row['gateway_id'] ?: $gateway_id;
        $result = fetchGatewayDeliveryStatus($proxy_gateway_id, $row['message_id']);

        if (!$result['success']) {
            $errors[] = $row['message_id'] . ': ' . $result['error'];
            continue;
        }

        $new_status = trim((string)$result['status']);
        if ($new_status === '') {
            $errors[] = $row['message_id'] . ': empty delivery status returned by gateway';
            continue;
        }

        $update_stmt = $db->prepare('UPDATE sent_messages SET delivery_status = ?, remarks = ?, updated_at = NOW() WHERE id = ?');
        $payload_json = json_encode($result['response'] ?? []);
        $update_stmt->execute([$new_status, $payload_json, $row['id']]);
        $updated++;
    }

    return [
        'total' => count($rows),
        'updated' => $updated,
        'errors' => $errors,
    ];
}

/**
 * Insert or update SMS Live247 report
 * Stores raw SMS Live247 API response in dedicated table before merging
 * @param array $message_data Message data from SMS Live247 API
 * @return int Report ID
 */
function upsertSmsLive247Report($message_data) {
    global $db;

    try {
        $api_response = json_encode($message_data);

        // Handle both batch and individual message formats
        $message_id = $message_data['messageID'] ?? $message_data['batchID'] ?? null;
        $batch_id = $message_data['batchID'] ?? null;
        $sender_id = $message_data['senderID'] ?? null;
        $mobile_number = $message_data['mobileNumber'] ?? null;
        $message_text = $message_data['messageText'] ?? null;
        $submit_date = $message_data['submitDate'] ?? $message_data['dateSubmitted'] ?? null;
        $delivery_date = $message_data['reports'][0]['date'] ?? ($message_data['deliveryDate'] ?? null);
        $charged = isset($message_data['charged']) ? ($message_data['charged'] ? 1 : 0) : 0;
        $status = $message_data['status'] ?? ($message_data['reports'][0]['status'] ?? null);
        $cost = $message_data['cost'] ?? $message_data['creditsCharged'] ?? 0;

        $stmt = $db->prepare('INSERT INTO smslive247_reports
            (message_id, batch_id, sender_id, mobile_number, message_text,
             submit_date, delivery_date, charged, status, cost, api_response)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            batch_id = ?, sender_id = ?, mobile_number = ?, message_text = ?,
            submit_date = ?, delivery_date = ?, charged = ?, status = ?, cost = ?,
            api_response = ?,
            updated_at = CURRENT_TIMESTAMP');

        $stmt->execute([
            $message_id,
            $batch_id,
            $sender_id,
            $mobile_number,
            $message_text,
            $submit_date,
            $delivery_date,
            $charged,
            $status,
            $cost,
            $api_response,
            // Duplicate key update params
            $batch_id,
            $sender_id,
            $mobile_number,
            $message_text,
            $submit_date,
            $delivery_date,
            $charged,
            $status,
            $cost,
            $api_response
        ]);

        return $db->lastInsertId();

    } catch (Exception $e) {
        error_log("Error upserting SMS Live247 report: " . $e->getMessage());
        return null;
    }
}

/**
 * Consolidate/merge data from source tables to main sms_messages table
 * Called periodically to merge SMS Live247 and OpenMRS data
 * @return array Merge statistics
 */
function consolidateSmsData() {
    global $db;

    $stats = [
        'smslive247_merged' => 0,
        'openmrs_merged' => 0,
        'conflicts_resolved' => 0,
        'errors' => []
    ];

    try {
        // Merge SMS Live247 reports that haven't been synced
        $smslive247_stmt = $db->query('SELECT message_id FROM smslive247_reports WHERE synced_to_main = 0 ORDER BY created_at DESC LIMIT 1000');
        $smslive247_ids = $smslive247_stmt->fetchAll();

        foreach ($smslive247_ids as $row) {
            if (mergeSmsLive247ToMain($row['message_id'])) {
                $stats['smslive247_merged']++;
            }
        }

        // Merge OpenMRS submissions that haven't been synced
        $openmrs_stmt = $db->query('SELECT message_id FROM openmrs_sms_submissions WHERE synced_to_main = 0 ORDER BY created_at DESC LIMIT 1000');
        $openmrs_ids = $openmrs_stmt->fetchAll();

        foreach ($openmrs_ids as $row) {
            if (mergeOpenMrsToMain($row['message_id'])) {
                $stats['openmrs_merged']++;
            }
        }

        // Log consolidation
        $log_data = [
            'source' => 'consolidation',
            'smslive247_merged' => $stats['smslive247_merged'],
            'openmrs_merged' => $stats['openmrs_merged'],
            'status' => 'success'
        ];
        logSmsSync($log_data);

        return $stats;

    } catch (Exception $e) {
        error_log("Error consolidating SMS data: " . $e->getMessage());
        $stats['errors'][] = $e->getMessage();
        return $stats;
    }
}

/**
 * Merge SMS Live247 report to main table
 */
function mergeSmsLive247ToMain($message_id) {
    global $db;

    try {
        $check_stmt = $db->prepare('SELECT id, source FROM sms_messages WHERE message_id = ?');
        $check_stmt->execute([$message_id]);
        $existing = $check_stmt->fetch();
        $check_stmt->close();

        $source_stmt = $db->prepare('SELECT * FROM smslive247_reports WHERE message_id = ?');
        $source_stmt->execute([$message_id]);
        $source_data = $source_stmt->fetch();
        $source_stmt->close();

        if (!$source_data) return false;

        if ($existing) {
            $update_stmt = $db->prepare('UPDATE sms_messages SET
                cost = COALESCE(cost, ?),
                delivery_date = COALESCE(delivery_date, ?),
                charged = COALESCE(charged, ?),
                status = COALESCE(?, status),
                source = CONCAT(source, ",smslive247"),
                updated_at = CURRENT_TIMESTAMP
                WHERE message_id = ?');

            $cost = $source_data['cost'] ?? null;
            $delivery_date = $source_data['delivery_date'] ?? null;
            $charged = $source_data['charged'] ?? false;
            $status = $source_data['status'] ?? null;

            $update_stmt->bind_param('ddsss', $cost, $delivery_date, $charged, $status, $message_id);
            $result = $update_stmt->execute();
            $update_stmt->close();
        } else {
            $insert_stmt = $db->prepare('INSERT INTO sms_messages
                (message_id, source, batch_id, sender_id, mobile_number,
                 message_text, submit_date, delivery_date, charged, status, cost, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');

            $source = 'smslive247';
            $insert_stmt->bind_param('sssssssssi',
                $message_id, $source, $source_data['batch_id'], $source_data['sender_id'],
                $source_data['mobile_number'], $source_data['message_text'],
                $source_data['submit_date'], $source_data['delivery_date'],
                $source_data['charged'], $source_data['status'], $source_data['cost']
            );

            $result = $insert_stmt->execute();
            $insert_stmt->close();
        }

        if ($result) {
            $sync_stmt = $db->prepare('UPDATE smslive247_reports SET synced_to_main = 1, synced_at = NOW() WHERE message_id = ?');
            $sync_stmt->execute([$message_id]);
            $sync_stmt->close();
            return true;
        }

        return false;

    } catch (Exception $e) {
        error_log("Error merging SMS Live247: " . $e->getMessage());
        return false;
    }
}

/**
 * Merge OpenMRS submission to main table
 */
function mergeOpenMrsToMain($message_id) {
    global $db;

    try {
        $check_stmt = $db->prepare('SELECT id, source FROM sms_messages WHERE message_id = ?');
        $check_stmt->execute([$message_id]);
        $existing = $check_stmt->fetch();
        $check_stmt->close();

        $source_stmt = $db->prepare('SELECT * FROM openmrs_sms_submissions WHERE message_id = ?');
        $source_stmt->execute([$message_id]);
        $source_data = $source_stmt->fetch();
        $source_stmt->close();

        if (!$source_data) return false;

        if ($existing) {
            $update_stmt = $db->prepare('UPDATE sms_messages SET
                delivery_date = COALESCE(delivery_date, ?),
                status = COALESCE(?, status),
                source = CONCAT(source, ",openmrs"),
                updated_at = CURRENT_TIMESTAMP
                WHERE message_id = ?');

            $delivery_date = $source_data['delivery_date'] ?? null;
            $status = $source_data['status'] ?? null;

            $update_stmt->bind_param('sss', $delivery_date, $status, $message_id);
            $result = $update_stmt->execute();
            $update_stmt->close();
        } else {
            $insert_stmt = $db->prepare('INSERT INTO sms_messages
                (message_id, source, facility_id, facility_datim_code, sender_id,
                 mobile_number, message_text, submit_date, delivery_date, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');

            $source = 'openmrs';
            $insert_stmt->bind_param('ssississs',
                $message_id, $source, $source_data['facility_id'], $source_data['facility_datim_code'],
                $source_data['sender_id'], $source_data['mobile_number'], $source_data['message_text'],
                $source_data['submit_date'], $source_data['delivery_date'], $source_data['status']
            );

            $result = $insert_stmt->execute();
            $insert_stmt->close();
        }

        if ($result) {
            $sync_stmt = $db->prepare('UPDATE openmrs_sms_submissions SET synced_to_main = 1, synced_at = NOW() WHERE message_id = ?');
            $sync_stmt->execute([$message_id]);
            $sync_stmt->close();
            return true;
        }

        return false;

    } catch (Exception $e) {
        error_log("Error merging OpenMRS: " . $e->getMessage());
        return false;
    }
}

/**
 * Log SMS data sync operation
 * @param array $log_data Sync details
 * @return int Log ID
 */
function logSmsSync($log_data) {
    global $db;

    try {
        $stmt = $db->prepare('INSERT INTO sms_sync_log
            (source, records_processed, records_merged, records_skipped, status, error_message, details)
            VALUES (?, ?, ?, ?, ?, ?, ?)');

        $source = $log_data['source'] ?? 'unknown';
        $records_processed = $log_data['records_processed'] ?? 0;
        $records_merged = $log_data['records_merged'] ?? 0;
        $records_skipped = $log_data['records_skipped'] ?? 0;
        $status = $log_data['status'] ?? 'pending';
        $error_message = $log_data['error_message'] ?? null;
        $details = json_encode($log_data);

        $stmt->bind_param('siiisss',
            $source, $records_processed, $records_merged, $records_skipped,
            $status, $error_message, $details
        );

        $stmt->execute();
        return $db->lastInsertId();

    } catch (Exception $e) {
        error_log("Error logging SMS sync: " . $e->getMessage());
        return null;
    }
}

