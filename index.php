<?php
// Suppress all errors and warnings
error_reporting(0);
ini_set('display_errors', 0);

session_start();

// Check if the user is not logged in, redirect to login page
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: login-simple.php");
    exit();
}

// Logout logic
if (isset($_POST['logout'])) {
    $_SESSION = array();
    session_destroy();
    header("Location: login-simple.php");
    exit();
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/db-functions.php';

// Get request parameters
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = min(500, (int)($_GET['per_page'] ?? 100));
$status_filter = $_GET['status'] ?? '';
$facility_filter = $_GET['facility'] ?? '';
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';
$search = $_GET['search'] ?? '';

// Build filters array
$filters = [];
if ($status_filter) $filters['status'] = $status_filter;
if ($facility_filter) $filters['facility_id'] = $facility_filter;
if ($start_date) $filters['start_date'] = $start_date . ' 00:00:00';
if ($end_date) $filters['end_date'] = $end_date . ' 23:59:59';
if ($search) $filters['search'] = $search;

// Get SMS data from database
$result = getSmsMessages($page, $per_page, $filters);
$messages = $result['data'] ?? [];
$total = $result['total'] ?? 0;
$total_pages = $result['pages'] ?? 0;

// Get facilities for dropdown
$facilities = getAllFacilities();

// Get latest sync info
$latest_sync = getLatestSyncLog();

?>
<!DOCTYPE html>
<html>
<head>
    <title>SMS Report - Realtime Reports</title>
    <link rel="stylesheet" type="text/css" href="vendor/datatables/datatables/media/css/jquery.dataTables.css">
    <script type="text/javascript" src="vendor/datatables/datatables/media/js/jquery.js"></script>
    <script type="text/javascript" src="vendor/datatables/datatables/media/js/jquery.dataTables.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.2.2/js/dataTables.buttons.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.2.2/js/buttons.html5.min.js"></script>
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.2.2/css/buttons.dataTables.min.css">
    <link rel="stylesheet" href="node_modules/bootstrap/dist/css/bootstrap.min.css">

    <style>
        .filters-section { background-color: #f9f9f9; padding: 15px; margin-bottom: 20px; border-radius: 4px; }
        .filter-group { display: inline-block; margin-right: 15px; margin-bottom: 10px; }
        .filter-group label { display: block; font-weight: bold; margin-bottom: 5px; }
        .filter-group input,
        .filter-group select { padding: 5px; border-radius: 3px; border: 1px solid #ddd; }
        .sync-status { background-color: #e8f5e9; padding: 10px; margin-bottom: 15px; border-left: 4px solid #4caf50; border-radius: 3px; }
        .sync-status.error { background-color: #ffebee; border-left-color: #f44336; }
        #sync-button { margin-left: 10px; }
        .navbar-custom { background-color: #2c3e50; padding: 10px 20px; margin-bottom: 20px; border-radius: 4px; }
        .navbar-custom a, .navbar-custom button { margin-right: 10px; }
        #loading-overlay {
            display: none;
            position: fixed;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            background-color: rgba(0, 0, 0, 0.5);
            color: white;
            text-align: center;
            font-size: 20px;
            padding-top: 20%;
            z-index: 9999;
        }
    </style>
</head>
<body style="padding: 20px;">

<div id="loading-overlay">
    <div>
        <div class="spinner-border" role="status">
            <span class="sr-only">Loading...</span>
        </div>
        <p>Please wait while loading data...</p>
    </div>
</div>

<!-- Navigation Bar -->
<div class="navbar-custom">
    <a href="index.php" class="btn btn-sm btn-primary">Home</a>
    <a href="load-local.php" class="btn btn-sm btn-info">Analysis</a>
    <a href="defaulters.php" class="btn btn-sm btn-warning">Facility Status</a>
    <a href="management.php" class="btn btn-sm btn-secondary">SMS Management</a>
    <a href="facilities-management.php" class="btn btn-sm btn-secondary">Facilities</a>
    <a href="gateway-config.php" class="btn btn-sm btn-secondary">Gateway Config</a>
    <button class="btn btn-sm btn-success" onclick="pullGatewayReport()">📊 Gateway Report</button>
    <button class="btn btn-sm btn-success" onclick="pullFacilityReport()">📋 Facility Report</button>
    <form method="post" style="display: inline;">
        <input type="submit" name="logout" value="Logout" class="btn btn-sm btn-danger">
    </form>
</div>

<h1 style="text-align: center">SMS Reminder Module - Realtime Reports (Database)</h1>

<!-- Sync Status -->
<div class="sync-status">
    <strong>Last Sync:</strong>
    <?php if ($latest_sync): ?>
        <?php echo $latest_sync['sync_date'] ?? 'Unknown'; ?>
        (<?php echo $latest_sync['records_fetched'] ?? 0; ?> records)
        <button id="sync-button" class="btn btn-sm btn-success" onclick="startSync()">Sync Now</button>
    <?php else: ?>
        <span class="error">No sync data. <button class="btn btn-sm btn-success" onclick="startSync()">Run First Sync</button></span>
    <?php endif; ?>
</div>

<!-- Filters Section -->
<div class="filters-section">
    <form method="get" id="filter-form">
        <div class="filter-group">
            <label>Search</label>
            <input type="text" name="search" placeholder="Phone, message, sender..." value="<?php echo htmlspecialchars($search); ?>" style="width: 200px;">
        </div>

        <div class="filter-group">
            <label>Facility</label>
            <select name="facility" style="width: 250px;">
                <option value="">All Facilities</option>
                <?php foreach ($facilities as $facility): ?>
                    <option value="<?php echo $facility['id']; ?>" <?php echo $facility_filter == $facility['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($facility['facility_name']); ?> (<?php echo $facility['datim_code']; ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-group">
            <label>Status</label>
            <select name="status" style="width: 150px;">
                <option value="">All</option>
                <option value="DELIVERED" <?php echo $status_filter === 'DELIVERED' ? 'selected' : ''; ?>>Delivered</option>
                <option value="PENDING" <?php echo $status_filter === 'PENDING' ? 'selected' : ''; ?>>Pending</option>
                <option value="FAILED" <?php echo $status_filter === 'FAILED' ? 'selected' : ''; ?>>Failed</option>
            </select>
        </div>

        <div class="filter-group">
            <label>Start Date</label>
            <input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
        </div>

        <div class="filter-group">
            <label>End Date</label>
            <input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
        </div>

        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
        <a href="index.php" class="btn btn-sm btn-secondary">Reset</a>
    </form>
</div>

<p style="text-align: center">
    <strong>Showing page <?php echo $page; ?> of <?php echo $total_pages; ?></strong>
    (<?php echo $total; ?> total records)
</p>

<!-- Export Buttons -->
<div style="margin-bottom: 15px;">
    <button onclick="exportData('csv')" class="btn btn-sm btn-success">↓ CSV</button>
    <button onclick="exportData('excel')" class="btn btn-sm btn-success">↓ Excel</button>
    <button onclick="exportData('pdf')" class="btn btn-sm btn-success">↓ PDF</button>
    <button onclick="window.print()" class="btn btn-sm btn-info">🖨 Print</button>
</div>

<!-- Data Table -->
<table id="datatable" class="display" style="width: 100%">
    <thead>
        <tr>
            <th>Facility Name</th>
            <th>DATIM Code</th>
            <th>Sender ID</th>
            <th>Message Text</th>
            <th>Mobile Number</th>
            <th>Submit Date</th>
            <th>Charged</th>
            <th>Status</th>
            <th>Cost</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($messages as $msg): ?>
        <tr>
            <td><?php echo htmlspecialchars($msg['facility_name'] ?? 'Unknown'); ?></td>
            <td><?php echo htmlspecialchars($msg['facility_datim_code'] ?? ''); ?></td>
            <td><?php echo htmlspecialchars($msg['sender_id'] ?? ''); ?></td>
            <td style="max-width: 200px; word-wrap: break-word;">
                <?php echo htmlspecialchars(mb_strimwidth($msg['message_text'] ?? '', 0, 100, '...')); ?>
            </td>
            <td><?php echo htmlspecialchars($msg['mobile_number'] ?? ''); ?></td>
            <td><?php echo $msg['submit_date'] ?? ''; ?></td>
            <td><?php echo $msg['charged'] ? 'Yes' : 'No'; ?></td>
            <td>
                <span class="badge badge-<?php
                    switch ($msg['status']) {
                        case 'DELIVERED': echo 'success'; break;
                        case 'FAILED': echo 'danger'; break;
                        case 'PENDING': echo 'warning'; break;
                        default: echo 'secondary';
                    }
                ?>">
                    <?php echo htmlspecialchars($msg['status'] ?? 'Unknown'); ?>
                </span>
            </td>
            <td><?php echo number_format($msg['cost'] ?? 0, 2); ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<!-- Pagination -->
<div style="margin-top: 20px; text-align: center;">
    <?php if ($page > 1): ?>
        <a href="index.php?page=<?php echo $page - 1; ?><?php echo $status_filter ? '&status=' . urlencode($status_filter) : ''; ?><?php echo $facility_filter ? '&facility=' . urlencode($facility_filter) : ''; ?>"
           class="btn btn-primary">← Previous</a>
    <?php endif; ?>

    <span style="margin: 0 10px;"><strong><?php echo $page; ?> / <?php echo $total_pages; ?></strong></span>

    <?php if ($page < $total_pages): ?>
        <a href="index.php?page=<?php echo $page + 1; ?><?php echo $status_filter ? '&status=' . urlencode($status_filter) : ''; ?><?php echo $facility_filter ? '&facility=' . urlencode($facility_filter) : ''; ?>"
           class="btn btn-info">Next →</a>
    <?php endif; ?>
</div>

<script src="node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>

<script>
function startSync() {
    if (confirm('Start SMS sync? This may take a few minutes.')) {
        $('#loading-overlay').show();

        $.post('api/manual-sync.php', { action: 'start' }, function(response) {
            console.log('Sync started:', response);
            $('#loading-overlay').hide();

            // Check status every 2 seconds
            let checkCount = 0;
            let statusCheck = setInterval(function() {
                $.get('api/manual-sync.php?action=status', function(status) {
                    if (status.status === 'idle' || checkCount > 120) {
                        clearInterval(statusCheck);
                        alert('Sync completed. Refreshing page...');
                        location.reload();
                    }
                    checkCount++;
                });
            }, 2000);
        }).fail(function(error) {
            $('#loading-overlay').hide();
            alert('Error starting sync: ' + error.responseJSON?.error || 'Unknown error');
        });
    }
}

function exportData(format) {
    let url = 'includes/export-handler.php?format=' + format;

    // Add current filters
    let params = new URLSearchParams();
    params.append('format', format);
    params.append('page', <?php echo $page; ?>);
    params.append('per_page', <?php echo $per_page; ?>);

    <?php if ($status_filter): ?>
    params.append('status', '<?php echo $status_filter; ?>');
    <?php endif; ?>

    <?php if ($facility_filter): ?>
    params.append('facility_id', '<?php echo $facility_filter; ?>');
    <?php endif; ?>

    <?php if ($start_date): ?>
    params.append('start_date', '<?php echo $start_date; ?>');
    <?php endif; ?>

    <?php if ($end_date): ?>
    params.append('end_date', '<?php echo $end_date; ?>');
    <?php endif; ?>

    window.location.href = 'includes/export-handler.php?' + params.toString();
}

function pullGatewayReport() {
    if (confirm('Pull latest gateway report? This may take a few minutes.')) {
        alert('Pulling gateway report... This will fetch data from your configured SMS gateway.');

        // Trigger manual sync
        $.post('api/manual-sync.php', { action: 'start' }, function(response) {
            alert('Gateway report fetch started. Check the sync status on the page.');
            location.reload();
        }).fail(function(error) {
            alert('Error pulling gateway report: ' + (error.responseJSON?.error || 'Unknown error'));
        });
    }
}

function pullFacilityReport() {
    if (confirm('Generate facility SMS report? This will consolidate data from all sources.')) {
        alert('Generating facility report...');

        // Trigger consolidation
        $.post('api/consolidate-sms-data.php', {}, function(response) {
            alert('Facility report generated. Data consolidated from all SMS sources.');
            location.reload();
        }).fail(function(error) {
            alert('Error generating facility report: ' + (error.responseText || 'Unknown error'));
        });
    }
}

$(document).ready(function() {
    // Initialize DataTable
    $('#datatable').DataTable({
        paging: false,
        searching: false,
        ordering: true,
        info: false,
        buttons: ['copy', 'excel', 'pdf', 'print']
    });
});
</script>

</body>
</html>
