<?php
/**
 * Get SMS Impact Data for Reports
 * Endpoint: GET /api/get-sms-impact.php
 * 
 * Query Parameters:
 * - facility_datim_code (optional) - Filter by facility
 * - search (optional) - Search pepfar_id or remarks
 * - page (optional) - Page number (default: 1)
 * - limit (optional) - Records per page (default: 50)
 * - sort (optional) - Sort field (default: updated_at)
 * - order (optional) - Sort order: asc or desc (default: desc)
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';

session_start();

// Check authentication
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

try {
    $facilityCode = $_GET['facility_datim_code'] ?? null;
    $search = $_GET['search'] ?? null;
    $page = intval($_GET['page'] ?? 1);
    $limit = intval($_GET['limit'] ?? 50);
    $sort = $_GET['sort'] ?? 'updated_at';
    $order = $_GET['order'] ?? 'desc';
    
    // Sanitize sort and order to prevent SQL injection
    $allowedSortFields = ['pepfar_id', 'facility_datim_code', 'last_sms_sent_date', 'last_visit_date', 'last_sync', 'updated_at'];
    if (!in_array($sort, $allowedSortFields)) {
        $sort = 'updated_at';
    }
    if (!in_array(strtolower($order), ['asc', 'desc'])) {
        $order = 'desc';
    }
    
    // Build query
    $where = [];
    $params = [];
    
    if ($facilityCode) {
        $where[] = "facility_datim_code = ?";
        $params[] = $facilityCode;
    }
    
    if ($search) {
        $where[] = "(pepfar_id LIKE ? OR remarks LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    
    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM sms_impact $whereClause";
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $countResult = $countStmt->fetch();
    $total = $countResult['total'];
    
    // Get paginated data
    $offset = ($page - 1) * $limit;
    $sql = "
        SELECT 
            si.*,
            f.facility_name,
            f.region,
            f.district
        FROM sms_impact si
        LEFT JOIN facilities f ON si.facility_datim_code = f.datim_code
        $whereClause
        ORDER BY si.$sort $order
        LIMIT ? OFFSET ?
    ";
    
    $params[] = $limit;
    $params[] = $offset;
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    
    echo json_encode([
        'success' => true,
        'data' => $records,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => ceil($total / $limit)
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
