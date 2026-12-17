<?php
/**
 * Payments API — handles all Indian payment gateways
 * Endpoints: orders, verify, webhook, refund, transactions
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/security_guard.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/payments/index.php';

header('Content-Type: application/json');

$pdo = Database::getConnection();
$adminId = getCurrentUserId($pdo);
$user = $adminId ? ['id' => $adminId] : null;

// Webhook endpoints skip CSRF but verify signatures
$isWebhook = false;
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$webhookGateway = '';
if (preg_match('#/api/payments/webhook/(\w+)#', $path, $m)) {
    $webhookGateway = $m[1];
    $isWebhook = true;
}

if (!$isWebhook) {
    guard_api();
}

$pm = new PaymentManager($pdo, $adminId);
$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'gateways':
            echo json_encode([
                'success' => true,
                'gateways' => $pm->getAvailableGateways(),
                'enabled' => $pm->getAvailableGateways()
            ]);
            break;

        case 'create_order':
            if ($_SERVER['REQUEST_METHOD']!=='POST') { header('Allow: POST'); json_response(['error'=>'POST required'],405); }
            requireCsrfToken();
            $gateway = sanitize($_POST['gateway'] ?? '');
            $invoiceId = sanitize($_POST['invoice_id'] ?? '');
            $amount = (float)($_POST['amount'] ?? 0);

            $stmt = $pdo->prepare("SELECT * FROM invoices WHERE id = ? AND admin_id = ?");
            $stmt->execute([$invoiceId, $adminId]);
            $invoice = $stmt->fetch();

            if (!$invoice) throw new ResourceNotFound('Invoice not found');

            $result = $pm->createPaymentOrder($gateway, $amount, $invoiceId, [
                'id' => $invoice['customer_id'],
                'name' => $invoice['customer_name'],
                'phone' => $invoice['customer_phone'],
                'email' => $invoice['customer_email'] ?? ''
            ]);

            echo json_encode($result);
            break;

        case 'verify':
            if ($_SERVER['REQUEST_METHOD']!=='POST') json_response(['error'=>'POST required'],405);
            $gateway=(string)($_POST['gateway'] ?? '');
            $txnId=(string)($_POST['txn_id'] ?? '');
            json_response($pm->verifyPayment($gateway,$txnId,(string)($_POST['payment_id'] ?? '')));
            break;

        case 'refund':
            if ($_SERVER['REQUEST_METHOD']!=='POST') json_response(['error'=>'POST required'],405);
            $result=$pm->requestRefund((string)($_POST['gateway'] ?? ''),(string)($_POST['payment_id'] ?? ''),(float)($_POST['amount'] ?? 0),
                (string)($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? $_POST['idempotency_key'] ?? ''),(string)($_POST['reason'] ?? ''));
            json_response($result,$result['status']==='completed' ? 200 : 202);
            break;

        case 'transactions':
            $stmt = $pdo->prepare("SELECT pt.*, i.invoice_number, i.customer_name FROM payment_transactions pt LEFT JOIN invoices i ON pt.invoice_id = i.id WHERE pt.admin_id = ? ORDER BY pt.created_at DESC LIMIT 100");
            $stmt->execute([$adminId]);
            echo json_encode(['success' => true, 'transactions' => $stmt->fetchAll()]);
            break;

        case 'upi_link':
            if ($_SERVER['REQUEST_METHOD']!=='POST') { header('Allow: POST'); json_response(['error'=>'POST required'],405); }
            $gateway = $pm->getGateway('upi');
            if (!$gateway) throw new Exception('UPI not configured');

            $invoiceId = sanitize($_POST['invoice_id'] ?? '');
            $stmt = $pdo->prepare("SELECT customer_name, customer_phone, balance_amount, currency, status FROM invoices WHERE id = ? AND admin_id = ?");
            $stmt->execute([$invoiceId, $adminId]);
            $invoice = $stmt->fetch();
            if (!$invoice) throw new ResourceNotFound('Invoice not found');
            if (($invoice['currency'] ?? 'INR') !== 'INR' || $invoice['status'] === 'cancelled' || (float)$invoice['balance_amount'] <= 0) throw new DomainException('Invoice cannot accept a UPI payment');
            $amount = (float)$invoice['balance_amount'];
            $result = $gateway->generatePaymentLink($amount, 'Invoice #' . $invoiceId, $invoice['customer_name']);
            echo json_encode($result);
            break;

        default:
            echo json_encode([
                'success' => true,
                'endpoints' => [
                    'gateways', 'create_order', 'verify', 'refund',
                    'transactions', 'upi_link', 'webhook/{gateway}'
                ]
            ]);
    }
} catch (ResourceNotFound $e) { json_response(['success'=>false,'error'=>'Resource not found'],404);
} catch (InvalidArgumentException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],422);
} catch (DomainException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],409);
} catch (Throwable $e) { error_log('Payment operation failed: '.$e->getMessage()); json_response(['success'=>false,'error'=>'Payment provider unavailable or request failed'],502); }
