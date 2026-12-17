<?php
// Provider callbacks authenticate independently of browser sessions.
define('BOOKME_STATELESS', true);
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/payments/index.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') json_response(['error'=>'POST required'],405);
$gateway=(string)($_GET['gateway'] ?? '');
if (!in_array($gateway,['razorpay','phonepe','paytm'],true)) json_response(['error'=>'Unsupported gateway'],400);
$signature=$_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['HTTP_X_SIGNATURE'] ?? '';
if ($signature==='') json_response(['error'=>'Invalid signature'],401);
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>1048576) json_response(['error'=>'Payload too large'],413);
$body=file_get_contents('php://input',false,null,0,1048577);
if (strlen($body)>1048576) json_response(['error'=>'Payload too large'],413);
try {
    $event=json_decode($body,true,64,JSON_THROW_ON_ERROR);
    if (!is_array($event)) json_response(['error'=>'Invalid event'],400);
    $orderId=match ($gateway) {
        'razorpay'=>$event['payload']['payment']['entity']['order_id'] ?? '',
        'phonepe'=>$event['payload']['merchantOrderId'] ?? '',
        'paytm'=>$event['ORDERID'] ?? '',
    };
    if (!is_string($orderId) || $orderId==='') json_response(['error'=>'Invalid event'],400);
    $pdo=Database::getConnection();
    $stmt=$pdo->prepare('SELECT admin_id FROM payment_transactions WHERE gateway=? AND gateway_txn_id=? LIMIT 2');
    $stmt->execute([$gateway,$orderId]); $owners=$stmt->fetchAll(PDO::FETCH_COLUMN);
    if (count($owners)!==1 || !$owners[0]) json_response(['error'=>'Invalid event'],401);
    $pm=new PaymentManager($pdo,$owners[0]);
    if (!$pm->verifyWebhook($gateway,$body,$signature)) json_response(['error'=>'Invalid signature'],401);
    $supported=($gateway==='razorpay' && ($event['event'] ?? '')==='payment.captured')
        || ($gateway==='phonepe' && ($event['event'] ?? '')==='checkout.order.completed');
    if (!$supported) json_response(['success'=>true,'status'=>'ignored']);
    json_response($pm->handleWebhookEvent($gateway,$event));
} catch (JsonException) { json_response(['error'=>'Invalid JSON'],400);
} catch (DomainException $error) { error_log('Payment event requires reconciliation: '.$error->getMessage()); json_response(['error'=>'Event requires reconciliation'],409);
} catch (Throwable $error) { error_log('Payment callback failed: '.$error->getMessage()); json_response(['error'=>'Payment callback processing failed'],502); }
