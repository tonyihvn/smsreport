<?php
/**
 * ⚠️ DEPRECATED: Mock Data Seeding Script
 *
 * THIS FILE IS DEPRECATED - DO NOT USE IN PRODUCTION
 *
 * This script previously populated the database with MOCK/TEST data.
 * For production use, patient data MUST come from your real EMR system (OpenMRS, etc.)
 *
 * Real data integration:
 * 1. Patient data is synced from OpenMRS via: /api/openmrs-sms-submission.php
 * 2. Appointment data comes from your EMR with each patient record
 * 3. Next appointment dates are stored in patient_retention.next_appointment_date
 *
 * To populate with real data:
 * 1. Configure OpenMRS gateway in Gateway Configuration
 * 2. Run: php api/sync-sms-reports.php (or set up automatic sync)
 * 3. Patient records will be automatically created/updated in patient_retention table
 *
 * See: SMS_SENDING_GUIDE.md for more information
 */

die("This script is DEPRECATED. Real patient data should be synced from your EMR system (OpenMRS).\n" .
    "See the file header for integration instructions.\n");

// Original seed.php code removed - see git history if needed
?>
