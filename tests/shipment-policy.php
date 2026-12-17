<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/shipments/index.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV !== 'test') throw new RuntimeException('Disposable database required');
final class CourierFixture {
    public int $creates=0; public int $tracks=0; public int $cancels=0;
    public function createShipment($order) { $this->creates++; return ['success'=>true,'awb_number'=>'fixture-awb','status'=>'created']; }
    public function getTracking($id) { $this->tracks++; return ['success'=>true,'status'=>'in_transit','events'=>[['status'=>'in_transit','description'=>'Fixture update','datetime'=>'2026-10-19 10:00:00']]]; }
    public function cancelShipment($id) { $this->cancels++; return ['success'=>true]; }
}
$pdo=Database::getConnection(); $pdo->beginTransaction(); $count=0;
function shipment_check(bool $condition,string $name): void { global $count; if (!$condition) throw new RuntimeException($name); $count++; }
try {
    $a=generate_token(); $b=generate_token(); $invoice=generate_token(); $customer=generate_token();
    foreach ([$a,$b] as $id) $pdo->prepare("INSERT INTO admins (id,email,name,password) VALUES (?,?,'Courier fixture','unused')")->execute([$id,$id.'@example.test']);
    $pdo->prepare("INSERT INTO customers (id,admin_id,name) VALUES (?,?,'Private customer')")->execute([$customer,$a]);
    $pdo->prepare("INSERT INTO invoices (id,admin_id,customer_id,invoice_number,total_amount) VALUES (?,?,?,?,100)")->execute([$invoice,$a,$customer,$invoice]);
    $courier=new CourierFixture(); $owner=new ShipmentManager($pdo,$a,['fixture'=>$courier]); $other=new ShipmentManager($pdo,$b,['fixture'=>$courier]);
    $order=['invoice_id'=>$invoice,'customer_id'=>$customer,'order_id'=>$invoice,'declared_value'=>100];
    try { $other->createShipment('fixture',$order); throw new LogicException('Foreign invoice shipped'); } catch (ResourceNotFound) { $count++; }
    shipment_check($courier->creates===0,'Foreign invoice never reaches courier');
    shipment_check($owner->createShipment('fixture',$order)['success'],'Owned shipment creates and persists');
    $q=$pdo->prepare('SELECT id,status FROM shipments WHERE admin_id=?'); $q->execute([$a]); $saved=$q->fetch();
    shipment_check($saved && $saved['status']==='pending','New shipment uses canonical initial state');
    foreach (['getTracking','cancelShipment'] as $method) {
        try { $other->$method('fixture','fixture-awb'); throw new LogicException('Foreign shipment operation accepted'); } catch (ResourceNotFound) { $count++; }
    }
    shipment_check($courier->tracks===0 && $courier->cancels===0,'Foreign tracking and cancellation never reach courier');
    $owner->getTracking('fixture','fixture-awb'); $owner->getTracking('fixture','fixture-awb');
    $q=$pdo->prepare("SELECT COUNT(*) FROM shipment_tracking_events WHERE shipment_id=? AND status='in_transit'"); $q->execute([$saved['id']]);
    shipment_check((int)$q->fetchColumn()===1,'Repeated tracking event is deduplicated');
    shipment_check($owner->cancelShipment('fixture','fixture-awb')['success'],'Owner can cancel shipment');
    shipment_check($owner->cancelShipment('fixture','fixture-awb')['duplicate'] && $courier->cancels===1,'Repeated cancellation does not call courier again');
    $owner->getTracking('fixture','fixture-awb');
    $q=$pdo->prepare('SELECT status FROM shipments WHERE id=?'); $q->execute([$saved['id']]);
    shipment_check($q->fetchColumn()==='cancelled','Late tracking response cannot reopen cancelled shipment');
    echo "PASS $count shipment ownership, persistence and replay checks\n";
} finally { if ($pdo->inTransaction()) $pdo->rollBack(); }
