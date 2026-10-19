<?php

// Fix SCRIPT_NAME and PHP_SELF for Vercel serverless environment
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF']    = '/index.php';

// Set environment
if (!isset($_SERVER['CI_ENVIRONMENT'])) {
    $_SERVER['CI_ENVIRONMENT'] = getenv('CI_ENVIRONMENT') ?: 'production';
}

// Ensure FCPATH points to the public directory
define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

// Change current working directory to public
chdir(FCPATH);

// Load Paths configuration
require FCPATH . '../app/Config/Paths.php';
$paths = new Config\Paths();

// Load Boot file and run
require $paths->systemDirectory . '/Boot.php';

exit(CodeIgniter\Boot::bootWeb($paths));
