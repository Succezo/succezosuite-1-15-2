<?php
/**
 * BookMe V1.1 — Business 360 analysis (new in the merged release).
 *
 * One view of the whole business, from real data only. Every metric is
 * queried in its own try/catch: a missing table or column degrades that
 * one metric to 0 / [] instead of breaking the whole page. Revenue is
 * shown as three separate lines (invoices paid, orders paid, payments
 * completed) and never added together — adding them would double-count
 * the same money, because a payment can belong to both an invoice and
 * an order in this codebase.
 */
declare(strict_types=1);

final class BookMe360
{
    private static function count(PDO $pdo, string $sql, array $params = []): int
    {
        try { $s = $pdo->prepare($sql); $s->execute($params); return (int)$s->fetchColumn(); } catch (Throwable) { return 0; }
    }

    private static function sum(PDO $pdo, string $sql, array $params = []): float
    {
        try { $s = $pdo->prepare($sql); $s->execute($params); return (float)$s->fetchColumn(); } catch (Throwable) { return 0.0; }
    }

    private static function rows(PDO $pdo, string $sql, array $params = []): array
    {
        try { $s = $pdo->prepare($sql); $s->execute($params); return $s->fetchAll(); } catch (Throwable) { return []; }
    }

    public static function aggregate(PDO $pdo, string $adminId, array $settings = []): array
    {
        $today = date('Y-m-d');
        $monthStart = date('Y-m-01');
        $thirtyAgo = date('Y-m-d', strtotime('-30 days'));

        $bookings = [
            'total' => self::count($pdo, "SELECT COUNT(*) FROM bookings WHERE admin_id=?", [$adminId]),
            'pending' => self::count($pdo, "SELECT COUNT(*) FROM bookings WHERE admin_id=? AND status='pending'", [$adminId]),
            'confirmed' => self::count($pdo, "SELECT COUNT(*) FROM bookings WHERE admin_id=? AND status='confirmed'", [$adminId]),
            'completed' => self::count($pdo, "SELECT COUNT(*) FROM bookings WHERE admin_id=? AND status='completed'", [$adminId]),
            'cancelled' => self::count($pdo, "SELECT COUNT(*) FROM bookings WHERE admin_id=? AND status='cancelled'", [$adminId]),
            'today' => self::count($pdo, "SELECT COUNT(*) FROM bookings WHERE admin_id=? AND date=?", [$adminId, $today]),
            'this_month' => self::count($pdo, "SELECT COUNT(*) FROM bookings WHERE admin_id=? AND date>=?", [$adminId, $monthStart]),
        ];
        $customers = [
            'total' => self::count($pdo, "SELECT COUNT(*) FROM customers WHERE admin_id=?", [$adminId]),
            'new_30d' => self::count($pdo, "SELECT COUNT(*) FROM customers WHERE admin_id=? AND created_at>=?", [$adminId, $thirtyAgo]),
        ];
        $finance = [
            'invoices' => self::count($pdo, "SELECT COUNT(*) FROM invoices WHERE admin_id=?", [$adminId]),
            'invoices_paid_amount' => self::sum($pdo, "SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE admin_id=?", [$adminId]),
            'invoices_receivable' => (float)max(0, self::sum($pdo, "SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE admin_id=?", [$adminId]) - self::sum($pdo, "SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE admin_id=?", [$adminId])),
            'overdue_invoices' => self::count($pdo, "SELECT COUNT(*) FROM invoices WHERE admin_id=? AND payment_status IN ('pending','overdue') AND due_date < ?", [$adminId, $today]), // PHP date, not CURDATE(), so it works on MySQL and in tests
            'orders' => self::count($pdo, "SELECT COUNT(*) FROM orders WHERE admin_id=?", [$adminId]),
            'orders_paid_amount' => self::sum($pdo, "SELECT COALESCE(SUM(total),0) FROM orders WHERE admin_id=? AND payment_status='paid'", [$adminId]),
            'payments_completed' => self::sum($pdo, "SELECT COALESCE(SUM(amount),0) FROM payments WHERE admin_id=? AND status='completed'", [$adminId]),
        ];
        $inventory = [
            'products' => self::count($pdo, "SELECT COUNT(*) FROM products WHERE admin_id=?", [$adminId]),
            'low_stock' => self::count($pdo, "SELECT COUNT(*) FROM products WHERE admin_id=? AND stock_quantity <= reorder_level", [$adminId]),
            'out_of_stock' => self::count($pdo, "SELECT COUNT(*) FROM products WHERE admin_id=? AND stock_quantity <= 0", [$adminId]),
        ];
        $team = [
            'staff' => self::count($pdo, "SELECT COUNT(*) FROM staff WHERE admin_id=? AND is_active=1", [$adminId]),
            'services' => self::count($pdo, "SELECT COUNT(*) FROM services WHERE admin_id=? AND is_active=1", [$adminId]),
            'leave_pending' => self::count($pdo, "SELECT COUNT(*) FROM bm4_leave_requests WHERE admin_id=? AND status='pending'", [$adminId]),
        ];
        $marketing = [
            'landing_pages' => self::count($pdo, "SELECT COUNT(*) FROM landing_pages WHERE admin_id=?", [$adminId]),
            'coupons' => self::count($pdo, "SELECT COUNT(*) FROM coupons WHERE admin_id=?", [$adminId]),
            'referrals' => self::count($pdo, "SELECT COUNT(*) FROM bm4_referrals WHERE admin_id=?", [$adminId]),
            'waitlist' => self::count($pdo, "SELECT COUNT(*) FROM bm3d_waitlist WHERE admin_id=? AND status='waiting'", [$adminId]),
            'pending_reviews' => self::count($pdo, "SELECT COUNT(*) FROM bm3d_reviews WHERE admin_id=? AND status='pending'", [$adminId]),
            'avg_rating' => null,
        ];
        try { $s = $pdo->prepare("SELECT AVG(rating) FROM bm3d_reviews WHERE admin_id=? AND status='approved'"); $s->execute([$adminId]); $marketing['avg_rating'] = $s->fetchColumn(); } catch (Throwable) {}

        $topServices = self::rows($pdo, "SELECT service_name, COUNT(*) c FROM bookings WHERE admin_id=? AND service_name IS NOT NULL AND service_name<>'' GROUP BY service_name ORDER BY c DESC LIMIT 5", [$adminId]);
        $topProducts = self::rows($pdo, "SELECT oi.name, SUM(oi.quantity) qty, SUM(oi.line_total) revenue FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.admin_id=? GROUP BY oi.name ORDER BY revenue DESC LIMIT 5", [$adminId]);
        $recentBookings = self::rows($pdo, "SELECT id, customer_name, service_name, date, time_slot, status FROM bookings WHERE admin_id=? ORDER BY created_at DESC LIMIT 8", [$adminId]);

        $integrations = ['v6_configured' => 0, 'v6_verified' => 0, 'legacy' => 0, 'deliveries_30d_sent' => 0, 'deliveries_30d_failed' => 0];
        if (class_exists('BookMeV6')) {
            $list = BookMeV6::listIntegrations($pdo, $adminId);
            $integrations['v6_configured'] = count($list);
            $integrations['v6_verified'] = count(array_filter($list, fn($r) => ($r['status'] ?? '') === 'verified'));
            $integrations['legacy'] = count(BookMeV6::legacyIntegrations($pdo, $adminId));
            $integrations['deliveries_30d_sent'] = self::count($pdo, "SELECT COUNT(*) FROM bm6_deliveries WHERE admin_id=? AND status='sent' AND created_at>=?", [$adminId, $thirtyAgo]);
            $integrations['deliveries_30d_failed'] = self::count($pdo, "SELECT COUNT(*) FROM bm6_deliveries WHERE admin_id=? AND status='failed' AND created_at>=?", [$adminId, $thirtyAgo]);
        }

        $onboarding = self::onboarding($settings, $bookings, $team, $finance, $marketing);
        $done = count(array_filter($onboarding, fn($i) => $i['done']));
        $health = null;
        if (class_exists('BookMeV5')) {
            $health = BookMeV5::businessHealth([
                'services' => $team['services'], 'staff' => $team['staff'],
                'pending_bookings' => $bookings['pending'], 'low_stock' => $inventory['low_stock'],
                'overdue_invoices' => $finance['overdue_invoices'], 'waitlist' => $marketing['waitlist'],
            ], $settings);
        }
        return [
            'bookings' => $bookings, 'customers' => $customers, 'finance' => $finance,
            'inventory' => $inventory, 'team' => $team, 'marketing' => $marketing,
            'top_services' => $topServices, 'top_products' => $topProducts,
            'recent_bookings' => $recentBookings, 'integrations' => $integrations,
            'onboarding' => $onboarding, 'onboarding_pct' => $onboarding ? (int)round($done / count($onboarding) * 100) : 0,
            'health' => $health,
            'system' => [
                'php' => PHP_VERSION,
                'extensions' => ['pdo_mysql' => extension_loaded('pdo_mysql'), 'curl' => extension_loaded('curl'), 'gd' => extension_loaded('gd'), 'mbstring' => extension_loaded('mbstring'), 'openssl' => extension_loaded('openssl'), 'intl' => extension_loaded('intl')],
            ],
        ];
    }

