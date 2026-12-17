<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/billing.php';

$gateway = $_GET['gateway'] ?? 'razorpay';
if (!is_string($gateway) || !in_array($gateway, ['razorpay','phonepe','paytm','upi'], true)) { http_response_code(400); exit('Invalid payment gateway'); }
$invoiceId = (string)($_GET['invoice_id'] ?? '');
$pdo = Database::getConnection();
$invoice = Billing::getPublicInvoice($pdo, $invoiceId, (string)($_GET['token'] ?? ''));
if (!$invoice && current_user()) $invoice = Billing::getInvoice($pdo, $invoiceId);
if (!$invoice) { http_response_code(404); exit('Invoice not found'); }
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
$siteName = get_setting('site_name', 'Business', $invoice['admin_id']);
$themeColor = get_setting('theme_color', '#3b82f6', $invoice['admin_id']);
if (!preg_match('/^#[a-f0-9]{6}$/iD', $themeColor)) $themeColor = '#3b82f6';
$businessName = get_setting('business_name', $siteName);

// A browser return only displays persisted state. Provider verification owns settlement.
$isVerified = $invoice['payment_status'] === 'paid' && $invoice['balance_amount'] <= 0;
$amount = (float)$invoice['paid_amount'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment <?= $isVerified ? 'Successful' : 'Processing' ?> — <?= e($siteName) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: #f8fafc; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: white; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.08); padding: 40px; max-width: 440px; width: 100%; text-align: center; }
        .icon { width: 80px; height: 80px; border-radius: 50%; margin: 0 auto 20px; display: flex; align-items: center; justify-content: center; font-size: 36px; }
        .icon.success { background: #dcfce7; color: #16a34a; }
        .icon.processing { background: #fef3c7; color: #d97706; }
        h1 { font-size: 22px; font-weight: 700; color: #1e293b; margin-bottom: 8px; }
        p { color: #64748b; font-size: 14px; line-height: 1.6; }
        .amount { font-size: 36px; font-weight: 700; color: <?= e($themeColor) ?>; margin: 16px 0; }
        .invoice-ref { font-size: 13px; color: #94a3b8; margin-bottom: 24px; }
        .details { background: #f8fafc; border-radius: 12px; padding: 16px; text-align: left; margin: 20px 0; }
        .detail-row { display: flex; justify-content: space-between; padding: 6px 0; font-size: 13px; }
        .detail-row .label { color: #64748b; }
        .detail-row .value { font-weight: 600; color: #1e293b; }
        .btn { display: inline-block; background: <?= e($themeColor) ?>; color: white; padding: 12px 32px; border-radius: 10px; text-decoration: none; font-size: 14px; font-weight: 600; margin-top: 16px; }
        .btn:hover { opacity: 0.9; }
        .qr-section { margin: 20px 0; text-align: center; }
        .qr-section img { max-width: 200px; border-radius: 12px; border: 1px solid #e2e8f0; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon <?= $isVerified ? 'success' : 'processing' ?>">
            <i class="fas <?= $isVerified ? 'fa-check' : 'fa-hourglass-half' ?>"></i>
        </div>

        <h1><?= $isVerified ? 'Payment Successful!' : 'Payment Processing' ?></h1>
        <p><?= $isVerified ? 'Your payment has been received and confirmed.' : 'Your payment is being processed. We will notify you once confirmed.' ?></p>

        <div class="amount">₹<?= number_format($amount ?: $invoice['total_amount'] ?? 0, 2) ?></div>
        <div class="invoice-ref">Invoice #<?= e($invoice['invoice_number'] ?? $invoiceId) ?></div>

        <div class="details">
            <div class="detail-row">
                <span class="label">Customer</span>
                <span class="value"><?= e($invoice['customer_name'] ?? 'N/A') ?></span>
            </div>
            <div class="detail-row">
                <span class="label">Payment Method</span>
                <span class="value"><?= e(ucfirst($gateway)) ?></span>
            </div>
            <div class="detail-row">
                <span class="label">Status</span>
                <span class="value" style="color: <?= $isVerified ? '#16a34a' : '#d97706' ?>"><?= $isVerified ? 'Paid' : 'Pending' ?></span>
            </div>
            <div class="detail-row">
                <span class="label">Date</span>
                <span class="value"><?= date('d M Y, h:i A') ?></span>
            </div>
        </div>

        <?php if ($isVerified): ?>
        <p style="font-size: 12px; color: #94a3b8; margin-top: 12px;">
            Your invoice balance has been settled.
        </p>
        <?php endif; ?>

        <a href="/" class="btn">Return to Home</a>
    </div>
</body>
</html>
