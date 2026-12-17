<?php
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/billing.php';
class POS {
    public static function checkout(PDO $pdo, array $cart, string $method, string $userId): array {
        $userId = resource_owner_id($userId);
        if (!$cart || !in_array($method, ['cash','upi','card'], true)) throw new InvalidArgumentException('Invalid checkout');
        $quantities = [];
        foreach ($cart as $entry) {
            $qty = filter_var($entry['quantity'], FILTER_VALIDATE_INT);
            if (!$qty || $qty < 1) throw new InvalidArgumentException('Quantity must be a positive integer');
            $quantities[$entry['id']] = ($quantities[$entry['id']] ?? 0) + $qty;
        }
        ksort($quantities);
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            $session = self::getSession($pdo, $userId);
            $items = []; $subtotal = 0; $tax = 0;
            foreach ($quantities as $id => $qty) {
                $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND admin_id = ? AND is_active = 1 FOR UPDATE');
                $stmt->execute([$id, $userId]); $product = $stmt->fetch();
                if (!$product || $product['stock_quantity'] < $qty) throw new DomainException('Insufficient stock');
                $line = round($qty * (float)$product['selling_price'], 2);
                $lineTax = round($line * (float)$product['tax_rate'] / 100, 2);
                $items[] = ['id'=>$id, 'description'=>$product['name'], 'sku'=>$product['sku'], 'quantity'=>$qty, 'unit_price'=>$product['selling_price'], 'tax_rate'=>$product['tax_rate'], 'tax_amount'=>$lineTax, 'total'=>$line+$lineTax];
                $subtotal += $line; $tax += $lineTax;
            }
            $invoice = Billing::createInvoice($pdo, ['items'=>$items, 'payment_method'=>$method, 'paid_amount'=>round($subtotal+$tax,2)], $userId);
            $transactionId = generate_token();
            $pdo->prepare("INSERT INTO pos_transactions (id, session_id, admin_id, invoice_number, subtotal, tax_amount, total_amount, amount_paid, payment_method, status) VALUES (?,?,?,?,?,?,?,?,?,'completed')")
                ->execute([$transactionId, $session['id'], $userId, $invoice['invoice_number'], $subtotal, $tax, $invoice['total'], $invoice['total'], $method]);
            foreach ($items as $item) {
                $pdo->prepare('INSERT INTO pos_transaction_items (id, transaction_id, item_id, name, sku, quantity, unit_price, tax_rate, tax_amount, total) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([generate_token(), $transactionId, $item['id'], $item['description'], $item['sku'], $item['quantity'], $item['unit_price'], $item['tax_rate'], $item['tax_amount'], $item['total']]);
                Inventory::adjustStock($pdo, $item['id'], -$item['quantity'], 'sale', 'pos', $transactionId, 'POS sale', $userId);
            }
            $pdo->prepare('UPDATE invoices SET transaction_id = ? WHERE id = ?')->execute([$transactionId, $invoice['id']]);
            $pdo->prepare('UPDATE pos_sessions SET total_sales=total_sales+?, total_transactions=total_transactions+1, transaction_count=transaction_count+1, total_orders=total_orders+? WHERE id=? AND user_id=?')
                ->execute([$invoice['total'], array_sum($quantities), $session['id'], $userId]);
            if ($ownsTransaction) $pdo->commit();
            return $invoice;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }
    
    // Get or create current session for user
    public static function getSession($pdo, $userId) {
        $userId = resource_owner_id($userId);
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            // Serialize first access even when there is no session row yet.
            self::lockOwner($pdo, $userId);
            $stmt = $pdo->prepare("SELECT * FROM pos_sessions WHERE user_id=? AND (admin_id=? OR admin_id IS NULL) AND status='open' ORDER BY opened_at DESC, id DESC LIMIT 1 FOR UPDATE");
            $stmt->execute([$userId, $userId]);
            $session = $stmt->fetch();
            if (!$session) {
                $id = generate_token();
                $pdo->prepare('INSERT INTO pos_sessions (id, user_id, admin_id, started_at) VALUES (?,?,?,NOW())')->execute([$id,$userId,$userId]);
                $stmt = $pdo->prepare('SELECT * FROM pos_sessions WHERE id=?');
                $stmt->execute([$id]); $session = $stmt->fetch();
            }
            if ($ownsTransaction) $pdo->commit();
            return $session;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    private static function lockOwner(PDO $pdo, string $ownerId): void {
        $stmt = $pdo->prepare('SELECT id FROM admins WHERE id=? AND deleted_at IS NULL FOR UPDATE');
        $stmt->execute([$ownerId]);
        if (!$stmt->fetchColumn()) throw new ResourceNotFound('Business not found');
    }
    
    // Close session
    public static function closeSession($pdo, $sessionId, $closingCash, $notes, $ownerId=null) {
        $ownerId = resource_owner_id($ownerId);
        if (!is_numeric($closingCash) || !is_finite((float)$closingCash) || $closingCash < 0 || $closingCash > 9999999999.99) throw new InvalidArgumentException('Invalid closing cash');
        if (!is_string($notes) || strlen($notes) > 10000) throw new InvalidArgumentException('Invalid closing notes');
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            self::lockOwner($pdo, $ownerId);
            $stmt = $pdo->prepare('SELECT status FROM pos_sessions WHERE id=? AND user_id=? AND (admin_id=? OR admin_id IS NULL) FOR UPDATE');
            $stmt->execute([$sessionId,$ownerId,$ownerId]);
            $status = $stmt->fetchColumn();
            if ($status === false) throw new ResourceNotFound('Session not found');
            if ($status !== 'open') {
                if ($ownsTransaction) $pdo->commit();
                return false;
            }
            $pdo->prepare("UPDATE pos_sessions SET status='closed', closing_cash=?, closed_at=NOW(), ended_at=NOW(), notes=? WHERE id=?")
                ->execute([round((float)$closingCash,2),$notes,$sessionId]);
            if ($ownsTransaction) $pdo->commit();
            return true;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }
    
    // Generate invoice number
    public static function generateInvoiceNumber($pdo) {
        $prefix = 'INV';
        $date = date('ymd');
        
        // Check current sequence
        $stmt = $pdo->prepare("SELECT invoice_number FROM pos_transactions WHERE invoice_number LIKE ? ORDER BY created_at DESC LIMIT 1");
        $stmt->execute([$prefix . $date . '%']);
        $last = $stmt->fetchColumn();
        
        if ($last) {
            $seq = (int)substr($last, -4) + 1;
        } else {
            $seq = 1;
        }
        
        return $prefix . $date . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }
    
    // Create transaction (sale)
    public static function createTransaction($pdo, $sessionId, $data, $userId) {
        $pdo->beginTransaction();
        
        try {
            $invoiceNumber = self::generateInvoiceNumber($pdo);
            $txnId = bin2hex(random_bytes(16));
            
            // Create transaction
            $stmt = $pdo->prepare("INSERT INTO pos_transactions 
                (id, session_id, invoice_number, customer_id, customer_name, customer_phone, customer_email,
                 subtotal, tax_amount, discount_amount, discount_type, discount_value, round_off, total_amount,
                 payment_method, payment_details, amount_paid, change_amount, qr_code_data, status, notes, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'completed',?,NOW())");
            
            $paymentDetails = json_encode($data['payment_details'] ?? []);
            $qrData = BarcodeQR::paymentQR($invoiceNumber, $data['total_amount'], $data['payment_details']['methods'] ?? ['upi']);
            
            $stmt->execute([
                $txnId, $sessionId, $invoiceNumber,
                $data['customer_id'] ?? null,
                $data['customer_name'] ?? 'Walk-in Customer',
                $data['customer_phone'] ?? null,
                $data['customer_email'] ?? null,
                $data['subtotal'], $data['tax_amount'],
                $data['discount_amount'] ?? 0, $data['discount_type'] ?? 'percent', $data['discount_value'] ?? 0,
                $data['round_off'] ?? 0, $data['total_amount'],
                $data['payment_method'] ?? 'cash',
                $paymentDetails,
                $data['amount_paid'] ?? $data['total_amount'],
                $data['change_amount'] ?? 0,
                $qrData,
                $data['notes'] ?? ''
            ]);
            
            // Create transaction items & update stock
            foreach ($data['items'] as $item) {
                $itemId = bin2hex(random_bytes(16));
                $stmt = $pdo->prepare("INSERT INTO pos_transaction_items 
                    (id, transaction_id, item_id, name, sku, quantity, unit_price, discount, discount_type, tax_rate, tax_amount, total)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
                $stmt->execute([
                    $itemId, $txnId,
                    $item['item_id'] ?? null,
                    $item['name'],
                    $item['sku'] ?? '',
                    $item['quantity'],
                    $item['unit_price'],
                    $item['discount'] ?? 0,
                    $item['discount_type'] ?? 'percent',
                    $item['tax_rate'] ?? 0,
                    $item['tax_amount'] ?? 0,
                    $item['total']
                ]);
                
                // Reduce stock
                if (!empty($item['item_id'])) {
                    Inventory::adjustStock($pdo, $item['item_id'], -$item['quantity'], 'sale', $txnId, 'transaction', '', $userId);
                }
            }
            
            // Create invoice
            $invoiceId = bin2hex(random_bytes(16));
            $stmt = $pdo->prepare("INSERT INTO invoices 
                (id, invoice_number, transaction_id, customer_id, customer_name, customer_phone, customer_email,
                 billing_address, shipping_address, subtotal, tax_amount, discount_amount, round_off,
                 total_amount, paid_amount, balance_amount, payment_method, payment_status,
                 payment_qr_data, due_date, notes, terms_conditions, qr_code_data, created_by, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())");
            
            $paymentStatus = ($data['amount_paid'] >= $data['total_amount']) ? 'paid' : 'partial';
            $qrData = BarcodeQR::invoiceQR($invoiceNumber, $data['total_amount'], '/billing/view.php?id=' . $invoiceId);
            
            $stmt->execute([
                $invoiceId, $invoiceNumber, $txnId,
                $data['customer_id'] ?? null,
                $data['customer_name'] ?? 'Walk-in Customer',
                $data['customer_phone'] ?? null,
                $data['customer_email'] ?? null,
                $data['billing_address'] ?? '',
                $data['shipping_address'] ?? '',
                $data['subtotal'], $data['tax_amount'],
                $data['discount_amount'] ?? 0, $data['round_off'] ?? 0,
                $data['total_amount'],
                $data['amount_paid'] ?? $data['total_amount'],
                $data['total_amount'] - ($data['amount_paid'] ?? $data['total_amount']),
                $data['payment_method'] ?? 'cash',
                $paymentStatus,
                $qrData,
                date('Y-m-d', strtotime('+7 days')),
                $data['notes'] ?? '',
                'Thank you for your business!',
                $qrData,
                $userId
            ]);
            
            // Update session totals
            $stmt = $pdo->prepare("UPDATE pos_sessions SET total_sales = total_sales + ?, total_transactions = total_transactions + 1, total_orders = total_orders + ? WHERE id = ?");
            $itemCount = array_sum(array_column($data['items'], 'quantity'));
            $stmt->execute([$data['total_amount'], $itemCount, $sessionId]);
            
            $pdo->commit();
            
            return ['id' => $txnId, 'invoice_id' => $invoiceId, 'invoice_number' => $invoiceNumber];
            
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
    
    // Get transaction details
    public static function getTransaction($pdo, $id, $ownerId=null) {
        $ownerId = resource_owner_id($ownerId);
        $stmt = $pdo->prepare("SELECT t.*, s.opening_cash, u.name as user_name FROM pos_transactions t JOIN pos_sessions s ON t.session_id = s.id LEFT JOIN admins u ON s.user_id = u.id WHERE t.id=? AND s.user_id=? AND (s.admin_id=? OR s.admin_id IS NULL) AND (t.admin_id=? OR t.admin_id IS NULL)");
        $stmt->execute([$id,$ownerId,$ownerId,$ownerId]);
        $txn = $stmt->fetch();
        
        if ($txn) {
            $stmt = $pdo->prepare("SELECT * FROM pos_transaction_items WHERE transaction_id = ?");
            $stmt->execute([$id]);
            $txn['items'] = $stmt->fetchAll();
            
            // Also get invoice
            $stmt = $pdo->prepare("SELECT * FROM invoices WHERE transaction_id=? AND admin_id=?");
            $stmt->execute([$id,$ownerId]);
            $txn['invoice'] = $stmt->fetch();
        }
        
        return $txn;
    }
    
    // Sales reports
    public static function getSales($pdo, $filters = [], $ownerId=null) {
        $ownerId = resource_owner_id($ownerId);
        $sql = "SELECT t.*, s.user_id, u.name as cashier_name,
                       (SELECT COUNT(*) FROM pos_transaction_items ti WHERE ti.transaction_id=t.id) as item_count
                FROM pos_transactions t
                JOIN pos_sessions s ON t.session_id = s.id
                LEFT JOIN admins u ON s.user_id = u.id
                WHERE t.status='completed' AND s.user_id=? AND (s.admin_id=? OR s.admin_id IS NULL) AND (t.admin_id=? OR t.admin_id IS NULL)";
        $params = [$ownerId,$ownerId,$ownerId];
        
        if (!empty($filters['from_date'])) {
            $sql .= " AND DATE(t.created_at) >= ?";
            $params[] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $sql .= " AND DATE(t.created_at) <= ?";
            $params[] = $filters['to_date'];
        }
        if (!empty($filters['payment_method'])) {
            $sql .= " AND t.payment_method = ?";
            $params[] = $filters['payment_method'];
        }
        if (!empty($filters['user_id'])) {
            $sql .= " AND s.user_id = ?";
            $params[] = $filters['user_id'];
        }
        
        $sql .= " ORDER BY t.created_at DESC, t.id DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    // Sales summary
    public static function salesSummary($pdo, $fromDate, $toDate, $ownerId=null) {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_transactions,
                SUM(total_amount) as total_sales,
                AVG(total_amount) as avg_transaction,
                SUM(CASE WHEN payment_method = 'cash' THEN total_amount ELSE 0 END) as cash_sales,
                SUM(CASE WHEN payment_method = 'card' THEN total_amount ELSE 0 END) as card_sales,
                SUM(CASE WHEN payment_method = 'upi' THEN total_amount ELSE 0 END) as upi_sales,
                SUM(CASE WHEN payment_method = 'mixed' THEN total_amount ELSE 0 END) as mixed_sales,
                SUM(tax_amount) as total_tax,
                SUM(discount_amount) as total_discount
            FROM pos_transactions 
            WHERE status = 'completed' AND DATE(created_at) BETWEEN ? AND ? AND EXISTS (SELECT 1 FROM pos_sessions s WHERE s.id=pos_transactions.session_id AND s.user_id=?)
        ");
        $stmt->execute([$fromDate, $toDate, resource_owner_id($ownerId)]);
        return $stmt->fetch();
    }
    
    // Top selling items
    public static function topItems($pdo, $fromDate, $toDate, $limit = 10, $ownerId=null) {
        $stmt = $pdo->prepare("
            SELECT ti.name, ti.sku, SUM(ti.quantity) as total_qty, SUM(ti.total) as total_revenue,
                   COUNT(DISTINCT ti.transaction_id) as times_sold
            FROM pos_transaction_items ti
            JOIN pos_transactions t ON t.id = ti.transaction_id
            WHERE t.status = 'completed' AND DATE(t.created_at) BETWEEN ? AND ? AND EXISTS (SELECT 1 FROM pos_sessions s WHERE s.id=t.session_id AND s.user_id=?)
            GROUP BY ti.item_id, ti.name, ti.sku
            ORDER BY total_qty DESC
            LIMIT ?
        ");
        $stmt->execute([$fromDate, $toDate, resource_owner_id($ownerId), max(1,min(100,(int)$limit))]);
        return $stmt->fetchAll();
    }
    
    // Hourly sales
    public static function hourlySales($pdo, $date, $ownerId=null) {
        $stmt = $pdo->prepare("
            SELECT HOUR(created_at) as hour, SUM(total_amount) as total, COUNT(*) as transactions
            FROM pos_transactions
            WHERE status = 'completed' AND DATE(created_at) = ? AND EXISTS (SELECT 1 FROM pos_sessions s WHERE s.id=pos_transactions.session_id AND s.user_id=?)
            GROUP BY HOUR(created_at)
            ORDER BY hour
        ");
        $stmt->execute([$date, resource_owner_id($ownerId)]);
        return $stmt->fetchAll();
    }
    
    // Refund
    public static function refund($pdo, $transactionId, $amount, $reason, $userId) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE pos_transactions SET status = 'refunded' WHERE id = ? AND status = 'completed'");
            $stmt->execute([$transactionId]);
            
            // Restore stock
            $stmt = $pdo->prepare("SELECT item_id, quantity FROM pos_transaction_items WHERE transaction_id = ?");
            $stmt->execute([$transactionId]);
            $items = $stmt->fetchAll();
            
            foreach ($items as $item) {
                if ($item['item_id']) {
                    Inventory::adjustStock($pdo, $item['item_id'], $item['quantity'], 'return', $transactionId, 'refund', $reason, $userId);
                }
            }
            
            $pdo->commit();
            return true;
        } catch (Exception $e) {
            $pdo->rollBack();
            return false;
        }
    }
    
    // Void transaction
    public static function void($pdo, $transactionId, $reason, $userId) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE pos_transactions SET status = 'voided', notes = CONCAT(COALESCE(notes, ''), '\nVOIDED: ', ?) WHERE id = ? AND status = 'completed'");
            $stmt->execute([$reason, $transactionId]);
            
            $stmt = $pdo->prepare("SELECT item_id, quantity FROM pos_transaction_items WHERE transaction_id = ?");
            $stmt->execute([$transactionId]);
            $items = $stmt->fetchAll();
            
            foreach ($items as $item) {
                if ($item['item_id']) {
                    Inventory::adjustStock($pdo, $item['item_id'], $item['quantity'], 'return', $transactionId, 'void', $reason, $userId);
                }
            }
            
            $pdo->commit();
            return true;
        } catch (Exception $e) {
            $pdo->rollBack();
            return false;
        }
    }
}
