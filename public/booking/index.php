<?php
require_once __DIR__ . "/../../config/config.php";
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/landing.php';
Database::getConnection();
$msg = '';
$services = Database::getConnection()->query("SELECT * FROM services WHERE is_active = 1 ORDER BY name")->fetchAll();
$settings = []; $res = Database::getConnection()->query("SELECT key_name, value FROM settings WHERE admin_id IS NULL OR admin_id = 'global'");
while ($r = $res->fetch()) $settings[$r['key_name']] = $r['value'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../../includes/security_guard.php';
    require_once __DIR__ . '/../../includes/booking.php';
    guard_public_booking();
    check_rate_limit('booking:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 60);
    try {
        $result = BookingService::create(Database::getConnection(), $_POST);
        header('Location: /manage/' . $result['manage_token']); exit;
    } catch (InvalidArgumentException | DomainException $exception) { $msg = $exception->getMessage(); }
}
header('X-Robots-Tag: noindex, nofollow');
?><!DOCTYPE html><html><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><title>Book</title>
<script src="https://cdn.tailwindcss.com"></script>
<script>tailwind.config={theme:{extend:{colors:{brand:{500:'<?= htmlspecialchars($settings['theme_color'] ?? '#2563eb') ?>',600:'#2563eb'}}}}}</script>
<style>body{font-family:-apple-system,sans-serif}</style>
</head><body class="bg-gray-50 min-h-screen flex items-center justify-center p-4">
<?php if ($msg): ?><div class="fixed top-4 right-4 bg-green-600 text-white px-4 py-3 rounded-xl shadow-2xl z-50"><i class="fas fa-check-circle mr-2"></i>Booking confirmed!</div><?php endif; ?>
<div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6">
    <div class="text-center mb-6"><h2 class="text-xl font-bold">Book Appointment</h2><p class="text-sm text-gray-500">Select service and time</p></div>
    <form method="post" class="space-y-3"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div><label class="block text-sm font-medium mb-1">Name</label><input type="text" name="name" required class="w-full px-3 py-2 border rounded-lg text-sm"></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="block text-sm font-medium mb-1">Phone</label><input type="tel" name="phone" required class="w-full px-3 py-2 border rounded-lg text-sm"></div>
            <div><label class="block text-sm font-medium mb-1">Email</label><input type="email" name="email" required class="w-full px-3 py-2 border rounded-lg text-sm"></div>
        </div>
        <div><label class="block text-sm font-medium mb-1">Service</label><select name="service_id" id="bk-service" class="w-full px-3 py-2 border rounded-lg text-sm"><?php foreach ($services as $s): ?><option value="<?= e($s['id']) ?>"><?= htmlspecialchars($s['name']) ?> (<?= $s['duration'] ?>min)</option><?php endforeach; ?></select></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="block text-sm font-medium mb-1">Date</label><input type="date" name="date" required min="<?= date('Y-m-d') ?>" class="w-full px-3 py-2 border rounded-lg text-sm"></div>
            <div><label class="block text-sm font-medium mb-1">Time</label><input type="time" name="time" required class="w-full px-3 py-2 border rounded-lg text-sm"></div>
        </div>
        <div><label class="block text-sm font-medium mb-1">Notes</label><textarea name="notes" rows="2" class="w-full px-3 py-2 border rounded-lg text-sm"></textarea></div>
        <div id="bk-fields" class="space-y-3"></div>
        <script>(function(){var esc=function(t){return String(t).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});};var render=function(fields){var box=document.getElementById('bk-fields');if(!fields||!fields.length){box.innerHTML='';return;}box.innerHTML=fields.map(function(f){var req=f.required==1?' required':'';var nm='answers['+f.id+']';var lbl='<label class="block text-sm font-medium mb-1">'+esc(f.label)+(f.required==1?' *':'')+'</label>';if(f.field_type==='textarea')return '<div>'+lbl+'<textarea name="'+nm+'" rows="2"'+req+' class="w-full px-3 py-2 border rounded-lg text-sm"></textarea></div>';if(f.field_type==='select')return '<div>'+lbl+'<select name="'+nm+'"'+req+' class="w-full px-3 py-2 border rounded-lg text-sm"><option value=""></option>'+(f.options||[]).map(function(o){return '<option value="'+esc(o)+'">'+esc(o)+'</option>';}).join('')+'</select></div>';if(f.field_type==='checkbox')return '<div><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="'+nm+'" value="1"'+(f.required==1?' required':'')+'>'+esc(f.label)+(f.required==1?' *':'')+'</label></div>';var t=f.field_type==='number'?'number':(f.field_type==='date'?'date':'text');return '<div>'+lbl+'<input type="'+t+'" name="'+nm+'"'+req+' class="w-full px-3 py-2 border rounded-lg text-sm"></div>';}).join('');};var load=function(){var id=document.getElementById('bk-service').value;if(!id){render([]);return;}fetch('/api/public.php?service_fields='+encodeURIComponent(id)).then(function(r){return r.json();}).then(function(d){render(d.fields||[]);});};document.getElementById('bk-service').addEventListener('change',load);load();})();</script>
        <button type="submit" class="w-full bg-brand-600 text-white py-3 rounded-xl font-medium">Confirm Booking</button>
    </form>
</div>
</body></html>
