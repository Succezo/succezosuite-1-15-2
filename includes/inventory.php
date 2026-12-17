<?php
require_once __DIR__ . '/ownership.php';
class Inventory {
    public static function getItem($pdo, $id, $ownerId=null) { return self::item($pdo,$id,$ownerId); }
    public static function items($pdo, $opts=[], $ownerId=null) {
        $sql = "SELECT p.*, c.name AS category_name, s.name AS supplier_name FROM products p LEFT JOIN categories c ON p.category_id=c.id AND c.admin_id=p.admin_id LEFT JOIN suppliers s ON p.supplier_id=s.id AND s.admin_id=p.admin_id WHERE p.admin_id=?";
        $params = [resource_owner_id($ownerId)];
        if (!empty($opts['search'])) { $sql .= ' AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode=?)'; $like='%'.$opts['search'].'%'; array_push($params,$like,$like,$opts['search']); }
        foreach (['category_id','supplier_id'] as $field) if (!empty($opts[$field])) { $sql .= " AND p.$field=?"; $params[]=$opts[$field]; }
        if (!empty($opts['low_stock'])) $sql .= ' AND p.stock_quantity<=p.reorder_level';
        $active = $opts['active'] ?? 1;
        $sql .= ' AND p.is_active=?'; $params[]=(int)(bool)$active;
        $sql .= ' ORDER BY p.name LIMIT '.max(1,min(500,(int)($opts['limit'] ?? 100))).' OFFSET '.max(0,(int)($opts['offset'] ?? 0));
        $stmt=$pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
    }
    public static function item($pdo,$id,$ownerId=null) {
        $stmt=$pdo->prepare('SELECT * FROM products WHERE id=? AND admin_id=?');
        $stmt->execute([$id,resource_owner_id($ownerId)]); return $stmt->fetch();
    }
    private static function validate(PDO $pdo, array $data, string $ownerId): void {
        if (array_key_exists('name',$data) && (trim((string)$data['name'])==='' || mb_strlen($data['name'])>200)) throw new InvalidArgumentException('Product name required (maximum 200 characters)');
        foreach (['cost_price','selling_price','weight'] as $field) if (isset($data[$field]) && $data[$field]!=='') {
            if (!is_numeric($data[$field]) || !is_finite((float)$data[$field]) || $data[$field]<0) throw new InvalidArgumentException('Invalid '.$field);
        }
        foreach (['tax_rate','discount_percent'] as $field) if (isset($data[$field]) && (!is_numeric($data[$field]) || !is_finite((float)$data[$field]) || $data[$field]<0 || $data[$field]>100)) throw new InvalidArgumentException('Invalid '.$field);
        foreach (['stock_quantity','reorder_level'] as $field) if (isset($data[$field]) && (filter_var($data[$field],FILTER_VALIDATE_INT)===false || $data[$field]<0 || $data[$field]>2147483647)) throw new InvalidArgumentException('Invalid '.$field);
        foreach (['category_id'=>'categories','supplier_id'=>'suppliers'] as $field=>$table) if (!empty($data[$field])) require_owned_record($pdo,$table,(string)$data[$field],$ownerId);
    }
    public static function create($pdo,$data,$ownerId=null) {
        $ownerId=resource_owner_id($ownerId);
        self::validate($pdo,$data,$ownerId);
        if (empty($data['name'])) throw new InvalidArgumentException('Product name required');
        $id=generate_token();
        $fields=['name','sku','barcode','description','category_id','supplier_id','cost_price','selling_price','tax_rate','discount_percent','stock_quantity','reorder_level','unit','hsn_code'];
        $data += ['sku'=>'SKU-'.strtoupper(substr($id,0,12)),'barcode'=>'','description'=>'','category_id'=>null,'supplier_id'=>null,'cost_price'=>0,'selling_price'=>0,'tax_rate'=>0,'discount_percent'=>0,'stock_quantity'=>0,'reorder_level'=>10,'unit'=>'pcs','hsn_code'=>''];
        $data['category_id']=$data['category_id'] ?: null; $data['supplier_id']=$data['supplier_id'] ?: null;
        $params=[$id,$ownerId,$ownerId]; foreach ($fields as $field) $params[]=$data[$field];
        $pdo->prepare('INSERT INTO products (id,admin_id,created_by,'.implode(',',$fields).') VALUES ('.implode(',',array_fill(0,count($params),'?')).')')->execute($params);
        // V1.4: keep the shop stock column in step from creation.
        $pdo->prepare('UPDATE products SET stock=stock_quantity WHERE id=? AND admin_id=?')->execute([$id,$ownerId]);
        return $id;
    }
    public static function update($pdo,$id,$data,$ownerId=null) {
        $ownerId=resource_owner_id($ownerId);
        require_owned_record($pdo,'products',(string)$id,$ownerId); self::validate($pdo,$data,$ownerId);
        $allowed=['name','sku','barcode','description','category_id','supplier_id','cost_price','selling_price','tax_rate','discount_percent','stock_quantity','reorder_level','unit','weight','expiry_date','batch_number','hsn_code','is_active'];
        $sets=[]; $params=[];
        foreach ($allowed as $field) if (array_key_exists($field,$data)) { $sets[]="$field=?"; $params[]=$data[$field]==='' ? null : $data[$field]; }
        if ($sets) { $params[]=$id; $params[]=$ownerId; $pdo->prepare('UPDATE products SET '.implode(',',$sets).' WHERE id=? AND admin_id=?')->execute($params); }
    }
    public static function delete($pdo,$id,$ownerId=null) {
        $ownerId=resource_owner_id($ownerId); require_owned_record($pdo,'products',(string)$id,$ownerId);
        $pdo->prepare("UPDATE products SET is_active=0,status='archived' WHERE id=? AND admin_id=?")->execute([$id,$ownerId]);
    }
    public static function adjustStock($pdo,$productId,$quantity,$type,$refType=null,$refId=null,$notes='',$userId=null) {
        $ownerId=resource_owner_id($userId);
        $qty=filter_var($quantity,FILTER_VALIDATE_INT);
        if ($qty===false || $qty===0 || abs($qty)>2147483647 || !in_array($type,['purchase','sale','adjustment','return','transfer'],true)) throw new InvalidArgumentException('Invalid stock movement');
        if (($type==='sale' && $qty>0) || (in_array($type,['purchase','return'],true) && $qty<0)) throw new InvalidArgumentException('Stock movement direction does not match its type');
        $owns=!$pdo->inTransaction(); if ($owns) $pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare('SELECT stock_quantity FROM products WHERE id=? AND admin_id=? FOR UPDATE'); $stmt->execute([$productId,$ownerId]); $stock=$stmt->fetchColumn();
            if ($stock===false) throw new ResourceNotFound('Product not found');
            if ($stock+$qty<0 || $stock+$qty>2147483647) throw new DomainException('Insufficient stock or stock limit exceeded');
            $pdo->prepare('INSERT INTO inventory_movements (id,admin_id,product_id,type,quantity,notes,reference_type,reference_id,created_by) VALUES (?,?,?,?,?,?,?,?,?)')->execute([generate_token(),$ownerId,$productId,$type,$qty,$notes,$refType,$refId,$ownerId]);
            // V1.4: products carry TWO stock columns — stock_quantity (POS/inventory) and stock (shop) — which never synced, so a POS sale left shop stock untouched and vice versa. Keep them in step on every movement.
            $pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+? WHERE id=? AND admin_id=?')->execute([$qty,$productId,$ownerId]);
            $pdo->prepare('UPDATE products SET stock=stock_quantity WHERE id=? AND admin_id=?')->execute([$productId,$ownerId]);
            if ($owns) $pdo->commit();
        } catch (Throwable $error) { if ($owns && $pdo->inTransaction()) $pdo->rollBack(); throw $error; }
    }
    public static function categories($pdo,$ownerId=null) {
        $stmt=$pdo->prepare('SELECT * FROM categories WHERE admin_id=? ORDER BY name'); $stmt->execute([resource_owner_id($ownerId)]); return $stmt->fetchAll();
    }
    public static function suppliers($pdo,$ownerId=null) {
        $stmt=$pdo->prepare('SELECT * FROM suppliers WHERE admin_id=? AND is_active=1 ORDER BY name'); $stmt->execute([resource_owner_id($ownerId)]); return $stmt->fetchAll();
    }
    public static function getLowStock($pdo,$ownerId=null) { return self::items($pdo,['low_stock'=>true],$ownerId); }
    public static function getStockMovements($pdo,$productId=null,$ownerId=null) {
        $sql='SELECT m.* FROM inventory_movements m JOIN products p ON p.id=m.product_id WHERE p.admin_id=?'; $params=[resource_owner_id($ownerId)];
        if ($productId!==null) { $sql.=' AND p.id=?'; $params[]=$productId; }
        $stmt=$pdo->prepare($sql.' ORDER BY m.created_at DESC LIMIT 500'); $stmt->execute($params); return $stmt->fetchAll();
    }
    public static function stats($pdo,$ownerId=null) {
        $ownerId=resource_owner_id($ownerId);
        $stmt=$pdo->prepare('SELECT COUNT(*) AS total_items,COALESCE(SUM(stock_quantity<=reorder_level AND stock_quantity>0),0) AS low_stock,COALESCE(SUM(stock_quantity<=0),0) AS out_of_stock,COALESCE(SUM(stock_quantity*cost_price),0) AS total_value FROM products WHERE admin_id=? AND is_active=1');
        $stmt->execute([$ownerId]); $stats=$stmt->fetch();
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM categories WHERE admin_id=?'); $stmt->execute([$ownerId]); $stats['categories']=$stmt->fetchColumn(); return $stats;
    }
}