    /** First-run setup checklist — 8 steps, each checked against real data/settings. */
    public static function onboarding(array $settings, array $bookings, array $team, array $finance, array $marketing): array
    {
        return [
            ['step' => 'Business name & phone set', 'done' => !empty($settings['site_name']) && !empty($settings['site_phone']), 'link' => '/admin.php?view=settings'],
            ['step' => 'Currency & timezone set', 'done' => !empty($settings['currency']) && !empty($settings['timezone']), 'link' => '/admin.php?view=settings'],
            ['step' => 'At least one service', 'done' => ($team['services'] ?? 0) > 0, 'link' => '/admin.php?view=bookings'],
            ['step' => 'At least one staff member', 'done' => ($team['staff'] ?? 0) > 0, 'link' => '/admin.php?view=team'],
            ['step' => 'First booking received', 'done' => ($bookings['total'] ?? 0) > 0, 'link' => '/admin.php?view=bookings'],
            ['step' => 'Payment method configured (Razorpay / UPI)', 'done' => !empty($settings['razorpay_key_id']) || !empty($settings['business_upi_id']), 'link' => '/admin.php?view=settings'],
            ['step' => 'WhatsApp number set', 'done' => !empty($settings['whatsapp_phone']), 'link' => '/admin.php?view=settings'],
            ['step' => 'Landing page published', 'done' => ($marketing['landing_pages'] ?? 0) > 0, 'link' => '/admin.php?view=landing_builder'],
        ];
    }
}
