<?php
// Legacy login URL shares all current authentication controls.
$_GET['action'] = 'login';
require __DIR__ . '/../api/auth.php';
