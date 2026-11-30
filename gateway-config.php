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

// Handle form submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_gateway'])) {
    $gateway = trim((string)($_POST['gateway'] ?? 'smslive247'));
    $gateway_url = $_POST['gateway_url'] ?? '';
    $gateway_auth = $_POST['gateway_auth'] ?? '';
    $sync_interval = $_POST['sync_interval'] ?? 60;
    $enable_auto_sync = isset($_POST['enable_auto_sync']) ? 1 : 0;
    $data_fetch_period = $_POST['data_fetch_period'] ?? '7';
    $data_fetch_start_date = $_POST['data_fetch_start_date'] ?? date('Y-m-d', strtotime('-7 days'));

    try {
        setSetting('current_gateway', $gateway);
        setSetting('gateway_url_' . $gateway, $gateway_url);
        setSetting('gateway_auth_' . $gateway, $gateway_auth);
        setSetting('gateway_enabled_' . $gateway, $enable_auto_sync);
        setSetting('sync_interval_minutes', $sync_interval);
        setSetting('enable_auto_sync', $enable_auto_sync);
        setSetting('data_fetch_period_days', $data_fetch_period);
        setSetting('data_fetch_start_date', $data_fetch_start_date);

        $configured_gateways = getConfiguredGatewayIds();
        if (!in_array($gateway, $configured_gateways, true)) {
            $configured_gateways[] = $gateway;
            setSetting('configured_gateways', json_encode($configured_gateways));
        }

        $message = 'Gateway configuration updated successfully';
        $message_type = 'success';
    } catch (Exception $e) {
        $message = 'Error updating configuration: ' . $e->getMessage();
        $message_type = 'danger';
    }
}

// Get current settings
$configured_gateways = getConfiguredGatewayIds();
$current_gateway = trim((string)getSetting('current_gateway', $configured_gateways[0] ?? 'smslive247'));
if ($current_gateway === '' || !in_array($current_gateway, $configured_gateways, true)) {
    $current_gateway = $configured_gateways[0] ?? 'smslive247';
    setSetting('current_gateway', $current_gateway);
}
$gateway_url = getSetting('gateway_url_' . $current_gateway, '');
$gateway_auth = getSetting('gateway_auth_' . $current_gateway, '');
$sync_interval = (int)getSetting('sync_interval_minutes', 60);
$enable_auto_sync = (int)getSetting('enable_auto_sync', 1);
$last_sync = getSetting('last_sync_date', 'Never');
$data_fetch_period = getSetting('data_fetch_period_days', '7');
$data_fetch_start_date = getSetting('data_fetch_start_date', date('Y-m-d', strtotime('-7 days')));

