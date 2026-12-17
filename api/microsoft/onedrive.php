<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/security_guard.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/microsoft/microsoft365.php';

require_once __DIR__ . '/../../includes/oauth-controller.php';
guard_integration_api('microsoft', ['list']);
header('Content-Type: application/json');
try {
$pdo = Database::getConnection();
$adminId = getCurrentUserId($pdo);
$settings = get_admin_settings($adminId);

$token = integration_access_token('microsoft', $adminId);
if (!$token) { echo json_encode(['success' => false, 'error' => 'Not connected']); exit; }

$ms = new Microsoft365(
    $settings['ms_client_id'] ?? '', $settings['ms_client_secret'] ?? '',
    $settings['ms_tenant_id'] ?? 'common', '', $token
);

$action = $_GET['action'] ?? 'list';

switch ($action) {
    case 'list':
        $files = $ms->listDriveFiles(20);
        echo json_encode(['success' => true, 'files' => $files['value'] ?? []]);
        break;
    case 'upload':
        if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($_FILES['file']['tmp_name']) || filesize($_FILES['file']['tmp_name'])>10485760) json_response(['error'=>'A complete upload up to 10 MB is required'],422);
        $content = file_get_contents($_FILES['file']['tmp_name']);
        $result = $ms->uploadFile(basename(str_replace('\\','/',$_FILES['file']['name'])), $content);
        if (empty($result['id'])) throw new ProviderHttpFailure('Provider did not confirm a file');
        echo json_encode(['success' => true, 'result' => $result]);
        break;
    default:
        echo json_encode(['success' => false]);
}
} catch (ProviderHttpFailure $e) { json_response(['success'=>false,'error'=>'Provider request failed'],502);
} catch (InvalidArgumentException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],422);
} catch (Throwable $e) { error_log('Integration operation failed: '.$e->getMessage()); json_response(['success'=>false,'error'=>'Integration operation failed'],500); }
