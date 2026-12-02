<?php
require __DIR__ . '/../inc/admin.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $_SESSION = [];
    session_destroy();
}
redirect(base_url('admin/login.php'));
