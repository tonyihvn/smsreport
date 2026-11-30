<?php
// Suppress all errors and warnings
error_reporting(0);
ini_set('display_errors', 0);

session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

if (isset($_POST['logout'])) {
    $_SESSION = array();
    session_destroy();
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/db-functions.php';

// Get current month
$current_month = date('Y-m');
$month_param = $_GET['month'] ?? $current_month;

// Get all facilities
$all_facilities = getAllFacilities();

// Get facilities with SMS this month
$facilities_with_sms = [];
foreach ($all_facilities as $facility) {
    $stats = getFacilityMonthlyStats($facility['id'], $month_param);
    if ($stats && $stats['total_messages'] > 0) {
        $facility['stats'] = $stats;
        $facilities_with_sms[] = $facility;
    }
}

// Get facilities without SMS this month
$facilities_without_sms = getFacilitiesWithoutSmsThisMonth($month_param);

// Sort by name
usort($facilities_with_sms, function($a, $b) {
    return strcmp($a['facility_name'], $b['facility_name']);
});

usort($facilities_without_sms, function($a, $b) {
    return strcmp($a['facility_name'], $b['facility_name']);
});

?>
<!DOCTYPE html>
<html>
<head>
    <title>SMS Report - Facility Status</title>
    <link rel="stylesheet" href="node_modules/bootstrap/dist/css/bootstrap.min.css">
    <style>
        .table-container { margin: 20px 0; }
        .table-title { background-color: #2c3e50; color: white; padding: 15px; margin-top: 20px; margin-bottom: 10px; border-radius: 4px; }
        .status-success { background-color: #d4edda; }
        .status-pending { background-color: #fff3cd; }
        .navbar-custom { background-color: #2c3e50; padding: 10px 20px; margin-bottom: 20px; border-radius: 4px; }
        .navbar-custom a, .navbar-custom button { margin-right: 10px; }
    </style>
</head>
<body style="padding: 20px;">

<!-- Navigation Bar -->
<div class="navbar-custom">
    <a href="index.php" class="btn btn-sm btn-primary">Home</a>
    <a href="load-local.php" class="btn btn-sm btn-info">Analysis</a>
    <a href="defaulters.php" class="btn btn-sm btn-warning">Facility Status</a>
    <form method="post" style="display: inline;">
        <input type="submit" name="logout" value="Logout" class="btn btn-sm btn-danger">
    </form>
</div>

<h1 style="text-align: center">Facility Status Report</h1>

<div style="text-align: center; margin-bottom: 20px;">
    <strong>Month:</strong>
    <form method="get" style="display: inline;">
        <input type="month" name="month" value="<?php echo $month_param; ?>" onchange="this.form.submit();">
    </form>
</div>

<!-- Facilities WITH SMS this month -->
<div class="table-container">
    <div class="table-title">
        ✓ Facilities with SMS sent this month (<?php echo count($facilities_with_sms); ?> facilities)
    </div>

    <table class="table table-striped table-sm">
        <thead>
            <tr>
                <th>Facility Name</th>
                <th>DATIM Code</th>
                <th>Messages Sent</th>
                <th>Delivered</th>
                <th>Failed</th>
                <th>Total Cost</th>
                <th>Last Sent</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($facilities_with_sms)): ?>
            <tr>
                <td colspan="7" style="text-align: center; color: #999;">No facilities sent SMS this month</td>
            </tr>
            <?php else: ?>
                <?php foreach ($facilities_with_sms as $facility): ?>
                <tr class="status-success">
                    <td><?php echo htmlspecialchars($facility['facility_name']); ?></td>
                    <td><code><?php echo $facility['datim_code']; ?></code></td>
                    <td><?php echo $facility['stats']['total_messages'] ?? 0; ?></td>
                    <td><span class="badge badge-success"><?php echo $facility['stats']['delivered'] ?? 0; ?></span></td>
                    <td><span class="badge badge-danger"><?php echo $facility['stats']['failed'] ?? 0; ?></span></td>
                    <td><?php echo number_format($facility['stats']['total_cost'] ?? 0, 2); ?></td>
                    <td><?php echo $facility['stats']['last_sent'] ?? 'N/A'; ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Facilities WITHOUT SMS this month -->
<div class="table-container">
    <div class="table-title">
        ✗ Facilities without SMS this month (<?php echo count($facilities_without_sms); ?> facilities)
    </div>

    <table class="table table-striped table-sm">
        <thead>
            <tr>
                <th>Facility Name</th>
                <th>DATIM Code</th>
                <th>Region</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($facilities_without_sms)): ?>
            <tr>
                <td colspan="4" style="text-align: center; color: #999;">All facilities have sent SMS this month!</td>
            </tr>
            <?php else: ?>
                <?php foreach ($facilities_without_sms as $facility): ?>
                <tr class="status-pending">
                    <td><?php echo htmlspecialchars($facility['facility_name']); ?></td>
                    <td><code><?php echo $facility['datim_code']; ?></code></td>
                    <td><?php echo htmlspecialchars($facility['region'] ?? 'N/A'); ?></td>
                    <td><span class="badge badge-warning">No SMS</span></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Summary -->
<div style="background-color: #f0f0f0; padding: 20px; margin-top: 20px; border-radius: 4px; text-align: center;">
    <h4>Summary for <?php echo date('F Y', strtotime($month_param . '-01')); ?></h4>
    <p>
        Total Facilities: <strong><?php echo count($all_facilities); ?></strong> |
        With SMS: <strong style="color: green;"><?php echo count($facilities_with_sms); ?></strong> |
        Without SMS: <strong style="color: red;"><?php echo count($facilities_without_sms); ?></strong>
    </p>
</div>

<script src="node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
