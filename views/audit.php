<?php
/**
 * Audit log (V1.3) — audit_log was written by code but had no screen.
 * Admin-only, scoped to this admin, filter by action, paginated, CSV export.
 */
require_once __DIR__ . "/_init.php";
if (!in_array($user['role'], ['admin', 'super_admin'], true)) { http_response_code(403); exit('Admin only'); }
$filter = trim((string)($_GET['action'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 100; $offset = ($page - 1) * $per;
$params = [$user['id']]; $where = "WHERE admin_id=?";
if ($filter !== '') { $where .= " AND action LIKE ?"; $params[] = '%' . $filter . '%'; }
$total = 0; $rows = [];
try { $s = $pdo->prepare("SELECT COUNT(*) FROM audit_log $where"); $s->execute($params); $total = (int)$s->fetchColumn(); } catch (Throwable) {}
try { $s = $pdo->prepare("SELECT action, entity_type, entity_id, ip_address, details, created_at FROM audit_log $where ORDER BY created_at DESC LIMIT $per OFFSET $offset"); $s->execute($params); $rows = $s->fetchAll(); } catch (Throwable) {}
if (($_GET['export'] ?? '') === 'csv') {
    // V1.4: export is the full filtered set (up to 5000), not just the 100 rows on this page.
    try { $es = $pdo->prepare("SELECT action, entity_type, entity_id, ip_address, details, created_at FROM audit_log $where ORDER BY created_at DESC LIMIT 5000"); $es->execute($params); $rows = $es->fetchAll(); } catch (Throwable) {}
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="bookme-audit-' . date('Y-m-d') . '.csv"');
    echo "created_at,action,entity_type,entity_id,ip_address,details\n";
    foreach ($rows as $r) { $cells = [$r['created_at'] ?? '', $r['action'] ?? '', $r['entity_type'] ?? '', $r['entity_id'] ?? '', $r['ip_address'] ?? '', is_string($r['details'] ?? null) ? $r['details'] : json_encode($r['details'] ?? [])]; echo implode(',', array_map(fn($c) => '"' . str_replace('"', '""', (string)$c) . '"', $cells)) . "\n"; }
    exit;
}
$currentView = 'audit'; $pageTitle = 'Audit Log';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-4">
    <div class="flex items-center justify-between"><div><h1 class="text-2xl font-bold text-gray-800">Audit Log</h1><p class="text-sm text-gray-500"><?= (int)$total ?> entries for this business · page <?= (int)$page ?></p></div><a href="/admin.php?view=audit&export=csv&action=<?= urlencode($filter) ?>" class="border rounded-lg px-4 py-2 text-sm">Export CSV (all filtered, max 5000)</a></div>
    <form method="get" class="flex gap-2"><input type="hidden" name="view" value="audit"><input name="action" value="<?= htmlspecialchars($filter) ?>" placeholder="Filter by action, e.g. login_success" class="border rounded-lg px-3 py-2 text-sm flex-1"><button class="bg-brand-600 text-white px-4 py-2 rounded-lg text-sm">Filter</button><?php if ($filter): ?><a href="/admin.php?view=audit" class="border rounded-lg px-4 py-2 text-sm">Clear</a><?php endif; ?></form>
    <?php if (!$rows): ?><div class="bg-white rounded-xl border p-8 text-center text-gray-400 text-sm">No audit entries yet — logins, OAuth connections, 2FA changes and webhook approvals are recorded here as they happen.</div>
    <?php else: ?><div class="bg-white rounded-xl border overflow-hidden"><table class="w-full text-sm"><thead class="bg-gray-50"><tr><th class="text-left px-4 py-2">When</th><th class="text-left px-4 py-2">Action</th><th class="text-left px-4 py-2">Entity</th><th class="text-left px-4 py-2">IP</th></tr></thead><tbody class="divide-y divide-gray-100"><?php foreach ($rows as $r): ?><tr><td class="px-4 py-2 whitespace-nowrap"><?= htmlspecialchars($r['created_at'] ?? '') ?></td><td class="px-4 py-2 font-mono text-xs"><?= htmlspecialchars($r['action'] ?? '') ?></td><td class="px-4 py-2"><?= htmlspecialchars(trim(($r['entity_type'] ?? '') . ' ' . ($r['entity_id'] ?? ''))) ?></td><td class="px-4 py-2"><?= htmlspecialchars($r['ip_address'] ?? '') ?></td></tr><?php endforeach; ?></tbody></table></div>
    <div class="flex gap-2"><?php if ($page > 1): ?><a href="/admin.php?view=audit&page=<?= $page - 1 ?>&action=<?= urlencode($filter) ?>" class="border rounded-lg px-4 py-2 text-sm">← Previous</a><?php endif; ?><?php if ($total > $page * $per): ?><a href="/admin.php?view=audit&page=<?= $page + 1 ?>&action=<?= urlencode($filter) ?>" class="border rounded-lg px-4 py-2 text-sm">Next →</a><?php endif; ?></div><?php endif; ?>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
