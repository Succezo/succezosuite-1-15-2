<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/security_guard.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/microsoft/microsoft365.php';

require_once __DIR__ . '/../../includes/oauth-controller.php';
guard_integration_api('microsoft', ['list_teams']);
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

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'list_teams':
        $teams = $ms->listTeams();
        echo json_encode(['success' => true, 'teams' => $teams['value'] ?? []]);
        break;
    case 'create_meeting':
        $meeting = $ms->createTeamsMeeting(
            $_POST['subject'] ?? '',
            $_POST['start'] ?? '',
            $_POST['end'] ?? '',
            $_POST['attendees'] ?? []
        );
        $joinUrl = $meeting['joinWebUrl'] ?? '';
        if (!is_string($joinUrl) || !filter_var($joinUrl,FILTER_VALIDATE_URL) || parse_url($joinUrl,PHP_URL_SCHEME)!=='https') throw new ProviderHttpFailure('Provider did not return a meeting link');
        echo json_encode(['success' => true, 'join_url' => $joinUrl, 'meeting' => $meeting]);
        break;
    case 'send_message':
        $msg = $ms->sendTeamsMessage($_POST['team_id'], $_POST['channel_id'], $_POST['message']);
        if (empty($msg['id'])) throw new ProviderHttpFailure('Provider did not confirm a message');
        echo json_encode(['success' => true, 'result' => $msg]);
        break;
    default:
        echo json_encode(['success' => false]);
}
} catch (ProviderHttpFailure $e) { json_response(['success'=>false,'error'=>'Provider request failed'],502);
} catch (InvalidArgumentException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],422);
} catch (Throwable $e) { error_log('Integration operation failed: '.$e->getMessage()); json_response(['success'=>false,'error'=>'Integration operation failed'],500); }
