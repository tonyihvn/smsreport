<?php
/**
 * Example: SMS Sending Form
 * This file demonstrates how to create a simple web form for sending SMS
 * Place this in the root directory and visit: http://localhost/send-sms-form.php
 */

session_start();

// Check if user is logged in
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

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_sms'])) {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/includes/db-functions.php';

    $phone_number = $_POST['phone_number'] ?? '';
    $message_text = $_POST['message_text'] ?? '';
    $sender_id = $_POST['sender_id'] ?? 'reminder';
    $gateway = $_POST['gateway'] ?? null; // Allow user to select gateway

    if ($phone_number && $message_text) {
        $result = sendSms($phone_number, $message_text, $sender_id, $gateway);

        if ($result['success']) {
            $gateway_name = ucfirst(str_replace('smartsms', 'SmartSMS', $result['gateway']));
            $message = "SMS sent successfully via $gateway_name! Message ID: " . $result['message_id'];
            $message_type = 'success';
        } else {
            $message = "Failed to send SMS: " . $result['error'];
            $message_type = 'danger';
        }
    } else {
        $message = "Please fill in all required fields";
        $message_type = 'warning';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Send SMS - SMS Report</title>
    <link rel="stylesheet" href="node_modules/bootstrap/dist/css/bootstrap.min.css">
    <style>
        body { padding: 20px; background-color: #f5f5f5; }
        .navbar-custom { background-color: #2c3e50; padding: 10px 20px; margin-bottom: 20px; border-radius: 4px; }
        .navbar-custom a, .navbar-custom button { margin-right: 10px; }
        .container { max-width: 600px; }
        .card { margin-top: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .card-header { background-color: #2c3e50; color: white; }
    </style>
</head>
<body>

<!-- Navigation -->
<div class="navbar-custom">
    <a href="index.php" class="btn btn-sm btn-primary">Home</a>
    <a href="send-sms-form.php" class="btn btn-sm btn-success active">Send SMS</a>
    <a href="view-sent-sms.php" class="btn btn-sm btn-info">Sent Messages</a>
    <a href="gateway-config.php" class="btn btn-sm btn-secondary">Gateway Config</a>
    <form method="post" style="display: inline;">
        <input type="submit" name="logout" value="Logout" class="btn btn-sm btn-danger">
    </form>
</div>

<div class="container">
    <h1>Send SMS</h1>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="close" data-dismiss="alert">
                <span>&times;</span>
            </button>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h5>Send SMS Message</h5>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="form-group">
                    <label for="phone_number">Recipient Phone Number <span class="text-danger">*</span></label>
                    <input type="tel" class="form-control" id="phone_number" name="phone_number"
                           placeholder="+2347067973091" required>
                    <small class="form-text text-muted">
                        Include country code (e.g., +234 for Nigeria)
                    </small>
                </div>

                <div class="form-group">
                    <label for="message_text">Message Text <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="message_text" name="message_text"
                              rows="4" placeholder="Type your message here..." required></textarea>
                    <small class="form-text text-muted">
                        <span id="char_count">0</span> / 160 characters
                    </small>
                </div>

                <div class="form-group">
                    <label for="sender_id">Sender ID (Optional)</label>
                    <input type="text" class="form-control" id="sender_id" name="sender_id"
                           value="reminder" placeholder="reminder">
                    <small class="form-text text-muted">
                        Identifies who sent the message (e.g., "clinic", "reminder")
                    </small>
                </div>

                <div class="form-group">
                    <label for="gateway">SMS Gateway</label>
                    <select class="form-control" id="gateway" name="gateway">
                        <option value="">Use Configured Gateway (Default)</option>
                        <option value="smslive247">SMS Live247</option>
                        <option value="smartsms">SmartSMS Solutions</option>
                    </select>
                    <small class="form-text text-muted">
                        Leave empty to use your configured gateway. Select a specific gateway to override.
                    </small>
                </div>

                <button type="submit" name="send_sms" class="btn btn-primary btn-block">
                    Send SMS
                </button>
            </form>
        </div>
    </div>

    <div class="card" style="margin-top: 30px;">
        <div class="card-header">
            <h5>Tips & Examples</h5>
        </div>
        <div class="card-body">
            <h6>Phone Number Format</h6>
            <ul>
                <li>Nigeria: +2347067973091</li>
                <li>Uganda: +256701234567</li>
                <li>Include the + and country code</li>
            </ul>

            <h6>Message Examples</h6>
            <ul>
                <li>"Your appointment is tomorrow at 2 PM"</li>
                <li>"Please come for your clinical review"</li>
                <li>"Reminder: Refill your prescription"</li>
            </ul>

            <h6>Sender ID</h6>
            <ul>
                <li>Leave blank for default "reminder"</li>
                <li>Or use "clinic", "hospital", or your facility name</li>
            </ul>
        </div>
    </div>
</div>

<script src="node_modules/bootstrap/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Character counter for message
document.getElementById('message_text').addEventListener('input', function() {
    const count = this.value.length;
    document.getElementById('char_count').textContent = count;

    if (count > 160) {
        this.classList.add('is-invalid');
    } else {
        this.classList.remove('is-invalid');
    }
});
</script>

</body>
</html>
