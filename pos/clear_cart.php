<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/authorization.php';
require_auth();
require_account_access('pos', true);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    json_response(['error'=>'Use POST to clear the cart'],405);
}
requireCsrfToken();
$_SESSION['cart'] = [];
header('Location: /pos/index.php',true,303);
exit;
