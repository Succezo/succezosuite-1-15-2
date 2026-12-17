<?php
/**
 * BookMe V1.11 API — advanced operations.
 * Authenticated admin actions (POST requires CSRF via guard_api()).
 * The customer portal lookup is the only public action: it requires BOTH
 * email and phone to match, returns only that customer's own records, and
 * is rate-limited by guard_public_booking().
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/bookme-11.php';

header('Content-Type: application/json; charset=utf-8');
$pdo = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($_POST['action'] ?? '');
$input = get_json_input(); if (!is_array($input)) $input = [];
foreach ($_POST as $k => $v) if (!isset($input[$k])) $input[$k] = $v;

try {
    // Public: customer portal lookup only.
    if ($method === 'POST' && $action === 'portal-lookup') {
        guard_public_booking();
        json_response(BookMe11::portalLookup($pdo, (string)($input['email'] ?? ''), (string)($input['phone'] ?? '')));
    }
    $user = require_auth();
    $adminId = (string)$user['id'];
    // 1.15.1: authenticated mutations are rate-limited per business, so a
    // stolen session or a runaway script cannot hammer write endpoints.
    if ($method === 'POST' && function_exists('check_rate_limit')) check_rate_limit('v11:' . $adminId, 120, 60);
    BookMe11::ensureTables($pdo);
    // Branch scoping (Tier 3, now enforced): if this user is assigned to
    // specific branches, branch listings and reports show only those.
    // Admins/super_admins with no assignment see everything.
    $allowedBranches = null;
    if (!in_array($user['role'] ?? '', ['admin', 'super_admin'], true)) {
        $assigned = BookMe11::userBranches($pdo, $adminId, (string)$user['id']);
        if (!empty($assigned)) $allowedBranches = $assigned;
    }

    if ($method === 'GET') {
        switch ($action) {
            case 'branches': json_response(['branches' => BookMe11::branchReport($pdo, $adminId, $allowedBranches)]);
            case 'warehouses': json_response(['warehouses' => BookMe11::listWarehouses($pdo, $adminId)]);
            case 'trial-balance': json_response(['trial_balance' => BookMe11::trialBalance($pdo, $adminId)]);
            case 'profit-loss': json_response(BookMe11::profitLoss($pdo, $adminId));
            case 'balance-sheet': json_response(BookMe11::balanceSheet($pdo, $adminId));
            case 'expenses': json_response(['expenses' => BookMe11::listExpenses($pdo, $adminId)]);
            case 'payroll-runs': json_response(['runs' => BookMe11::listPayrollRuns($pdo, $adminId)]);
            case 'subscriptions': json_response(['subscriptions' => BookMe11::listSubscriptions($pdo, $adminId)]);
            case 'subscription-charges': json_response(['charges' => BookMe11::listSubscriptionCharges($pdo, $adminId)]);
            case 'saved-reports': json_response(['reports' => BookMe11::listSavedReports($pdo, $adminId)]);
            case 'report-run': json_response(BookMe11::runReport($pdo, $adminId, (string)($_GET['id'] ?? '')));
            case 'purchase-orders': json_response(['orders' => BookMe11::listPurchaseOrders($pdo, $adminId)]);
            case 'approvals': json_response(['approvals' => BookMe11::listApprovals($pdo, $adminId)]);
            case 'deals': json_response(['deals' => BookMe11::listDeals($pdo, $adminId), 'weighted_forecast' => BookMe11::weightedForecast($pdo, $adminId)]);
            case 'revenue-forecast': json_response(BookMe11::revenueForecast($pdo, $adminId));
            case 'gst-summary': json_response(BookMe11::gstSummary($pdo, $adminId, (int)($input['year'] ?? $_GET['year'] ?? date('Y')), (int)($input['month'] ?? $_GET['month'] ?? date('m'))));
            default: json_response(['error' => 'Unknown action'], 404);
        }
    }

    if ($method === 'POST') {
        guard_api();
        switch ($action) {
            case 'branch-create': json_response(['id' => BookMe11::createBranch($pdo, $adminId, $input)], 201);
            case 'branch-stock': BookMe11::setBranchStock($pdo, $adminId, (string)($input['branch_id'] ?? ''), (string)($input['product_id'] ?? ''), (int)($input['stock'] ?? 0)); json_response(['ok' => true]);
            case 'warehouse-create': json_response(['id' => BookMe11::createWarehouse($pdo, $adminId, (string)($input['name'] ?? ''), (string)($input['address'] ?? ''))], 201);
            case 'warehouse-transfer': BookMe11::transferStock($pdo, $adminId, (string)($input['product_id'] ?? ''), (string)($input['from'] ?? ''), (string)($input['to'] ?? ''), (int)($input['qty'] ?? 0)); json_response(['ok' => true]);
            case 'journal-create': json_response(['id' => BookMe11::createJournal($pdo, $adminId, (string)($input['date'] ?? date('Y-m-d')), (string)($input['memo'] ?? ''), (array)($input['lines'] ?? []))], 201);
            case 'expense-create': json_response(['id' => BookMe11::createExpense($pdo, $adminId, $input)], 201);
            case 'attendance': BookMe11::markAttendance($pdo, $adminId, (string)($input['staff_id'] ?? ''), (string)($input['date'] ?? date('Y-m-d')), (float)($input['hours'] ?? 0), (string)($input['status'] ?? 'present')); json_response(['ok' => true]);
            case 'payroll-run': json_response(BookMe11::createPayrollRun($pdo, $adminId, (string)($input['period'] ?? ''), (array)($input['items'] ?? [])), 201);
            case 'subscription-create': json_response(['id' => BookMe11::createSubscription($pdo, $adminId, $input)], 201);
            case 'subscription-billing': json_response(['charges_created' => BookMe11::billingRun($pdo, $adminId)]);
            case 'subscription-cancel': $ok = BookMe11::cancelSubscription($pdo, $adminId, (string)($input['id'] ?? '')); if (!$ok) json_response(['error' => 'Subscription not found, or already cancelled'], 404); json_response(['cancelled' => true]);
            case 'charge-to-invoice': json_response(BookMe11::chargeToInvoice($pdo, $adminId, (string)($input['charge_id'] ?? '')));
            case 'online-payment': {
                $settings = function_exists('get_admin_settings') ? get_admin_settings($adminId) : [];
                json_response(BookMe11::initiateOnlinePayment($settings, (float)($input['amount'] ?? 0), (string)($input['currency'] ?? 'INR')));
            }
            case 'po-create': json_response(BookMe11::createPurchaseOrder($pdo, $adminId, (string)($input['supplier'] ?? ''), (array)($input['items'] ?? [])), 201);
            case 'po-receive': json_response(BookMe11::receivePurchaseOrder($pdo, $adminId, (string)($input['po_id'] ?? '')));
            case 'approval-request': json_response(['id' => BookMe11::requestApproval($pdo, $adminId, (string)($input['kind'] ?? ''), (string)($input['entity_id'] ?? '') ?: null, (float)($input['amount'] ?? 0), (string)($input['reason'] ?? ''))], 201);
            case 'approval-decide': json_response(BookMe11::decideApproval($pdo, $adminId, (string)($input['id'] ?? ''), $adminId, (string)($input['decision'] ?? '')));
            case 'deal-create': json_response(['id' => BookMe11::createDeal($pdo, $adminId, $input)], 201);
            case 'deal-move': json_response(BookMe11::moveDeal($pdo, $adminId, (string)($input['id'] ?? ''), (string)($input['stage'] ?? '')));
            case 'rate-set': BookMe11::setRate($pdo, $adminId, (string)($input['currency'] ?? ''), (float)($input['rate'] ?? 0)); json_response(['ok' => true]);
            case 'convert': json_response(['converted' => BookMe11::convert($pdo, $adminId, (float)($input['amount'] ?? 0), (string)($input['from'] ?? ''), (string)($input['to'] ?? ''))]);
            case 'role-permissions': json_response(['id' => BookMe11::saveRolePermissions($pdo, $adminId, (string)($input['role'] ?? ''), (array)($input['permissions'] ?? []))], 201);
            case 'user-branch': BookMe11::assignUserBranch($pdo, $adminId, (string)($input['user_id'] ?? ''), (string)($input['branch_id'] ?? '')); json_response(['ok' => true]);
            case 'report-save': json_response(['id' => BookMe11::saveReport($pdo, $adminId, (string)($input['name'] ?? ''), (string)($input['type'] ?? ''), (array)($input['filters'] ?? []))], 201);
            default: json_response(['error' => 'Unknown action'], 404);
        }
    }
    json_response(['error' => 'Method not allowed'], 405);
} catch (InvalidArgumentException $e) { json_response(['error' => $e->getMessage()], 400); }
catch (DomainException $e) { json_response(['error' => $e->getMessage()], 409); }
catch (Throwable $e) { error_log('BookMe v11: ' . $e->getMessage()); json_response(['error' => 'Request failed'], 500); }
