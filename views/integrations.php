<?php $currentView = 'integrations'; $pageTitle = 'Integrations'; $tab = $_GET['tab'] ?? 'overview'; ?>
<div class="flex gap-2 mb-6 border-b border-gray-200">
<?php foreach (['overview'=>'Overview','calendar'=>'Calendars','communication'=>'Communication','payments'=>'Payments','storage'=>'Storage','automation'=>'Automation'] as $k=>$v): ?>
  <a href="?view=integrations&tab=<?= $k ?>" class="px-4 py-2 text-sm font-medium border-b-2 <?= $tab===$k?'border-brand-500 text-brand-600':'border-transparent text-gray-500' ?>"><?= $v ?></a>
<?php endforeach; ?>
</div>
<?php if ($tab === 'overview'): ?>
<div class="bg-white rounded-xl border p-5">
  <h3 class="font-semibold mb-4">All Integrations</h3>
  <div id="intList"></div>
</div>
<?php else: ?>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<?php
$integrations = [
  'calendar' => [
    ['id'=>'google','name'=>'Google Calendar','icon'=>'fab fa-google','desc'=>'Sync bookings to Google Calendar','color'=>'#ea4335'],
    ['id'=>'microsoft','name'=>'Microsoft Outlook','icon'=>'fab fa-microsoft','desc'=>'Sync with Microsoft 365 calendar','color'=>'#0078d4'],
    ['id'=>'apple','name'=>'Apple iCal','icon'=>'fab fa-apple','desc'=>'iCalendar (.ics) feed URL','color'=>'#000'],
  ],
  'communication' => [
    ['id'=>'whatsapp','name'=>'WhatsApp Business','icon'=>'fa-whatsapp','desc'=>'Send automated WhatsApp messages','color'=>'#25d366'],
    ['id'=>'twilio','name'=>'Twilio SMS','icon'=>'fa-sms','desc'=>'Send SMS notifications','color'=>'#f22f46'],
    ['id'=>'slack','name'=>'Slack','icon'=>'fab fa-slack','desc'=>'Post notifications to Slack channels','color'=>'#4a154b'],
    ['id'=>'telegram','name'=>'Telegram Bot','icon'=>'fa-telegram','desc'=>'Telegram bot for customer chat','color'=>'#0088cc'],
  ],
  'payments' => [
    ['id'=>'stripe','name'=>'Stripe','icon'=>'fab fa-stripe','desc'=>'Accept credit card payments','color'=>'#635bff'],
    ['id'=>'paypal','name'=>'PayPal','icon'=>'fab fa-paypal','desc'=>'Receive PayPal payments','color'=>'#003087'],
    ['id'=>'razorpay','name'=>'Razorpay','icon'=>'fa-credit-card','desc'=>'Razorpay for India payments','color'=>'#3395ff'],
    ['id'=>'phonepe','name'=>'PhonePe','icon'=>'fa-mobile','desc'=>'PhonePe payment gateway','color'=>'#6739b7'],
  ],
  'storage' => [
    ['id'=>'dropbox','name'=>'Dropbox','icon'=>'fab fa-dropbox','desc'=>'Backup files to Dropbox','color'=>'#0061ff'],
    ['id'=>'gdrive','name'=>'Google Drive','icon'=>'fab fa-google-drive','desc'=>'Cloud file storage','color'=>'#4285f4'],
  ],
  'automation' => [
    ['id'=>'zapier','name'=>'Zapier','icon'=>'fa-bolt','desc'=>'Connect to 5000+ apps via webhooks','color'=>'#ff4a00'],
    ['id'=>'webhook','name'=>'Custom Webhook','icon'=>'fa-link','desc'=>'POST booking data to your endpoint','color'=>'#6b7280'],
    ['id'=>'integromat','name'=>'Make (Integromat)','icon'=>'fa-cogs','desc'=>'Advanced automation scenarios','color'=>'#6d00cc'],
  ],
];
$current = $integrations[$tab] ?? [];
?>
<?php foreach ($current as $i): ?>
<div class="bg-white rounded-xl border p-5">
  <div class="flex items-start justify-between mb-3">
    <div class="w-12 h-12 rounded-lg flex items-center justify-center text-white text-xl" style="background:<?= $i['color'] ?>"><i class="fas <?= $i['icon'] ?>"></i></div>
    <span id="status_<?= $i['id'] ?>" class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-600">Disconnected</span>
  </div>
  <h4 class="font-semibold mb-1"><?= $i['name'] ?></h4>
  <p class="text-xs text-gray-500 mb-3"><?= $i['desc'] ?></p>
  <a href="/admin.php?view=integrations_plus" class="block text-center w-full bg-brand-600 text-white px-3 py-2 rounded-lg text-sm">Configure in Integration Hub</a>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<script>
// 1.15.2: the old Configure modal posted to a v2 endpoint that no longer
// exists and then reported 'Connected' whatever the server said. It is
// retired: configuration lives in the Integration Hub, and this view only
// displays real statuses from the v6 API (secrets masked by the API).
var LEGACY_TO_V6 = {'slack':'slack','stripe':'stripe','razorpay':'razorpay','webhook':'webhook','zapier':'webhook','twilio':'twilio_sms','google':'google_calendar','microsoft':'outlook_calendar'};
async function loadInts(){
  try {
    const r = await fetch('/api/v6.php?action=integrations');
    const j = await r.json();
    if (!j.integrations) return;
    var byProvider = {};
    j.integrations.forEach(function(i){ byProvider[i.provider] = i; });
    Object.keys(LEGACY_TO_V6).forEach(function(legacy){
      var v6 = byProvider[LEGACY_TO_V6[legacy]];
      var el = document.getElementById('status_' + legacy);
      if (el && v6) {
        var connected = !!v6.enabled && v6.status !== 'not_configured';
        el.textContent = connected ? 'Connected' : 'Disconnected';
        el.className = 'px-2 py-1 text-xs rounded-full ' + (connected ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600');
      }
    });
    var list = document.getElementById('intList');
    if (list) {
      if (j.integrations.length) list.innerHTML = '<div class="grid grid-cols-2 gap-3">' + j.integrations.map(function(i){
        return '<div class="border rounded-lg p-3"><div class="font-medium">' + i.provider + '</div><div class="text-xs">' + (i.enabled ? i.status : 'disabled') + '</div></div>';
      }).join('') + '</div>';
      else list.innerHTML = '<div class="text-gray-400">No integrations configured</div>';
    }
  } catch (e) {}
}
loadInts();
</script>
