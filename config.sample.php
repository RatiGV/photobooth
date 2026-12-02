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
    // Max upload size per photo/GIF in MB
    'max_upload_mb' => 20,
];
