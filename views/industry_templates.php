<?php
require_once __DIR__ . "/_init.php";
require_once __DIR__ . '/../includes/bookme-v5.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    if ($_POST['action'] === 'apply') {
        $template = json_decode($_POST['template_config'], true);
        $presetId = (string)($template['industry'] ?? '');
        try {
            // v5: applying a template now actually seeds starter services (idempotent
            // by name) and sets business hours — previously it only set one setting.
            $result = BookMeV5::applyBusinessPreset($pdo, (string)$user['id'], $presetId);
            if (function_exists('set_setting')) {
                set_setting($pdo, 'industry', $presetId, (string)$user['id']);
                set_setting($pdo, 'business_hours', $result['business_hours'], (string)$user['id']);
            }
            $msg = "Template '{$result['name']}' applied: {$result['created']} starter service(s) created, {$result['skipped']} already existed (skipped), business hours set to {$result['business_hours']}.";
        } catch (Throwable $e) {
            $error = 'Could not apply template: ' . $e->getMessage();
        }
    }
}
$presets = BookMeV5::businessPresets();
$templates = [
    ['id'=>'retail','name'=>'Retail Store','icon'=>'fa-store','desc'=>'Product catalog, barcode, inventory, POS billing with GST'],
    ['id'=>'restaurant','name'=>'Restaurant','icon'=>'fa-utensils','desc'=>'Table ordering, KOT, modifiers, split bills'],
    ['id'=>'pharmacy','name'=>'Pharmacy','icon'=>'fa-pills','desc'=>'Expiry tracking, batch numbers, prescriptions'],
    ['id'=>'grocery','name'=>'Grocery','icon'=>'fa-carrot','desc'=>'Weight items, perishable tracking, loyalty'],
    ['id'=>'salon_spa','name'=>'Salon/Spa','icon'=>'fa-spa','desc'=>'Appointments, staff commission, packages'],
    ['id'=>'electronics','name'=>'Electronics','icon'=>'fa-microchip','desc'=>'IMEI tracking, warranty, serial numbers'],
    ['id'=>'fashion','name'=>'Fashion','icon'=>'fa-tshirt','desc'=>'Size/color variants, seasons, alterations'],
    ['id'=>'cafe','name'=>'Cafe/QSR','icon'=>'fa-coffee','desc'=>'Fast ordering, combos, online orders'],
    ['id'=>'education','name'=>'Education','icon'=>'fa-graduation-cap','desc'=>'Fee management, students, exams, library'],
    ['id'=>'hospital','name'=>'Hospital','icon'=>'fa-hospital','desc'=>'Patients, appointments, prescriptions, insurance'],
    ['id'=>'real_estate','name'=>'Real Estate','icon'=>'fa-building','desc'=>'Listings, leads, commissions, bookings'],
    ['id'=>'service_center','name'=>'Service Center','icon'=>'fa-wrench','desc'=>'Tickets, technicians, AMC, parts inventory']
];
$currentView = 'industry_templates'; $pageTitle = 'Industry Templates';
include __DIR__ . '/../templates/layout.php';
?>
<div class="space-y-4">
    <div><h1 class="text-2xl font-bold text-gray-800">Industry Templates</h1>
    <p class="text-sm text-gray-500">Choose a template to configure your system. Applying one seeds its starter services (skipping any you already have) and sets business hours — it never deletes anything.</p></div>
    <?php if ($msg): ?><div class="bg-green-50 text-green-700 p-3 rounded-lg text-sm"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="bg-red-50 text-red-700 p-3 rounded-lg text-sm"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($templates as $t): ?>
        <div class="bg-white rounded-xl p-5 border border-gray-100 hover:border-brand-300 hover:shadow-lg transition">
            <div class="flex items-center gap-3 mb-3">
                <div class="w-12 h-12 bg-brand-50 rounded-xl flex items-center justify-center"><i class="fas <?= htmlspecialchars($t['icon']) ?> text-2xl text-brand-600"></i></div>
                <h3 class="font-semibold text-gray-800"><?= htmlspecialchars($t['name']) ?></h3>
            </div>
            <p class="text-sm text-gray-500 mb-3"><?= htmlspecialchars($t['desc']) ?></p>
            <?php if (!empty($presets[$t['id']]['services'])): ?><p class="text-xs text-gray-500 mb-3">Starter services: <?= htmlspecialchars(implode(', ', array_map(fn($s) => $s['name'] . ' (' . $s['duration'] . ' min)', $presets[$t['id']]['services']))) ?></p><?php endif; ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="action" value="apply">
                <input type="hidden" name="template_config" value="<?= htmlspecialchars(json_encode(['industry' => $t['id']])) ?>">
                <button type="submit" class="w-full bg-brand-600 text-white py-2 rounded-lg text-sm hover:bg-brand-700"><i class="fas fa-check mr-1"></i> Apply Template</button>
            </form>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
