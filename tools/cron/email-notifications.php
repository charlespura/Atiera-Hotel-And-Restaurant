<?php

/**
 * cron_email_notifications.php
 * Run this script via cron job to process email notifications
 * This is a wrapper that runs email-notification.php silently
 */

// Change to the correct directory
chdir(__DIR__);

// Include the main email notification script
require_once __DIR__ . '/../../public/shared/settings/email-notification.php';

try {
    // Process up to 100 notifications
    $results = processEmailNotifications(100);

    // Optional: You can still output to console for debugging
    echo "[" . date('Y-m-d H:i:s') . "] Cron job completed - ";
    echo "Processed: {$results['processed']}, ";
    echo "Sent: {$results['sent']}, ";
    echo "Failed: {$results['failed']}, ";
    echo "Pending: {$results['pending']}\n";

} catch (Exception $e) {
    echo "[" . date('Y-m-d H:i:s') . "] ERROR: " . $e->getMessage() . "\n";
}
