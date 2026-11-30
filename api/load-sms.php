<?php
/**
 * Load SMS messages for management page
 */

session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = min(100, (int)($_GET['per_page'] ?? 20));
$status_filter = $_GET['status'] ?? '';
$source_filter = $_GET['source'] ?? '';

try {
    $where = [];
    $params = [];

    if ($status_filter) {
        $where[] = 'status = ?';
        $params[] = $status_filter;
    }

    if ($source_filter) {
        $where[] = "source LIKE ?";
        $params[] = '%' . $source_filter . '%';
    }

    $where_clause = $where ? implode(' AND ', $where) : '1=1';

    // Count total
    $count_query = "SELECT COUNT(*) as total FROM sms_messages WHERE $where_clause";
    $count_stmt = $db->prepare($count_query);
    $count_stmt->execute($params);
    $total = $count_stmt->fetch()['total'] ?? 0;
    $total_pages = ceil($total / $per_page);

    // Get data
    $offset = ($page - 1) * $per_page;
    $query = "SELECT id, message_id, mobile_number, status, source, submit_date
              FROM sms_messages
              WHERE $where_clause
              ORDER BY submit_date DESC
              LIMIT ? OFFSET ?";

    $stmt = $db->prepare($query);
    $params[] = $per_page;
    $params[] = $offset;
    $stmt->execute($params);
    $data = $stmt->fetchAll();

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'data' => $data,
        'total' => $total,
        'pages' => $total_pages,
        'current_page' => $page,
        'per_page' => $per_page
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
