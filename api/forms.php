<?php
require_once __DIR__ . '/../includes/security_guard.php';
$pdo = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET') {
    $user = require_auth();
    $stmt = $pdo->prepare('SELECT * FROM forms WHERE admin_id = ?');
    $stmt->execute([$user['id']]); json_response(['forms'=>$stmt->fetchAll()]);
}
if ($method !== 'POST') json_response(['error'=>'POST required'],405);
$input = get_json_input();
if (($input['action'] ?? '') === 'create') {
    $user = require_auth(); guard_api();
    $name = trim((string)($input['name'] ?? ''));
    if ($name === '' || !is_array($input['fields'] ?? null)) json_response(['error'=>'Name and fields are required'],400);
    $id = generate_token();
    $pdo->prepare('INSERT INTO forms (id, admin_id, name, title, fields, is_active) VALUES (?,?,?,?,?,1)')->execute([$id,$user['id'],$name,$name,json_encode($input['fields'])]);
    json_response(['success'=>true,'id'=>$id],201);
}
guard_public_booking();
check_rate_limit('form:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 60);
$stmt = $pdo->prepare('SELECT * FROM forms WHERE id = ? AND is_active = 1');
$stmt->execute([$input['form_id'] ?? '']); $form = $stmt->fetch();
if (!$form) json_response(['error'=>'Form not found'],404);
$data = [];
foreach (json_decode($form['fields'] ?? '[]', true) ?: [] as $field) {
    $key = $field['name'] ?? $field['id'] ?? '';
    $value = trim((string)($input['data'][$key] ?? $input[$key] ?? ''));
    if (!empty($field['required']) && $value === '') json_response(['error'=>($field['label'] ?? $key) . ' is required'],400);
    if (($field['type'] ?? '') === 'email' && $value !== '' && !filter_var($value,FILTER_VALIDATE_EMAIL)) json_response(['error'=>'Invalid email'],400);
    $data[$key] = substr($value,0,5000);
}
$id = generate_token();
$pdo->prepare('INSERT INTO form_submissions (id, form_id, admin_id, data) VALUES (?,?,?,?)')->execute([$id,$form['id'],$form['admin_id'],json_encode($data)]);
json_response(['success'=>true,'id'=>$id,'message'=>$form['success_message'] ?? 'Thank you!'],201);