<?php
/*
|--------------------------------------------------------------------------
| SECURITY SETTINGS
|--------------------------------------------------------------------------
*/

// Automatic logout after this many seconds without keyboard/mouse activity.
define('SESSION_IDLE_TIMEOUT', 180);          // 3 minutes

// Server-side tolerance for activity pings that are throttled by the browser.
// The browser logs the user out at exactly SESSION_IDLE_TIMEOUT; the server is the backstop.
define('SESSION_IDLE_GRACE', 20);

// Seconds before logout when the "Are you still there?" warning appears.
define('SESSION_IDLE_WARNING', 30);

// One-time password lifetime and limits.
define('OTP_TTL', 300);                       // 5 minutes
define('OTP_MAX_ATTEMPTS', 5);
define('OTP_RESEND_COOLDOWN', 60);            // seconds between resends

// Email verification link lifetime (ON HOLD - awaiting client confirmation).
define('EMAIL_VERIFICATION_TTL', 120);        // 2 minutes
