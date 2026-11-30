<?php
/**
 * SMS Report - Clean Dashboard
 * Only: Dashboard, Facilities, Reports, Users
 */

session_start();

// Check authentication
if (!isset($_SESSION['user_id'])) {
    header('Location: login-simple.php');
    exit;
}

require_once 'config/database.php';

$username = $_SESSION['username'] ?? 'User';
$user_role = $_SESSION['role'] ?? 'user';

// Get dashboard statistics
$stats = [];
try {
    $stats['total_messages'] = $db->query("SELECT COUNT(*) FROM sent_messages")->fetchColumn();
    $stats['today_messages'] = $db->query("SELECT COUNT(*) FROM sent_messages WHERE DATE(date_sent) = CURDATE()")->fetchColumn();
    $stats['total_facilities'] = $db->query("SELECT COUNT(*) FROM facilities")->fetchColumn();
    $stats['delivered'] = $db->query("SELECT COUNT(*) FROM sent_messages WHERE delivery_status = 'delivered'")->fetchColumn();
    $stats['pending'] = $db->query("SELECT COUNT(*) FROM sent_messages WHERE delivery_status = 'pending'")->fetchColumn();
    $stats['failed'] = $db->query("SELECT COUNT(*) FROM sent_messages WHERE delivery_status = 'failed'")->fetchColumn();
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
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
        LIMIT 20
    ");
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
}

