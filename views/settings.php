<?php
require_once __DIR__ . '/_init.php';
if (!in_array($user['role'], ['admin','super_admin'], true)) { http_response_code(403); exit('Admin only'); }
$groups = [
    'Business' => ['site_name','site_phone','site_email','site_url','theme_color','currency','timezone','business_hours','advanceNotice','maxBookingDays'],
    'Branding & SEO' => ['brand_tagline','brand_footer','brand_secondary','brand_accent','brand_custom_css','shop_heading','shop_description','seo_title','seo_description','seo_noindex'],
    'Email' => ['smtp_host','smtp_port','smtp_user','smtp_pass','smtp_secure','from_email','from_name'],
    'WhatsApp' => ['whatsapp_phone','whatsapp_access_token','whatsapp_phone_id','whatsapp_verify_token','whatsapp_app_secret','whatsapp_api_version'],
    'Google' => ['google_client_id','google_client_secret'],
    'Microsoft' => ['ms_client_id','ms_client_secret','ms_tenant_id'],
    'Payments' => ['razorpay_key_id','razorpay_key_secret','razorpay_webhook_secret','business_upi_id'],
    'Checkout' => ['checkout_guest','checkout_terms_required'],
    'Workflows' => ['approval_auto_threshold'],
];
$error = '';
$uploadedBrandMedia=[];
require_once __DIR__.'/../includes/media.php';
$fieldLabels=['site_name'=>'Business name','site_phone'=>'Phone number','site_email'=>'Email address','site_url'=>'Website URL','theme_color'=>'Brand color','currency'=>'Currency code','timezone'=>'Time zone','business_hours'=>'Business hours','advanceNotice'=>'Minimum booking notice (hours)','maxBookingDays'=>'Booking window (days)','smtp_host'=>'SMTP host','smtp_port'=>'SMTP port','smtp_user'=>'SMTP username','smtp_pass'=>'SMTP password','smtp_secure'=>'Email encryption','from_email'=>'Sender email','from_name'=>'Sender name','whatsapp_phone'=>'WhatsApp number','whatsapp_access_token'=>'Access token','whatsapp_phone_id'=>'Phone number ID','whatsapp_verify_token'=>'Verification token','whatsapp_app_secret'=>'App secret','whatsapp_api_version'=>'Graph API version','google_client_id'=>'Google client ID','google_client_secret'=>'Google client secret','ms_client_id'=>'Microsoft client ID','ms_client_secret'=>'Microsoft client secret','ms_tenant_id'=>'Microsoft tenant ID','razorpay_key_id'=>'Razorpay key ID','razorpay_key_secret'=>'Razorpay key secret','razorpay_webhook_secret'=>'Webhook secret','business_upi_id'=>'Business UPI ID'];
$fieldLabels += ['checkout_guest'=>'Guest checkout','checkout_terms_required'=>'Terms acceptance at checkout','approval_auto_threshold'=>'Auto-approve approvals up to (amount; 0 disables)','brand_footer'=>'Footer text','brand_secondary'=>'Secondary brand color','brand_accent'=>'Accent brand color','brand_custom_css'=>'Custom CSS (advanced)','shop_heading'=>'Shop heading','shop_description'=>'Shop introduction','seo_title'=>'Default SEO title','seo_description'=>'Default SEO description','seo_noindex'=>'Search visibility'];
$groupDescriptions=[ 'Checkout'=>'Who may check out, and whether terms must be accepted first. Applies per store at checkout.','Workflows'=>'Approval rules: small approvals can be approved automatically instead of waiting for a human.','Branding & SEO'=>'Shared business identity and search defaults. Page and product metadata take priority. Local sites always stay hidden from search.','Business'=>'Manage your business identity, regional preferences and booking availability.','Email'=>'Configure the email account used for business notifications.','WhatsApp'=>'Connect your WhatsApp Business account and messaging credentials.','Google'=>'Manage the credentials for your Google Workspace connection.','Microsoft'=>'Manage the credentials for your Microsoft 365 connection.','Payments'=>'Configure payment credentials for your business.'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    try {
        if (!in_array($_POST['timezone'] ?? APP_TIMEZONE, timezone_identifiers_list(), true)) throw new InvalidArgumentException('Choose a valid timezone, such as Asia/Kolkata.');
        if (!preg_match('/^#[a-f0-9]{6}$/i', $_POST['theme_color'] ?? '#3b82f6')) throw new InvalidArgumentException('Theme color must be a six-digit hex color.');
        if (isset($_POST['approval_auto_threshold']) && (!is_numeric($_POST['approval_auto_threshold']) || (float)$_POST['approval_auto_threshold'] < 0)) throw new InvalidArgumentException('Auto-approve threshold must be a non-negative amount.');
        if (isset($_POST['checkout_guest']) && !in_array($_POST['checkout_guest'], ['0','1'], true)) throw new InvalidArgumentException('Invalid guest checkout setting.');
        if (isset($_POST['checkout_terms_required']) && !in_array($_POST['checkout_terms_required'], ['0','1'], true)) throw new InvalidArgumentException('Invalid terms setting.');
        if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]-([01][0-9]|2[0-3]):[0-5][0-9]$/', $_POST['business_hours'] ?? '09:00-17:00')) throw new InvalidArgumentException('Business hours must use HH:MM-HH:MM.');
        $brandValues=Branding::validate($_POST);
        foreach (array_merge(...array_values($groups)) as $key) if (isset($_POST[$key]) && !is_string($_POST[$key])) throw new InvalidArgumentException('Invalid settings value.');
        foreach (['brand_logo','brand_favicon','brand_social_image'] as $key) {
            if (isset($_FILES[$key]) && ($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
                $uploadedBrandMedia[$key]=MediaLibrary::upload($pdo,$user['id'],$_FILES[$key],['png','jpg','jpeg','webp','gif','svg','avif'],2097152);
            }
        }
        $pdo->beginTransaction();
        foreach (['brand_logo','brand_favicon','brand_social_image'] as $key) {
            if (isset($uploadedBrandMedia[$key])) set_setting($pdo,$key,$uploadedBrandMedia[$key]['id'],$user['id']);
            elseif (($_POST['remove_'.$key] ?? '')==='1') set_setting($pdo,$key,'',$user['id']);
        }
        foreach ($groups as $fields) foreach ($fields as $key) {
            if (!isset($_POST[$key])) continue;
            $value = $brandValues[$key] ?? trim($_POST[$key]);
            if ($value === '' && preg_match('/secret|token|pass/', $key)) continue;
            set_setting($pdo, $key, $value, $user['id']);
        }
        $pdo->commit(); $msg = 'Settings saved.';
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($uploadedBrandMedia as $media) { try { MediaLibrary::delete($pdo,$media['id'],$user['id']); } catch (Throwable $cleanupError) { error_log('Brand image cleanup required: '.$media['id']); } }
        $error = $exception instanceof InvalidArgumentException ? $exception->getMessage() : 'Unable to save settings. Please try again.';
    }
}
$settings = get_admin_settings($user['id']);
$settings += ['seo_noindex'=>'0','site_name'=>APP_NAME,'theme_color'=>'#3b82f6','brand_secondary'=>'#1E4FD8','brand_accent'=>'#C9A86A','checkout_guest'=>'1','checkout_terms_required'=>'0','approval_auto_threshold'=>'0','currency'=>'INR','timezone'=>APP_TIMEZONE,'business_hours'=>'09:00-17:00','advanceNotice'=>'0','maxBookingDays'=>'90','smtp_port'=>'587','smtp_secure'=>'tls'];
$currentView = 'settings'; $pageTitle = 'Settings';
include __DIR__ . '/../templates/layout.php';
?>
<div class="max-w-4xl space-y-4"><div class="workspace-settings-intro"><div class="workspace-eyebrow">Workspace preferences</div><h1 class="text-2xl font-bold">Settings</h1><p>Personalize your experience and manage your business connections.</p></div>
<section class="appearance-preferences" aria-labelledby="appearance-heading"><div><h2 id="appearance-heading">Appearance</h2><p>Choose a color theme, or follow your device. Your preference is saved in this browser.</p></div><?= appearance_controls() ?></section>
<?php if ($msg): ?><p role="status" class="p-3 bg-green-50 text-green-800 rounded"><?= e($msg) ?></p><?php endif ?>
<?php if ($error): ?><p role="alert" class="p-3 bg-red-50 text-red-800 rounded"><?= e($error) ?></p><?php endif ?>
<form method="post" enctype="multipart/form-data" class="space-y-5"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<section class="bg-white rounded-xl border p-5"><h2 class="font-semibold">Brand images</h2><p class="text-sm text-gray-500 mb-4">Upload a logo, browser icon and social sharing image. Maximum 2 MB each. Uploaded images are public.</p><div class="grid md:grid-cols-3 gap-4">
<?php Branding::useOwner($user['id']); foreach (['brand_logo'=>'Business logo','brand_favicon'=>'Browser icon','brand_social_image'=>'Social sharing image'] as $key=>$label): $image=Branding::image($key); ?>
<div><?php if ($image): ?><img src="<?= e($image) ?>" alt="<?= e($label) ?> preview" width="96" height="96" style="object-fit:contain;height:96px"><?php endif; ?><label class="block text-sm"><?= e($label) ?><input class="block w-full mt-2" type="file" name="<?= e($key) ?>" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,image/avif"></label><?php if ($image): ?><label class="block text-sm mt-2"><input type="checkbox" name="remove_<?= e($key) ?>" value="1"> Remove saved image</label><?php endif; ?></div>
<?php endforeach; ?></div></section>
<section class="bg-white rounded-xl border p-5"><h2 class="font-semibold">Brand preview &amp; presets</h2><p class="text-sm text-gray-500 mt-1 mb-4">Pick a preset, or set your own colors above — the preview updates live, and saving applies the palette to admin, public pages, storefront and invoices.</p><div class="flex flex-wrap gap-2 mb-4"><?php foreach (['Royal'=>['#1E4FD8','#0B2A6B','#C9A86A'],'Emerald'=>['#059669','#064E3B','#F59E0B'],'Rose'=>['#E11D48','#881337','#F59E0B'],'Amber'=>['#D97706','#78350F','#1E4FD8'],'Slate'=>['#334155','#0F172A','#38BDF8']] as $pname=>$cols): ?><button type="button" data-preset="<?= e(implode(',', $cols)) ?>" class="px-3 py-1.5 border rounded-lg text-sm"><?= e($pname) ?></button><?php endforeach; ?></div><div id="brandPreview" class="border rounded-xl p-4 flex items-center gap-3"><span id="brandPreviewLogo"><?php Branding::useOwner($user['id']); echo Branding::logo(); ?></span><span><span class="block font-bold" id="brandPreviewName"><?= e($settings['site_name'] ?? APP_NAME) ?></span><span class="block text-sm text-gray-500"><?= e($settings['brand_tagline'] ?? '') ?></span></span><span class="ml-auto flex gap-2"><span class="px-3 py-1.5 rounded text-white text-sm" id="brandPreviewPrimary">Book</span><span class="px-3 py-1.5 rounded text-white text-sm" id="brandPreviewSecondary">Shop</span><span class="px-3 py-1.5 rounded text-sm" id="brandPreviewAccent">Offer</span></span></div><script>(function(){var f=function(n){return document.querySelector('[name="'+n+'"]')};var sync=function(){var p=f('theme_color'),s=f('brand_secondary'),a=f('brand_accent');if(p)document.getElementById('brandPreviewPrimary').style.background=p.value;if(s)document.getElementById('brandPreviewSecondary').style.background=s.value;if(a)document.getElementById('brandPreviewAccent').style.background=a.value;};['theme_color','brand_secondary','brand_accent'].forEach(function(n){var el=f(n);if(el)el.addEventListener('input',sync);});document.querySelectorAll('[data-preset]').forEach(function(b){b.addEventListener('click',function(){var c=b.dataset.preset.split(',');var m={theme_color:c[0],brand_secondary:c[1],brand_accent:c[2]};Object.keys(m).forEach(function(k){var el=f(k);if(el)el.value=m[k];var hx=document.querySelector('[data-hex-for="'+k+'"]');if(hx)hx.value=m[k];});sync();});});document.querySelectorAll('[data-hex-for]').forEach(function(hx){hx.addEventListener('input',function(){var el=f(hx.dataset.hexFor);if(el&&/^#[a-f0-9]{6}$/i.test(hx.value)){el.value=hx.value;sync();}});});sync();})();</script></section>
<?php foreach ($groups as $group=>$fields): ?><section class="bg-white rounded-xl border p-5"><h2 class="font-semibold"><?= e($group) ?></h2><p class="text-sm text-gray-500 mt-1 mb-4"><?= e($groupDescriptions[$group]) ?></p><div class="grid md:grid-cols-2 gap-4">
<?php foreach ($fields as $field): $secret = (bool)preg_match('/secret|token|pass/', $field); ?>
<label class="block text-sm"><?= e($fieldLabels[$field] ?? ucwords(str_replace('_',' ',$field))) ?><?php if ($field==='brand_custom_css'): ?><textarea aria-label="e.g. .business-wordmark { letter-spacing: 2px; }" name="brand_custom_css" rows="4" class="block w-full mt-1 p-2 border rounded font-mono text-xs" placeholder="e.g. .business-wordmark { letter-spacing: 2px; }"><?= e($settings[$field] ?? '') ?></textarea><span class="text-xs text-gray-500">CSS only. Tags, scripts, imports and expressions are stripped on save.</span><?php elseif ($field==='checkout_guest'): ?><select name="checkout_guest" class="block w-full mt-1 p-2 border rounded"><option value="1" <?= ($settings[$field] ?? '1')==='1' ? 'selected' : '' ?>>Guests may check out</option><option value="0" <?= ($settings[$field] ?? '1')==='0' ? 'selected' : '' ?>>Login required to check out</option></select><?php elseif ($field==='checkout_terms_required'): ?><select name="checkout_terms_required" class="block w-full mt-1 p-2 border rounded"><option value="0" <?= ($settings[$field] ?? '0')==='0' ? 'selected' : '' ?>>Terms not required</option><option value="1" <?= ($settings[$field] ?? '0')==='1' ? 'selected' : '' ?>>Customer must accept terms</option></select><?php elseif (in_array($field, ['theme_color','brand_secondary','brand_accent'], true)): ?><span class="flex items-center gap-2 mt-1"><input name="<?= e($field) ?>" type="color" value="<?= e(($settings[$field] ?? '') !== '' ? $settings[$field] : '#3b82f6') ?>" class="h-9 w-12 p-1 border rounded"><input type="text" data-hex-for="<?= e($field) ?>" value="<?= e($settings[$field] ?? '') ?>" class="flex-1 p-2 border rounded font-mono text-xs" aria-label="<?= e($fieldLabels[$field]) ?> hex"></span><?php elseif ($field==='seo_noindex'): ?><select name="seo_noindex" class="block w-full mt-1 p-2 border rounded"><option value="0" <?= ($settings[$field] ?? '0')==='0' ? 'selected' : '' ?>>Allow search indexing on production</option><option value="1" <?= ($settings[$field] ?? '0')==='1' ? 'selected' : '' ?>>Hide from search engines</option></select><?php else: ?><input name="<?= e($field) ?>" type="<?= $secret ? 'password' : 'text' ?>" value="<?= $secret ? '' : e($settings[$field] ?? '') ?>" <?= $secret ? 'autocomplete="new-password" placeholder="Leave blank to keep saved value"' : '' ?> class="block w-full mt-1 p-2 border rounded"><?php endif; ?></label>
<?php endforeach ?></div></section><?php endforeach ?>
<button class="px-5 py-3 bg-blue-600 text-white rounded-lg">Save settings</button></form></div>
<?php include __DIR__ . '/../templates/layout_end.php'; ?>
