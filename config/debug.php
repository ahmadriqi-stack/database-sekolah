<?php
/**
 * Debug Mode Configuration
 * Set to false in production to disable all debug output
 */

// Master debug switch — default OFF (production-safe).
// Explicitly enable: APP_DEBUG=1 (or true) di .env / environment.
$debugEnv = strtolower((string)(getenv('APP_DEBUG') ?: ''));
$isProduction = (getenv('APP_ENV') === 'production');
$appDebug = in_array($debugEnv, ['1', 'true', 'yes', 'on'], true);
// Hanya dev yang belum set APP_ENV production boleh default debug on
if ($debugEnv === '' && !$isProduction && getenv('APP_ENV') === 'development') {
    $appDebug = true;
}
define('APP_DEBUG', $appDebug);

// PHP error handling
if (!APP_DEBUG) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('error_reporting', E_ERROR | E_PARSE);
    ini_set('log_errors', '1');
} else {
    ini_set('display_errors', '1');
    ini_set('error_reporting', E_ALL);
}
