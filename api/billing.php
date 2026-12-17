<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/billing.php';
require_once __DIR__ . '/../includes/barcode.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
guard_api();

$pdo = Database::getConnection();
$userId = getCurrentUserId($pdo);
if (!$userId && $_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit; }

$action = $_GET['action'] ?? '';
if (in_array($action,['invoice_create','invoice_update','payment','tax_create'],true) && ($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') {
    header('Allow: POST'); json_response(['error'=>'POST required'],405);
}

try {
    switch ($action) {
        case 'invoices':
            $invoices = Billing::invoices($pdo, (string)($_GET['status'] ?? ''));
            echo json_encode(['success' => true, 'invoices' => $invoices]);
            break;
        case 'invoice':
            $id = $_GET['id'] ?? '';
            $inv = Billing::getInvoice($pdo, $id);
            if (!$inv) throw new ResourceNotFound('Invoice not found');
            echo json_encode(['success' => true, 'invoice' => $inv]);
            break;
        case 'invoice_create':
            requireCsrfToken();
            $result = Billing::createInvoice($pdo, $_POST, $userId);
            echo json_encode(['success' => true, 'invoice' => $result]);
            break;
        case 'invoice_update':
            requireCsrfToken();
            $id = $_POST['id'];
            require_owned_record($pdo, 'invoices', (string)$id, $userId);
            if (!empty($_POST['customer_id'])) require_owned_record($pdo, 'customers', (string)$_POST['customer_id'], $userId);
            $allowed = ['customer_id','customer_name','customer_phone','customer_email','billing_address','shipping_address','notes','terms_conditions','due_date'];
            $updates = []; $params = [];
            foreach ($allowed as $f) { if (isset($_POST[$f])) { $updates[] = "$f = ?"; $params[] = $_POST[$f]; } }
            if ($updates) { $params[] = $id; $params[] = $userId; $pdo->prepare("UPDATE invoices SET " . implode(',', $updates) . " WHERE id = ? AND admin_id = ?")->execute($params); }
            echo json_encode(['success' => true]);
            break;
        case 'payment':
            requireCsrfToken();
            $invoiceId=$_POST['invoice_id'] ?? '';
            if (!is_string($invoiceId) || $invoiceId==='' || strlen($invoiceId)>64) throw new InvalidArgumentException('Invoice ID required');
            Billing::updatePayment($pdo,$invoiceId,$_POST['amount'] ?? '',$_POST['method'] ?? 'cash',null,$_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? $_POST['idempotency_key'] ?? null);
            echo json_encode(['success' => true]);
            break;
        case 'stats':
            echo json_encode(['success' => true, 'stats' => Billing::billingStats($pdo)]);
            break;
        case 'pending':
            echo json_encode(['success' => true, 'invoices' => Billing::getPending($pdo)]);
            break;
        case 'overdue':
            echo json_encode(['success' => true, 'invoices' => Billing::getOverdue($pdo)]);
            break;
        case 'tax_rates':
            $stmt = $pdo->prepare("SELECT * FROM tax_rates WHERE admin_id=? ORDER BY rate"); $stmt->execute([$userId]); echo json_encode(['success' => true, 'rates' => $stmt->fetchAll()]);
            break;
        case 'tax_create':
            requireCsrfToken();
            $id = bin2hex(random_bytes(16));
            $pdo->prepare("INSERT INTO tax_rates (id, admin_id, name, rate, is_active) VALUES (?,?,?,?,?)")->execute([$id, $userId, sanitize($_POST['name'] ?? ''), (float)($_POST['rate'] ?? 0), 1]);
            echo json_encode(['success' => true, 'id' => $id]);
            break;
        default:
            echo json_encode(['success' => true, 'endpoints' => ['invoices','invoice','invoice_create','payment','stats','pending','overdue','tax_rates']]);
    }
} catch (ResourceNotFound $e) { json_response(['success'=>false,'error'=>'Resource not found'],404);
} catch (InvalidArgumentException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],422);
} catch (DomainException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],409);
} catch (Throwable $e) { error_log('Billing API failure: '.$e->getMessage()); json_response(['success'=>false,'error'=>'Billing operation failed'],500); }
