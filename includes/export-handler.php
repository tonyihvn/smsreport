<?php
/**
 * SMS Report Export Handler
 * Exports SMS messages in CSV, Excel, or PDF format
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/db-functions.php';

class SmsReportExporter {

    /**
     * Export to CSV format
     * @param array $messages Messages to export
     * @return string CSV content
     */
    public static function toCSV($messages) {
        $csv = "Facility Name,DATIM Code,Sender ID,Mobile Number,Message,Submit Date,Charged,Status,Cost\n";

        foreach ($messages as $msg) {
            $row = [
                '"' . addslashes($msg['facility_name'] ?? 'Unknown') . '"',
                $msg['facility_datim_code'] ?? '',
                $msg['sender_id'] ?? '',
                $msg['mobile_number'] ?? '',
                '"' . addslashes($msg['message_text'] ?? '') . '"',
                $msg['submit_date'] ?? '',
                $msg['charged'] ? 'Yes' : 'No',
                $msg['status'] ?? '',
                number_format($msg['cost'] ?? 0, 2)
            ];
            $csv .= implode(',', $row) . "\n";
        }

        return $csv;
    }

    /**
     * Export to Excel format (using CSV format wrapped as XLS)
     * @param array $messages Messages to export
     * @param string $filename Output filename
     */
    public static function toExcel($messages, $filename = 'sms-report.xlsx') {
        // For true XLSX support, would need external library
        // For now, we'll use CSV format that Excel can open
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');

        echo self::toCSV($messages);
    }

    /**
     * Export to PDF format
     * @param array $messages Messages to export
     * @param string $filename Output filename
     */
    public static function toPDF($messages, $filename = 'sms-report.pdf') {
        // For true PDF support, would need external library (mPDF, TCPDF, etc.)
        // For now, we'll generate a basic HTML table that can be printed as PDF
        $html = self::generateHTMLTable($messages);

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');

        // Since we don't have a PDF library, return HTML that user can print
        // In production, use mPDF or TCPDF
        echo $html;
    }

    /**
     * Generate HTML table for reports
     * @param array $messages Messages to display
     * @return string HTML content
     */
    public static function generateHTMLTable($messages) {
        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>SMS Report</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #4CAF50; color: white; }
        tr:nth-child(even) { background-color: #f2f2f2; }
        .header { text-align: center; margin-bottom: 20px; }
        .summary { margin-bottom: 20px; }
        @media print {
            body { margin: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>SMS Report</h1>
        <p>Generated: HTML
        echo date('Y-m-d H:i:s');
        echo <<<HTML
</p>
    </div>

    <div class="summary">
        <p><strong>Total Records:</strong> HTML
        echo count($messages);
        echo <<<HTML
</p>
    </div>

    <table>
        <thead>
            <tr>
                <th>Facility</th>
                <th>DATIM Code</th>
                <th>Sender</th>
                <th>Mobile Number</th>
                <th>Message</th>
                <th>Submit Date</th>
                <th>Status</th>
                <th>Cost</th>
            </tr>
        </thead>
        <tbody>
HTML;

        foreach ($messages as $msg) {
            $facility = htmlspecialchars($msg['facility_name'] ?? 'Unknown', ENT_QUOTES);
            $datim_code = htmlspecialchars($msg['facility_datim_code'] ?? '', ENT_QUOTES);
            $sender = htmlspecialchars($msg['sender_id'] ?? '', ENT_QUOTES);
            $mobile = htmlspecialchars($msg['mobile_number'] ?? '', ENT_QUOTES);
            $message = htmlspecialchars(mb_strimwidth($msg['message_text'] ?? '', 0, 100, '...'), ENT_QUOTES);
            $date = $msg['submit_date'] ?? '';
            $status = htmlspecialchars($msg['status'] ?? '', ENT_QUOTES);
            $cost = number_format($msg['cost'] ?? 0, 2);

            $html .= <<<HTML
            <tr>
                <td>$facility</td>
                <td>$datim_code</td>
                <td>$sender</td>
                <td>$mobile</td>
                <td>$message</td>
                <td>$date</td>
                <td>$status</td>
                <td>$cost</td>
            </tr>
HTML;
        }

        $html .= <<<HTML
        </tbody>
    </table>

    <div class="no-print" style="margin-top: 20px;">
        <button onclick="window.print()">Print / Save as PDF</button>
    </div>
</body>
</html>
HTML;

        return $html;
    }
}

// Handle export requests
if (php_sapi_name() !== 'cli' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    session_start();

    // Check authentication
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
        http_response_code(401);
        die('Unauthorized');
    }

    $format = $_GET['format'] ?? 'csv';
    $page = (int)($_GET['page'] ?? 1);
    $per_page = (int)($_GET['per_page'] ?? 500);

    // Build filters
    $filters = [];
    if (!empty($_GET['facility_id'])) {
        $filters['facility_id'] = $_GET['facility_id'];
    }
    if (!empty($_GET['status'])) {
        $filters['status'] = $_GET['status'];
    }
    if (!empty($_GET['start_date'])) {
        $filters['start_date'] = $_GET['start_date'];
    }
    if (!empty($_GET['end_date'])) {
        $filters['end_date'] = $_GET['end_date'];
    }

    // Fetch data
    $result = getSmsMessages($page, $per_page, $filters);
    $messages = $result['data'] ?? [];

    // Prepare filename
    $timestamp = date('Y-m-d_H-i-s');
    $filename = "sms-report_{$timestamp}";

    // Export based on format
    switch ($format) {
        case 'csv':
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            echo SmsReportExporter::toCSV($messages);
            break;

        case 'excel':
        case 'xlsx':
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
            echo SmsReportExporter::toCSV($messages);
            break;

        case 'pdf':
        case 'html':
            header('Content-Type: text/html; charset=utf-8');
            header('Content-Disposition: inline; filename="' . $filename . '.html"');
            echo SmsReportExporter::generateHTMLTable($messages);
            break;

        default:
            http_response_code(400);
            die('Invalid format: ' . htmlspecialchars($format));
    }

    exit;
}
