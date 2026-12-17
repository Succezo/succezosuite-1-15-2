<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/security_guard.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/google/google_my_business.php';

require_once __DIR__ . '/../../includes/oauth-controller.php';
guard_integration_api('google', ['list']);
header('Content-Type: application/json');
try {
$pdo = Database::getConnection();
$adminId = getCurrentUserId($pdo);
$action = $_POST['action'] ?? $_GET['action'] ?? '';

$settings = get_admin_settings($adminId);
$token = $settings['gmb_access_token'] ?? '';

if (!$token && !in_array($action,['list','connect'],true)) json_response(['success'=>false,'error'=>'GMB not connected'],409);

$gmb = new GoogleMyBusiness($token, $settings['gmb_account'] ?? '', $settings['gmb_location'] ?? '');

switch ($action) {
    case 'connect':
        if (empty($_POST['token']) || !is_string($_POST['token'])) json_response(['error'=>'Access token is required'],422);
        set_setting($pdo,'gmb_access_token',$_POST['token'],$adminId);
        echo json_encode(['success' => true]);
        break;

    case 'reply':
        $reviewId = $_POST['review_id'] ?? '';
        $text = $_POST['text'] ?? '';
        $stmt = $pdo->prepare("SELECT location_name,review_id FROM gmb_reviews WHERE id=? AND admin_id=?");
        $stmt->execute([$reviewId, $adminId]);
        $review = $stmt->fetch();
        if (!$review) json_response(['error'=>'Review not found'],404);
        if (trim((string)$text)==='' || mb_strlen((string)$text)>4096 || empty($review['review_id'])) json_response(['error'=>'A valid review and reply are required'],422);
        $gmb->replyToReview($review['location_name'], $review['review_id'], $text);
        $pdo->prepare("UPDATE gmb_reviews SET reply=?, replied_at=NOW() WHERE id=? AND admin_id=?")->execute([$text, $reviewId,$adminId]);
        echo json_encode(['success' => true]);
        break;

    case 'sync':
        $stmt = $pdo->prepare("SELECT location_name FROM gmb_settings WHERE admin_id=? LIMIT 1");
        $stmt->execute([$adminId]);
        $loc = $stmt->fetch();
        $locName = $loc['location_name'] ?? ($settings['gmb_location'] ?? '');
        if ($locName) {
            $result = $gmb->syncReviewsToDB($pdo, $adminId, $locName);
            echo json_encode($result);
        } else {
            echo json_encode(['success' => false, 'error' => 'No location set']);
        }
        break;

    case 'list':
        $stmt = $pdo->prepare("SELECT * FROM gmb_reviews WHERE admin_id=? ORDER BY review_time DESC LIMIT 20");
        $stmt->execute([$adminId]);
        echo json_encode(['success' => true, 'reviews' => $stmt->fetchAll()]);
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
}
} catch (ProviderHttpFailure $e) { json_response(['success'=>false,'error'=>'Provider request failed'],502);
} catch (InvalidArgumentException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],422);
} catch (Throwable $e) { error_log('Integration operation failed: '.$e->getMessage()); json_response(['success'=>false,'error'=>'Integration operation failed'],500); }
