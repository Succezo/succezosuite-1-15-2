<?php
declare(strict_types=1);
require_once __DIR__.'/ownership.php';

final class ChatService {
    public static function page(PDO $pdo, string $reference): array {
        if ($reference === '' || strlen($reference)>100) throw new ResourceNotFound('Page not found');
        foreach (['id','slug'] as $field) {
            $rows=[];
            foreach (['pages','landing_pages'] as $table) {
                $published=$table==='pages' ? '(p.is_published=1 OR p.status=\'published\')' : "p.status='published'";
                $stmt=$pdo->prepare("SELECT p.id,p.admin_id FROM `$table` p JOIN admins a ON a.id=p.admin_id AND a.deleted_at IS NULL WHERE p.`$field`=? AND p.deleted_at IS NULL AND $published LIMIT 2");
                $stmt->execute([$reference]);
                $rows=array_merge($rows,$stmt->fetchAll());
            }
            if (count($rows)===1) return $rows[0];
            if (count($rows)>1) throw new ResourceNotFound('Page reference is ambiguous');
        }
        throw new ResourceNotFound('Page not found');
    }

    private static function message(string $text): string {
        $text=trim($text);
        if ($text==='' || mb_strlen($text)>2000) throw new InvalidArgumentException('Message must contain 1–2000 characters');
        return $text;
    }

    public static function visitorSession(PDO $pdo, array $page): array|false {
        $id=$_SESSION['visitor_chats'][$page['id']] ?? '';
        if (!is_string($id) || $id==='') return false;
        $q=$pdo->prepare('SELECT * FROM chat_sessions WHERE id=? AND admin_id=? AND page_id=?');
        $q->execute([$id,$page['admin_id'],$page['id']]);
        return $q->fetch();
    }

    public static function visitorSend(PDO $pdo, string $reference, string $text, string $name='Visitor', string $email=''): array {
        $text=self::message($text);
        $page=self::page($pdo,$reference);
        $name=mb_substr(trim($name) ?: 'Visitor',0,100);
        if ($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Invalid email address');
        $pdo->beginTransaction();
        try {
            $session=self::visitorSession($pdo,$page);
            if (!$session || $session['status']!=='open' || $session['ended_at']!==null) {
                $id=bin2hex(random_bytes(32));
                $pdo->prepare("INSERT INTO chat_sessions (id,admin_id,page_id,visitor_name,visitor_email,status) VALUES (?,?,?,?,?,'open')")
                    ->execute([$id,$page['admin_id'],$page['id'],$name,$email ?: null]);
            } else { $id=$session['id']; $name=$session['visitor_name']; }
            self::insertMessage($pdo,$id,$page['admin_id'],$page['id'],'visitor',$text,$name);
            $pdo->commit();
            // Browser session is the visitor capability; it is never selected from request-supplied IDs.
            $_SESSION['visitor_chats'][$page['id']]=$id;
            return ['success'=>true,'session_id'=>$id,'reply'=>'Your message has been received.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    private static function insertMessage(PDO $pdo, string $sessionId, string $owner, string $pageId, string $sender, string $text, string $name=''): void {
        $pdo->prepare('INSERT INTO chat_messages (id,session_id,admin_id,page_id,visitor_name,sender_type,sender,message) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([sprintf('%020d',(int)(microtime(true)*1000000)).bin2hex(random_bytes(22)),$sessionId,$owner,$pageId,$name,$sender,$sender,$text]);
        $pdo->prepare('UPDATE chat_sessions SET last_message=?,last_message_at=NOW(),message_count=message_count+1 WHERE id=? AND admin_id=?')
            ->execute([$text,$sessionId,$owner]);
    }

    public static function ownedSession(PDO $pdo, string $id, string $owner): array {
        $owner=resource_owner_id($owner);
        $q=$pdo->prepare('SELECT * FROM chat_sessions WHERE id=? AND admin_id=?');
        $q->execute([$id,$owner]);
        $session=$q->fetch();
        if (!$session) throw new ResourceNotFound('Conversation not found');
        return $session;
    }

    public static function history(PDO $pdo, string $id, ?string $operatorOwner=null): array {
        if ($operatorOwner!==null) $session=self::ownedSession($pdo,$id,$operatorOwner);
        else {
            if (!in_array($id,$_SESSION['visitor_chats'] ?? [],true)) throw new ResourceNotFound('Conversation not found');
            $q=$pdo->prepare('SELECT * FROM chat_sessions WHERE id=?'); $q->execute([$id]);
            $session=$q->fetch();
            if (!$session) throw new ResourceNotFound('Conversation not found');
        }
        $q=$pdo->prepare('SELECT id,sender_type,sender,message,visitor_name,created_at FROM chat_messages WHERE session_id=? AND (admin_id=? OR admin_id IS NULL) ORDER BY created_at ASC,id ASC LIMIT 500');
        $q->execute([$id,$session['admin_id']]);
        return $q->fetchAll();
    }

    public static function reply(PDO $pdo, string $id, string $text, string $owner): void {
        $text=self::message($text);
        $pdo->beginTransaction();
        try {
            $session=self::ownedSession($pdo,$id,$owner);
            if ($session['status']!=='open' || $session['ended_at']!==null) throw new DomainException('Conversation is closed');
            self::insertMessage($pdo,$id,$owner,$session['page_id'],'admin',$text);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function sessions(PDO $pdo, string $owner): array {
        $owner=resource_owner_id($owner);
        $q=$pdo->prepare('SELECT id,page_id,visitor_name,last_message,last_message_at,status FROM chat_sessions WHERE admin_id=? ORDER BY COALESCE(last_message_at,started_at) DESC LIMIT 100');
        $q->execute([$owner]);
        return $q->fetchAll();
    }
}
