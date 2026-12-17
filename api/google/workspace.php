<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/security_guard.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/google/google_workspace.php';

require_once __DIR__ . '/../../includes/oauth-controller.php';
guard_integration_api('google', ['test','list_drive']);
header('Content-Type: application/json');
try {
$pdo = Database::getConnection();
$adminId = getCurrentUserId($pdo);
$action = $_GET['action'] ?? '';

$settings = get_admin_settings($adminId);
$token = integration_access_token('google', $adminId);

if (!$token) { echo json_encode(['success' => false, 'error' => 'Not connected']); exit; }

$gw = new GoogleWorkspace(
    $settings['google_client_id'] ?? '',
    $settings['google_client_secret'] ?? '',
    rtrim(($settings['site_url'] ?? $_SERVER['HTTP_HOST']), '/') . '/api/google/auth/callback',
    $token
);

$result = ['success' => true];

switch ($action) {
    case 'test':
        $service = $_GET['service'] ?? 'gmail';
        $profile = $gw->getProfile();
        $result['message'] = $profile['name'] ?? 'Connected: ' . $service;
        break;
    case 'sync_contacts':
        $result = $gw->syncContacts($pdo, $adminId);
        break;
    case 'sync_calendar':
        $events = $gw->listCalendarEvents(20);
        $synced = 0;
        foreach ($events['items'] ?? [] as $event) {
            $stmt = $pdo->prepare("INSERT IGNORE INTO external_events (id, admin_id, source, external_id, title, start_time, end_time, created_at) VALUES (?,?,?,?,?,?,?,NOW())");
            $stmt->execute([bin2hex(random_bytes(16)), $adminId, 'google_calendar', $event['id'] ?? '', $event['summary'] ?? '', $event['start']['dateTime'] ?? '', $event['end']['dateTime'] ?? '']);
            $synced++;
        }
        $result['synced'] = $synced;
        break;
    case 'list_drive':
        $result['files'] = $gw->listFiles();
        break;
    default:
        $result['success'] = false;
        $result['error'] = 'Unknown action';
}

echo json_encode($result);
} catch (ProviderHttpFailure $e) { json_response(['success'=>false,'error'=>'Provider request failed'],502);
} catch (InvalidArgumentException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],422);
} catch (DomainException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],409);
} catch (Throwable $e) { error_log('Integration operation failed: '.$e->getMessage()); json_response(['success'=>false,'error'=>'Integration operation failed'],500); }
