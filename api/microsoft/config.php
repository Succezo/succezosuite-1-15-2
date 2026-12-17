<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/security_guard.php';
require_once __DIR__ . '/../../includes/functions.php';

require_once __DIR__ . '/../../includes/oauth-controller.php';
guard_integration_api('microsoft', []);
header('Content-Type: application/json');
$pdo = Database::getConnection();
$adminId = getCurrentUserId($pdo);
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$input=get_json_input();
$action=$input['action'] ?? $action;

switch ($action) {
    case 'save_config':
        $fields = ['ms_client_id', 'ms_client_secret', 'ms_tenant_id', 'ms_redirect_uri'];
        $values=[];
        foreach ($fields as $field) {
            if (isset($input[$field])) {
                if (!is_string($input[$field])) json_response(['error'=>'Invalid OAuth configuration'],422);
                if ($field==='ms_client_secret' && $input[$field]==='') continue;
                if ($field==='ms_redirect_uri' && $input[$field]!==OAuthConnections::callback('microsoft')) json_response(['error'=>'Use the callback URL shown in the Microsoft connection page'],422);
                if ($field==='ms_tenant_id' && !preg_match('/^[a-zA-Z0-9.-]{1,255}$/D',trim($input[$field]))) json_response(['error'=>'Invalid Microsoft tenant'],422);
                $values[$field]=$input[$field];
            }
        }
        $pdo->beginTransaction();
        try {
            foreach ($values as $key=>$value) set_setting($pdo,$key,$value,$adminId);
            audit_log($adminId,'oauth.configuration_updated','microsoft');
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Microsoft configuration update failed: '.$e->getMessage());
            json_response(['success'=>false,'error'=>'Configuration could not be saved'],500);
        }
        echo json_encode(['success' => true, 'message' => 'Configuration saved']);
        break;
    default:
        echo json_encode(['success' => false]);
}
