<?php
/**
 * Navigation Menu - Include this in all pages
 * <?php include __DIR__ . '/includes/navbar.php'; ?>
 */
?>

<div class="navbar-custom">
    <a href="index.php" class="btn btn-sm btn-primary">Home</a>
    <a href="send-sms-form.php" class="btn btn-sm btn-success">Send SMS</a>
    <a href="view-sent-sms.php" class="btn btn-sm btn-info">Sent Messages</a>
    <a href="gateway-config.php" class="btn btn-sm btn-secondary">Gateway Config</a>
    <form method="post" style="display: inline;">
        <input type="submit" name="logout" value="Logout" class="btn btn-sm btn-danger">
    </form>
</div>

<style>
    .navbar-custom {
        background-color: #2c3e50;
        padding: 10px 20px;
        margin-bottom: 20px;
        border-radius: 4px;
    }
    .navbar-custom a,
    .navbar-custom button {
        margin-right: 10px;
    }
    .navbar-custom a.active,
    .navbar-custom .btn.active {
        opacity: 0.7;
    }
</style>
