<?php
/**
 * SMS Impact Report Page
 * Display SMS impact data with filters and export
 */

session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login-simple.php');
    exit;
}

require_once 'config/database.php';

// Get facilities for filter
$facilities = [];
try {
    $result = $db->query("SELECT datim_code, facility_name FROM facilities ORDER BY facility_name LIMIT 500");
    $facilities = $result->fetchAll();
} catch (Exception $e) {
    // Continue without facilities filter
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS Impact Report - SMS Report System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: #f8f9fa;
            padding-top: 20px;
        }
        .navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .navbar-brand {
            font-weight: bold;
            font-size: 1.3em;
        }
        .nav-link:hover {
            background: rgba(255,255,255,0.1);
            border-radius: 5px;
        }
        .filter-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .data-table {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            overflow: hidden;
        }
        .data-table table {
            margin-bottom: 0;
        }
        .data-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: bold;
            border: none;
            padding: 15px;
        }
        .data-table td {
            padding: 12px 15px;
            vertical-align: middle;
            border-color: #e0e0e0;
        }
        .data-table tbody tr:hover {
            background-color: #f5f5f5;
        }
        .badge-sent {
            background-color: #28a745;
        }
        .badge-pending {
            background-color: #ffc107;
            color: #333;
        }
        .badge-failed {
            background-color: #dc3545;
        }
        .stats-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .stats-card h3 {
            color: #667eea;
            font-size: 2em;
            margin-bottom: 10px;
        }
        .stats-card p {
            color: #666;
            margin: 0;
        }
        .btn-export {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
        }
        .btn-export:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #999;
        }
        .empty-state i {
            font-size: 3em;
            margin-bottom: 20px;
            color: #ddd;
        }
        .pagination {
            margin-top: 20px;
            justify-content: center;
        }
        .date-display {
            color: #666;
            font-size: 0.9em;
        }
        .facility-badge {
            background: #e3f2fd;
            color: #1565c0;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.85em;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">📱 SMS Report System</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">📊 Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="sms-impact-report.php">📈 SMS Impact</a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            👤 <?php echo htmlspecialchars($_SESSION['username']); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li><a class="dropdown-item" href="logout-simple.php">🚪 Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid mt-4">
        <!-- Page Header -->
        <div class="row mb-4">
            <div class="col-12">
                <h1 class="mb-2">📈 SMS Impact Report</h1>
                <p class="text-muted">View and manage SMS impact data from all facilities</p>
            </div>
        </div>

        <!-- Statistics -->
        <div class="row mb-4" id="statsContainer">
            <div class="col-md-3">
                <div class="stats-card">
                    <h3 id="totalRecords">0</h3>
                    <p>Total Records</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <h3 id="withLastSms">0</h3>
                    <p>With SMS Sent</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <h3 id="withLastVisit">0</h3>
                    <p>With Last Visit</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <h3 id="facilitiesCount">0</h3>
                    <p>Facilities</p>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="filter-card">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label"><strong>Facility</strong></label>
                    <select class="form-select" id="facilityFilter" onchange="loadData(1)">
                        <option value="">All Facilities</option>
                        <?php foreach ($facilities as $fac): ?>
                            <option value="<?php echo htmlspecialchars($fac['datim_code']); ?>">
                                <?php echo htmlspecialchars($fac['facility_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label"><strong>Search</strong></label>
                    <input type="text" class="form-control" id="searchInput" placeholder="Search PEPFAR ID or remarks..." onkeyup="loadData(1)">
                </div>
                <div class="col-md-4">
                    <label class="form-label"><strong>Actions</strong></label><br>
                    <button class="btn btn-export" onclick="exportCSV()">
                        <i class="fas fa-download"></i> Export CSV
                    </button>
                </div>
            </div>
        </div>

        <!-- Data Table -->
        <div class="data-table">
            <table class="table" id="dataTable">
                <thead>
                    <tr>
                        <th>PEPFAR ID</th>
                        <th>Facility</th>
                        <th>DATIM Code</th>
                        <th>Last SMS Sent</th>
                        <th>Last Visit</th>
                        <th>Last Sync</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <tr>
                        <td colspan="7" class="empty-state">
                            <i class="fas fa-spinner fa-spin"></i><br>
                            Loading data...
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <nav aria-label="Page navigation" class="mt-4">
            <ul class="pagination" id="paginationContainer">
                <!-- Populated by JavaScript -->
            </ul>
        </nav>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentPage = 1;
        let totalPages = 1;

        function loadData(page = 1) {
            const facility = document.getElementById('facilityFilter').value;
            const search = document.getElementById('searchInput').value;
            
            const params = new URLSearchParams();
            if (facility) params.append('facility_datim_code', facility);
            if (search) params.append('search', search);
            params.append('page', page);
            params.append('limit', 50);

            fetch(`api/get-sms-impact.php?${params}`)
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        displayData(result.data);
                        displayStats(result.data);
                        currentPage = result.pagination.page;
                        totalPages = result.pagination.pages;
                        displayPagination(result.pagination);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    document.getElementById('tableBody').innerHTML = `
                        <tr>
                            <td colspan="7" class="empty-state">
                                <i class="fas fa-exclamation-circle"></i><br>
                                Error loading data
                            </td>
                        </tr>
                    `;
                });
        }

        function displayData(data) {
            const tbody = document.getElementById('tableBody');
            
            if (data.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" class="empty-state">
                            <i class="fas fa-inbox"></i><br>
                            No SMS impact records found
                        </td>
                    </tr>
                `;
                return;
            }

            tbody.innerHTML = data.map(record => `
                <tr>
                    <td><strong>${escapeHtml(record.pepfar_id)}</strong></td>
                    <td>
                        ${record.facility_name ? `<span class="facility-badge">${escapeHtml(record.facility_name)}</span>` : '-'}
                    </td>
                    <td>${escapeHtml(record.facility_datim_code)}</td>
                    <td>
                        ${record.last_sms_sent_date ? `
                            <div>${formatDate(record.last_sms_sent_date)}</div>
                            <small class="date-display">${formatTime(record.last_sms_sent_date)}</small>
                        ` : '<span class="text-muted">-</span>'}
                    </td>
                    <td>
                        ${record.last_visit_date ? `
                            <div>${formatDate(record.last_visit_date)}</div>
                            <small class="date-display">${formatTime(record.last_visit_date)}</small>
                        ` : '<span class="text-muted">-</span>'}
                    </td>
                    <td>
                        <small class="date-display">
                            ${record.last_sync ? formatDateTime(record.last_sync) : '-'}
                        </small>
                    </td>
                    <td>
                        ${record.remarks ? `<small>${escapeHtml(record.remarks)}</small>` : '<span class="text-muted">-</span>'}
                    </td>
                </tr>
            `).join('');
        }

        function displayStats(data) {
            const total = data.length;
            const withSms = data.filter(r => r.last_sms_sent_date).length;
            const withVisit = data.filter(r => r.last_visit_date).length;
            const facilities = new Set(data.map(r => r.facility_datim_code)).size;

            document.getElementById('totalRecords').textContent = total;
            document.getElementById('withLastSms').textContent = withSms;
            document.getElementById('withLastVisit').textContent = withVisit;
            document.getElementById('facilitiesCount').textContent = facilities;
        }

        function displayPagination(pagination) {
            const container = document.getElementById('paginationContainer');
            let html = '';

            if (pagination.page > 1) {
                html += `<li class="page-item"><a class="page-link" href="#" onclick="loadData(1); return false;">First</a></li>`;
                html += `<li class="page-item"><a class="page-link" href="#" onclick="loadData(${pagination.page - 1}); return false;">Previous</a></li>`;
            }

            for (let i = Math.max(1, pagination.page - 2); i <= Math.min(pagination.pages, pagination.page + 2); i++) {
                html += `<li class="page-item ${i === pagination.page ? 'active' : ''}">
                    <a class="page-link" href="#" onclick="loadData(${i}); return false;">${i}</a>
                </li>`;
            }

            if (pagination.page < pagination.pages) {
                html += `<li class="page-item"><a class="page-link" href="#" onclick="loadData(${pagination.page + 1}); return false;">Next</a></li>`;
                html += `<li class="page-item"><a class="page-link" href="#" onclick="loadData(${pagination.pages}); return false;">Last</a></li>`;
            }

            container.innerHTML = html;
        }

        function exportCSV() {
            const facility = document.getElementById('facilityFilter').value;
            const search = document.getElementById('searchInput').value;
            
            const params = new URLSearchParams();
            if (facility) params.append('facility_datim_code', facility);
            if (search) params.append('search', search);
            params.append('limit', 10000);

            fetch(`api/get-sms-impact.php?${params}`)
                .then(response => response.json())
                .then(result => {
                    if (result.success && result.data.length > 0) {
                        generateCSV(result.data);
                    } else {
                        alert('No data to export');
                    }
                });
        }

        function generateCSV(data) {
            let csv = 'PEPFAR ID,Facility,DATIM Code,Last SMS Sent,Last Visit,Last Sync,Remarks\n';
            
            data.forEach(record => {
                csv += `"${record.pepfar_id}",`;
                csv += `"${record.facility_name || ''}",`;
                csv += `"${record.facility_datim_code}",`;
                csv += `"${record.last_sms_sent_date || ''}",`;
                csv += `"${record.last_visit_date || ''}",`;
                csv += `"${record.last_sync || ''}",`;
                csv += `"${(record.remarks || '').replace(/"/g, '""')}"`;
                csv += '\n';
            });

            const blob = new Blob([csv], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `sms-impact-${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            document.body.removeChild(a);
        }

        function formatDate(dateString) {
            if (!dateString) return '';
            return new Date(dateString).toLocaleDateString('en-US', { 
                year: 'numeric', month: 'short', day: 'numeric' 
            });
        }

        function formatTime(dateString) {
            if (!dateString) return '';
            return new Date(dateString).toLocaleTimeString('en-US', { 
                hour: '2-digit', minute: '2-digit', hour12: true 
            });
        }

        function formatDateTime(dateString) {
            if (!dateString) return '';
            const date = new Date(dateString);
            return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' }) + ' ' +
                   date.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
        }

        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Load data on page load
        loadData(1);
    </script>
</body>
</html>
