<?php
/**
 * View Sent SMS Messages
 * Displays all outbound SMS sent via the API
 */

session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/db-functions.php';

// Handle logout
if (isset($_POST['logout'])) {
    $_SESSION = array();
    session_destroy();
    header("Location: login.php");
    exit();
}

// Get parameters
$page = $_GET['page'] ?? 1;
$per_page = $_GET['per_page'] ?? 50;
$gateway_filter = $_GET['gateway'] ?? '';
$status_filter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$page = max(1, intval($page));
$offset = ($page - 1) * $per_page;

// Build query
$where = ['1=1'];
$params = [];

if ($gateway_filter) {
    $where[] = 'gateway = ?';
    $params[] = $gateway_filter;
}

if ($status_filter) {
    if ($status_filter === 'success') {
        $where[] = 'http_code = 200 OR http_code = 201';
    } elseif ($status_filter === 'failed') {
        $where[] = '(http_code != 200 AND http_code != 201 AND http_code IS NOT NULL)';
    }
}

if ($search) {
    $where[] = '(phone_number LIKE ? OR sender_id LIKE ? OR message_text LIKE ?)';
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$where_clause = implode(' AND ', $where);

// Get total count
$count_query = "SELECT COUNT(*) as total FROM sms_send_log WHERE $where_clause";
$count_stmt = $db->prepare($count_query);
$count_stmt->execute($params);
$count_result = $count_stmt->fetch();
$total = $count_result['total'];
$total_pages = ceil($total / $per_page);

// Get messages
$query = "SELECT * FROM sms_send_log
          WHERE $where_clause
          ORDER BY created_at DESC
          LIMIT ? OFFSET ?";

$params[] = $per_page;
$params[] = $offset;

$stmt = $db->prepare($query);
$stmt->execute($params);
$messages = $stmt->fetchAll();

// Get gateway statistics
$stats_query = "SELECT
                gateway,
                COUNT(*) as total,
                SUM(CASE WHEN http_code = 200 OR http_code = 201 THEN 1 ELSE 0 END) as successful,
                SUM(CASE WHEN http_code != 200 AND http_code != 201 THEN 1 ELSE 0 END) as failed
                FROM sms_send_log
                GROUP BY gateway";
$stats_stmt = $db->query($stats_query);
$stats = $stats_stmt->fetchAll();

?>
<!DOCTYPE html>
<html>
<head>
    <title>Sent SMS Messages - SMS Report</title>
    <link rel="stylesheet" href="node_modules/bootstrap/dist/css/bootstrap.min.css">
    <style>
        body { padding: 20px; background-color: #f5f5f5; }
        .navbar-custom { background-color: #2c3e50; padding: 10px 20px; margin-bottom: 20px; border-radius: 4px; }
        .navbar-custom a, .navbar-custom button { margin-right: 10px; }
        .card { margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .card-header { background-color: #2c3e50; color: white; padding: 15px; }
        table { font-size: 13px; }
        .status-badge { display: inline-block; padding: 3px 8px; border-radius: 3px; font-size: 11px; font-weight: bold; }
        .status-success { background-color: #28a745; color: white; }
        .status-failed { background-color: #dc3545; color: white; }
        .status-pending { background-color: #ffc107; color: black; }
        .gateway-badge { display: inline-block; padding: 3px 8px; border-radius: 3px; font-size: 11px; font-weight: bold; }
        .gateway-smslive247 { background-color: #007bff; color: white; }
        .gateway-smartsms { background-color: #28a745; color: white; }
        .stats-row { display: flex; gap: 20px; margin-bottom: 20px; }
        .stat-card { flex: 1; background: white; padding: 15px; border-radius: 4px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .stat-number { font-size: 24px; font-weight: bold; color: #2c3e50; }
        .stat-label { font-size: 12px; color: #666; margin-top: 5px; }
        .search-box { margin-bottom: 20px; }
        .filter-section { margin-bottom: 20px; display: flex; gap: 10px; }
        .filter-section select, .filter-section input { height: 38px; }
        .pagination { margin-top: 20px; }
    </style>
</head>
<body>

<!-- Navigation -->
<div class="navbar-custom">
    <a href="index.php" class="btn btn-sm btn-primary">Home</a>
    <a href="send-sms-form.php" class="btn btn-sm btn-success">Send SMS</a>
    <a href="view-sent-sms.php" class="btn btn-sm btn-info active">Sent Messages</a>
    <a href="gateway-config.php" class="btn btn-sm btn-secondary">Gateway Config</a>
    <form method="post" style="display: inline;">
        <input type="submit" name="logout" value="Logout" class="btn btn-sm btn-danger">
    </form>
</div>

<div class="container-fluid">
    <h1>Sent SMS Messages</h1>

    <!-- Statistics -->
    <div class="stats-row">
        <div class="stat-card">
            <div class="stat-number"><?php echo number_format($total); ?></div>
            <div class="stat-label">Total Messages</div>
        </div>
        <?php foreach ($stats as $stat): ?>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stat['total']; ?></div>
                <div class="stat-label">
                    <?php echo ucfirst($stat['gateway']); ?>
                    <br>✓ <?php echo $stat['successful']; ?> | ✗ <?php echo $stat['failed']; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Filters -->
    <div class="card">
        <div class="card-header">
            <h5 style="margin: 0;">Filters & Search</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="form-inline">
                <div class="filter-section">
                    <select name="gateway" class="form-control" onchange="this.form.submit()">
                        <option value="">All Gateways</option>
                        <option value="smslive247" <?php echo $gateway_filter === 'smslive247' ? 'selected' : ''; ?>>SMS Live247</option>
                        <option value="smartsms" <?php echo $gateway_filter === 'smartsms' ? 'selected' : ''; ?>>SmartSMS Solutions</option>
                    </select>

                    <select name="status" class="form-control" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        <option value="success" <?php echo $status_filter === 'success' ? 'selected' : ''; ?>>✓ Successful</option>
                        <option value="failed" <?php echo $status_filter === 'failed' ? 'selected' : ''; ?>>✗ Failed</option>
                    </select>

                    <input type="text" name="search" class="form-control" placeholder="Search by phone, sender, or message..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="btn btn-primary">Search</button>
                    <a href="view-sent-sms.php" class="btn btn-secondary">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Messages Table -->
    <div class="card">
        <div class="card-header">
            <h5 style="margin: 0;">Messages (<?php echo $total; ?> total, Page <?php echo $page; ?> of <?php echo $total_pages; ?>)</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead class="thead-dark">
                    <tr>
                        <th>ID</th>
                        <th>Date/Time</th>
                        <th>Gateway</th>
                        <th>Phone Number</th>
                        <th>Sender</th>
                        <th>Message</th>
                        <th>Status</th>
                        <th>Duration</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($messages)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted">No messages found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($messages as $msg): ?>
                            <tr>
                                <td><?php echo $msg['id']; ?></td>
                                <td>
                                    <small><?php echo date('M d, Y H:i:s', strtotime($msg['created_at'])); ?></small>
                                </td>
                                <td>
                                    <span class="gateway-badge gateway-<?php echo $msg['gateway']; ?>">
                                        <?php echo ucfirst(str_replace('smartsms', 'SmartSMS', $msg['gateway'])); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($msg['phone_number']); ?></td>
                                <td><?php echo htmlspecialchars($msg['sender_id']); ?></td>
                                <td>
                                    <small><?php echo htmlspecialchars(substr($msg['message_text'], 0, 50)); ?><?php echo strlen($msg['message_text']) > 50 ? '...' : ''; ?></small>
                                </td>
                                <td>
                                    <?php
                                        if ($msg['http_code'] == 200 || $msg['http_code'] == 201) {
                                            $status_class = 'status-success';
                                            $status_text = '✓ Sent';
                                        } elseif ($msg['http_code']) {
                                            $status_class = 'status-failed';
                                            $status_text = '✗ Failed (' . $msg['http_code'] . ')';
                                        } else {
                                            $status_class = 'status-pending';
                                            $status_text = '⟳ Pending';
                                        }
                                    ?>
                                    <span class="status-badge <?php echo $status_class; ?>">
                                        <?php echo $status_text; ?>
                                    </span>
                                </td>
                                <td>
                                    <small><?php echo number_format($msg['duration_ms'], 2); ?> ms</small>
                                </td>
                                <td>
                                    <button class="btn btn-xs btn-info" data-toggle="modal" data-target="#messageModal<?php echo $msg['id']; ?>">
                                        Details
                                    </button>
                                </td>
                            </tr>

                            <!-- Modal for message details -->
                            <div class="modal fade" id="messageModal<?php echo $msg['id']; ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Message Details (ID: <?php echo $msg['id']; ?>)</h5>
                                            <button type="button" class="close" data-dismiss="modal">
                                                <span>&times;</span>
                                            </button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="row">
                                                <div class="col-md-6"><strong>Phone:</strong></div>
                                                <div class="col-md-6"><?php echo htmlspecialchars($msg['phone_number']); ?></div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-6"><strong>Sender:</strong></div>
                                                <div class="col-md-6"><?php echo htmlspecialchars($msg['sender_id']); ?></div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-6"><strong>Gateway:</strong></div>
                                                <div class="col-md-6"><?php echo htmlspecialchars($msg['gateway']); ?></div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-6"><strong>Status:</strong></div>
                                                <div class="col-md-6">HTTP <?php echo $msg['http_code']; ?></div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-6"><strong>Duration:</strong></div>
                                                <div class="col-md-6"><?php echo number_format($msg['duration_ms'], 2); ?> ms</div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-6"><strong>Sent:</strong></div>
                                                <div class="col-md-6"><?php echo date('M d, Y H:i:s', strtotime($msg['created_at'])); ?></div>
                                            </div>
                                            <hr>
                                            <div><strong>Message:</strong></div>
                                            <div style="background: #f5f5f5; padding: 10px; border-radius: 4px; margin-bottom: 10px;">
                                                <?php echo nl2br(htmlspecialchars($msg['message_text'])); ?>
                                            </div>
                                            <div><strong>API Response:</strong></div>
                                            <pre style="background: #f5f5f5; padding: 10px; border-radius: 4px; max-height: 200px; overflow-y: auto; font-size: 11px;"><?php
                                                $response = json_decode($msg['api_response'], true);
                                                echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                                            ?></pre>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="card-footer">
                <nav>
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=1&per_page=<?php echo $per_page; ?>&gateway=<?php echo urlencode($gateway_filter); ?>&status=<?php echo urlencode($status_filter); ?>&search=<?php echo urlencode($search); ?>">First</a>
                            </li>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?>&per_page=<?php echo $per_page; ?>&gateway=<?php echo urlencode($gateway_filter); ?>&status=<?php echo urlencode($status_filter); ?>&search=<?php echo urlencode($search); ?>">Previous</a>
                            </li>
                        <?php endif; ?>

                        <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&per_page=<?php echo $per_page; ?>&gateway=<?php echo urlencode($gateway_filter); ?>&status=<?php echo urlencode($status_filter); ?>&search=<?php echo urlencode($search); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?>&per_page=<?php echo $per_page; ?>&gateway=<?php echo urlencode($gateway_filter); ?>&status=<?php echo urlencode($status_filter); ?>&search=<?php echo urlencode($search); ?>">Next</a>
                            </li>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $total_pages; ?>&per_page=<?php echo $per_page; ?>&gateway=<?php echo urlencode($gateway_filter); ?>&status=<?php echo urlencode($status_filter); ?>&search=<?php echo urlencode($search); ?>">Last</a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
