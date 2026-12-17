<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/security_guard.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/microsoft/microsoft365.php';

require_once __DIR__ . '/../../includes/oauth-controller.php';
guard_integration_api('microsoft', ['list','list_drives','list_files']);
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
$siteId = $_GET['site_id'] ?? '';
$driveId = $_GET['drive_id'] ?? '';

switch ($action) {
    case 'list':
        $sites = $ms->listSharePointSites();
        echo json_encode(['success' => true, 'sites' => $sites['value'] ?? []]);
        break;
    case 'list_drives':
        $drives = $ms->graphApi('/sites/' . $siteId . '/drives');
        echo json_encode(['success' => true, 'drives' => $drives['value'] ?? []]);
        break;
    case 'list_files':
        $files = $ms->graphApi('/sites/' . $siteId . '/drives/' . $driveId . '/root/children?$top=50');
        echo json_encode(['success' => true, 'files' => $files['value'] ?? []]);
        break;
    default:
        echo json_encode(['success' => false]);
}
} catch (ProviderHttpFailure $e) { json_response(['success'=>false,'error'=>'Provider request failed'],502);
} catch (InvalidArgumentException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],422);
} catch (Throwable $e) { error_log('Integration operation failed: '.$e->getMessage()); json_response(['success'=>false,'error'=>'Integration operation failed'],500); }
