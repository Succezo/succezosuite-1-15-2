<?php
/**
 * BookMe V1.11 — Advanced business operations (Tier 1 + Tier 2 + Tier 3).
 *
 * All new state lives in bm11_* tables (see database/schema_1_11.sql),
 * created on demand by ensureTables() so a database without the migration
 * degrades to empty results instead of errors. Nothing in the existing
 * modules is rewritten: branches, warehouses, journals, payroll,
 * subscriptions, purchase orders, approvals, deals and rates are new
 * records that reference existing ids (admin, product, staff) without
 * foreign keys, so an existing database never breaks.
 *
 * Honesty rules kept from earlier versions:
 * - A journal entry is only saved when debits == credits (within 0.01);
 *   an unbalanced entry is rejected, never silently fixed.
 * - A subscription billing run records charges as 'due', never 'paid':
 *   no money moves without a real gateway payment, and the gateway
 *   initiation below fails visibly when no keys are configured.
 * - Online payment initiation uses the business's own Razorpay keys from
 *   Settings (the same keys the V1.3 gateway-check validates). Without
 *   them it returns provider_not_configured and records nothing.
 */
final class BookMe11
{
    public static function ensureTables(PDO $pdo): void
    {
        $tables = [
            "CREATE TABLE IF NOT EXISTS bm11_branches (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, name VARCHAR(200) NOT NULL, address TEXT, phone VARCHAR(50), is_active TINYINT(1) DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_branch_stock (branch_id VARCHAR(64) NOT NULL, product_id VARCHAR(64) NOT NULL, stock INT NOT NULL DEFAULT 0, PRIMARY KEY (branch_id, product_id))",
            "CREATE TABLE IF NOT EXISTS bm11_warehouses (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, name VARCHAR(200) NOT NULL, address TEXT, is_active TINYINT(1) DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_warehouse_stock (warehouse_id VARCHAR(64) NOT NULL, product_id VARCHAR(64) NOT NULL, stock INT NOT NULL DEFAULT 0, PRIMARY KEY (warehouse_id, product_id))",
            "CREATE TABLE IF NOT EXISTS bm11_stock_transfers (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, product_id VARCHAR(64) NOT NULL, from_warehouse VARCHAR(64) NOT NULL, to_warehouse VARCHAR(64) NOT NULL, qty INT NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_accounts (code VARCHAR(20) NOT NULL, admin_id VARCHAR(64) NOT NULL, name VARCHAR(200) NOT NULL, type VARCHAR(20) NOT NULL, PRIMARY KEY (code, admin_id))",
            "CREATE TABLE IF NOT EXISTS bm11_journal_entries (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, entry_date DATE NOT NULL, memo VARCHAR(500), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_journal_lines (id VARCHAR(64) PRIMARY KEY, entry_id VARCHAR(64) NOT NULL, account_code VARCHAR(20) NOT NULL, debit DECIMAL(12,2) NOT NULL DEFAULT 0, credit DECIMAL(12,2) NOT NULL DEFAULT 0)",
            "CREATE TABLE IF NOT EXISTS bm11_expenses (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, expense_date DATE NOT NULL, category VARCHAR(100) NOT NULL, vendor VARCHAR(200), amount DECIMAL(12,2) NOT NULL, branch_id VARCHAR(64), note TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_attendance (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, staff_id VARCHAR(64) NOT NULL, work_date DATE NOT NULL, hours DECIMAL(5,2) NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'present')",
            "CREATE TABLE IF NOT EXISTS bm11_payroll_runs (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, period VARCHAR(20) NOT NULL, total_net DECIMAL(12,2) NOT NULL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_payroll_items (id VARCHAR(64) PRIMARY KEY, run_id VARCHAR(64) NOT NULL, staff_id VARCHAR(64) NOT NULL, base_pay DECIMAL(12,2) NOT NULL DEFAULT 0, overtime_pay DECIMAL(12,2) NOT NULL DEFAULT 0, deductions DECIMAL(12,2) NOT NULL DEFAULT 0, net_pay DECIMAL(12,2) NOT NULL DEFAULT 0)",
            "CREATE TABLE IF NOT EXISTS bm11_subscriptions (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, customer_name VARCHAR(200) NOT NULL, customer_email VARCHAR(200), amount DECIMAL(12,2) NOT NULL, interval_unit VARCHAR(20) NOT NULL DEFAULT 'monthly', next_charge_date DATE NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_subscription_charges (id VARCHAR(64) PRIMARY KEY, subscription_id VARCHAR(64) NOT NULL, amount DECIMAL(12,2) NOT NULL, due_date DATE NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'due')",
            "CREATE TABLE IF NOT EXISTS bm11_purchase_orders (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, supplier_name VARCHAR(200) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft', total DECIMAL(12,2) NOT NULL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_po_items (id VARCHAR(64) PRIMARY KEY, po_id VARCHAR(64) NOT NULL, product_id VARCHAR(64) NOT NULL, qty INT NOT NULL, unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0)",
            "CREATE TABLE IF NOT EXISTS bm11_approvals (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, kind VARCHAR(50) NOT NULL, entity_id VARCHAR(64), amount DECIMAL(12,2) NOT NULL DEFAULT 0, reason TEXT, status VARCHAR(20) NOT NULL DEFAULT 'pending', decided_by VARCHAR(64), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_deals (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, title VARCHAR(200) NOT NULL, customer_name VARCHAR(200), value DECIMAL(12,2) NOT NULL DEFAULT 0, probability INT NOT NULL DEFAULT 50, stage VARCHAR(30) NOT NULL DEFAULT 'lead', created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_rates (admin_id VARCHAR(64) NOT NULL, currency VARCHAR(10) NOT NULL, rate_per_base DECIMAL(12,6) NOT NULL, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (admin_id, currency))",
            "CREATE TABLE IF NOT EXISTS bm11_role_permissions (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, role_name VARCHAR(100) NOT NULL, permissions TEXT NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "CREATE TABLE IF NOT EXISTS bm11_user_branches (admin_id VARCHAR(64) NOT NULL, user_id VARCHAR(64) NOT NULL, branch_id VARCHAR(64) NOT NULL, PRIMARY KEY (admin_id, user_id, branch_id))",
            "CREATE TABLE IF NOT EXISTS bm11_saved_reports (id VARCHAR(64) PRIMARY KEY, admin_id VARCHAR(64) NOT NULL, name VARCHAR(200) NOT NULL, report_type VARCHAR(50) NOT NULL, filters TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
        ];
        foreach ($tables as $sql) { try { $pdo->exec($sql); } catch (Throwable) {} }
        // Indexes for the tenant-scoped lists above. Plain CREATE INDEX in
        // try/catch keeps this portable: MySQL has no IF NOT EXISTS for
        // indexes, so a duplicate on an existing DB is swallowed here.
        $indexes = [
            "CREATE INDEX bm11_idx_journal_entries_admin ON bm11_journal_entries (admin_id)",
            "CREATE INDEX bm11_idx_journal_lines_entry ON bm11_journal_lines (entry_id)",
            "CREATE INDEX bm11_idx_expenses_admin ON bm11_expenses (admin_id)",
            "CREATE INDEX bm11_idx_attendance_admin ON bm11_attendance (admin_id)",
            "CREATE INDEX bm11_idx_payroll_items_run ON bm11_payroll_items (run_id)",
            "CREATE INDEX bm11_idx_subscriptions_admin ON bm11_subscriptions (admin_id)",
            "CREATE INDEX bm11_idx_charges_sub ON bm11_subscription_charges (subscription_id)",
            "CREATE INDEX bm11_idx_po_items_po ON bm11_po_items (po_id)",
            "CREATE INDEX bm11_idx_transfers_admin ON bm11_stock_transfers (admin_id)",
            "CREATE INDEX bm11_idx_approvals_admin ON bm11_approvals (admin_id)",
            "CREATE INDEX bm11_idx_deals_admin ON bm11_deals (admin_id)",
            "CREATE INDEX bm11_idx_reports_admin ON bm11_saved_reports (admin_id)",
        ];
        foreach ($indexes as $sql) { try { $pdo->exec($sql); } catch (Throwable) {} }
    }

