<?php
/**
 * Payment Manager — unified interface for all Indian payment gateways
 * Supports: Razorpay, PhonePe, Paytm, UPI
 */
require_once __DIR__ . '/../ownership.php';
require_once __DIR__ . '/razorpay.php';
require_once __DIR__ . '/phonepe.php';
require_once __DIR__ . '/paytm.php';
require_once __DIR__ . '/upi.php';

class PaymentManager
{
    private $pdo;
    private $adminId;
    private $gateways = [];

    public function __construct($pdo, $adminId, ?array $gateways = null)
    {
        $this->pdo = $pdo;
        $this->adminId = $adminId;
        if (!$adminId) throw new InvalidArgumentException('Payment owner required');
        if ($gateways !== null) $this->gateways = $gateways;
        else $this->loadGateways();
    }

    private function loadGateways()
    {
        $settings = get_admin_settings($this->adminId);

        // Razorpay
        if (!empty($settings['razorpay_key_id']) && !empty($settings['razorpay_key_secret'])) {
            $this->gateways['razorpay'] = new RazorpayGateway(
                $settings['razorpay_key_id'],
                $settings['razorpay_key_secret'],
                ($settings['razorpay_env'] ?? 'sandbox') === 'production'
                    ? 'https://api.razorpay.com/v1'
                    : 'https://api.razorpay.com/v1'
            );
        }

        // PhonePe
        if (!empty($settings['phonepe_client_id']) && !empty($settings['phonepe_client_secret'])) {
            $this->gateways['phonepe'] = new PhonePeGateway(
                $settings['phonepe_client_id'],
                $settings['phonepe_client_version'] ?? '1',
                $settings['phonepe_client_secret'],
                $settings['phonepe_env'] ?? 'sandbox'
            );
        }

        // Paytm
        if (!empty($settings['paytm_merchant_id']) && !empty($settings['paytm_merchant_key'])) {
            $this->gateways['paytm'] = new PaytmGateway(
                $settings['paytm_merchant_id'],
                $settings['paytm_merchant_key'],
                $settings['paytm_merchant_website'] ?? 'DEFAULT',
                $settings['paytm_env'] ?? 'sandbox'
            );
        }

        // UPI
        $upiId = $settings['business_upi_id'] ?? '';
        $upiName = $settings['business_name'] ?? '';
        if ($upiId && UpiGateway::validateUpiId($upiId)) {
            $this->gateways['upi'] = new UpiGateway($upiId, $upiName);
        }
    }

    public function getAvailableGateways()
    {
        return array_keys($this->gateways);
    }

    public function getGateway($name)
    {
        return $this->gateways[$name] ?? null;
    }

    public function createPaymentOrder($gateway, $amount, $invoiceId, $customer)
    {
        $invoice=require_owned_record($this->pdo,'invoices',(string)$invoiceId,(string)$this->adminId);
        $amount=round((float)$invoice['total_amount']-(float)$invoice['paid_amount'],2);
        if ($amount<=0 || $invoice['payment_status']==='cancelled') throw new DomainException('Invoice has no payable balance');
        if ($gateway!=='razorpay' && $invoice['currency']!=='INR') throw new DomainException('This gateway requires an INR invoice');
        $gw = $this->gateways[$gateway] ?? null;
        if (!$gw) return ['success' => false, 'error' => 'Gateway not configured'];

        $result = ['success' => false, 'gateway' => $gateway];

        switch ($gateway) {
            case 'razorpay':
                $order = $gw->createOrder($amount, $invoice['currency'], $invoiceId, [
                    'invoice_id' => $invoiceId,
                    'customer' => $customer['name']
                ]);
                if (isset($order['id'])) {
                    $this->recordTransaction($invoiceId, $gateway, $order['id'], $amount);
                    $result = array_merge($result, [
                        'success' => true,
                        'order_id' => $order['id'],
                        'amount' => $amount,
                        'currency' => $invoice['currency'],
                        'key' => get_admin_settings($this->adminId)['razorpay_key_id'],
                        'name' => get_setting('business_name', 'Business'),
                        'description' => 'Invoice #' . $invoiceId
                    ]);
                }
                break;

            case 'phonepe':
                $link = $gw->createPaymentLink($amount, $customer['id'], $customer['phone'], $customer['name'], $invoiceId);
                if ($link['success']) {
                    $this->recordTransaction($invoiceId, $gateway, $link['transaction_id'], $amount);
                    $result = array_merge($result, $link);
                }
                break;

            case 'paytm':
                $txnId = 'TXN' . time() . rand(1000, 9999);
                $txn = $gw->initiateTransaction($txnId, $amount, $customer);
                if ($txn['success']) {
                    $this->recordTransaction($invoiceId, $gateway, $txnId, $amount);
                    $result = array_merge($result, [
                        'success' => true,
                        'transaction_id' => $txnId,
                        'txn_token' => $txn['txn_token'],
                        'mid' => get_admin_settings($this->adminId)['paytm_merchant_id'],
                        'amount' => $amount
                    ]);
                }
                break;

            case 'upi':
                $qr = $gw->generateQRCode($amount, 'Invoice #' . $invoiceId);
                $this->recordTransaction($invoiceId, $gateway, 'UPI-' . time(), $amount);
                $result = array_merge($result, $qr);
                break;
        }

        return $result;
    }

