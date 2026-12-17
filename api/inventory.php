<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/inventory.php';
require_once __DIR__ . '/../includes/barcode.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'OPTIONS') {
    $pdo = Database::getConnection();
    $userId = getCurrentUserId($pdo);
    if (!$userId) { http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit; }
guard_api();
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'items':
            $filters = [
                'search' => $_GET['search'] ?? '',
                'category_id' => $_GET['category_id'] ?? '',
                'supplier_id' => $_GET['supplier_id'] ?? '',
                'low_stock' => isset($_GET['low_stock']),
                'active' => $_GET['active'] ?? null,
                'limit' => $_GET['limit'] ?? 100,
                'offset' => $_GET['offset'] ?? 0
            ];
            $items = Inventory::items($pdo, $filters);
            echo json_encode(['success' => true, 'items' => $items]);
            break;

        case 'item_create':
            requireCsrfToken();
            $id = Inventory::create($pdo, $_POST);
            audit_log($userId, 'item_create', 'inventory', $id, $_POST);
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'item_update':
            requireCsrfToken();
            Inventory::update($pdo, $_POST['id'], $_POST);
            audit_log($userId, 'item_update', 'inventory', $_POST['id'], $_POST);
            echo json_encode(['success' => true]);
            break;

        case 'item_delete':
            requireCsrfToken();
            Inventory::delete($pdo, $_POST['id']);
            audit_log($userId, 'item_delete', 'inventory', $_POST['id']);
            echo json_encode(['success' => true]);
            break;

        case 'stock_adjust':
            requireCsrfToken();
            Inventory::adjustStock($pdo, $_POST['item_id'], $_POST['quantity'], $_POST['type'], $_POST['reference_type'] ?? null, $_POST['reference_id'] ?? null, $_POST['notes'] ?? '', $userId);
            audit_log($userId, 'stock_adjust', 'inventory', $_POST['item_id'], $_POST);
            echo json_encode(['success' => true]);
            break;

        case 'movements':
            $itemId = $_GET['item_id'] ?? null;
            $movements = Inventory::getStockMovements($pdo, $itemId);
            echo json_encode(['success' => true, 'movements' => $movements]);
            break;

        case 'low_stock':
            $items = Inventory::getLowStock($pdo);
            echo json_encode(['success' => true, 'items' => $items]);
            break;

        case 'categories':
            $cats = Inventory::categories($pdo);
            echo json_encode(['success' => true, 'categories' => $cats]);
            break;

        case 'category_create':
            requireCsrfToken();
            $id = bin2hex(random_bytes(16));
            $stmt = $pdo->prepare("INSERT INTO categories (id, admin_id, name, description, sort_order) VALUES (?,?,?,?,?)");
            $stmt->execute([$id, $userId, sanitize($_POST['name'] ?? ''), sanitize($_POST['description'] ?? ''), (int)($_POST['sort_order'] ?? 0)]);
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'suppliers':
            $sups = Inventory::suppliers($pdo);
            echo json_encode(['success' => true, 'suppliers' => $sups]);
            break;

        case 'supplier_create':
            requireCsrfToken();
            $id = bin2hex(random_bytes(16));
            $stmt = $pdo->prepare("INSERT INTO suppliers (id, admin_id, name, email, phone, address, contact_person, notes) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->execute([$id, $userId, sanitize($_POST['name'] ?? ''), filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL), sanitize($_POST['phone'] ?? ''), sanitize($_POST['address'] ?? ''), sanitize($_POST['contact_person'] ?? ''), sanitize($_POST['notes'] ?? '')]);
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'stats':
            $stats = Inventory::stats($pdo);
            echo json_encode(['success' => true, 'stats' => $stats]);
            break;

        case 'import':
            requireCsrfToken();
            if (!empty($_FILES['csv']['tmp_name'])) {
                $handle = fopen($_FILES['csv']['tmp_name'], 'r');
                $imported = 0; $errors = [];
                $headers = fgetcsv($handle, escape: "");
                
                while (($row = fgetcsv($handle, escape: "")) !== false) {
                    try {
                        $data = array_combine($headers, $row);
                        Inventory::create($pdo, $data);
                        $imported++;
                    } catch (Exception $e) {
                        $errors[] = $e->getMessage();
                    }
                }
                fclose($handle);
                echo json_encode(['success' => true, 'imported' => $imported, 'errors' => $errors]);
            } else {
                echo json_encode(['success' => false, 'error' => 'No file uploaded']);
            }
            break;

        default:
            echo json_encode(['success' => true, 'endpoints' => ['items','item_create','item_update','item_delete','stock_adjust','movements','low_stock','categories','suppliers','stats','import']]);
    }
} catch (ResourceNotFound $e) { json_response(['success'=>false,'error'=>'Resource not found'],404);
} catch (InvalidArgumentException $e) { json_response(['success'=>false,'error'=>$e->getMessage()],422);
} catch (Throwable $e) { error_log('Inventory API failure: '.$e->getMessage()); json_response(['success'=>false,'error'=>'Inventory operation failed'],500); }
