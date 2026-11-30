<?php
/**
 * Get all facilities
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';

try {
    $stmt = $db->query("SELECT * FROM facilities ORDER BY facility_name LIMIT 500");
    $facilities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($facilities);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