// Get messages by day for chart (last 7 days)
$chart_data = [];
try {
    $stmt = $db->query("
        SELECT DATE(date_sent) as day, COUNT(*) as count
        FROM sent_messages
        WHERE date_sent >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(date_sent)
        ORDER BY day ASC
    ");
    $chart_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
}

// Get delivery status breakdown
$status_data = [];
try {
    $stmt = $db->query("
        SELECT delivery_status, COUNT(*) as count
        FROM sent_messages
        GROUP BY delivery_status
    ");
    $status_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS Report Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
    <style>
        body {
            background-color: #f8f9fa;
        }
        .navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .nav-link {
            color: white !important;
            font-weight: 500;
            margin-right: 15px;
            transition: all 0.3s;
        }
        .nav-link:hover {
            color: #ffd700 !important;
            transform: translateY(-2px);
        }
        .nav-link.active {
            color: #ffd700 !important;
            border-bottom: 2px solid #ffd700;
        }
        .stat-card {
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            transition: all 0.3s;
            border: none;
            overflow: hidden;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }
        .stat-icon {
            font-size: 2.5em;
            opacity: 0.3;
        }
        .stat-number {
            font-size: 2em;
            font-weight: bold;
            margin: 10px 0;
        }
        .stat-label {
            font-size: 0.85em;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            font-weight: 600;
        }
        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            padding: 25px;
            margin-top: 30px;
        }
        .chart-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            padding: 20px;
            margin-bottom: 30px;
        }
        .badge-custom {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: 500;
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
        .status-sent {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        .page-section {
            display: none;
        }
        .page-section.active {
            display: block;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark sticky-top">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="#">📱 SMS Report System</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="#" onclick="showPage('dashboard')">📊 Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" onclick="showPage('facilities')">🏥 Facilities</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" onclick="showPage('reports')">📈 Reports</a>
                    </li>
                    <?php if ($user_role === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="#" onclick="showPage('users')">👥 Users</a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item ms-3">
                        <span class="nav-link">👤 <?php echo htmlspecialchars($username); ?></span>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-danger" href="logout-simple.php">🚪 Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container-fluid mt-4">
        <!-- DASHBOARD PAGE -->
        <div id="dashboard" class="page-section active">
            <h2 class="mb-4"><strong>Dashboard</strong></h2>

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="stat-card bg-white p-4">
                        <div class="stat-icon">📨</div>
                        <div class="stat-label">Total Messages</div>
                        <div class="stat-number text-primary"><?php echo number_format($stats['total_messages'] ?? 0); ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card bg-white p-4">
                        <div class="stat-icon">⏰</div>
                        <div class="stat-label">Today's Messages</div>
                        <div class="stat-number text-info"><?php echo number_format($stats['today_messages'] ?? 0); ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card bg-white p-4">
                        <div class="stat-icon">✅</div>
                        <div class="stat-label">Delivered</div>
                        <div class="stat-number text-success"><?php echo number_format($stats['delivered'] ?? 0); ?></div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card bg-white p-4">
                        <div class="stat-icon">🏥</div>
                        <div class="stat-label">Facilities</div>
                        <div class="stat-number text-warning"><?php echo number_format($stats['total_facilities'] ?? 0); ?></div>
                    </div>
                </div>
            </div>

            <!-- Charts Row -->
            <div class="row mb-4">
                <div class="col-lg-6">
                    <div class="chart-container">
                        <h5 class="mb-3">Messages by Day (Last 7 Days)</h5>
                        <canvas id="dailyChart"></canvas>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="chart-container">
                        <h5 class="mb-3">Delivery Status Breakdown</h5>
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Recent Messages -->
            <div class="table-container">
                <h5 class="mb-4">📤 Recent Message Uploads</h5>
                <?php if (!empty($messages)): ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>Date Sent</th>
                                    <th>Facility</th>
                                    <th>Phone Number</th>
                                    <th>Patient ID</th>
                                    <th>Message Preview</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($messages as $msg): ?>
                                    <tr>
                                        <td><small><?php echo date('M d, Y H:i', strtotime($msg['date_sent'])); ?></small></td>
                                        <td><strong><?php echo htmlspecialchars($msg['facility_name'] ?? $msg['facility_datim_code']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($msg['phone_number']); ?></td>
                                        <td><?php echo htmlspecialchars($msg['patient_id'] ?? '-'); ?></td>
                                        <td><small><?php echo htmlspecialchars(substr($msg['message_body'], 0, 50)); ?>...</small></td>
                                        <td>
                                            <span class="badge badge-custom status-<?php echo htmlspecialchars($msg['delivery_status']); ?>">
                                                <?php echo ucfirst($msg['delivery_status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info">No messages yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- FACILITIES PAGE -->
        <div id="facilities" class="page-section">
            <h2 class="mb-4"><strong>Facilities Management</strong></h2>
            <div class="table-container">
                <div class="mb-3">
                    <input type="text" id="facilitySearch" class="form-control" placeholder="Search facilities...">
                </div>
                <div class="table-responsive">
                    <table class="table table-hover" id="facilitiesTable">
                        <thead class="table-light">
                            <tr>
                                <th>Facility Name</th>
                                <th>DATIM Code</th>
                                <th>Region</th>
                                <th>District</th>
                                <th>Contact Phone</th>
                                <th>Email</th>
                            </tr>
                        </thead>
                        <tbody id="facilitiesList">
                            <tr><td colspan="6" class="text-center">Loading...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- REPORTS PAGE -->
        <div id="reports" class="page-section">
            <h2 class="mb-4"><strong>Reports Generation</strong></h2>
            <div class="row">
                <div class="col-lg-3">
                    <div class="card">
                        <div class="card-header">Report Filters</div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Duration</label>
                                <select id="durationFilter" class="form-select">
                                    <option value="">Custom range</option>
                                    <option value="7">Last 7 days</option>
                                    <option value="30">Last 30 days</option>
                                    <option value="90">Last 90 days</option>
                                    <option value="365">Last 365 days</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Date From</label>
                                <input type="date" id="dateFrom" class="form-control">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Date To</label>
                                <input type="date" id="dateTo" class="form-control">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Facility</label>
                                <select id="facilityFilter" class="form-select">
                                    <option value="">All Facilities</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Delivery Status</label>
                                <select id="statusFilter" class="form-select">
                                    <option value="">All Status</option>
                                    <option value="pending">Pending</option>
                                    <option value="sent">Sent</option>
                                    <option value="delivered">Delivered</option>
                                    <option value="failed">Failed</option>
                                </select>
                            </div>
                            <button class="btn btn-primary w-100" onclick="generateReport()">Generate Report</button>
                            <button class="btn btn-secondary w-100 mt-2" onclick="exportReport()">Export CSV</button>
                        </div>
                    </div>
                </div>
                <div class="col-lg-9">
                    <div class="table-container">
                        <h5 class="mb-3">Report Data</h5>
                        <div class="table-responsive">
                            <table class="table table-striped" id="reportTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Date</th>
                                        <th>Facility</th>
                                        <th>Phone</th>
                                        <th>Patient</th>
                                        <th>Message</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="reportBody">
                                    <tr><td colspan="6" class="text-center text-muted">Select filters and click Generate Report</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="mt-4 row">
                        <div class="col-lg-6">
                            <div class="table-container p-3">
                                <div id="facilityWithMessages"></div>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="table-container p-3">
                                <div id="facilityWithoutMessages"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- USERS PAGE (Admin Only) -->
        <div id="users" class="page-section">
            <h2 class="mb-4"><strong>Users Management</strong></h2>
            <div class="row">
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header">Add New User</div>
                        <div class="card-body">
                            <form id="addUserForm" onsubmit="addUser(event)">
                                <div class="mb-3">
                                    <label class="form-label">Username</label>
                                    <input type="text" class="form-control" id="newUsername" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Password</label>
                                    <input type="password" class="form-control" id="newPassword" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Role</label>
                                    <select class="form-select" id="newRole" required>
                                        <option value="user">User</option>
                                        <option value="facility">Facility</option>
                                        <option value="admin">Admin</option>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary w-100">Add User</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="table-container">
                        <h5 class="mb-3">All Users</h5>
                        <div class="table-responsive">
                            <table class="table table-hover" id="usersTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Username</th>
                                        <th>Role</th>
                                        <th>Facility</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="usersList">
                                    <tr><td colspan="6" class="text-center">Loading...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Page navigation
        function showPage(page) {
            // Hide all pages
            document.querySelectorAll('.page-section').forEach(el => el.classList.remove('active'));
            // Show selected page
            document.getElementById(page).classList.add('active');
            
            // Update active nav link
            document.querySelectorAll('.nav-link').forEach(el => el.classList.remove('active'));
            event.target.classList.add('active');
            
            // Load data for the page
            if (page === 'facilities') loadFacilities();
            if (page === 'users') loadUsers();
        }

        // Load facilities
        async function loadFacilities() {
            try {
                const response = await fetch('api/get-facilities.php');
                const facilities = await response.json();
                const tbody = document.getElementById('facilitiesList');
                tbody.innerHTML = '';
                
                facilities.forEach(f => {
                    tbody.innerHTML += `
                        <tr>
                            <td><strong>${f.facility_name}</strong></td>
                            <td>${f.datim_code}</td>
                            <td>${f.region || '-'}</td>
                            <td>${f.district || '-'}</td>
                            <td>${f.contact_phone || '-'}</td>
                            <td>${f.contact_email || '-'}</td>
                        </tr>
                    `;
                });
            } catch (e) {
                console.error('Error loading facilities:', e);
            }
        }

        // Load users
        async function loadUsers() {
            try {
                const response = await fetch('api/get-users.php');
                const users = await response.json();
                const tbody = document.getElementById('usersList');
                tbody.innerHTML = '';
                
                users.forEach(u => {
                    tbody.innerHTML += `
                        <tr>
                            <td><strong>${u.username}</strong></td>
                            <td><span class="badge bg-info">${u.role}</span></td>
                            <td>${u.facility_datim_code || '-'}</td>
                            <td><span class="badge ${u.is_active ? 'bg-success' : 'bg-danger'}">${u.is_active ? 'Active' : 'Inactive'}</span></td>
                            <td><small>${new Date(u.created_at).toLocaleDateString()}</small></td>
                            <td>
                                <button class="btn btn-sm btn-danger" onclick="deleteUser(${u.id})">Delete</button>
                            </td>
                        </tr>
                    `;
                });
            } catch (e) {
                console.error('Error loading users:', e);
            }
        }

        // Generate report
        function generateReport() {
            const dateFrom = document.getElementById('dateFrom').value;
            const dateTo = document.getElementById('dateTo').value;
            const duration = document.getElementById('durationFilter').value;
            const facility = document.getElementById('facilityFilter').value;
            const status = document.getElementById('statusFilter').value;

            const params = new URLSearchParams();
            if (duration) params.append('duration_days', duration);
            if (dateFrom) params.append('date_from', dateFrom);
            if (dateTo) params.append('date_to', dateTo);
            if (facility) params.append('facility', facility);
            if (status) params.append('status', status);

            fetch(`api/generate-report.php?${params}`)
                .then(r => r.json())
                .then(data => {
                    const tbody = document.getElementById('reportBody');
                    tbody.innerHTML = '';
                    const rows = Array.isArray(data) ? data : (data.rows || []);
                    const summary = data.facility_summary || { with_activity: [], without_activity: [] };

                    rows.forEach(row => {
                        tbody.innerHTML += `
                            <tr>
                                <td>${new Date(row.date_sent).toLocaleDateString()}</td>
                                <td>${row.facility_name || row.facility_datim_code}</td>
                                <td>${row.phone_number}</td>
                                <td>${row.patient_id || '-'}</td>
                                <td><small>${(row.message_body || '').substring(0, 40)}...</small></td>
                                <td><span class="badge badge-custom status-${row.delivery_status}">${row.delivery_status}</span></td>
                            </tr>
                        `;
                    });

                    if (!rows.length) {
                        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted">No sent messages found for this period.</td></tr>';
                    }

                    const withContainer = document.getElementById('facilityWithMessages');
                    const withoutContainer = document.getElementById('facilityWithoutMessages');
                    withContainer.innerHTML = '';
                    withoutContainer.innerHTML = '';

                    renderFacilitySummary(withContainer, summary.with_activity, 'Facilities with sent messages in this period');
                    renderFacilitySummary(withoutContainer, summary.without_activity, 'Facilities with no sent messages in this period');
                })
                .catch(e => console.error('Error:', e));
        }

        function renderFacilitySummary(container, facilities, title) {
            if (!facilities || !facilities.length) {
                container.innerHTML = '<div class="alert alert-light border mb-0">' + title + ': none</div>';
                return;
            }

            const html = [
                '<div class="table-responsive">',
                '<table class="table table-sm table-bordered mb-0">',
                '<thead class="table-light"><tr><th>Facility</th><th>DATIM Code</th><th>Messages</th><th>Last Sent</th></tr></thead>',
                '<tbody>'
            ];

            facilities.forEach(f => {
                html.push(`
                    <tr>
                        <td>${f.facility_name || 'Unknown'}</td>
                        <td>${f.datim_code || '-'}</td>
                        <td>${f.sent_count}</td>
                        <td>${f.last_sent_at ? new Date(f.last_sent_at).toLocaleDateString() : '-'}</td>
                    </tr>
                `);
            });

            html.push('</tbody></table></div>');
            container.innerHTML = '<h6 class="mt-3 mb-2">' + title + '</h6>' + html.join('');
        }

        // Export report
        function exportReport() {
            const table = document.getElementById('reportTable');
            let csv = [];
            
            table.querySelectorAll('th').forEach(th => csv.push(th.textContent));
            csv = [csv.join(',')];
            
            table.querySelectorAll('tbody tr').forEach(tr => {
                let row = [];
                tr.querySelectorAll('td').forEach(td => row.push('"' + td.textContent + '"'));
                csv.push(row.join(','));
            });
            
            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'report-' + new Date().toISOString().split('T')[0] + '.csv';
            a.click();
        }

        // Charts
        const dailyCtx = document.getElementById('dailyChart')?.getContext('2d');
        if (dailyCtx) {
            new Chart(dailyCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode(array_column($chart_data, 'day')); ?>,
                    datasets: [{
                        label: 'Messages',
                        data: <?php echo json_encode(array_column($chart_data, 'count')); ?>,
                        borderColor: '#667eea',
                        backgroundColor: 'rgba(102, 126, 234, 0.1)',
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: { responsive: true, maintainAspectRatio: true }
            });
        }

        const statusCtx = document.getElementById('statusChart')?.getContext('2d');
        if (statusCtx) {
            new Chart(statusCtx, {
                type: 'doughnut',
                data: {
                    labels: <?php echo json_encode(array_column($status_data, 'delivery_status')); ?>,
                    datasets: [{
                        data: <?php echo json_encode(array_column($status_data, 'count')); ?>,
                        backgroundColor: ['#28a745', '#ffc107', '#dc3545', '#17a2b8']
                    }]
                },
                options: { responsive: true, maintainAspectRatio: true }
            });
        }
    </script>
</body>
</html>
