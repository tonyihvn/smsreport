<?php
/**
 * Generate report
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';

try {
    $date_from = trim((string)($_GET['date_from'] ?? ''));
    $date_to = trim((string)($_GET['date_to'] ?? ''));
    $duration_days = trim((string)($_GET['duration_days'] ?? ''));

    if ($date_from === '' && $date_to === '' && $duration_days !== '') {
        $date_to = date('Y-m-d');
        $date_from = date('Y-m-d', strtotime('-' . (int)$duration_days . ' days'));
    }

    $query = "SELECT sm.*, f.facility_name FROM sent_messages sm LEFT JOIN facilities f ON sm.facility_id = f.id WHERE 1=1";
    $params = [];

    if (!empty($date_from)) {
        $query .= " AND DATE(sm.date_sent) >= ?";
        $params[] = $date_from;
    }
    if (!empty($date_to)) {
        $query .= " AND DATE(sm.date_sent) <= ?";
        $params[] = $date_to;
    }
    if (!empty($_GET['facility'])) {
        $query .= " AND sm.facility_datim_code = ?";
        $params[] = $_GET['facility'];
    }
    if (!empty($_GET['status'])) {
        $query .= " AND sm.delivery_status = ?";
        $params[] = $_GET['status'];
    }

    $query .= " ORDER BY sm.date_sent DESC LIMIT 1000";

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $summary_start = $date_from ?: null;
    $summary_end = $date_to ?: null;

    $facility_query = "
        SELECT
            f.id,
            f.facility_name,
            f.datim_code,
            COUNT(sm.id) AS sent_count,
            MAX(sm.date_sent) AS last_sent_at
        FROM facilities f
        LEFT JOIN sent_messages sm ON sm.facility_id = f.id
            AND sm.date_sent IS NOT NULL
    ";

    $facility_params = [];
    $facility_where = [];

    if (!empty($_GET['facility'])) {
        $facility_where[] = "f.datim_code = ?";
        $facility_params[] = $_GET['facility'];
    }

    if (!empty($summary_start)) {
        $facility_where[] = "DATE(sm.date_sent) >= ?";
        $facility_params[] = $summary_start;
    }
    if (!empty($summary_end)) {
        $facility_where[] = "DATE(sm.date_sent) <= ?";
        $facility_params[] = $summary_end;
    }

    if (!empty($facility_where)) {
        $facility_query .= " WHERE " . implode(' AND ', $facility_where);
    }

    $facility_query .= " GROUP BY f.id, f.facility_name, f.datim_code ORDER BY f.facility_name ASC";

    $facility_stmt = $db->prepare($facility_query);
    $facility_stmt->execute($facility_params);
    $facility_rows = $facility_stmt->fetchAll(PDO::FETCH_ASSOC);

    $with_activity = [];
    $without_activity = [];
    foreach ($facility_rows as $facility) {
        $facility_entry = [
            'id' => $facility['id'],
            'facility_name' => $facility['facility_name'],
            'datim_code' => $facility['datim_code'],
            'sent_count' => (int)($facility['sent_count'] ?? 0),
            'last_sent_at' => $facility['last_sent_at'] ?? null,
        ];

        if ((int)($facility['sent_count'] ?? 0) > 0) {
            $with_activity[] = $facility_entry;
        } else {
            $without_activity[] = $facility_entry;
        }
    }

    echo json_encode([
        'rows' => $rows,
        'facility_summary' => [
            'with_activity' => $with_activity,
            'without_activity' => $without_activity,
            'from' => $summary_start,
            'to' => $summary_end,
        ],
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
