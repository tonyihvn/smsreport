<?php
/**
 * SMS Report - Simplified Dashboard
 * Display sent SMS messages from facilities
 */

session_start();

// Check authentication
if (!isset($_SESSION['user_id'])) {
    header('Location: login-simple.php');
    exit;
}

require_once 'config/database.php';

// Get summary statistics
$stats = [];
try {
    $stats['total_messages'] = $db->query("SELECT COUNT(*) FROM sent_messages")->fetchColumn();
    $stats['today_messages'] = $db->query("SELECT COUNT(*) FROM sent_messages WHERE DATE(date_sent) = CURDATE()")->fetchColumn();
    $stats['total_facilities'] = $db->query("SELECT COUNT(*) FROM facilities")->fetchColumn();
    $stats['delivered'] = $db->query("SELECT COUNT(*) FROM sent_messages WHERE delivery_status = 'delivered'")->fetchColumn();
    $stats['pending'] = $db->query("SELECT COUNT(*) FROM sent_messages WHERE delivery_status = 'pending'")->fetchColumn();
    $stats['failed'] = $db->query("SELECT COUNT(*) FROM sent_messages WHERE delivery_status = 'failed'")->fetchColumn();
} catch (Exception $e) {
    error_log("Error getting stats: " . $e->getMessage());
}

// Get recent messages
$messages = [];
try {
    $stmt = $db->query("
        SELECT 
            sm.id, sm.message_id_pk, sm.patient_id, sm.facility_datim_code,
            f.facility_name, sm.message_body, sm.phone_number, sm.date_sent, sm.delivery_status
        FROM sent_messages sm
        LEFT JOIN facilities f ON sm.facility_id = f.id
        ORDER BY sm.date_sent DESC
        LIMIT 50
    ");
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error getting messages: " . $e->getMessage());
}

$username = $_SESSION['username'] ?? 'User';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS Report Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .navbar {
            background-color: #2c3e50 !important;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .stat-card {
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-number {
            font-size: 2.5em;
            font-weight: bold;
            margin: 10px 0;
        }
        .stat-label {
            font-size: 0.9em;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .status-delivered {
            background-color: #d4edda;
            color: #155724;
        }
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        .status-failed {
            background-color: #f8d7da;
            color: #721c24;
        }
        .table-container {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            padding: 20px;
            margin-top: 30px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">📱 SMS Report</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <span class="nav-link">Hello, <strong><?php echo htmlspecialchars($username); ?></strong></span>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout-simple.php">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container-fluid mt-5">
        <!-- Statistics -->
        <div class="row mb-5">
            <div class="col-md-3">
                <div class="stat-card bg-white p-4">
                    <div class="stat-label">Total Messages</div>
                    <div class="stat-number text-primary"><?php echo number_format($stats['total_messages'] ?? 0); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card bg-white p-4">
                    <div class="stat-label">Today's Messages</div>
                    <div class="stat-number text-info"><?php echo number_format($stats['today_messages'] ?? 0); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card bg-white p-4">
                    <div class="stat-label">Delivered</div>
                    <div class="stat-number text-success"><?php echo number_format($stats['delivered'] ?? 0); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card bg-white p-4">
                    <div class="stat-label">Facilities</div>
                    <div class="stat-number text-warning"><?php echo number_format($stats['total_facilities'] ?? 0); ?></div>
                </div>
            </div>
        </div>

        <!-- Recent Messages Table -->
        <div class="table-container">
            <h3 class="mb-4">Recent Messages</h3>
            <?php if (!empty($messages)): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Date Sent</th>
                                <th>Facility</th>
                                <th>Phone Number</th>
                                <th>Patient</th>
                                <th>Message</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($messages as $msg): ?>
                                <tr>
                                    <td>
                                        <small><?php echo date('M d, Y H:i', strtotime($msg['date_sent'])); ?></small>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($msg['facility_name'] ?? $msg['facility_datim_code']); ?></strong>
                                    </td>
                                    <td><?php echo htmlspecialchars($msg['phone_number']); ?></td>
                                    <td><?php echo htmlspecialchars($msg['patient_id'] ?? '-'); ?></td>
                                    <td>
                                        <small><?php echo htmlspecialchars(substr($msg['message_body'], 0, 50)); ?>...</small>
                                    </td>
                                    <td>
                                        <span class="badge status-<?php echo htmlspecialchars($msg['delivery_status']); ?>">
                                            <?php echo ucfirst($msg['delivery_status']); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-info">No messages yet. Waiting for submissions from facilities...</div>
            <?php endif; ?>
        </div>

        <!-- API Documentation -->
        <div class="table-container">
            <h3 class="mb-4">API Integration</h3>
            <div class="alert alert-info mb-4">
                <strong>API Endpoint:</strong> <code>POST http://localhost:8000/api/receive-sms.php</code><br>
                <strong>Authorization:</strong> Include <code>X-API-Key</code> header with facility API key
            </div>
            <h6>Required Parameters:</h6>
            <pre><code>{
  "message_id_pk": "unique-message-id",
  "facility_datim_code": "your-datim-code",
  "message_body": "SMS message text",
  "date_sent": "2026-10-16 12:30:00",
  "phone_number": "+2347067973091",
  "pepfar_id": "optional",
  "patient_id": "optional",
  "gateway_id": "optional",
  "message_id": "optional",
  "delivery_status": "pending|sent|delivered|failed",
  "remarks": "optional"
}</code></pre>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
