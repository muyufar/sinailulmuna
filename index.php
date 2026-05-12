<?php

require_once __DIR__ . '/config/session.php';

if (isset($_SESSION['user'])) {
    header('Location: /absensi/dashboard.php');
    exit;
}

header('Location: /absensi/login.php');
exit;