?>
<!DOCTYPE html>
<html>
<head>
    <title>Gateway Configuration - SMS Report</title>
    <link rel="stylesheet" href="node_modules/bootstrap/dist/css/bootstrap.min.css">
    <style>
        body { padding: 20px; background-color: #f5f5f5; }
        .navbar-custom { background-color: #2c3e50; padding: 10px 20px; margin-bottom: 20px; border-radius: 4px; }
        .navbar-custom a, .navbar-custom button { margin-right: 10px; }
        .card { margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .card-header { background-color: #2c3e50; color: white; padding: 15px; }
        .status-badge { display: inline-block; padding: 5px 10px; border-radius: 3px; font-weight: bold; }
        .status-badge.success { background-color: #28a745; color: white; }
        .status-badge.danger { background-color: #dc3545; color: white; }
        .status-badge.warning { background-color: #ffc107; color: black; }
        .form-section { margin-bottom: 30px; }
        .alert { margin-bottom: 20px; }
        #connection-status { margin-top: 20px; }
        .spinner { display: none; }
        .spinner.show { display: inline-block; }
    </style>
</head>
<body>

<!-- Navigation -->
<div class="navbar-custom">
    <a href="index.php" class="btn btn-sm btn-primary">Home</a>
    <a href="management.php" class="btn btn-sm btn-info">SMS Management</a>
    <a href="facilities-management.php" class="btn btn-sm btn-info">Facilities</a>
    <a href="gateway-config.php" class="btn btn-sm btn-secondary active">Gateway Config</a>
    <form method="post" style="display: inline;">
        <input type="submit" name="logout" value="Logout" class="btn btn-sm btn-danger">
    </form>
</div>

<div class="container">
    <h1>Gateway Settings & Delivery Sync</h1>
    <p class="text-muted mb-4">Manage the gateways used to send SMS and fetch delivery reports for every message whose status is still <strong>sent</strong>.</p>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="close" data-dismiss="alert">
                <span>&times;</span>
            </button>
        </div>
    <?php endif; ?>

    <div class="row">
        <div class="col-md-6">
            <!-- Gateway Status -->
            <div class="card">
                <div class="card-header">
                    Gateway Status
                </div>
                <div class="card-body">
                    <div style="margin-bottom: 15px;">
                        <strong>Active Gateway:</strong>
                        <span class="status-badge success"><?php echo htmlspecialchars($current_gateway); ?></span>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <strong>Current sync behavior:</strong>
                        <br> Any message saved as <strong>sent</strong> will be checked against the configured gateway and updated to the gateway-reported status.
                    </div>

                    <div style="margin-bottom: 15px;">
                        <strong>Last Sync:</strong>
                        <br> <?php echo htmlspecialchars($last_sync); ?>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <strong>Sync Interval:</strong>
                        <br> Every <?php echo htmlspecialchars($sync_interval); ?> minutes
                    </div>

                    <div style="margin-bottom: 15px;">
                        <strong>Auto-Sync Enabled:</strong>
                        <span class="status-badge <?php echo $enable_auto_sync ? 'success' : 'warning'; ?>">
                            <?php echo $enable_auto_sync ? 'YES' : 'NO'; ?>
                        </span>
                    </div>

                    <button type="button" class="btn btn-primary btn-sm" onclick="testConnection()">
                        Test Connection
                    </button>
                    <button type="button" class="btn btn-warning btn-sm ml-2" onclick="syncPendingReports()">
                        Sync Sent Message Reports
                    </button>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    Configured Gateways
                </div>
                <div class="card-body">
                    <?php if (!empty($configured_gateways)): ?>
                        <ul class="list-group">
                            <?php foreach ($configured_gateways as $gateway_name): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <span><?php echo htmlspecialchars($gateway_name); ?></span>
                                    <span class="badge badge-<?php echo $gateway_name === $current_gateway ? 'success' : 'secondary'; ?>">
                                        <?php echo $gateway_name === $current_gateway ? 'Active' : 'Saved'; ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="mb-0 text-muted">No gateways configured yet.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Connection Test Result -->
            <div id="connection-status" style="display: none;">
                <div class="card">
                    <div class="card-header">
                        Connection Test Result
                    </div>
                    <div class="card-body">
                        <div id="status-content"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <!-- Gateway Configuration Form -->
            <div class="card">
                <div class="card-header">
                    Configure Gateway
                </div>
                <div class="card-body">
                    <form method="POST" id="gateway-form">
                        <div class="alert alert-info small mb-3">
                            Configure one or more gateways here. When a message is marked <strong>sent</strong>, this page can sync its delivery report back into the database.
                        </div>

                        <div class="form-group">
                            <label>Select / Edit Gateway:</label>
                            <select name="gateway" id="gateway-select" class="form-control" onchange="updateGatewayInfo()">
                                <option value="smslive247" <?php echo $current_gateway === 'smslive247' ? 'selected' : ''; ?>>
                                    SMS Live247
                                </option>
                                <option value="smartsms" <?php echo $current_gateway === 'smartsms' ? 'selected' : ''; ?>>
                                    SmartSMS Solutions
                                </option>
                                <option value="openmrs" <?php echo $current_gateway === 'openmrs' ? 'selected' : ''; ?>>
                                    OpenMRS
                                </option>
                                <option value="other" <?php echo $current_gateway === 'other' ? 'selected' : ''; ?>>
                                    Other Gateway
                                </option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Gateway API URL:</label>
                            <input type="text" name="gateway_url" class="form-control"
                                   value="<?php echo htmlspecialchars($gateway_url); ?>"
                                   placeholder="https://api.example.com/v5">
                            <small class="form-text text-muted">
                                e.g., https://api.smslive247.com/api/v5
                            </small>
                        </div>

                        <div class="form-group">
                            <label>Gateway Authentication Token/Key:</label>
                            <input type="password" name="gateway_auth" class="form-control"
                                   id="gateway_auth" value="<?php echo htmlspecialchars($gateway_auth); ?>"
                                   placeholder="Enter your authentication token">
                            <div style="margin-top: 10px;">
                                <input type="checkbox" id="show-auth" onchange="toggleShowAuth()">
                                <label for="show-auth">Show token</label>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Sync Interval (minutes):</label>
                            <input type="number" name="sync_interval" class="form-control"
                                   value="<?php echo htmlspecialchars($sync_interval); ?>"
                                   min="5" max="1440">
                            <small class="form-text text-muted">
                                How often to automatically sync (5-1440 minutes)
                            </small>
                        </div>

                        <div class="form-group">
                            <label>Data Fetch Period (days):</label>
                            <select name="data_fetch_period" class="form-control" onchange="toggleCustomDateRange()">
                                <option value="1" <?php echo $data_fetch_period === '1' ? 'selected' : ''; ?>>Last 1 day</option>
                                <option value="3" <?php echo $data_fetch_period === '3' ? 'selected' : ''; ?>>Last 3 days</option>
                                <option value="7" <?php echo $data_fetch_period === '7' ? 'selected' : ''; ?>>Last 7 days</option>
                                <option value="14" <?php echo $data_fetch_period === '14' ? 'selected' : ''; ?>>Last 14 days</option>
                                <option value="30" <?php echo $data_fetch_period === '30' ? 'selected' : ''; ?>>Last 30 days</option>
                                <option value="90" <?php echo $data_fetch_period === '90' ? 'selected' : ''; ?>>Last 90 days</option>
                                <option value="custom" <?php echo $data_fetch_period === 'custom' ? 'selected' : ''; ?>>Custom range</option>
                            </select>
                            <small class="form-text text-muted">
                                Period to pull SMS data from the gateway
                            </small>
                        </div>

                        <div class="form-group" id="custom-date-range" style="display: none;">
                            <label>Start Date (Custom):</label>
                            <input type="date" name="data_fetch_start_date" class="form-control"
                                   value="<?php echo htmlspecialchars($data_fetch_start_date); ?>">
                            <small class="form-text text-muted">
                                Fetch data from this date onwards
                            </small>
                        </div>

                        <div class="form-group">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="enable-auto-sync"
                                       name="enable_auto_sync" <?php echo $enable_auto_sync ? 'checked' : ''; ?>>
                                <label class="custom-control-label" for="enable-auto-sync">
                                    Enable Automatic Sync
                                </label>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mt-4">
                            <button type="submit" name="save_gateway" class="btn btn-primary">
                                Save Gateway Settings
                            </button>
                            <button type="button" class="btn btn-warning" onclick="syncPendingReports()">
                                Sync All Sent Messages Now
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Gateway Documentation -->
    <div class="card" style="margin-top: 30px;">
        <div class="card-header">
            Gateway Information
        </div>
        <div class="card-body">
            <h5>SMS Live247</h5>
            <ul>
                <li><strong>API Base URL:</strong> https://api.smslive247.com/api/v5</li>
                <li><strong>Auth Type:</strong> Raw API Token (UUID format)</li>
                <li><strong>Endpoint:</strong> /sms (for sending messages)</li>
                <li><strong>Example Token:</strong> DEEC3963-1FCF-4632-BC9E-58B4A7785F9F</li>
            </ul>

            <h5 style="margin-top: 20px;">SmartSMS Solutions</h5>
            <ul>
                <li><strong>API Base URL:</strong> https://api.smartsmssolutions.com/v1 (or your endpoint)</li>
                <li><strong>Auth Type:</strong> API Key</li>
                <li><strong>Endpoint:</strong> /sms/send</li>
                <li><strong>Authentication Header:</strong> X-API-Key or Authorization</li>
                <li><strong>Note:</strong> Contact SmartSMS Solutions for your API endpoint and key</li>
            </ul>

            <h5 style="margin-top: 20px;">OpenMRS</h5>
            <ul>
                <li><strong>API Base URL:</strong> Your OpenMRS instance URL</li>
                <li><strong>Auth Type:</strong> Basic Auth</li>
                <li><strong>Endpoint:</strong> /api/openmrs-sms-submission.php (external)</li>
            </ul>
        </div>
    </div>
</div>

<script src="node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>

<script>
function updateGatewayInfo() {
    const gateway = document.getElementById('gateway-select').value;
    const examples = {
        'smslive247': {
            url: 'https://api.smslive247.com/api/v5',
            auth: 'Your SMS Live247 Bearer Token'
        },
        'smartsms': {
            url: 'https://api.smartsmssolutions.com/v1',
            auth: 'Your SmartSMS API Key'
        },
        'openmrs': {
            url: 'http://your-openmrs-instance/api',
            auth: 'Your OpenMRS API Token'
        },
        'other': {
            url: 'https://api.example.com/v5',
            auth: 'Your API Key'
        }
    };

    const info = examples[gateway] || examples['other'];
    document.querySelector('input[name="gateway_url"]').placeholder = info.url;
    document.querySelector('input[name="gateway_auth"]').placeholder = info.auth;
}

function toggleCustomDateRange() {
    const period = document.querySelector('select[name="data_fetch_period"]').value;
    const customRange = document.getElementById('custom-date-range');
    if (period === 'custom') {
        customRange.style.display = 'block';
    } else {
        customRange.style.display = 'none';
    }
}

function testConnection() {
    const gateway = document.getElementById('gateway-select').value;
    const api_url = document.querySelector('input[name="gateway_url"]').value;
    const api_key = document.querySelector('input[name="gateway_auth"]').value;

    if (!api_url || !api_key) {
        alert('Please enter API URL and authentication key');
        return;
    }

    const statusDiv = document.getElementById('connection-status');
    const contentDiv = document.getElementById('status-content');
    statusDiv.style.display = 'block';
    contentDiv.innerHTML = '<div class="spinner-border" role="status"><span class="sr-only">Testing...</span></div> Testing connection...';

    fetch('api/sms-management.php?action=test_gateway_connection', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: 'gateway=' + encodeURIComponent(gateway) + '&api_url=' + encodeURIComponent(api_url) + '&api_key=' + encodeURIComponent(api_key)
    })
    .then(response => response.json())
    .then(data => {
        let html = '';
        if (data.success) {
            if (data.connected) {
                html = '<div class="alert alert-success"><strong>✓ Connected Successfully!</strong><br>' +
                       'Response time: ' + (data.response_time || 'N/A') + '<br>' +
                       'HTTP Code: ' + (data.http_code || 200) + '</div>';
            } else {
                html = '<div class="alert alert-warning"><strong>⚠ Connection Issue</strong><br>' +
                       data.message + '<br>' +
                       'Response time: ' + (data.response_time || 'N/A') + '</div>';
            }
        } else {
            html = '<div class="alert alert-danger"><strong>✗ Connection Failed</strong><br>' +
                   (data.error || data.message || 'Unknown error') + '</div>';
        }
        contentDiv.innerHTML = html;
    })
    .catch(error => {
        contentDiv.innerHTML = '<div class="alert alert-danger"><strong>✗ Error:</strong> ' + error.message + '<br>' +
                               'This may be a network issue or CORS error. Check your API URL and ensure it\'s accessible.</div>';
    });
}

function syncPendingReports() {
    const gateway = document.getElementById('gateway-select').value;
    const statusDiv = document.getElementById('connection-status');
    const contentDiv = document.getElementById('status-content');
    statusDiv.style.display = 'block';
    contentDiv.innerHTML = '<div class="spinner-border" role="status"><span class="sr-only">Syncing...</span></div> Syncing sent message delivery reports...';

    fetch('api/sms-management.php?action=sync_pending_reports', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: 'gateway=' + encodeURIComponent(gateway)
    })
    .then(response => response.json())
    .then(data => {
        const result = data && data.data ? data.data : data;
        let html = '<div class="alert alert-info">';
        if (result && result.updated !== undefined) {
            html += '<strong>✓ Sync complete</strong><br>' +
                    'Processed: ' + (result.total || 0) + '<br>' +
                    'Updated: ' + (result.updated || 0);
            if (result.errors && result.errors.length) {
                html += '<br><strong>Errors:</strong><br>' + result.errors.slice(0, 5).join('<br>');
            }
        } else {
            html += '<strong>✓ Sync requested</strong><br>' + (data.message || 'The background sync has been triggered.');
        }
        html += '</div>';
        contentDiv.innerHTML = html;
    })
    .catch(error => {
        contentDiv.innerHTML = '<div class="alert alert-danger"><strong>✗ Sync error:</strong> ' + error.message + '</div>';
    });
}

function toggleShowAuth() {
    const authField = document.getElementById('gateway_auth');
    const showCheckbox = document.getElementById('show-auth');
    authField.type = showCheckbox.checked ? 'text' : 'password';
}

// Update gateway info on page load
updateGatewayInfo();
toggleCustomDateRange();
</script>

</body>
</html>
