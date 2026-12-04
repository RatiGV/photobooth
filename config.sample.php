<?php
// Copy this file to config.php and fill in the values.
return [
    'db_host' => 'localhost',
    'db_name' => 'photobooth',
    'db_user' => 'photobooth',
    'db_pass' => 'secret',
    // Full public URL of the app folder, with https (camera works only on https)
    'base_url' => 'https://smartacademy.ge/photobooth',
    'timezone' => 'Asia/Tbilisi',
    // Sender address for Epson Connect email printing (must be on the printer's approved senders list)
    'mail_from' => 'photobooth@smartacademy.ge',
    // Short links /booth/{slug}, /gallery/{slug}, /p/{code}. Needs the rewrite rules (.htaccess or nginx, see README).
    'pretty_urls' => true,
    // Admin panel only from Georgia (IP list in inc/geo_ranges.php, refresh with: php inc/update_geo.php)
    'admin_geo_lock' => true,
    // Extra IPs allowed into the admin from anywhere, e.g. ['203.0.113.7', '198.51.100.0/24']
    'admin_allow_ips' => [],
    // Max upload size per photo/GIF in MB
    'max_upload_mb' => 20,
];
