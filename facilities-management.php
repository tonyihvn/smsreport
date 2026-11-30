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

// Get all facilities with SMS count
$facilities = [];
try {
    $stmt = $db->prepare('SELECT
        f.*,
        COUNT(sm.id) as sms_count,
        COUNT(pr.id) as patient_count
        FROM facilities f
        LEFT JOIN sms_messages sm ON f.id = sm.facility_id
        LEFT JOIN patient_retention pr ON f.id = pr.facility_id
        GROUP BY f.id
        ORDER BY f.facility_name
        LIMIT 1000');
    $stmt->execute();
    $facilities = $stmt->fetchAll();
} catch (Exception $e) {
    // Handle error silently
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Facilities Management - SMS Report</title>
    <link rel="stylesheet" href="node_modules/bootstrap/dist/css/bootstrap.min.css">
    <style>
        body { padding: 20px; background-color: #f5f5f5; }
        .navbar-custom { background-color: #2c3e50; padding: 10px 20px; margin-bottom: 20px; border-radius: 4px; }
        .navbar-custom a, .navbar-custom button { margin-right: 10px; }
        .card { margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .card-header { background-color: #2c3e50; color: white; padding: 15px; }
        .table-responsive { max-height: 600px; overflow-y: auto; }
        .modal { display: none; }
        .modal.show { display: block; }
        .modal-backdrop { display: none; }
        .modal-backdrop.show { display: block; }
        .edit-form { display: none; }
        .edit-form.show { display: block; }
    </style>
</head>
<body>

<!-- Navigation -->
<div class="navbar-custom">
    <a href="index.php" class="btn btn-sm btn-primary">Home</a>
    <a href="management.php" class="btn btn-sm btn-info">SMS Management</a>
    <a href="facilities-management.php" class="btn btn-sm btn-info active">Facilities</a>
    <a href="gateway-config.php" class="btn btn-sm btn-secondary">Gateway Config</a>
    <form method="post" style="display: inline;">
        <input type="submit" name="logout" value="Logout" class="btn btn-sm btn-danger">
    </form>
</div>

<div class="container">
    <h1>Facilities Management</h1>

    <div class="card">
        <div class="card-header">
            Facilities (<?php echo count($facilities); ?>)
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover" style="margin-bottom: 0;">
                <thead class="table-dark">
                    <tr>
                        <th>DATIM Code</th>
                        <th>Facility Name</th>
                        <th>Region</th>
                        <th>District</th>
                        <th>SMS Count</th>
                        <th>Patients Tracked</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($facilities)): ?>
                        <tr>
                            <td colspan="7" class="text-center" style="padding: 20px;">No facilities found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($facilities as $facility): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($facility['datim_code']); ?></strong></td>
                                <td><?php echo htmlspecialchars($facility['facility_name']); ?></td>
                                <td><?php echo htmlspecialchars($facility['region'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($facility['district'] ?? 'N/A'); ?></td>
                                <td><span class="badge badge-info"><?php echo $facility['sms_count']; ?></span></td>
                                <td><span class="badge badge-success"><?php echo $facility['patient_count']; ?></span></td>
                                <td>
                                    <button class="btn btn-sm btn-primary" onclick="editFacility(<?php echo $facility['id']; ?>, '<?php echo htmlspecialchars($facility['facility_name']); ?>', '<?php echo htmlspecialchars($facility['region']); ?>', '<?php echo htmlspecialchars($facility['district']); ?>')">
                                        Edit
                                    </button>
                                    <button class="btn btn-sm btn-danger" onclick="deleteFacility(<?php echo $facility['id']; ?>, '<?php echo htmlspecialchars($facility['facility_name']); ?>')">
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Edit Facility Modal -->
    <div id="edit-modal" class="modal" style="background-color: rgba(0,0,0,0.5);">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Facility</h5>
                    <button type="button" class="close" onclick="closeEditModal()">
                        <span>&times;</span>
                    </button>
                </div>
                <form id="edit-form" onsubmit="saveFacility(event)">
                    <div class="modal-body">
                        <input type="hidden" id="facility-id" name="facility_id">
                        <div class="form-group">
                            <label>Facility Name:</label>
                            <input type="text" id="facility-name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label>Region:</label>
                            <input type="text" id="facility-region" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>District:</label>
                            <input type="text" id="facility-district" class="form-control">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Close</button>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>

<script>
function editFacility(id, name, region, district) {
    document.getElementById('facility-id').value = id;
    document.getElementById('facility-name').value = name;
    document.getElementById('facility-region').value = region || '';
    document.getElementById('facility-district').value = district || '';
    document.getElementById('edit-modal').style.display = 'block';
}

function closeEditModal() {
    document.getElementById('edit-modal').style.display = 'none';
}

function saveFacility(event) {
    event.preventDefault();

    const facilityId = document.getElementById('facility-id').value;
    const facilityName = document.getElementById('facility-name').value;
    const region = document.getElementById('facility-region').value;
    const district = document.getElementById('facility-district').value;

    fetch('api/sms-management.php?action=update_facility', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            facility_id: facilityId,
            facility_name: facilityName,
            region: region,
            district: district
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Facility updated successfully');
            location.reload();
        } else {
            alert('Error: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(error => alert('Error: ' + error.message));
}

function deleteFacility(id, name) {
    if (confirm('Delete facility "' + name + '" and all its associated data? This action cannot be undone.')) {
        fetch('api/sms-management.php?action=delete_facility', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'facility_id=' + id
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Facility deleted successfully');
                location.reload();
            } else {
                alert('Error: ' + (data.error || 'Unknown error'));
            }
        })
        .catch(error => alert('Error: ' + error.message));
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('edit-modal');
    if (event.target === modal) {
        modal.style.display = 'none';
    }
}
</script>

</body>
</html>
