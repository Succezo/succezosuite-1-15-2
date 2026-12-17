<?php
require_once __DIR__ . '/includes/functions.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') json_response(['error'=>'POST required'],405);
verify_csrf_token();
logout_session();
header('Location: /login.php');
exit;