    private static function uuid(): string { return bin2hex(random_bytes(16)); }

    /** Audit trail for operations mutations. Never breaks the mutation:
     * audit_log is optional (standalone use), and the audit table may not
     * exist on a fresh harness DB — both cases are swallowed here, while
     * production writes go to the same audit_log the rest of the app uses. */
    private static function audit(PDO $pdo, string $adminId, string $action, string $entity, string $id): void
    {
        if (!function_exists('audit_log')) return;
        try { audit_log($adminId, $action, $entity, $id, [], $pdo); } catch (Throwable) {}
    }

    /** Portable upsert (MySQL and SQLite): INSERT, and on a duplicate-key
     * error fall back to UPDATE. ON DUPLICATE KEY UPDATE is MySQL-only
     * and would break any SQLite-backed test or install. */
    private static function upsert(PDO $pdo, string $insertSql, array $insertParams, string $updateSql, array $updateParams): void
    {
        try { $pdo->prepare($insertSql)->execute($insertParams); }
        catch (PDOException $e) {
            if (str_starts_with((string)$e->getCode(), '23')) $pdo->prepare($updateSql)->execute($updateParams);
            else throw $e;
        }
    }
    private static function today(): string { return date('Y-m-d'); }

    private static function assertProduct(PDO $pdo, string $adminId, string $productId): void
    {
        try { $s = $pdo->prepare("SELECT COUNT(*) FROM products WHERE id=? AND admin_id=?"); $s->execute([$productId, $adminId]); if ((int)$s->fetchColumn() === 0) throw new DomainException('Product not found for this business'); }
        catch (DomainException $e) { throw $e; } catch (Throwable) {}
    }

    private static function assertStaff(PDO $pdo, string $adminId, string $staffId): void
    {
        try { $s = $pdo->prepare("SELECT COUNT(*) FROM staff WHERE id=? AND admin_id=?"); $s->execute([$staffId, $adminId]); if ((int)$s->fetchColumn() === 0) throw new DomainException('Staff member not found for this business'); }
        catch (DomainException $e) { throw $e; } catch (Throwable) {}
    }
    private static function now(): string { return date('Y-m-d H:i:s'); }

    // ---------------- Tier 1: branches ----------------
    public static function createBranch(PDO $pdo, string $adminId, array $data): string
    {
        self::ensureTables($pdo);
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') throw new InvalidArgumentException('Branch name is required');
        $id = self::uuid();
        $pdo->prepare("INSERT INTO bm11_branches (id, admin_id, name, address, phone, is_active) VALUES (?,?,?,?,?,1)")
            ->execute([$id, $adminId, $name, (string)($data['address'] ?? ''), (string)($data['phone'] ?? '')]);
        self::audit($pdo, $adminId, 'branch.create', 'branch', $id);
        return $id;
    }

    public static function listBranches(PDO $pdo, string $adminId, ?array $allowedIds = null): array
    {
        self::ensureTables($pdo);
        try {
            $s = $pdo->prepare("SELECT * FROM bm11_branches WHERE admin_id=? ORDER BY created_at"); $s->execute([$adminId]);
            $rows = $s->fetchAll();
            if ($allowedIds !== null) $rows = array_values(array_filter($rows, fn($r) => in_array((string)$r['id'], $allowedIds, true)));
            return $rows;
        } catch (Throwable) { return []; }
    }

    public static function setBranchStock(PDO $pdo, string $adminId, string $branchId, string $productId, int $stock): void
    {
        self::ensureTables($pdo);
        $chk = $pdo->prepare("SELECT COUNT(*) FROM bm11_branches WHERE id=? AND admin_id=?"); $chk->execute([$branchId, $adminId]);
        if ((int)$chk->fetchColumn() === 0) throw new DomainException('Branch not found');
        self::assertProduct($pdo, $adminId, $productId);
        if ($stock < 0) throw new InvalidArgumentException('Stock cannot be negative');
        self::upsert($pdo,
            "INSERT INTO bm11_branch_stock (branch_id, product_id, stock) VALUES (?,?,?)", [$branchId, $productId, $stock],
            "UPDATE bm11_branch_stock SET stock=? WHERE branch_id=? AND product_id=?", [$stock, $branchId, $productId]);
        self::audit($pdo, $adminId, 'branch.stock_set', 'branch', $branchId);
    }

    /** Per-branch booking counts. Bookings gain a branch_id column from
     * schema_1_11.sql; on a database without it, counts fall back to 0
     * instead of erroring, so the report never breaks an unmigrated DB. */
    public static function branchReport(PDO $pdo, string $adminId, ?array $allowedIds = null): array
    {
        $branches = self::listBranches($pdo, $adminId, $allowedIds);
        $counts = [];
        try {
            $s = $pdo->prepare("SELECT branch_id, COUNT(*) c FROM bookings WHERE admin_id=? AND branch_id IS NOT NULL GROUP BY branch_id");
            $s->execute([$adminId]);
            foreach ($s->fetchAll() as $r) $counts[(string)$r['branch_id']] = (int)$r['c'];
        } catch (Throwable) {}
        foreach ($branches as &$b) $b['bookings'] = $counts[(string)$b['id']] ?? 0;
        return $branches;
    }

    // ---------------- Tier 1: accounting ----------------
    public static function chartOfAccounts(): array
    {
        return [
            ['1000', 'Cash', 'asset'], ['1100', 'Bank', 'asset'], ['1200', 'Accounts Receivable', 'asset'],
            ['2000', 'Accounts Payable', 'liability'], ['2100', 'Tax Payable', 'liability'],
            ['3000', 'Owner Capital', 'equity'],
            ['4000', 'Sales Revenue', 'income'], ['4100', 'Service Revenue', 'income'],
            ['5000', 'Cost of Sales', 'expense'], ['6000', 'Rent', 'expense'],
            ['6100', 'Salaries & Wages', 'expense'], ['6200', 'Utilities', 'expense'], ['6300', 'Purchases', 'expense'],
        ];
    }

