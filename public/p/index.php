<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/landing.php';
$slug = basename($_GET["slug"] ?? "");
$pdo = Database::getConnection();
$page = null;
$stmt = $pdo->prepare("SELECT * FROM landing_pages WHERE slug = ? AND status = 'published' AND deleted_at IS NULL");
$stmt->execute([$slug]);
$page = $stmt->fetch();
if (!$page) {
    Seo::notFound('This page is not published or does not exist.');
}
$canonicalPath = Seo::landingPath($pdo, $page);
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== $canonicalPath) Seo::redirect($canonicalPath);
Branding::useOwner($page["admin_id"]);
Landing::recordView($pdo, $page["id"]);
$blocks = json_decode($page["blocks"] ?? "[]", true) ?: [];
$svc = $pdo->prepare('SELECT id, name FROM services WHERE admin_id = ? AND is_active = 1 AND deleted_at IS NULL');
$svc->execute([$page['admin_id']]); $services = $svc->fetchAll();
$theme = json_decode($page["theme"] ?? "{}", true) ?: [];
$customCss = $page["custom_css"] ?? "";
$siteName = Branding::name();
$waPhone = Branding::value('whatsapp_phone');
$seoTitle = $page["seo_title"] ?: Branding::value('seo_title') ?: $page["title"];
$seoDesc = $page["seo_description"] ?: Branding::value('seo_description') ?: ($page["description"] ?? "");
$ogImage = $page["og_image"] ?? "";
$metaColor = $theme['bg_color'] ?? Branding::value('theme_color','#3b82f6');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= Seo::head($seoTitle, $seoDesc ?: $page['title'], Seo::landingPath($pdo, $page), $ogImage) ?>

<meta name="theme-color" content="<?=htmlspecialchars($metaColor)?>">