    public function verifyWebhook($gateway, $body, $signature)
    {
        $gw = $this->gateways[$gateway] ?? null;
        if (!$gw) return false;

        $settings = get_admin_settings($this->adminId);

        switch ($gateway) {
            case 'razorpay':
                return $gw->verifyWebhook($body, $signature, $settings['razorpay_webhook_secret'] ?? '');
            case 'phonepe':
                return !empty($settings['phonepe_webhook_username']) && !empty($settings['phonepe_webhook_password'])
                    && hash_equals(hash('sha256',$settings['phonepe_webhook_username'].':'.$settings['phonepe_webhook_password']),$signature);
            default:
                return false;
        }
    }

    /** Provider proof is fetched server-side; browser and webhook payloads only select a saved attempt. */
    public function verifyPayment(string $gateway, string $reference, string $paymentId = ''): array {
        $stmt = $this->pdo->prepare('SELECT * FROM payment_transactions WHERE admin_id=? AND gateway=? AND (id=? OR gateway_txn_id=?) LIMIT 1');
        $stmt->execute([$this->adminId,$gateway,$reference,$reference]);
        $transaction = $stmt->fetch();
        if (!$transaction) throw new ResourceNotFound('Payment transaction not found');
        $gw = $this->getGateway($gateway);
        if (!$gw) throw new DomainException('Gateway not configured');
        $orderId = $transaction['gateway_txn_id'];
        switch ($gateway) {
            case 'razorpay':
                if (!preg_match('/^pay_[a-zA-Z0-9]+$/D',$paymentId)) throw new InvalidArgumentException('Razorpay payment_id required');
                $data = $gw->getPayment($paymentId);
                if (($data['status'] ?? '') !== 'captured' || ($data['order_id'] ?? '') !== $orderId || ($data['id'] ?? '') !== $paymentId) throw new DomainException('Payment is not captured for this order');
                $minor = $data['amount'] ?? null;
                $currency = $data['currency'] ?? '';
                break;
            case 'phonepe':
                $data = $gw->checkStatus($orderId);
                if (($data['state'] ?? '') !== 'COMPLETED') throw new DomainException('Payment is not completed');
                $completed = array_values(array_filter($data['paymentDetails'] ?? [], static fn($p) => ($p['state'] ?? '') === 'COMPLETED'));
                $paymentId = (string)($completed[0]['transactionId'] ?? '');
                if ($paymentId === '') throw new DomainException('Payment proof is incomplete');
                $minor = $data['amount'] ?? null; $currency = 'INR';
                break;
            case 'paytm':
                $response = $gw->checkStatus($orderId); $data = $response['body'] ?? [];
                $settings = get_admin_settings($this->adminId);
                if (($data['resultInfo']['resultStatus'] ?? '') !== 'TXN_SUCCESS' || ($data['orderId'] ?? '') !== $orderId || ($data['mid'] ?? '') !== ($settings['paytm_merchant_id'] ?? '')) throw new DomainException('Payment is not completed for this order');
                $paymentId = (string)($data['txnId'] ?? '');
                $minor = isset($data['txnAmount']) && is_numeric($data['txnAmount']) ? (int)round((float)$data['txnAmount']*100) : null;
                $currency = 'INR';
                break;
            default: throw new DomainException('This payment method requires manual reconciliation');
        }
        if (!is_int($minor) || $minor<=0 || $minor !== (int)round((float)$transaction['amount']*100) || $currency !== $transaction['currency'] || $paymentId === '') throw new DomainException('Payment amount or currency does not match the saved attempt');
        return $this->applyVerifiedPayment($transaction,$paymentId,$minor,$currency);
    }