    public static function ensureAccounts(PDO $pdo, string $adminId): void
    {
        self::ensureTables($pdo);
        foreach (self::chartOfAccounts() as [$code, $name, $type]) {
            try { $pdo->prepare("INSERT INTO bm11_accounts (code, admin_id, name, type) VALUES (?,?,?,?)")->execute([$code, $adminId, $name, $type]); }
            catch (Throwable) {}
        }
    }

    /** A journal entry is saved only when debits == credits (within 0.01).
     * Lines: [['account_code'=>..., 'debit'=>x, 'credit'=>y], ...]. */
    public static function createJournal(PDO $pdo, string $adminId, string $date, string $memo, array $lines): string
    {
        self::ensureTables($pdo); self::ensureAccounts($pdo, $adminId);
        if (count($lines) < 2) throw new InvalidArgumentException('A journal entry needs at least two lines');
        // Every line must reference a real account in this business's chart.
        $valid = [];
        $acc = $pdo->prepare("SELECT code FROM bm11_accounts WHERE admin_id=?"); $acc->execute([$adminId]);
        foreach ($acc->fetchAll() as $r) $valid[(string)$r['code']] = true;
        foreach ($lines as $l) { if (!isset($valid[(string)($l['account_code'] ?? '')])) throw new DomainException('Unknown account code: ' . (string)($l['account_code'] ?? '')); }
        $debit = 0.0; $credit = 0.0;
        foreach ($lines as $l) {
            $d = (float)($l['debit'] ?? 0); $c = (float)($l['credit'] ?? 0);
            if ($d < 0 || $c < 0 || ($d > 0 && $c > 0)) throw new InvalidArgumentException('Each line must be debit-only or credit-only, never negative or both');
            $debit += $d; $credit += $c;
        }
        if (abs($debit - $credit) > 0.01) throw new DomainException(sprintf('Unbalanced entry: debits %.2f, credits %.2f', $debit, $credit));
        $pdo->beginTransaction();
        try {
            $id = self::uuid();
            $pdo->prepare("INSERT INTO bm11_journal_entries (id, admin_id, entry_date, memo) VALUES (?,?,?,?)")->execute([$id, $adminId, $date, $memo]);
            foreach ($lines as $l) {
                $pdo->prepare("INSERT INTO bm11_journal_lines (id, entry_id, account_code, debit, credit) VALUES (?,?,?,?,?)")
                    ->execute([self::uuid(), $id, (string)$l['account_code'], (float)($l['debit'] ?? 0), (float)($l['credit'] ?? 0)]);
            }
            $pdo->commit();
            self::audit($pdo, $adminId, 'journal.create', 'journal', $id);
            return $id;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function trialBalance(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo); self::ensureAccounts($pdo, $adminId);
        $out = [];
        try {
            // Join through the entry (not just the code) so one admin's
            // lines can never leak into another admin's trial balance.
            $s = $pdo->prepare("SELECT a.code, a.name, a.type, COALESCE(SUM(l.debit),0) d, COALESCE(SUM(l.credit),0) c FROM bm11_accounts a LEFT JOIN bm11_journal_entries e ON e.admin_id=a.admin_id LEFT JOIN bm11_journal_lines l ON l.entry_id=e.id AND l.account_code=a.code WHERE a.admin_id=? GROUP BY a.code, a.name, a.type ORDER BY a.code");
            $s->execute([$adminId]);
            foreach ($s->fetchAll() as $r) $out[] = ['code' => $r['code'], 'name' => $r['name'], 'type' => $r['type'], 'debit' => (float)$r['d'], 'credit' => (float)$r['c'], 'balance' => (float)$r['d'] - (float)$r['c']];
        } catch (Throwable) {}
        return $out;
    }

    public static function profitLoss(PDO $pdo, string $adminId): array
    {
        $income = 0.0; $expense = 0.0;
        foreach (self::trialBalance($pdo, $adminId) as $row) {
            if ($row['type'] === 'income') $income += $row['credit'] - $row['debit'];
            if ($row['type'] === 'expense') $expense += $row['debit'] - $row['credit'];
        }
        return ['income' => round($income, 2), 'expense' => round($expense, 2), 'profit' => round($income - $expense, 2)];
    }

    public static function balanceSheet(PDO $pdo, string $adminId): array
    {
        $assets = 0.0; $liabilities = 0.0; $equity = 0.0;
        foreach (self::trialBalance($pdo, $adminId) as $row) {
            if ($row['type'] === 'asset') $assets += $row['debit'] - $row['credit'];
            if ($row['type'] === 'liability') $liabilities += $row['credit'] - $row['debit'];
            if ($row['type'] === 'equity') $equity += $row['credit'] - $row['debit'];
        }
        $pl = self::profitLoss($pdo, $adminId);
        $equity += $pl['profit'];
        return ['assets' => round($assets, 2), 'liabilities' => round($liabilities, 2), 'equity' => round($equity, 2), 'balanced' => abs($assets - ($liabilities + $equity)) <= 0.01];
    }

    public static function createExpense(PDO $pdo, string $adminId, array $data): string
    {
        self::ensureTables($pdo);
        $amount = (float)($data['amount'] ?? 0);
        if ($amount <= 0) throw new InvalidArgumentException('Expense amount must be positive');
        if (trim((string)($data['category'] ?? '')) === '') throw new InvalidArgumentException('Expense category is required');
        if (!empty($data['branch_id'])) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM bm11_branches WHERE id=? AND admin_id=?"); $chk->execute([(string)$data['branch_id'], $adminId]);
            if ((int)$chk->fetchColumn() === 0) throw new DomainException('Branch not found for this expense');
        }
        $id = self::uuid();
        $pdo->prepare("INSERT INTO bm11_expenses (id, admin_id, expense_date, category, vendor, amount, branch_id, note) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$id, $adminId, (string)($data['date'] ?? self::today()), (string)$data['category'], (string)($data['vendor'] ?? ''), $amount, (string)($data['branch_id'] ?? '') ?: null, (string)($data['note'] ?? '')]);
        self::audit($pdo, $adminId, 'expense.create', 'expense', $id);
        return $id;
    }

    public static function listExpenses(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT * FROM bm11_expenses WHERE admin_id=? ORDER BY expense_date DESC LIMIT 200"); $s->execute([$adminId]); return $s->fetchAll(); }
        catch (Throwable) { return []; }
    }

    // ---------------- Tier 1: payroll ----------------
    public static function markAttendance(PDO $pdo, string $adminId, string $staffId, string $date, float $hours, string $status = 'present'): void
    {
        self::ensureTables($pdo);
        if ($hours < 0 || $hours > 24) throw new InvalidArgumentException('Hours must be between 0 and 24');
        $pdo->prepare("INSERT INTO bm11_attendance (id, admin_id, staff_id, work_date, hours, status) VALUES (?,?,?,?,?,?)")
            ->execute([self::uuid(), $adminId, $staffId, $date, $hours, $status]);
    }

    /** Items: [['staff_id'=>..., 'base_pay'=>x, 'overtime_pay'=>y, 'deductions'=>z]].
     * Net is always computed server-side: base + overtime - deductions. */
    public static function createPayrollRun(PDO $pdo, string $adminId, string $period, array $items): array
    {
        self::ensureTables($pdo);
        if (trim($period) === '' || empty($items)) throw new InvalidArgumentException('A payroll run needs a period and at least one staff member');
        $total = 0.0; $computed = [];
        foreach ($items as $it) {
            self::assertStaff($pdo, $adminId, (string)($it['staff_id'] ?? ''));
            $net = (float)($it['base_pay'] ?? 0) + (float)($it['overtime_pay'] ?? 0) - (float)($it['deductions'] ?? 0);
            if ($net < 0) throw new DomainException('Net pay cannot be negative for ' . ($it['staff_id'] ?? 'staff'));
            $computed[] = [$it, $net]; $total += $net;
        }
        $pdo->beginTransaction();
        try {
            $runId = self::uuid();
            $pdo->prepare("INSERT INTO bm11_payroll_runs (id, admin_id, period, total_net) VALUES (?,?,?,?)")->execute([$runId, $adminId, $period, $total]);
            foreach ($computed as [$it, $net]) {
                $pdo->prepare("INSERT INTO bm11_payroll_items (id, run_id, staff_id, base_pay, overtime_pay, deductions, net_pay) VALUES (?,?,?,?,?,?,?)")
                    ->execute([self::uuid(), $runId, (string)$it['staff_id'], (float)($it['base_pay'] ?? 0), (float)($it['overtime_pay'] ?? 0), (float)($it['deductions'] ?? 0), $net]);
            }
            $pdo->commit();
            self::audit($pdo, $adminId, 'payroll.run_create', 'payroll_run', $runId);
            return ['run_id' => $runId, 'total_net' => round($total, 2), 'items' => count($computed)];
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function listPayrollRuns(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT * FROM bm11_payroll_runs WHERE admin_id=? ORDER BY created_at DESC LIMIT 50"); $s->execute([$adminId]); return $s->fetchAll(); }
        catch (Throwable) { return []; }
    }

    // ---------------- Tier 1: subscriptions + online payment ----------------
    public static function createSubscription(PDO $pdo, string $adminId, array $data): string
    {
        self::ensureTables($pdo);
        $amount = (float)($data['amount'] ?? 0);
        if ($amount <= 0) throw new InvalidArgumentException('Subscription amount must be positive');
        if (!in_array($data['interval_unit'] ?? 'monthly', ['weekly', 'monthly', 'yearly'], true)) throw new InvalidArgumentException('Interval must be weekly, monthly or yearly');
        if (trim((string)($data['customer_name'] ?? '')) === '') throw new InvalidArgumentException('Customer name is required');
        $id = self::uuid();
        $pdo->prepare("INSERT INTO bm11_subscriptions (id, admin_id, customer_name, customer_email, amount, interval_unit, next_charge_date, status) VALUES (?,?,?,?,?,?,?, 'active')")
            ->execute([$id, $adminId, (string)$data['customer_name'], (string)($data['customer_email'] ?? ''), $amount, (string)$data['interval_unit'], (string)($data['next_charge_date'] ?? self::today())]);
        self::audit($pdo, $adminId, 'subscription.create', 'subscription', $id);
        return $id;
    }

    public static function listSubscriptions(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT * FROM bm11_subscriptions WHERE admin_id=? ORDER BY created_at DESC LIMIT 200"); $s->execute([$adminId]); return $s->fetchAll(); }
        catch (Throwable) { return []; }
    }

    /** Billing run: every active subscription whose next charge date has
     * arrived gets a charge recorded as 'due' and its next date advanced.
     * Nothing is marked paid — payment happens through the existing
     * billing/payment flow or a gateway payment (see initiateOnlinePayment).
     * Returns the number of charges created. Idempotent for a given day:
     * a second run the same day finds no due subscriptions. */
    /** Cancel an active subscription. Only active rows change, so a second
     * cancel (or a cancel of someone else's subscription) reports false
     * instead of silently succeeding. Billing stops at the next run. */
    public static function cancelSubscription(PDO $pdo, string $adminId, string $id): bool
    {
        self::ensureTables($pdo);
        $s = $pdo->prepare("UPDATE bm11_subscriptions SET status='cancelled' WHERE id=? AND admin_id=? AND status='active'");
        $s->execute([$id, $adminId]);
        $ok = $s->rowCount() === 1;
        if ($ok) self::audit($pdo, $adminId, 'subscription.cancelled', 'subscription', $id);
        return $ok;
    }

    public static function billingRun(PDO $pdo, string $adminId): int
    {
        self::ensureTables($pdo);
        $s = $pdo->prepare("SELECT * FROM bm11_subscriptions WHERE admin_id=? AND status='active' AND next_charge_date <= ?");
        $s->execute([$adminId, self::today()]);
        $due = $s->fetchAll(); $count = 0;
        foreach ($due as $sub) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO bm11_subscription_charges (id, subscription_id, amount, due_date, status) VALUES (?,?,?,?, 'due')")
                    ->execute([self::uuid(), $sub['id'], (float)$sub['amount'], self::today()]);
                $next = match ((string)$sub['interval_unit']) {
                    'weekly' => date('Y-m-d', strtotime((string)$sub['next_charge_date'] . ' +7 days')),
                    'yearly' => date('Y-m-d', strtotime((string)$sub['next_charge_date'] . ' +1 year')),
                    default => date('Y-m-d', strtotime((string)$sub['next_charge_date'] . ' +1 month')),
                };
                $pdo->prepare("UPDATE bm11_subscriptions SET next_charge_date=? WHERE id=?")->execute([$next, $sub['id']]);
                $pdo->commit(); $count++;
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        }
        return $count;
    }

    /** Online payment initiation via the business's own Razorpay keys
     * (Settings -> Payment Gateway, the keys the V1.3 gateway-check
     * validates). $http is injectable for tests: fn($url, $keyId, $secret,
     * $payload) => ['ok'=>bool, 'id'=>?, 'error'=>?]. Without keys, or
     * without curl on the server, it returns provider_not_configured and
     * records nothing — never a fake order id. */
    public static function initiateOnlinePayment(array $settings, float $amount, string $currency, ?callable $http = null): array
    {
        $keyId = (string)($settings['razorpay_key_id'] ?? '');
        $secret = (string)($settings['razorpay_key_secret'] ?? '');
        if ($keyId === '' || $secret === '' || $amount <= 0) return ['ok' => false, 'error' => 'provider_not_configured', 'detail' => 'Add your Razorpay key id and secret in Settings -> Payment Gateway first.'];
        $payload = ['amount' => (int)round($amount * 100), 'currency' => strtoupper($currency), 'receipt' => 'bm11-' . substr(self::uuid(), 0, 12)];
        if ($http !== null) {
            $res = $http('https://api.razorpay.com/v1/orders', $keyId, $secret, $payload);
            return !empty($res['ok']) ? ['ok' => true, 'order_id' => (string)($res['id'] ?? ''), 'amount' => $amount, 'currency' => strtoupper($currency)] : ['ok' => false, 'error' => 'gateway_error', 'detail' => (string)($res['error'] ?? 'Razorpay rejected the order')];
        }
        if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'provider_not_configured', 'detail' => 'The curl extension is not installed on this server, so no gateway call was made.'];
        $ch = curl_init('https://api.razorpay.com/v1/orders');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_USERPWD => $keyId . ':' . $secret, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 20]);
        $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        $decoded = json_decode((string)$body, true) ?: [];
        if ($code >= 200 && $code < 300 && !empty($decoded['id'])) return ['ok' => true, 'order_id' => (string)$decoded['id'], 'amount' => $amount, 'currency' => strtoupper($currency)];
        return ['ok' => false, 'error' => 'gateway_error', 'detail' => (string)($decoded['error']['description'] ?? 'Razorpay rejected the order')];
    }

    /** Convert a due subscription charge into a real invoice. Atomic
     * due-only claim: a charge that is already invoiced (or paid through
     * another path) cannot be invoiced twice. */
    public static function chargeToInvoice(PDO $pdo, string $adminId, string $chargeId): array
    {
        self::ensureTables($pdo);
        $pdo->beginTransaction();
        try {
            $claim = $pdo->prepare("UPDATE bm11_subscription_charges SET status='invoiced' WHERE id=? AND status='due'");
            $claim->execute([$chargeId]);
            if ($claim->rowCount() === 0) { $pdo->rollBack(); return ['ok' => false, 'error' => 'Charge not found, or already invoiced']; }
            $ch = $pdo->prepare("SELECT c.*, s.admin_id, s.customer_name, s.customer_email FROM bm11_subscription_charges c JOIN bm11_subscriptions s ON s.id=c.subscription_id WHERE c.id=?");
            $ch->execute([$chargeId]); $row = $ch->fetch();
            if (!$row || (string)$row['admin_id'] !== $adminId) { $pdo->rollBack(); return ['ok' => false, 'error' => 'Charge not found for this business']; }
            $invId = self::uuid();
            $pdo->prepare("INSERT INTO invoices (id, admin_id, customer_name, customer_email, total_amount, paid_amount, balance_amount, payment_status, due_date) VALUES (?,?,?,?,?,0,?,'pending',?)")
                ->execute([$invId, $adminId, (string)($row['customer_name'] ?? ''), (string)($row['customer_email'] ?? ''), (float)$row['amount'], (float)$row['amount'], (string)$row['due_date']]);
            $pdo->commit();
            self::audit($pdo, $adminId, 'subscription.charge_invoiced', 'subscription_charge', $chargeId);
            return ['ok' => true, 'invoice_id' => $invId];
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function listSubscriptionCharges(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT c.*, s.customer_name FROM bm11_subscription_charges c JOIN bm11_subscriptions s ON s.id=c.subscription_id WHERE s.admin_id=? ORDER BY c.due_date DESC LIMIT 200"); $s->execute([$adminId]); return $s->fetchAll(); }
        catch (Throwable) { return []; }
    }

    // ---------------- Tier 2: procurement ----------------
    public static function createPurchaseOrder(PDO $pdo, string $adminId, string $supplier, array $items): array
    {
        self::ensureTables($pdo);
        if (trim($supplier) === '' || empty($items)) throw new InvalidArgumentException('A purchase order needs a supplier and at least one item');
        $total = 0.0;
        foreach ($items as $it) { if ((int)($it['qty'] ?? 0) <= 0) throw new InvalidArgumentException('PO item quantity must be positive'); self::assertProduct($pdo, $adminId, (string)($it['product_id'] ?? '')); $total += (int)$it['qty'] * (float)($it['unit_cost'] ?? 0); }
        $pdo->beginTransaction();
        try {
            $poId = self::uuid();
            $pdo->prepare("INSERT INTO bm11_purchase_orders (id, admin_id, supplier_name, status, total) VALUES (?,?,?,'draft',?)")->execute([$poId, $adminId, $supplier, $total]);
            foreach ($items as $it) {
                $pdo->prepare("INSERT INTO bm11_po_items (id, po_id, product_id, qty, unit_cost) VALUES (?,?,?,?,?)")
                    ->execute([self::uuid(), $poId, (string)$it['product_id'], (int)$it['qty'], (float)($it['unit_cost'] ?? 0)]);
            }
            $pdo->commit();
            self::audit($pdo, $adminId, 'po.create', 'purchase_order', $poId);
            return ['po_id' => $poId, 'total' => round($total, 2)];
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function listPurchaseOrders(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT * FROM bm11_purchase_orders WHERE admin_id=? ORDER BY created_at DESC LIMIT 200"); $s->execute([$adminId]); return $s->fetchAll(); }
        catch (Throwable) { return []; }
    }

    /** Receive a purchase order: only from 'draft' or 'ordered' (atomic
     * status claim, so a double-click cannot receive twice). Stock is
     * increased on BOTH product stock columns (the V1.4 sync rule), and
     * the receipt is recorded as a Purchases expense so it flows into
     * profit, not just inventory. */
    public static function receivePurchaseOrder(PDO $pdo, string $adminId, string $poId): array
    {
        self::ensureTables($pdo);
        $pdo->beginTransaction();
        try {
            // Validate every item's product BEFORE claiming, so a PO with a
            // deleted or foreign product fails cleanly instead of marking
            // the order received while its stock never moved.
            $pre = $pdo->prepare("SELECT * FROM bm11_po_items WHERE po_id=?"); $pre->execute([$poId]);
            foreach ($pre->fetchAll() as $it) self::assertProduct($pdo, $adminId, (string)$it['product_id']);
            $claim = $pdo->prepare("UPDATE bm11_purchase_orders SET status='received' WHERE id=? AND admin_id=? AND status IN ('draft','ordered')");
            $claim->execute([$poId, $adminId]);
            if ($claim->rowCount() === 0) { $pdo->rollBack(); return ['ok' => false, 'error' => 'Purchase order not found, or already received']; }
            $po = $pdo->prepare("SELECT * FROM bm11_purchase_orders WHERE id=?"); $po->execute([$poId]); $poRow = $po->fetch();
            $items = $pdo->prepare("SELECT * FROM bm11_po_items WHERE po_id=?"); $items->execute([$poId]);
            foreach ($items->fetchAll() as $it) {
                $pdo->prepare("UPDATE products SET stock = stock + ?, stock_quantity = stock_quantity + ? WHERE id=? AND admin_id=?")
                    ->execute([(int)$it['qty'], (int)$it['qty'], $it['product_id'], $adminId]);
            }
            $pdo->prepare("INSERT INTO bm11_expenses (id, admin_id, expense_date, category, vendor, amount, note) VALUES (?,?,?,?, 'Purchases', ?, ?)")
                ->execute([self::uuid(), $adminId, self::today(), (string)($poRow['supplier_name'] ?? ''), (float)($poRow['total'] ?? 0), 'Purchase order ' . $poId . ' received']);
            $pdo->commit();
            self::audit($pdo, $adminId, 'po.received', 'purchase_order', $poId);
            return ['ok' => true, 'total' => (float)($poRow['total'] ?? 0)];
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    // ---------------- Tier 2: warehouses ----------------
    public static function createWarehouse(PDO $pdo, string $adminId, string $name, string $address = ''): string
    {
        self::ensureTables($pdo);
        if (trim($name) === '') throw new InvalidArgumentException('Warehouse name is required');
        $id = self::uuid();
        $pdo->prepare("INSERT INTO bm11_warehouses (id, admin_id, name, address, is_active) VALUES (?,?,?,?,1)")->execute([$id, $adminId, $name, $address]);
        self::audit($pdo, $adminId, 'warehouse.create', 'warehouse', $id);
        return $id;
    }

    public static function listWarehouses(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT * FROM bm11_warehouses WHERE admin_id=? ORDER BY created_at"); $s->execute([$adminId]); return $s->fetchAll(); }
        catch (Throwable) { return []; }
    }

    public static function warehouseStock(PDO $pdo, string $warehouseId, string $productId): int
    {
        self::ensureTables($pdo);
        $s = $pdo->prepare("SELECT stock FROM bm11_warehouse_stock WHERE warehouse_id=? AND product_id=?"); $s->execute([$warehouseId, $productId]);
        $row = $s->fetch();
        return $row ? (int)$row['stock'] : 0;
    }

    /** Move stock between two warehouses of the same business. The source
     * must hold at least the quantity; the whole move is one transaction. */
    public static function transferStock(PDO $pdo, string $adminId, string $productId, string $from, string $to, int $qty): void
    {
        self::ensureTables($pdo);
        if ($qty <= 0) throw new InvalidArgumentException('Transfer quantity must be positive');
        if ($from === $to) throw new InvalidArgumentException('Source and destination warehouses must differ');
        $chk = $pdo->prepare("SELECT COUNT(*) FROM bm11_warehouses WHERE admin_id=? AND id IN (?,?)"); $chk->execute([$adminId, $from, $to]);
        if ((int)$chk->fetchColumn() !== 2) throw new DomainException('Both warehouses must belong to this business');
        self::assertProduct($pdo, $adminId, $productId);
        $pdo->beginTransaction();
        try {
            $have = self::warehouseStock($pdo, $from, $productId);
            if ($have < $qty) throw new DomainException("Only $have in source warehouse, cannot move $qty");
            // The source row is guaranteed to exist here (have >= qty > 0).
            $pdo->prepare("UPDATE bm11_warehouse_stock SET stock=stock-? WHERE warehouse_id=? AND product_id=?")->execute([$qty, $from, $productId]);
            self::upsert($pdo,
                "INSERT INTO bm11_warehouse_stock (warehouse_id, product_id, stock) VALUES (?,?,?)", [$to, $productId, $qty],
                "UPDATE bm11_warehouse_stock SET stock=stock+? WHERE warehouse_id=? AND product_id=?", [$qty, $to, $productId]);
            $pdo->prepare("INSERT INTO bm11_stock_transfers (id, admin_id, product_id, from_warehouse, to_warehouse, qty) VALUES (?,?,?,?,?,?)")
                ->execute([self::uuid(), $adminId, $productId, $from, $to, $qty]);
            $pdo->commit();
            self::audit($pdo, $adminId, 'stock.transfer', 'warehouse', $from);
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    // ---------------- Tier 2: approvals ----------------
    public static function requestApproval(PDO $pdo, string $adminId, string $kind, ?string $entityId, float $amount, string $reason): string
    {
        self::ensureTables($pdo);
        if (!in_array($kind, ['discount', 'refund', 'expense', 'price_change', 'purchase_order'], true)) throw new InvalidArgumentException('Unknown approval kind');
        if ($amount < 0) throw new InvalidArgumentException('Amount cannot be negative');
        $id = self::uuid();
        $pdo->prepare("INSERT INTO bm11_approvals (id, admin_id, kind, entity_id, amount, reason, status) VALUES (?,?,?,?,?,?,'pending')")
            ->execute([$id, $adminId, $kind, $entityId, $amount, $reason]);
        self::audit($pdo, $adminId, 'approval.requested', 'approval', $id);
        // 1.14.3 workflow rule: a business-set auto-approve threshold (setting
        // approval_auto_threshold, 0 = disabled) approves small requests at
        // once, decided_by 'system', instead of waiting for a human.
        $threshold = null;
        try { $t = $pdo->prepare("SELECT value FROM settings WHERE admin_id=? AND key_name='approval_auto_threshold'"); $t->execute([$adminId]); $v = $t->fetchColumn(); if ($v !== false && $v !== null && $v !== '') $threshold = (float)$v; } catch (Throwable) {}
        if ($threshold !== null && $threshold > 0 && $amount > 0 && $amount <= $threshold) {
            $pdo->prepare("UPDATE bm11_approvals SET status='approved', decided_by='system' WHERE id=?")->execute([$id]);
            self::audit($pdo, $adminId, 'approval.auto_approved', 'approval', $id);
        }
        return $id;
    }

    /** Decide an approval. Atomic pending-only claim: a second decision
     * finds no pending row and reports already-decided instead of
     * overwriting the first decision. */
    public static function decideApproval(PDO $pdo, string $adminId, string $approvalId, string $deciderId, string $decision): array
    {
        self::ensureTables($pdo);
        if (!in_array($decision, ['approved', 'rejected'], true)) throw new InvalidArgumentException('Decision must be approved or rejected');
        $stmt = $pdo->prepare("UPDATE bm11_approvals SET status=?, decided_by=? WHERE id=? AND admin_id=? AND status='pending'");
        $stmt->execute([$decision, $deciderId, $approvalId, $adminId]);
        $decided = $stmt->rowCount() === 1;
        if ($decided) self::audit($pdo, $adminId, 'approval.decided', 'approval', $approvalId);
        return $decided ? ['ok' => true, 'status' => $decision] : ['ok' => false, 'error' => 'Approval not found, or already decided'];
    }

    public static function listApprovals(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT * FROM bm11_approvals WHERE admin_id=? ORDER BY created_at DESC LIMIT 200"); $s->execute([$adminId]); return $s->fetchAll(); }
        catch (Throwable) { return []; }
    }

    // ---------------- Tier 2: CRM pipeline + forecasting ----------------
    public static function createDeal(PDO $pdo, string $adminId, array $data): string
    {
        self::ensureTables($pdo);
        $prob = (int)($data['probability'] ?? 50);
        if ($prob < 0 || $prob > 100) throw new InvalidArgumentException('Probability must be 0-100');
        if (trim((string)($data['title'] ?? '')) === '') throw new InvalidArgumentException('Deal title is required');
        $id = self::uuid();
        $pdo->prepare("INSERT INTO bm11_deals (id, admin_id, title, customer_name, value, probability, stage) VALUES (?,?,?,?,?,?, 'lead')")
            ->execute([$id, $adminId, (string)$data['title'], (string)($data['customer_name'] ?? ''), (float)($data['value'] ?? 0), $prob]);
        self::audit($pdo, $adminId, 'deal.create', 'deal', $id);
        return $id;
    }

    /** Won/lost are terminal: a closed deal cannot be reopened by moving it. */
    public static function moveDeal(PDO $pdo, string $adminId, string $dealId, string $stage): array
    {
        self::ensureTables($pdo);
        if (!in_array($stage, ['lead', 'qualified', 'proposal', 'negotiation', 'won', 'lost'], true)) throw new InvalidArgumentException('Unknown deal stage');
        $cur = $pdo->prepare("SELECT stage FROM bm11_deals WHERE id=? AND admin_id=?"); $cur->execute([$dealId, $adminId]);
        $row = $cur->fetch();
        if (!$row) return ['ok' => false, 'error' => 'Deal not found'];
        if (in_array($row['stage'], ['won', 'lost'], true)) return ['ok' => false, 'error' => 'A ' . $row['stage'] . ' deal cannot be moved'];
        $pdo->prepare("UPDATE bm11_deals SET stage=? WHERE id=? AND admin_id=?")->execute([$stage, $dealId, $adminId]);
        self::audit($pdo, $adminId, 'deal.moved', 'deal', $dealId);
        return ['ok' => true, 'stage' => $stage];
    }

    public static function listDeals(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT * FROM bm11_deals WHERE admin_id=? ORDER BY created_at DESC LIMIT 200"); $s->execute([$adminId]); return $s->fetchAll(); }
        catch (Throwable) { return []; }
    }

    public static function weightedForecast(PDO $pdo, string $adminId): float
    {
        $total = 0.0;
        foreach (self::listDeals($pdo, $adminId) as $d) {
            if (in_array($d['stage'], ['won', 'lost'], true)) continue;
            $total += (float)$d['value'] * ((int)$d['probability'] / 100);
        }
        return round($total, 2);
    }

    /** Pure forecast from monthly totals: average + next-month trend via
     * simple linear regression. No DB, so it is testable in isolation. */
    public static function forecastSeries(array $monthlyTotals): array
    {
        $n = count($monthlyTotals);
        if ($n === 0) return ['average' => 0.0, 'trend_next' => 0.0];
        $avg = array_sum($monthlyTotals) / $n;
        if ($n < 2) return ['average' => round($avg, 2), 'trend_next' => round($avg, 2)];
        $sx = $n * ($n + 1) / 2; $sy = array_sum($monthlyTotals);
        $sxx = 0; $sxy = 0;
        foreach ($monthlyTotals as $i => $y) { $x = $i + 1; $sxx += $x * $x; $sxy += $x * $y; }
        $den = $n * $sxx - $sx * $sx;
        $slope = $den != 0 ? ($n * $sxy - $sx * $sy) / $den : 0;
        $intercept = ($sy - $slope * $sx) / $n;
        return ['average' => round($avg, 2), 'trend_next' => round(max(0, $intercept + $slope * ($n + 1)), 2)];
    }

    /** Monthly paid invoice totals for the last 12 months, grouped in PHP
     * (portable across MySQL/SQLite date functions), then forecasted. */
    public static function revenueForecast(PDO $pdo, string $adminId): array
    {
        $months = [];
        try {
            $s = $pdo->prepare("SELECT paid_amount, created_at FROM invoices WHERE admin_id=? ORDER BY created_at DESC LIMIT 5000");
            $s->execute([$adminId]);
            foreach ($s->fetchAll() as $r) {
                if (empty($r['created_at'])) continue;
                $key = substr((string)$r['created_at'], 0, 7);
                $months[$key] = ($months[$key] ?? 0) + (float)($r['paid_amount'] ?? 0);
            }
        } catch (Throwable) {}
        ksort($months);
        $series = array_values(array_slice($months, -12, 12, true));
        $fc = self::forecastSeries($series);
        return ['months' => $months, 'average' => $fc['average'], 'trend_next' => $fc['trend_next']];
    }

    public static function listSavedReports(PDO $pdo, string $adminId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT * FROM bm11_saved_reports WHERE admin_id=? ORDER BY created_at DESC LIMIT 100"); $s->execute([$adminId]); return $s->fetchAll(); }
        catch (Throwable) { return []; }
    }

    /** Run a saved report. Each type aggregates from real tables with a
     * try/catch per source, so a missing table degrades to zero, never
     * a 500. This is what makes saved reports real instead of rows that
     * can only be listed. */
    public static function runReport(PDO $pdo, string $adminId, string $reportId): array
    {
        self::ensureTables($pdo);
        $s = $pdo->prepare("SELECT * FROM bm11_saved_reports WHERE id=? AND admin_id=?"); $s->execute([$reportId, $adminId]);
        $rep = $s->fetch();
        if (!$rep) throw new DomainException('Report not found');
        switch ((string)$rep['report_type']) {
            case 'revenue': $fc = self::revenueForecast($pdo, $adminId); return ['type' => 'revenue', 'average_monthly' => $fc['average'], 'trend_next_month' => $fc['trend_next'], 'months' => $fc['months']];
            case 'bookings': {
                $byStatus = [];
                try { $q = $pdo->prepare("SELECT status, COUNT(*) c FROM bookings WHERE admin_id=? GROUP BY status"); $q->execute([$adminId]); foreach ($q->fetchAll() as $r) $byStatus[(string)$r['status']] = (int)$r['c']; } catch (Throwable) {}
                return ['type' => 'bookings', 'by_status' => $byStatus, 'total' => array_sum($byStatus)];
            }
            case 'inventory': {
                $total = 0; $low = 0;
                try { $q = $pdo->prepare("SELECT stock, low_stock_threshold FROM products WHERE admin_id=?"); $q->execute([$adminId]); foreach ($q->fetchAll() as $r) { $total += (int)($r['stock'] ?? 0); if ((int)($r['stock'] ?? 0) <= (int)($r['low_stock_threshold'] ?? 0)) $low++; } } catch (Throwable) {}
                return ['type' => 'inventory', 'total_stock' => $total, 'low_stock_products' => $low];
            }
            case 'deals': return ['type' => 'deals', 'deals' => self::listDeals($pdo, $adminId), 'weighted_forecast' => self::weightedForecast($pdo, $adminId)];
            default: throw new DomainException('Unknown report type');
        }
    }

    public static function saveReport(PDO $pdo, string $adminId, string $name, string $type, array $filters = []): string
    {
        self::ensureTables($pdo);
        if (!in_array($type, ['revenue', 'bookings', 'inventory', 'deals'], true)) throw new InvalidArgumentException('Unknown report type');
        $id = self::uuid();
        $pdo->prepare("INSERT INTO bm11_saved_reports (id, admin_id, name, report_type, filters) VALUES (?,?,?,?,?)")
            ->execute([$id, $adminId, $name, $type, json_encode($filters)]);
        self::audit($pdo, $adminId, 'report.saved', 'saved_report', $id);
        return $id;
    }

    // ---------------- Tier 3: multi-currency ----------------
    public static function setRate(PDO $pdo, string $adminId, string $currency, float $ratePerBase): void
    {
        self::ensureTables($pdo);
        $currency = strtoupper(trim($currency));
        if ($currency === '' || $ratePerBase <= 0) throw new InvalidArgumentException('Currency and a positive rate are required');
        self::upsert($pdo,
            "INSERT INTO bm11_rates (admin_id, currency, rate_per_base) VALUES (?,?,?)", [$adminId, $currency, $ratePerBase],
            "UPDATE bm11_rates SET rate_per_base=? WHERE admin_id=? AND currency=?", [$ratePerBase, $adminId, $currency]);
        self::audit($pdo, $adminId, 'rate.set', 'currency_rate', $currency);
    }

    /** Convert an amount from one currency to another via stored rates
     * (each rate = units of that currency per 1 unit of base currency).
     * Same currency returns the amount unchanged; a missing rate throws
     * instead of silently using 1:1. */
    public static function convert(PDO $pdo, string $adminId, float $amount, string $from, string $to): float
    {
        $from = strtoupper($from); $to = strtoupper($to);
        if ($from === $to) return round($amount, 2);
        self::ensureTables($pdo);
        $rates = [];
        $s = $pdo->prepare("SELECT currency, rate_per_base FROM bm11_rates WHERE admin_id=?"); $s->execute([$adminId]);
        foreach ($s->fetchAll() as $r) $rates[$r['currency']] = (float)$r['rate_per_base'];
        if (!isset($rates[$from]) || !isset($rates[$to])) throw new DomainException('No stored rate for ' . (!isset($rates[$from]) ? $from : $to) . ' — set it in Accounting first');
        return round($amount / $rates[$from] * $rates[$to], 2);
    }

    // ---------------- Tier 3: granular access ----------------
    public static function saveRolePermissions(PDO $pdo, string $adminId, string $roleName, array $permissions): string
    {
        self::ensureTables($pdo);
        $id = self::uuid();
        $pdo->prepare("INSERT INTO bm11_role_permissions (id, admin_id, role_name, permissions) VALUES (?,?,?,?)")
            ->execute([$id, $adminId, $roleName, json_encode(array_values($permissions))]);
        self::audit($pdo, $adminId, 'role.permissions_saved', 'role_permission', $id);
        return $id;
    }

    public static function assignUserBranch(PDO $pdo, string $adminId, string $userId, string $branchId): void
    {
        self::ensureTables($pdo);
        $chk = $pdo->prepare("SELECT COUNT(*) FROM bm11_branches WHERE id=? AND admin_id=?"); $chk->execute([$branchId, $adminId]);
        if ((int)$chk->fetchColumn() === 0) throw new DomainException('Branch not found');
        $pdo->prepare("INSERT INTO bm11_user_branches (admin_id, user_id, branch_id) VALUES (?,?,?)")->execute([$adminId, $userId, $branchId]);
        self::audit($pdo, $adminId, 'user.branch_assigned', 'user_branch', $branchId);
    }

    public static function userBranches(PDO $pdo, string $adminId, string $userId): array
    {
        self::ensureTables($pdo);
        try { $s = $pdo->prepare("SELECT branch_id FROM bm11_user_branches WHERE admin_id=? AND user_id=?"); $s->execute([$adminId, $userId]); return array_column($s->fetchAll(), 'branch_id'); }
        catch (Throwable) { return []; }
    }

    // ---------------- Tier 3: GST summary + customer portal ----------------
    /** GST summary for one month: total taxable value, total tax, invoice
     * count. This is a summary for filing, not a filing itself — filing
     * needs the government's API and the business's GSTIN, which the app
     * does not hold. */
    public static function gstSummary(PDO $pdo, string $adminId, int $year, int $month): array
    {
        $taxable = 0.0; $tax = 0.0; $count = 0;
        try {
            $s = $pdo->prepare("SELECT total_amount, tax_amount, created_at FROM invoices WHERE admin_id=? LIMIT 5000");
            $s->execute([$adminId]);
            foreach ($s->fetchAll() as $r) {
                if (empty($r['created_at'])) continue;
                if ((int)substr((string)$r['created_at'], 0, 4) !== $year || (int)substr((string)$r['created_at'], 5, 2) !== $month) continue;
                $tax += (float)($r['tax_amount'] ?? 0);
                $taxable += (float)($r['total_amount'] ?? 0) - (float)($r['tax_amount'] ?? 0);
                $count++;
            }
        } catch (Throwable) {}
        return ['year' => $year, 'month' => $month, 'invoices' => $count, 'taxable_value' => round($taxable, 2), 'tax' => round($tax, 2)];
    }

    /** Customer portal lookup: BOTH email and phone must match a record.
     * Returns only that customer's own bookings and invoices — never a
     * list, so one customer cannot enumerate another's records. */
    public static function portalLookup(PDO $pdo, string $email, string $phone): array
    {
        self::ensureTables($pdo);
        $email = trim($email); $phone = trim($phone);
        if ($email === '' || $phone === '') throw new InvalidArgumentException('Email and phone are both required');
        $bookings = []; $invoices = [];
        try { $s = $pdo->prepare("SELECT id, date, time_slot, status, service_name FROM bookings WHERE customer_email=? AND customer_phone=? AND deleted_at IS NULL ORDER BY date DESC LIMIT 50"); $s->execute([$email, $phone]); $bookings = $s->fetchAll(); } catch (Throwable) {}
        try { $s = $pdo->prepare("SELECT id, invoice_number, total_amount, paid_amount, payment_status, due_date FROM invoices WHERE customer_email=? AND customer_phone=? ORDER BY created_at DESC LIMIT 50"); $s->execute([$email, $phone]); $invoices = $s->fetchAll(); } catch (Throwable) {}
        return ['bookings' => $bookings, 'invoices' => $invoices];
    }
}