<link rel="stylesheet" href="/css/app.css?v=20261019">
<link rel="stylesheet" href="/assets/fontawesome/css/all.min.css">
<style>
:root{--primary:<?= htmlspecialchars($metaColor) ?>}
<?php if ($customCss): ?>
<?= $customCss ?>
<?php endif; ?>
.chat-widget{position:fixed;bottom:20px;right:20px;z-index:9998}
.chat-widget .chat-btn{width:56px;height:56px;border-radius:50%;background:#25d366;color:white;border:none;font-size:24px;cursor:pointer;box-shadow:0 4px 12px rgba(0,0,0,.2);display:flex;align-items:center;justify-content:center;transition:transform .2s}
.chat-widget .chat-btn:hover{transform:scale(1.1)}
.chat-widget .chat-panel{display:none;position:absolute;bottom:64px;right:0;width:320px;max-height:400px;background:white;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,.15);overflow:hidden}
.chat-widget.open .chat-panel{display:block}
.chat-panel .msg{padding:12px;margin:8px;border-radius:8px;max-width:85%;font-size:14px;line-height:1.5}
.chat-panel .user-msg{background:#dcf8c6;margin-left:auto}
.chat-panel .bot-msg{background:#f1f5f9}
.whatsapp-float{position:fixed;bottom:20px;right:20px;width:60px;height:60px;border-radius:50%;background:#25d366;color:white;display:flex;align-items:center;justify-content:center;font-size:28px;text-decoration:none;box-shadow:0 4px 12px rgba(0,0,0,.2);z-index:9999;transition:transform .2s}
.whatsapp-float:hover{transform:scale(1.1)}
#bookingModal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10000;align-items:center;justify-content:center}
#bookingModal.active{display:flex}
.booking-form{background:white;border-radius:16px;padding:32px;max-width:480px;width:90%;max-height:90vh;overflow-y:auto}
</style>

<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<script src="/js/request.js"></script>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to content</a>
<nav class="bg-white shadow-sm sticky top-0 z-50">
<div class="max-w-7xl mx-auto px-4 flex justify-between h-16 items-center">
<div class="flex items-center gap-2">
<div class="w-8 h-8 rounded-lg flex items-center justify-center text-white text-sm" style="background:<?=htmlspecialchars($theme["bg_color"]??"#3b82f6")?>"><i class="fas fa-calendar-check"></i></div>
<?= Branding::logo() ?><span class="text-xl font-bold"><?=htmlspecialchars($siteName)?></span>
</div>
<div class="flex gap-3"><a href="/shop?admin_id=<?= rawurlencode($page['admin_id']) ?>" class="px-3 py-2">Shop</a>
<a href="/booking/" class="text-gray-600 hover:text-primary font-medium px-3 py-2">Services</a>
<?php if ($waPhone): ?><a href="https://wa.me/<?=htmlspecialchars(preg_replace('/[^0-9]/', '', $waPhone))?>" class="text-green-700 font-medium px-3 py-2"><i class="fab fa-whatsapp" aria-hidden="true"></i> WhatsApp</a><?php endif; ?>
<a href="/booking/" class="px-5 py-2 rounded-lg font-medium" style="color:<?= Seo::foreground($metaColor) ?>;background:<?=htmlspecialchars($metaColor)?>">Book Now</a>
</div>
</div>
</nav>

<main id="main-content">
<?= Landing::renderPage($blocks, $page['title']) ?>
</main>

<?= Seo::navigation($pdo) ?>
<footer class="py-8 text-center text-gray-600 text-sm bg-gray-50">&copy; <?=date("Y")?> <?=htmlspecialchars(Branding::value('brand_footer') ?: $siteName)?>.</footer>

<?php
$waFloat = false; $chatWidget = false;
foreach ($blocks as $block):
    if ($block["type"] === "whatsapp_float" && !$waFloat) { $waFloat = true; $c = $block["content"] ?? [];
        $phone = htmlspecialchars($c["phone"] ?: $waPhone);
        $msg = urlencode($c["message"] ?? "Hi, I need help"); ?>
<a href="https://wa.me/<?=$phone?>?text=<?=$msg?>" target="_blank" class="whatsapp-float"><i class="fab fa-whatsapp"></i></a>
<?php }
    if ($block["type"] === "chat_wizard" && !$chatWidget) { $chatWidget = true; $c = $block["content"] ?? [];
        $channels = $c["channels"] ?? "chat"; ?>
<div class="chat-widget" id="chatWidget">
<div class="chat-panel">
<div class="p-3" style="background:<?=htmlspecialchars($theme["bg_color"]??"#3b82f6")?>;color:white"><strong><?=htmlspecialchars($c["title"] ?? "Chat")?></strong></div>
<div class="p-2" id="chatMessages">
<div class="msg bot-msg"><?=htmlspecialchars($c["welcomeMsg"] ?? "Hi! How can we help?")?></div>
</div>
<div class="p-2 border-t flex gap-2">
<input type="text" id="chatInput" aria-label="Type your message" placeholder="Type..." class="flex-1 px-3 py-2 border rounded-lg text-sm">
<button onclick="sendChat()" class="px-4 py-2 text-white rounded-lg text-sm font-medium" style="background:<?=htmlspecialchars($theme["bg_color"]??"#3b82f6")?>">Send</button>
</div>
</div>
<button class="chat-btn" onclick="document.getElementById('chatWidget').classList.toggle('open')"><i class="fas fa-comment-dots"></i></button>
</div>
<?php }
    if ($block["type"] === "booking_form") { $c = $block["content"] ?? []; ?>
<div id="bookingModal" onclick="if(event.target===this)this.classList.remove('active')">
<div class="booking-form">
<div class="flex justify-between items-center mb-4">
<h3 class="text-xl font-bold"><?=htmlspecialchars($c["heading"] ?? "Book Appointment")?></h3>
<button onclick="document.getElementById('bookingModal').classList.remove('active')" class="text-gray-400 text-2xl">&times;</button>
</div>
<form id="bookingForm" onsubmit="submitBooking(event)">
<div class="grid grid-cols-2 gap-4 mb-4">
<div><label class="block text-sm font-medium mb-1">Name *</label><input type="text" name="name" required class="w-full px-3 py-2 border rounded-lg"></div>
<div><label class="block text-sm font-medium mb-1">Phone</label><input type="tel" name="phone" class="w-full px-3 py-2 border rounded-lg"></div>
</div>
<div class="grid grid-cols-2 gap-4 mb-4">
<div><label class="block text-sm font-medium mb-1">Date *</label><input type="date" name="date" required class="w-full px-3 py-2 border rounded-lg"></div>
<div><label class="block text-sm font-medium mb-1">Time *</label><select name="time" required class="w-full px-3 py-2 border rounded-lg"><option value="">Select</option><?php for($h=9;$h<17;$h++): $t=sprintf("%02d:00",$h);?><option value="<?=$t?>"><?=$t?></option><?php endfor; ?></select></div>
</div>
<label class="block text-sm font-medium mb-1">Service</label>
<select name="service_id" required class="w-full px-3 py-2 border rounded-lg mb-4"><option value="">Select Service</option><?php foreach ($services as $service): ?><option value="<?= e($service['id']) ?>"><?= e($service['name']) ?></option><?php endforeach ?></select>
<label class="block text-sm font-medium mb-1">Email</label><input type="email" name="email" required class="w-full px-3 py-2 border rounded-lg mb-4">
<label class="block text-sm font-medium mb-1">Notes</label><textarea name="notes" rows="2" class="w-full px-3 py-2 border rounded-lg mb-4"></textarea>
<button type="submit" class="w-full py-3 text-white font-medium rounded-lg" style="background:<?=htmlspecialchars($theme["bg_color"]??"#3b82f6")?>"><?=htmlspecialchars($c["submitText"] ?? "Confirm Booking")?></button>
</form>
</div>
</div>
<?php } endforeach; ?>

<script>
function sendChat(){
  var input=document.getElementById("chatInput"),msgs=document.getElementById("chatMessages");
  if(!input.value.trim())return;
  msgs.innerHTML+='<div class="msg user-msg">'+input.value+'</div>';
  msgs.scrollTop=msgs.scrollHeight;
  setTimeout(function(){msgs.innerHTML+='<div class="msg bot-msg">Thanks for reaching out! We\'ll respond shortly. For faster help, WhatsApp us.</div>';msgs.scrollTop=msgs.scrollHeight},800);
  input.value="";
}
function submitBooking(e){
  e.preventDefault();
  var f=new FormData(e.target);
  var data={};
  f.forEach(function(v,k){data[k]=v});
  data.action="create_booking";
  data.endpoint="bookings";
  fetch("/api/v2/api.php",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify(data)})
  .then(function(r){return r.json()})
  .then(function(j){
    if(j.success){window.location.href="/manage/"+j.manage_token}
    else{alert("Error: "+(j.error||"Unknown"));}
  })
  .catch(function(){alert("Unable to submit the booking. Please retry.");});
}
document.getElementById("chatInput")?.addEventListener("keypress",function(e){if(e.key==="Enter")sendChat()});
</script>
</body>
</html>