    private function applyVerifiedPayment(array $transaction, string $paymentId, int $minor, string $currency): array {
        $owns = !$this->pdo->inTransaction(); if ($owns) $this->pdo->beginTransaction();
        try {
            $stmt=$this->pdo->prepare('SELECT * FROM payment_transactions WHERE id=? AND admin_id=? FOR UPDATE');
            $stmt->execute([$transaction['id'],$this->adminId]); $saved=$stmt->fetch();
            if (!$saved || $saved['gateway_txn_id']!==$transaction['gateway_txn_id']) throw new ResourceNotFound('Payment attempt changed');
            if ($saved['status']==='completed') {
                if ($saved['payment_id']!==$paymentId) throw new DomainException('Payment attempt already settled with a different payment');
                if ($owns) $this->pdo->commit();
                return ['success'=>true,'duplicate'=>true,'invoice_id'=>$saved['invoice_id']];
            }
            if (!in_array($saved['status'],['pending','processing'],true)) throw new DomainException('Payment attempt cannot be settled in its current state');
            $stmt=$this->pdo->prepare('SELECT * FROM invoices WHERE id=? AND admin_id=? FOR UPDATE');
            $stmt->execute([$saved['invoice_id'],$this->adminId]); $invoice=$stmt->fetch();
            if (!$invoice) throw new ResourceNotFound('Invoice not found');
            $amount=$minor/100;
            $balance=round($invoice['total_amount']-$invoice['paid_amount'],2);
            if ($invoice['currency']!==$currency || $invoice['payment_status']==='cancelled' || $amount>$balance) throw new DomainException('Captured payment requires reconciliation with the invoice balance or currency');
            $stmt=$this->pdo->prepare('SELECT id FROM payments WHERE admin_id=? AND gateway=? AND reference=? LIMIT 1');
            $stmt->execute([$this->adminId,$saved['gateway'],$paymentId]);
            if ($stmt->fetchColumn()) throw new DomainException('Provider payment was already recorded');
            $paid=round($invoice['paid_amount']+$amount,2); $remaining=round($invoice['total_amount']-$paid,2);
            $status=$remaining===0.0 ? 'paid' : 'partial';
            $this->pdo->prepare('UPDATE invoices SET paid_amount=?,balance_amount=?,payment_status=?,paid_at=? WHERE id=? AND admin_id=?')
                ->execute([$paid,$remaining,$status,$remaining===0.0 ? now() : null,$invoice['id'],$this->adminId]);
            $paymentRecord=generate_token();
            $this->pdo->prepare("INSERT INTO payments (id,admin_id,created_by,invoice_id,amount,method,currency,status,gateway,reference,transaction_id,paid_at) VALUES (?,?,?,?,?,'other',?,'completed',?,?,?,NOW())")
                ->execute([$paymentRecord,$this->adminId,$this->adminId,$invoice['id'],$amount,$currency,$saved['gateway'],$paymentId,$saved['id']]);
            $this->pdo->prepare("UPDATE payment_transactions SET status='completed',payment_id=?,verified_at=NOW(),paid_at=NOW() WHERE id=? AND admin_id=?")
                ->execute([$paymentId,$saved['id'],$this->adminId]);
            $this->pdo->prepare("INSERT INTO notifications (id,admin_id,recipient_id,type,title,message,meta) VALUES (?,?,?,'payment','Payment received',?,?)")
                ->execute([generate_token(),$this->adminId,$this->adminId,'Payment received for invoice '.$invoice['invoice_number'],json_encode(['invoice_id'=>$invoice['id'],'payment_id'=>$paymentRecord])]);
            audit_log($this->adminId,'payment_verified','payment',$paymentRecord,['transaction_id'=>$saved['id'],'invoice_id'=>$invoice['id']]);
            if ($owns) $this->pdo->commit();
            return ['success'=>true,'duplicate'=>false,'invoice_id'=>$invoice['id'],'payment_id'=>$paymentRecord];
        } catch (Throwable $error) { if ($owns && $this->pdo->inTransaction()) $this->pdo->rollBack(); throw $error; }
    }

