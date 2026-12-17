<?php
declare(strict_types=1);

/** SMTP command/reply handling. Success means the server accepted the message. */
class Mailer {
    private $host,$port,$user,$pass,$secure,$fromEmail,$fromName;

    public function __construct($settings=[]) {
        $this->host=(string)($settings['smtp_host'] ?? '');
        $this->port=(int)($settings['smtp_port'] ?? 587);
        $this->user=(string)($settings['smtp_user'] ?? '');
        $this->pass=(string)($settings['smtp_pass'] ?? '');
        $this->secure=(string)($settings['smtp_secure'] ?? 'tls');
        $this->fromEmail=(string)($settings['from_email'] ?? 'noreply@localhost');
        $this->fromName=(string)($settings['from_name'] ?? 'SuccezoSuite');
    }

    public function send($to,$subject,$htmlBody,$plainBody='',$attachments=[]) {
        if (!is_string($to) || !filter_var($to,FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/',$to)) return ['success'=>false,'error'=>'Invalid recipient email'];
        if (!filter_var($this->fromEmail,FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/',$this->fromEmail)) return ['success'=>false,'error'=>'Invalid sender email'];
        if (!is_string($subject) || preg_match('/[\r\n]/',$subject.$this->fromName)) return ['success'=>false,'error'=>'Invalid email header'];
        if ($attachments) return ['success'=>false,'error'=>'Attachments are not supported by this mail transport'];
        if ($this->host!=='') return $this->sendSMTP($to,$subject,(string)$htmlBody,(string)$plainBody);
        $headers='MIME-Version: 1.0'."\r\n".'From: '.$this->headerText($this->fromName).' <'.$this->fromEmail.'>'."\r\n".'Content-Type: text/html; charset=UTF-8';
        return ['success'=>@mail($to,$this->headerText($subject),(string)$htmlBody,$headers),'method'=>'php_mail'];
    }

    private function headerText(string $text): string {
        return mb_encode_mimeheader($text,'UTF-8','B',"\r\n");
    }

    private function sendSMTP(string $to,string $subject,string $html,string $plain): array {
        $smtp=null;
        try {
            $smtp=$this->connectSMTP();
            $this->command($smtp,'MAIL FROM:<'.$this->fromEmail.'>',[250]);
            $this->command($smtp,'RCPT TO:<'.$to.'>',[250,251]);
            $this->command($smtp,'DATA',[354]);
            $boundary='bookme-'.bin2hex(random_bytes(16));
            $headers=[
                'Date: '.gmdate('D, d M Y H:i:s').' +0000',
                'From: '.$this->headerText($this->fromName).' <'.$this->fromEmail.'>',
                'To: <'.$to.'>',
                'Subject: '.$this->headerText($subject),
                'Message-ID: <'.bin2hex(random_bytes(16)).'@'.substr(strrchr($this->fromEmail,'@'),1).'>',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="'.$boundary.'"',
            ];
            $parts=[];
            foreach (['plain'=>$plain!=='' ? $plain : strip_tags($html),'html'=>$html] as $type=>$text) {
                $parts[]='--'.$boundary."\r\n".'Content-Type: text/'.$type.'; charset=UTF-8'."\r\n".'Content-Transfer-Encoding: base64'."\r\n\r\n".chunk_split(base64_encode($text),76,"\r\n");
            }
            $message=implode("\r\n",$headers)."\r\n\r\n".implode("\r\n",$parts).'--'.$boundary.'--';
            $message=preg_replace('/\r\n|\r|\n/',"\r\n",$message);
            $message=preg_replace('/(?m)^\./','..',$message);
            $this->writeAll($smtp,$message."\r\n.\r\n");
            $this->expect($smtp,[250]);
            // Once accepted, a failed QUIT must not turn success into an invitation to resend.
            try { $this->command($smtp,'QUIT',[221]); } catch (Throwable) {}
            return ['success'=>true,'method'=>'smtp','status'=>'accepted'];
        } catch (Throwable $e) {
            error_log('SMTP transport failed: '.$e->getMessage());
            return ['success'=>false,'method'=>'smtp','error'=>'SMTP server did not confirm acceptance'];
        } finally { if (is_resource($smtp)) fclose($smtp); }
    }

    private function connectSMTP() {
        if (!preg_match('/^[a-zA-Z0-9._:-]+$/D',$this->host) || $this->port<1 || $this->port>65535 || !in_array($this->secure,['tls','ssl','none',''],true)) throw new RuntimeException('Invalid SMTP configuration');
        $context=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>$this->host,'allow_self_signed'=>false]]);
        $address=($this->secure==='ssl' ? 'ssl://' : 'tcp://').$this->host.':'.$this->port;
        $conn=@stream_socket_client($address,$errno,$error,10,STREAM_CLIENT_CONNECT,$context);
        if (!$conn) throw new RuntimeException('SMTP connection failed');
        stream_set_timeout($conn,10);
        try {
            $this->expect($conn,[220]);
            $this->command($conn,'EHLO bookme.local',[250]);
            if ($this->secure==='tls') {
                $this->command($conn,'STARTTLS',[220]);
                if (@stream_socket_enable_crypto($conn,true,STREAM_CRYPTO_METHOD_TLS_CLIENT)!==true) throw new RuntimeException('SMTP TLS negotiation failed');
                $this->command($conn,'EHLO bookme.local',[250]);
            }
            if ($this->user!=='') {
                $this->command($conn,'AUTH LOGIN',[334]);
                $this->command($conn,base64_encode($this->user),[334]);
                $this->command($conn,base64_encode($this->pass),[235]);
            }
            return $conn;
        } catch (Throwable $e) { fclose($conn); throw $e; }
    }

    private function writeAll($conn,string $data): void {
        $offset=0;
        while ($offset<strlen($data)) {
            $sent=@fwrite($conn,substr($data,$offset));
            if ($sent===false || $sent===0) throw new RuntimeException('SMTP write failed');
            $offset+=$sent;
        }
    }

    private function command($conn,string $command,array $codes): void {
        $this->writeAll($conn,$command."\r\n");
        $this->expect($conn,$codes);
    }

    private function expect($conn,array $codes): void {
        $responseCode=null;
        for ($lineCount=0;$lineCount<64;$lineCount++) {
            $line=@fgets($conn,515);
            if ($line===false || !preg_match('/^([0-9]{3})([ -])[^\r\n]*\r?\n$/D',$line,$match)) throw new RuntimeException('SMTP response missing or malformed');
            $code=(int)$match[1];
            if ($responseCode!==null && $responseCode!==$code) throw new RuntimeException('Inconsistent SMTP multiline response');
            $responseCode=$code;
            if ($match[2]===' ') {
                if (!in_array($code,$codes,true)) throw new RuntimeException('SMTP rejected command ('.$code.')');
                return;
            }
        }
        throw new RuntimeException('SMTP response too long');
    }
}
