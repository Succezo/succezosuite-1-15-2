<?php
declare(strict_types=1);
require_once __DIR__.'/functions.php';

final class WhatsAppWebhook {
    public static function challenge(PDO $pdo, string $token): bool {
        if ($token==='') return false;
        $q=$pdo->prepare("SELECT DISTINCT s.admin_id FROM settings s JOIN admins a ON a.id=s.admin_id AND a.deleted_at IS NULL WHERE s.key_name IN ('wa_webhook_token','whatsapp_verify_token') AND s.value=? AND s.value<>''");
        $q->execute([$token]);
        return count($q->fetchAll(PDO::FETCH_COLUMN))===1;
    }

    private static function owner(PDO $pdo, string $phoneId): string {
        if (!preg_match('/^[0-9]{5,30}$/D',$phoneId)) throw new DomainException('Invalid webhook credentials');
        $q=$pdo->prepare("SELECT DISTINCT s.admin_id FROM settings s JOIN admins a ON a.id=s.admin_id AND a.deleted_at IS NULL WHERE s.key_name IN ('wa_phone_id','whatsapp_phone_id') AND s.value=?");
        $q->execute([$phoneId]);
        $owners=$q->fetchAll(PDO::FETCH_COLUMN);
        if (count($owners)!==1) throw new DomainException('Invalid webhook credentials');
        return $owners[0];
    }

    public static function receive(PDO $pdo, string $raw, string $signature): array {
        if (!preg_match('/^sha256=[a-f0-9]{64}$/D',$signature)) throw new DomainException('Invalid webhook signature');
        $payload=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        if (!is_array($payload) || ($payload['object'] ?? '')!=='whatsapp_business_account') throw new InvalidArgumentException('Invalid webhook payload');
        $changes=[];
        foreach ($payload['entry'] ?? [] as $entry) foreach ($entry['changes'] ?? [] as $change) {
            if (($change['field'] ?? '')!=='messages') continue;
            $value=$change['value'] ?? [];
            $owner=self::owner($pdo,(string)($value['metadata']['phone_number_id'] ?? ''));
            $settings=get_admin_settings($owner);
            $secret=$settings['whatsapp_app_secret'] ?? $settings['wa_app_secret'] ?? '';
            if ($secret==='' || !hash_equals('sha256='.hash_hmac('sha256',$raw,$secret),$signature)) throw new DomainException('Invalid webhook signature');
            $changes[]=[$owner,$value];
        }
        if (!$changes) throw new InvalidArgumentException('No message events');
        $received=0;
        $pdo->beginTransaction();
        try {
            foreach ($changes as [$owner,$value]) {
                foreach ($value['messages'] ?? [] as $message) {
                    $externalId=(string)($message['id'] ?? '');
                    $phone=(string)($message['from'] ?? '');
                    if ($externalId==='' || strlen($externalId)>500 || !preg_match('/^[0-9]{7,15}$/D',$phone)) throw new InvalidArgumentException('Invalid message event');
                    $id=hash('sha256',$owner.':whatsapp:'.$externalId);
                    $text=(string)($message['text']['body'] ?? '['.($message['type'] ?? 'message').']');
                    $q=$pdo->prepare("INSERT INTO chat_messages (id,admin_id,phone,direction,body,message,status,meta) VALUES (?,?,?,'inbound',?,?,'received',?) ON DUPLICATE KEY UPDATE id=id");
                    $q->execute([$id,$owner,$phone,json_encode($message,JSON_THROW_ON_ERROR),mb_substr($text,0,4096),json_encode(['channel'=>'whatsapp','provider_message_id'=>$externalId],JSON_THROW_ON_ERROR)]);
                    if ($q->rowCount()===1) $received++;
                }
                foreach ($value['statuses'] ?? [] as $status) {
                    $state=$status['status'] ?? '';
                    if (!in_array($state,['sent','delivered','read','failed'],true)) continue;
                    $q=$pdo->prepare("UPDATE chat_messages SET status=CASE WHEN status='read' THEN status WHEN status='delivered' AND ?<>'read' THEN status ELSE ? END WHERE admin_id=? AND direction='outbound' AND JSON_UNQUOTE(JSON_EXTRACT(meta,'$.provider_message_id'))=?");
                    $q->execute([$state,$state,$owner,(string)($status['id'] ?? '')]);
                }
            }
            $pdo->commit();
            return ['success'=>true,'received'=>$received];
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}
