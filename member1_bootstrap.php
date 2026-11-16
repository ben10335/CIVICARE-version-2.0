
<?php

// ==========================================
// MEMBER 1 - BOOTSTRAP FILE
// ==========================================

// Load this file after:
// 1. dbconn.php
// 2. civicare_functions.php

// Include the MemberAccounts class
require_once __DIR__ . '/classes/MemberAccounts.php';


// ==========================================
// HTML OUTPUT ESCAPING
// ==========================================

// Convert special characters into HTML entities
// to help prevent Cross-Site Scripting (XSS).
function m1h($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}


// ==========================================
// ERROR MESSAGE HANDLING
// ==========================================

// Return appropriate error messages for users
// without displaying sensitive database errors.
function m1_error(Throwable $e): string
{
    // Display validation errors
    if ($e instanceof InvalidArgumentException) {
        return $e->getMessage();
    }

    // Handle duplicate or restricted database records
    if (
        $e instanceof PDOException &&
        $e->getCode() === '23000'
    ) {
        return 'That email or department name already exists, or the record is in use.';
    }

    // Save technical error details in the PHP error log
    error_log(
        'Member 1 error: ' . $e->getMessage()
    );

    // Display a general error message
    return 'Unable to save changes. Please try again.';
}
