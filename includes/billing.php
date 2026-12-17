<?php require_once __DIR__ . '/ownership.php';
class Billing {
    public static function createInvoice($pdo, $data, $userId) {
        $userId = resource_owner_id($userId);
        $currency = self::invoiceCurrency($data['currency'] ?? get_setting('currency','USD',$userId));
        $ownsTransaction = !$pdo->inTransaction();
        $savepoint='billing_invoice_'.bin2hex(random_bytes(6));
        if ($ownsTransaction) $pdo->beginTransaction(); else $pdo->exec('SAVEPOINT '.$savepoint);
        try {
        $id = bin2hex(random_bytes(16));
        $invoiceNumber = self::generateNumber($pdo);
        $items = [];
        $subtotal = 0; $taxAmount = 0;
        if (!empty($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $item) {
                if (empty($item['description']) || !isset($item['unit_price'])) continue;
                $qty = floatval($item['quantity'] ?? 1);
                $price = floatval($item['unit_price']);
                $taxRate = floatval($item['tax_rate'] ?? 0);
                if (!is_finite($qty) || !is_finite($price) || !is_finite($taxRate) || $qty <= 0 || $price < 0 || $taxRate < 0 || $taxRate > 100) throw new InvalidArgumentException('Invalid invoice item');
                $lineSubtotal = $qty * $price;
                $lineTax = round($lineSubtotal * ($taxRate / 100), 2);
                $items[] = [
                    'id' => $item['id'] ?? null,
                    'description' => $item['description'],
                    'sku' => $item['sku'] ?? '',
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'tax_rate' => $taxRate,
                    'tax_amount' => round($lineTax, 2),
                    'total' => round($lineSubtotal + $lineTax, 2)
                ];
                $subtotal += $lineSubtotal;
                $taxAmount += $lineTax;
            }
        }
        $discount = floatval($data['discount_amount'] ?? 0);
        $total = round(max(0, $subtotal + $taxAmount - $discount), 2);
        $paid = floatval($data['paid_amount'] ?? 0);
        if (!$items || !is_finite($discount) || !is_finite($paid) || $discount < 0 || $discount > $subtotal + $taxAmount || $paid < 0 || $paid > $total) throw new InvalidArgumentException('Invalid invoice amount');
        $balance = $total - $paid;
        $status = $balance <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'pending');
        $customer = ['name' => $data['customer_name'] ?? 'Walk-in', 'phone' => '', 'address' => '', 'gstin' => ''];
        if (!empty($data['customer_id'])) {
            $c = require_owned_record($pdo, 'customers', (string)$data['customer_id'], $userId);
            if ($c) {
                $customer = ['name' => $c['name'], 'phone' => $c['phone'] ?? '', 'address' => $c['address'] ?? '', 'gstin' => $c['gstin'] ?? ''];
            }
        }
        $paymentMethod = $data['payment_method'] ?? 'cash';
        self::validateMethod($paymentMethod);
        $pdo->prepare("INSERT INTO invoices (id, invoice_number, customer_id, customer_name, customer_phone, customer_address, customer_gstin, items, subtotal, tax_amount, discount_amount, total_amount, paid_amount, balance_amount, payment_status, payment_method, due_date, terms_conditions, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([
                $id, $invoiceNumber, $data['customer_id'] ?? null, $customer['name'], $customer['phone'], $customer['address'], $customer['gstin'],
                json_encode($items), round($subtotal, 2), round($taxAmount, 2), round($discount, 2), round($total, 2), round($paid, 2), round($balance, 2),
                $status, $paymentMethod, $data['due_date'] ?? null, $data['terms_conditions'] ?? null, $userId
            ]);
        $pdo->prepare('UPDATE invoices SET admin_id = ?, public_token = ?, paid_at = ?, currency=? WHERE id = ?')->execute([$userId, bin2hex(random_bytes(32)), $status === 'paid' ? now() : null, $currency, $id]);
        if ($paid > 0) {
            $pdo->prepare("INSERT INTO payments (id, admin_id, created_by, invoice_id, amount, method, currency, status, paid_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'completed', NOW())")->execute([generate_token(), $userId, $userId, $id, $paid, $paymentMethod, $currency]);
        }
        if ($ownsTransaction) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT '.$savepoint);
        return ['id' => $id, 'invoice_number' => $invoiceNumber, 'total' => $total];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                if ($ownsTransaction) $pdo->rollBack();
                else { $pdo->exec('ROLLBACK TO SAVEPOINT '.$savepoint); $pdo->exec('RELEASE SAVEPOINT '.$savepoint); }
            }
            throw $exception;
        }
    }
    public static function generateNumber($pdo) {
        $prefix = 'INV-' . date('Ymd');
        return $prefix . '-' . strtoupper(bin2hex(random_bytes(5)));
    }
    public static function getInvoice($pdo, $id, $ownerId = null) {
        $stmt = $pdo->prepare("SELECT * FROM invoices WHERE id = ? AND admin_id = ?");
        $stmt->execute([$id, resource_owner_id($ownerId)]);
        $inv = $stmt->fetch();
        if ($inv) {
            $inv['items'] = json_decode($inv['items'] ?? '[]', true) ?: [];
            $inv['balance_amount'] = $inv['total_amount'] - $inv['paid_amount'];
        }
        return $inv;
    }
    public static function getInvoiceByNumber($pdo, $num, $ownerId = null) {
        $stmt = $pdo->prepare("SELECT * FROM invoices WHERE invoice_number = ? AND admin_id = ?");
        $stmt->execute([$num, resource_owner_id($ownerId)]);
        $inv = $stmt->fetch();
        if ($inv) {
            $inv['items'] = json_decode($inv['items'] ?? '[]', true) ?: [];
            $inv['balance_amount'] = $inv['total_amount'] - $inv['paid_amount'];
        }
        return $inv;
    }
    public static function updatePayment($pdo, $invoiceId, $amount, $method = 'cash', $ownerId = null, $requestKey = null) {
        $ownerId = resource_owner_id($ownerId);
        self::validateMethod($method);
        $ownsTransaction = !$pdo->inTransaction();
        $savepoint='billing_payment_'.bin2hex(random_bytes(6));
        if ($ownsTransaction) $pdo->beginTransaction(); else $pdo->exec('SAVEPOINT '.$savepoint);
        try {
        $ownerLock = $pdo->prepare('SELECT id FROM admins WHERE id=? AND deleted_at IS NULL FOR UPDATE');
        $ownerLock->execute([$ownerId]);
        if (!$ownerLock->fetchColumn()) throw new ResourceNotFound('Business not found');
        $lock = $pdo->prepare('SELECT id FROM invoices WHERE id = ? AND admin_id = ? FOR UPDATE');
        $lock->execute([$invoiceId, $ownerId]);
        if (!$lock->fetchColumn()) throw new ResourceNotFound('Invoice not found');
        $inv = self::getInvoice($pdo, $invoiceId, $ownerId);
        if ($requestKey === null && PHP_SAPI === 'cli') $requestKey = generate_token();
        if (!is_string($requestKey) || !preg_match('/^[a-zA-Z0-9_-]{16,128}$/D',$requestKey)) throw new InvalidArgumentException('A 16-128 character Idempotency-Key is required');
        if ((!is_int($amount) && !is_float($amount) && !is_string($amount)) || !preg_match('/^\d+(?:\.\d{1,2})?$/D',(string)$amount) || !is_finite((float)$amount) || (float)$amount<=0 || (float)$amount>99999999.99) throw new InvalidArgumentException('Payment must be a positive amount with at most two decimal places');
        $amount = round((float)$amount,2);
        $paymentId = hash('sha256',json_encode([$ownerId,'manual-payment',$requestKey],JSON_THROW_ON_ERROR));
        $existing = $pdo->prepare('SELECT * FROM payments WHERE id=? FOR UPDATE'); $existing->execute([$paymentId]); $saved = $existing->fetch();
        if ($saved) {
            if ($saved['admin_id']!==$ownerId || $saved['invoice_id']!==$invoiceId || (float)$saved['amount']!==$amount || $saved['method']!==$method || $saved['currency']!==$inv['currency'] || $saved['status']!=='completed' || !empty($saved['gateway'])) throw new DomainException('Idempotency key already belongs to a different payment');
            if ($ownsTransaction) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT '.$savepoint);
            return true;
        }
        if ($amount > $inv['balance_amount'] || $inv['payment_status'] === 'cancelled') throw new InvalidArgumentException('Payment cannot exceed the invoice balance or pay a cancelled invoice');
        $newPaid = round($inv['paid_amount'] + $amount, 2);
        $newBalance = max(0, $inv['total_amount'] - $newPaid);
        $status = $newBalance <= 0 ? 'paid' : 'partial';
        $pdo->prepare("UPDATE invoices SET paid_amount = ?, balance_amount = ?, payment_status = ?, paid_at = ? WHERE id = ? AND admin_id = ?")
            ->execute([$newPaid, $newBalance, $status, $newBalance <= 0 ? date('Y-m-d H:i:s') : null, $invoiceId, $ownerId]);
        $pdo->prepare("INSERT INTO payments (id, admin_id, created_by, invoice_id, amount, method, currency, status, paid_at) VALUES (?,?,?,?,?,?,?,'completed',NOW())")
            ->execute([$paymentId, $ownerId, $ownerId, $invoiceId, $amount, $method, $inv['currency']]);
        audit_log($ownerId,'payment.recorded','payment',$paymentId,['invoice_id'=>$invoiceId,'amount'=>$amount,'currency'=>$inv['currency'],'method'=>$method],$pdo);
        if ($ownsTransaction) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT '.$savepoint);
        return true;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                if ($ownsTransaction) $pdo->rollBack();
                else { $pdo->exec('ROLLBACK TO SAVEPOINT '.$savepoint); $pdo->exec('RELEASE SAVEPOINT '.$savepoint); }
            }
            throw $exception;
        }
    }
    private static function validateMethod($method): void {
        if (!in_array($method, ['cash','upi','card','bank_transfer','cheque','other'], true)) throw new InvalidArgumentException('Invalid payment method');
    }
    private static function invoiceCurrency($currency): string {
        if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D',strtoupper(trim($currency)))) throw new InvalidArgumentException('Currency must be a three-letter currency code');
        return strtoupper(trim($currency));
    }
    public static function invoices($pdo, $status = '', $ownerId = null) {
        $sql = 'SELECT * FROM invoices WHERE admin_id=?';
        $params = [resource_owner_id($ownerId)];
        if ($status !== '') { $sql .= ' AND payment_status=?'; $params[] = $status; }
        $stmt = $pdo->prepare($sql . ' ORDER BY created_at DESC LIMIT 100');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    public static function getPublicInvoice($pdo, string $reference, string $token) {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return false;
        $stmt = $pdo->prepare('SELECT * FROM invoices WHERE (id=? OR invoice_number=?) AND public_token=? LIMIT 1');
        $stmt->execute([$reference, $reference, $token]);
        $invoice = $stmt->fetch();
        if ($invoice) {
            $invoice['items'] = json_decode($invoice['items'] ?? '[]', true) ?: [];
            $invoice['balance_amount'] = round($invoice['total_amount'] - $invoice['paid_amount'], 2);
        }
        return $invoice;
    }
    public static function getPending($pdo, $ownerId = null) {
        $stmt = $pdo->prepare("SELECT * FROM invoices WHERE admin_id=? AND payment_status IN ('pending','partial') ORDER BY created_at DESC LIMIT 50");
        $stmt->execute([resource_owner_id($ownerId)]); return $stmt->fetchAll();
    }
    public static function getOverdue($pdo, $ownerId = null) {
        $stmt = $pdo->prepare("SELECT * FROM invoices WHERE admin_id=? AND payment_status IN ('pending','partial') AND due_date<CURDATE() ORDER BY due_date LIMIT 50");
        $stmt->execute([resource_owner_id($ownerId)]); return $stmt->fetchAll();
    }
    public static function billingStats($pdo, $ownerId = null) {
        $ownerId = resource_owner_id($ownerId);
        $currency = self::invoiceCurrency(get_setting('currency','USD',$ownerId));
        $owns = !$pdo->inTransaction();
        if ($owns) $pdo->beginTransaction();
        try {
        $stmt = $pdo->prepare("SELECT COUNT(*) AS total_invoices,
            COALESCE(SUM(payment_status='pending'),0) AS pending,
            COALESCE(SUM(payment_status IN ('pending','partial') AND due_date<CURDATE()),0) AS overdue,
            COALESCE(SUM(CASE WHEN payment_status IN ('pending','partial') THEN balance_amount ELSE 0 END),0) AS total_receivable
            FROM invoices WHERE admin_id=?");
        $stmt->execute([$ownerId]); $stats = $stmt->fetch();
        $stmt = $pdo->prepare("SELECT currency,SUM(receivable) AS total_receivable,SUM(gross) AS monthly_gross,SUM(refunded) AS monthly_refunded,SUM(gross)-SUM(refunded) AS monthly_collected FROM (
            SELECT i.currency,SUM(CASE WHEN i.payment_status IN ('pending','partial') THEN i.balance_amount ELSE 0 END) AS receivable,0 AS gross,0 AS refunded FROM invoices i WHERE i.admin_id=? GROUP BY i.currency
            UNION ALL
            SELECT p.currency,0,SUM(p.amount),0 FROM payments p JOIN invoices i ON i.id=p.invoice_id AND i.admin_id=p.admin_id AND i.currency=p.currency WHERE p.admin_id=? AND p.status='completed' AND COALESCE(p.paid_at,p.created_at)>=DATE_FORMAT(CURDATE(),'%Y-%m-01') AND COALESCE(p.paid_at,p.created_at)<DATE_ADD(DATE_FORMAT(CURDATE(),'%Y-%m-01'),INTERVAL 1 MONTH) GROUP BY p.currency
            UNION ALL
            SELECT p.currency,0,0,SUM(r.amount) FROM payment_refunds r JOIN payments p ON p.id=r.payment_id AND p.admin_id=r.admin_id JOIN invoices i ON i.id=p.invoice_id AND i.admin_id=p.admin_id AND i.currency=p.currency WHERE r.admin_id=? AND r.status='completed' AND r.processed_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01') AND r.processed_at<DATE_ADD(DATE_FORMAT(CURDATE(),'%Y-%m-01'),INTERVAL 1 MONTH) GROUP BY p.currency
            ) amounts GROUP BY currency");
        $stmt->execute([$ownerId,$ownerId,$ownerId]); $buckets=[];
        foreach ($stmt->fetchAll() as $row) { $code=$row['currency']; unset($row['currency']); $buckets[$code]=$row; }
        $stats['currency']=$currency; $stats['by_currency']=$buckets;
        foreach (['total_receivable','monthly_gross','monthly_refunded','monthly_collected'] as $field) $stats[$field]=$buckets[$currency][$field] ?? '0.00';
        $stmt=$pdo->prepare("SELECT COUNT(*) FROM payments p LEFT JOIN invoices i ON i.id=p.invoice_id WHERE p.admin_id=? AND p.status='completed' AND (i.id IS NULL OR i.admin_id IS NULL OR i.admin_id<>p.admin_id OR p.currency IS NULL OR i.currency IS NULL OR p.currency<>i.currency)");
        $stmt->execute([$ownerId]); $unmatched=(int)$stmt->fetchColumn();
        $stmt=$pdo->prepare("SELECT COUNT(*) FROM payment_refunds r LEFT JOIN payments p ON p.id=r.payment_id LEFT JOIN invoices i ON i.id=p.invoice_id WHERE r.admin_id=? AND r.status='completed' AND (p.id IS NULL OR p.admin_id IS NULL OR p.admin_id<>r.admin_id OR i.id IS NULL OR i.admin_id IS NULL OR i.admin_id<>r.admin_id OR r.processed_at IS NULL)");
        $stmt->execute([$ownerId]); $stats['reconciliation_required']=$unmatched+(int)$stmt->fetchColumn();
        if ($owns) $pdo->commit();
        return $stats;
        } catch (Throwable $error) { if ($owns && $pdo->inTransaction()) $pdo->rollBack(); throw $error; }
    }
}
