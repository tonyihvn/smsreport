<?php
// Suppress all errors and warnings
error_reporting(0);
ini_set('display_errors', 0);

session_start();

// Check if the user is not logged in, redirect to login page
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

// Logout logic
if (isset($_POST['logout'])) {
    $_SESSION = array();
    session_destroy();
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/db-functions.php';

// Get SMS statistics
$total_sms = 0;
$sms_by_status = [];
$sms_by_source = [];

try {
    $stmt = $db->query('SELECT COUNT(*) as total FROM sms_messages');
    $total_sms = $stmt->fetch()['total'] ?? 0;

    $stmt = $db->query('SELECT status, COUNT(*) as count FROM sms_messages GROUP BY status');
    $sms_by_status = $stmt->fetchAll();

    $stmt = $db->query('SELECT source, COUNT(*) as count FROM sms_messages GROUP BY source');
    $sms_by_source = $stmt->fetchAll();
} catch (Exception $e) {
    // Handle error silently
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>SMS Management - SMS Report</title>
    <link rel="stylesheet" href="node_modules/bootstrap/dist/css/bootstrap.min.css">
    <style>
        body { padding: 20px; background-color: #f5f5f5; }
        .navbar-custom { background-color: #2c3e50; padding: 10px 20px; margin-bottom: 20px; border-radius: 4px; }
        .navbar-custom a, .navbar-custom button { margin-right: 10px; }
        .card { margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .card-header { background-color: #2c3e50; color: white; padding: 15px; }
        .stat-box { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 8px; margin-bottom: 15px; text-align: center; }
        .stat-box h3 { margin: 0; font-size: 14px; margin-bottom: 10px; }
        .stat-box .number { font-size: 28px; font-weight: bold; }
        .alert { margin-bottom: 20px; }
        .filter-section { background-color: white; padding: 15px; border-radius: 4px; margin-bottom: 20px; }
        .action-buttons { margin: 10px 0; }
        .btn-danger { margin-left: 5px; }
        input[type="checkbox"] { margin-right: 8px; }
        .status-badge { display: inline-block; padding: 4px 8px; border-radius: 3px; font-size: 12px; font-weight: bold; }
        .status-badge.delivered { background-color: #28a745; color: white; }
        .status-badge.failed { background-color: #dc3545; color: white; }
        .status-badge.pending { background-color: #ffc107; color: black; }
    </style>
</head>
<body>

<!-- Navigation -->
<div class="navbar-custom">
    <a href="index.php" class="btn btn-sm btn-primary">Home</a>
    <a href="management.php" class="btn btn-sm btn-info active">SMS Management</a>
    <a href="facilities-management.php" class="btn btn-sm btn-info">Facilities</a>
    <a href="gateway-config.php" class="btn btn-sm btn-secondary">Gateway Config</a>
    <form method="post" style="display: inline;">
        <input type="submit" name="logout" value="Logout" class="btn btn-sm btn-danger">
    </form>
</div>

<div class="container">
    <h1>SMS Messages Management</h1>

    <!-- Statistics -->
    <div class="row">
        <div class="col-md-3">
            <div class="stat-box">
                <h3>Total Messages</h3>
                <div class="number"><?php echo $total_sms; ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-box" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                <h3>By Status</h3>
                <div class="number"><?php echo count($sms_by_status); ?></div>
                <small><?php echo implode(', ', array_map(fn($s) => $s['status'] . ': ' . $s['count'], $sms_by_status)); ?></small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-box" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
                <h3>By Source</h3>
                <div class="number"><?php echo count($sms_by_source); ?></div>
                <small><?php echo implode(', ', array_map(fn($s) => $s['source'] . ': ' . $s['count'], $sms_by_source)); ?></small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-box" style="background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);">
                <h3>Actions</h3>
                <button class="btn btn-sm btn-warning" onclick="bulkSelectAll()">Select All</button>
                <button class="btn btn-sm btn-danger" onclick="bulkDeleteSelected()" style="margin-top: 5px;">Delete Selected</button>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="filter-section">
        <h4>Filters & Actions</h4>
        <div class="row">
            <div class="col-md-3">
                <label>Filter by Status:</label>
                <select id="status-filter" class="form-control" onchange="applyFilters()">
                    <option value="">All Status</option>
                    <option value="DELIVERED">Delivered</option>
                    <option value="FAILED">Failed</option>
                    <option value="PENDING">Pending</option>
                </select>
            </div>
            <div class="col-md-3">
                <label>Filter by Source:</label>
                <select id="source-filter" class="form-control" onchange="applyFilters()">
                    <option value="">All Sources</option>
                    <option value="smslive247">SMS Live247</option>
                    <option value="openmrs">OpenMRS</option>
                </select>
            </div>
            <div class="col-md-3">
                <label>Before Date (Delete):</label>
                <input type="date" id="date-filter" class="form-control">
            </div>
            <div class="col-md-3" style="padding-top: 31px;">
                <button class="btn btn-danger btn-block" onclick="deleteByFilters()">
                    Delete by Filters
                </button>
            </div>
        </div>
    </div>

    <!-- Messages Table -->
    <div class="card">
        <div class="card-header">
            SMS Messages
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover" style="margin-bottom: 0;">
                <thead class="table-dark">
                    <tr>
                        <th><input type="checkbox" id="select-all" onchange="toggleSelectAll(this)"></th>
                        <th>Message ID</th>
                        <th>Mobile Number</th>
                        <th>Status</th>
                        <th>Source</th>
                        <th>Submit Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="messages-table">
                    <tr>
                        <td colspan="7" class="text-center" style="padding: 20px;">
                            <div class="spinner-border" role="status">
                                <span class="sr-only">Loading...</span>
                            </div>
                            <p>Loading messages...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Pagination -->
    <nav aria-label="Page navigation">
        <ul class="pagination justify-content-center" id="pagination">
        </ul>
    </nav>
</div>

<script src="node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>

<script>
let currentPage = 1;
let selectedMessages = [];

function loadMessages(page = 1) {
    currentPage = page;
    const statusFilter = document.getElementById('status-filter').value;
    const sourceFilter = document.getElementById('source-filter').value;

    // Build query params
    let url = 'api/load-sms.php?page=' + page + '&per_page=20';
    if (statusFilter) url += '&status=' + encodeURIComponent(statusFilter);
    if (sourceFilter) url += '&source=' + encodeURIComponent(sourceFilter);

    fetch(url)
        .then(response => response.json())
        .then(data => {
            const tbody = document.getElementById('messages-table');
            tbody.innerHTML = '';

            if (data.data && data.data.length > 0) {
                data.data.forEach(msg => {
                    const statusClass = 'status-badge ' + (msg.status || 'pending').toLowerCase();
                    const row = '<tr>' +
                        '<td><input type="checkbox" class="message-checkbox" value="' + msg.message_id + '" onchange="updateSelection()"></td>' +
                        '<td>' + (msg.message_id || 'N/A') + '</td>' +
                        '<td>' + (msg.mobile_number || 'N/A') + '</td>' +
                        '<td><span class="' + statusClass + '">' + (msg.status || 'UNKNOWN') + '</span></td>' +
                        '<td>' + (msg.source || 'unknown') + '</td>' +
                        '<td>' + (msg.submit_date || 'N/A') + '</td>' +
                        '<td><button class="btn btn-sm btn-danger" onclick="deleteSingleMessage(\'' + msg.message_id + '\')">Delete</button></td>' +
                        '</tr>';
                    tbody.innerHTML += row;
                });
            } else {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center" style="padding: 20px;">No messages found</td></tr>';
            }

            // Update pagination
            updatePagination(data.pages || 1, page);
        })
        .catch(error => {
            console.error('Error loading messages:', error);
            document.getElementById('messages-table').innerHTML = '<tr><td colspan="7" class="text-center text-danger">Error loading messages</td></tr>';
        });
}

function updatePagination(totalPages, currentPage) {
    const pagination = document.getElementById('pagination');
    pagination.innerHTML = '';

    for (let i = 1; i <= Math.min(totalPages, 10); i++) {
        const li = document.createElement('li');
        li.className = 'page-item' + (i === currentPage ? ' active' : '');
        li.innerHTML = '<a class="page-link" href="#" onclick="loadMessages(' + i + '); return false;">' + i + '</a>';
        pagination.appendChild(li);
    }
}

function toggleSelectAll(checkbox) {
    const checkboxes = document.querySelectorAll('.message-checkbox');
    checkboxes.forEach(cb => cb.checked = checkbox.checked);
    updateSelection();
}

function bulkSelectAll() {
    document.getElementById('select-all').checked = true;
    toggleSelectAll(document.getElementById('select-all'));
}

function updateSelection() {
    selectedMessages = [];
    document.querySelectorAll('.message-checkbox:checked').forEach(cb => {
        selectedMessages.push(cb.value);
    });
}

function deleteSingleMessage(messageId) {
    if (confirm('Delete this message? This action cannot be undone.')) {
        bulkDelete([messageId]);
    }
}

function bulkDeleteSelected() {
    updateSelection();
    if (selectedMessages.length === 0) {
        alert('Please select at least one message to delete');
        return;
    }

    if (confirm('Delete ' + selectedMessages.length + ' message(s)? This action cannot be undone.')) {
        bulkDelete(selectedMessages);
    }
}

function deleteByFilters() {
    const status = document.getElementById('status-filter').value;
    const source = document.getElementById('source-filter').value;
    const beforeDate = document.getElementById('date-filter').value;

    if (!status && !source && !beforeDate) {
        alert('Please select at least one filter');
        return;
    }

    if (confirm('Delete all messages matching these filters? This action cannot be undone.')) {
        const filters = {};
        if (status) filters.status = status;
        if (source) filters.source = source;
        if (beforeDate) filters.before_date = beforeDate;

        fetch('api/sms-management.php?action=delete_sms_bulk', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ filters: filters })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert(data.message);
                loadMessages(1);
            } else {
                alert('Error: ' + (data.error || 'Unknown error'));
            }
        })
        .catch(error => alert('Error: ' + error.message));
    }
}

function bulkDelete(messageIds) {
    fetch('api/sms-management.php?action=delete_sms_bulk', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ message_ids: messageIds })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert(data.message);
            loadMessages(currentPage);
        } else {
            alert('Error: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(error => alert('Error: ' + error.message));
}

function applyFilters() {
    loadMessages(1);
}

// Load messages on page load
loadMessages(1);
</script>

</body>
</html>