    public function handleWebhookEvent($gateway, $event) {
        switch ($gateway) {
            case 'razorpay':
                $entity=$event['payload']['payment']['entity'] ?? [];
                return $this->verifyPayment($gateway,(string)($entity['order_id'] ?? ''),(string)($entity['id'] ?? ''));
            case 'phonepe':
                return $this->verifyPayment($gateway,(string)($event['payload']['merchantOrderId'] ?? ''));
            case 'paytm':
                return $this->verifyPayment($gateway,(string)($event['ORDERID'] ?? ''));
            default: throw new InvalidArgumentException('Unsupported payment gateway');
        }
    }

    /** Persist the intent before an irreversible provider call; retries never send it again. */
    public function requestRefund(string $gateway, string $reference, float $amount, string $key, string $reason=''): array {
        if ($this->pdo->inTransaction()) throw new LogicException('Refund requires an independent transaction');
        if (!preg_match('/^[a-zA-Z0-9_-]{16,128}$/D',$key) || !is_finite($amount) || $amount<=0 || round($amount,2)!==$amount) throw new InvalidArgumentException('Valid amount and 16-128 character Idempotency-Key required');
        $gw=$this->getGateway($gateway); if (!$gw) throw new DomainException('Gateway not configured');
        $intent=hash('sha256',$this->adminId.'|refund|'.$key);
        $this->pdo->beginTransaction();
        try {
            $stmt=$this->pdo->prepare("SELECT t.*,p.id AS ledger_id FROM payment_transactions t JOIN payments p ON p.transaction_id=t.id AND p.admin_id=t.admin_id WHERE t.admin_id=? AND t.gateway=? AND (t.id=? OR t.payment_id=?) LIMIT 1 FOR UPDATE");
            $stmt->execute([$this->adminId,$gateway,$reference,$reference]); $payment=$stmt->fetch();
            if (!$payment) throw new ResourceNotFound('Payment not found');
            $invoice=require_owned_record($this->pdo,'invoices',(string)$payment['invoice_id'],(string)$this->adminId);
            $stmt=$this->pdo->prepare('SELECT * FROM payment_refunds WHERE id=? AND admin_id=?'); $stmt->execute([$intent,$this->adminId]); $existing=$stmt->fetch();
            if ($existing) {
                if ($existing['payment_id']!==$payment['ledger_id'] || (float)$existing['amount']!==$amount) throw new DomainException('Idempotency key already belongs to a different refund');
                $this->pdo->commit(); return ['accepted'=>true,'success'=>$existing['status']==='completed','refund_id'=>$intent,'status'=>$existing['status'],'duplicate'=>true];
            }
            if ($payment['status']!=='completed') throw new DomainException('Only completed payments may be refunded');
            if ((float)$invoice['paid_amount']<$amount) throw new DomainException('Refund requires invoice reconciliation');
            $stmt=$this->pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payment_refunds WHERE payment_id=? AND status IN ('pending','approved','completed')"); $stmt->execute([$payment['ledger_id']]);
            if ($amount>(float)$payment['amount']-(float)$stmt->fetchColumn()) throw new DomainException('Refund exceeds the unreserved payment amount');
            $this->pdo->prepare("INSERT INTO payment_refunds (id,admin_id,payment_id,amount,reason,status) VALUES (?,?,?,?,?,'pending')")
                ->execute([$intent,$this->adminId,$payment['ledger_id'],$amount,mb_substr($reason,0,2000)]);
            audit_log($this->adminId,'refund_requested','refund',$intent,['payment_id'=>$payment['ledger_id'],'amount'=>$amount]);
            $this->pdo->commit();
        } catch (Throwable $error) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $error; }
        try {
            $response=match ($gateway) {
                'razorpay'=>$gw->refundPayment($payment['payment_id'],$amount,substr($intent,0,40)),
                'phonepe'=>$gw->refund($payment['gateway_txn_id'],$amount,$intent),
                'paytm'=>$gw->initiateRefund($payment['gateway_txn_id'],$payment['payment_id'],$amount,$intent),
                default=>throw new DomainException('Unsupported refund gateway'),
            };
            $providerId=(string)($response['id'] ?? $response['refundId'] ?? $response['body']['refundId'] ?? '');
            $processed=$gateway==='razorpay' && ($response['status'] ?? '')==='processed'
                && ($response['payment_id'] ?? '')===$payment['payment_id']
                && ($response['amount'] ?? null)===(int)round($amount*100)
                && ($response['currency'] ?? '')===$payment['currency'] && $providerId!=='';
            $this->pdo->prepare('UPDATE payment_refunds SET gateway_refund_id=? WHERE id=? AND admin_id=?')->execute([$providerId ?: null,$intent,$this->adminId]);
            if ($processed) {
                $this->pdo->beginTransaction();
                try {
                    $stmt=$this->pdo->prepare('SELECT * FROM invoices WHERE id=? AND admin_id=? FOR UPDATE'); $stmt->execute([$payment['invoice_id'],$this->adminId]); $invoice=$stmt->fetch();
                    if (!$invoice || (float)$invoice['paid_amount']<$amount) throw new DomainException('Refund requires invoice reconciliation');
                    $paid=round((float)$invoice['paid_amount']-$amount,2); $balance=round((float)$invoice['total_amount']-$paid,2);
                    $this->pdo->prepare('UPDATE invoices SET paid_amount=?,balance_amount=?,payment_status=?,paid_at=NULL WHERE id=? AND admin_id=?')
                        ->execute([$paid,$balance,$paid>0 ? 'partial' : 'pending',$invoice['id'],$this->adminId]);
                    $this->pdo->prepare("UPDATE payment_refunds SET status='completed',processed_at=NOW() WHERE id=? AND admin_id=? AND status='pending'")->execute([$intent,$this->adminId]);
                    audit_log($this->adminId,'refund_completed','refund',$intent,['invoice_id'=>$invoice['id']]);
                    $this->pdo->commit();
                    return ['accepted'=>true,'success'=>true,'refund_id'=>$intent,'status'=>'completed','duplicate'=>false];
                } catch (Throwable $error) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $error; }
            }
        } catch (Throwable $error) {
            // A timeout can occur after the provider has accepted a refund. Preserve the reservation.
            error_log('Refund outcome requires reconciliation: '.$intent);
        }
        return ['accepted'=>true,'success'=>false,'refund_id'=>$intent,'status'=>'pending','requires_reconciliation'=>true,'duplicate'=>false];
    }

    private function recordTransaction($invoiceId, $gateway, $gatewayTxnId, $amount) {
        $invoice=require_owned_record($this->pdo,'invoices',(string)$invoiceId,(string)$this->adminId);
        $this->pdo->prepare("INSERT INTO payment_transactions (id,invoice_id,gateway,gateway_txn_id,amount,currency,status,admin_id) VALUES (?,?,?,?,?,?,'pending',?)")
            ->execute([generate_token(),$invoiceId,$gateway,$gatewayTxnId,$amount,$invoice['currency'],$this->adminId]);
    }
}
