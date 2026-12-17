<?php
declare(strict_types=1);
require_once __DIR__.'/ownership.php';
require_once __DIR__.'/provider-http.php';

/** Full imports upsert current account records; missing/legacy contacts are never deleted. */
final class ContactImports {
    public static function fetch(string $provider,callable $request): array {
        self::prefix($provider);
        $google = $provider === 'google';
        $first = $google ? '/v1/people/me/connections?'.http_build_query(['personFields'=>'names,emailAddresses,phoneNumbers,organizations','pageSize'=>200]) : '/me/contacts?$top=200';
        $endpoint = $first; $seen = []; $contacts = []; $bytes = 0;
        for ($page=0; $page<50; $page++) {
            if (isset($seen[$endpoint])) throw new ProviderHttpFailure('Provider pagination cycle detected');
            $seen[$endpoint] = true;
            $response = $request($endpoint);
            $items = $response[$google ? 'connections' : 'value'] ?? ($google ? [] : null);
            if (!is_array($items) || !array_is_list($items)) throw new ProviderHttpFailure('Invalid provider contacts page');
            $bytes += strlen(json_encode($response,JSON_THROW_ON_ERROR));
            if (count($contacts)+count($items)>10000 || $bytes>20971520) throw new ProviderHttpFailure('Contacts import exceeds the supported size limit');
            array_push($contacts,...$items);
            $next = $response[$google ? 'nextPageToken' : '@odata.nextLink'] ?? '';
            if (!is_string($next) || strlen($next)>8192 || preg_match('/[\r\n]/',$next)) throw new ProviderHttpFailure('Invalid provider pagination token');
            if ($next === '') return $contacts;
            if ($google) $endpoint = $first.'&pageToken='.rawurlencode($next);
            else {
                $parts = parse_url($next);
                if (!$parts || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'graph.microsoft.com' || ($parts['path'] ?? '') !== '/v1.0/me/contacts' || isset($parts['port']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || empty($parts['query'])) throw new ProviderHttpFailure('Untrusted contacts pagination URL');
                $endpoint = '/me/contacts?'.$parts['query'];
            }
        }
        throw new ProviderHttpFailure('Contacts import exceeds the supported page limit');
    }

    public static function account(PDO $pdo,string $provider,string $owner,string $token): string {
        $owner = resource_owner_id($owner);
        $prefix = self::prefix($provider);
        $stmt = $pdo->prepare('SELECT key_name,value FROM settings WHERE admin_id=? AND key_name IN (?,?)');
        $stmt->execute([$owner,$prefix.'_oauth_subject',$prefix.'_access_token']);
        $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $account = $settings[$prefix.'_oauth_subject'] ?? '';
        if (!is_string($account) || $account === '' || strlen($account)>255 || $token === '' || !hash_equals((string)($settings[$prefix.'_access_token'] ?? ''),$token)) throw new DomainException('Reconnect the provider before importing contacts');
        return $account;
    }

    private static function prefix(string $provider): string {
        return match($provider) { 'google'=>'google', 'microsoft'=>'ms', default=>throw new InvalidArgumentException('Unsupported contacts provider') };
    }

    private static function text(mixed $value,int $max): string {
        if ($value === null) return '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value)>$max) throw new ProviderHttpFailure('Invalid contact field in provider response');
        return $value;
    }

    public static function recent(PDO $pdo,string $provider,string $owner,string $account): array {
        $owner = resource_owner_id($owner); self::prefix($provider);
        if ($account === '') return [];
        $table = $provider === 'google' ? 'gmail_contacts' : 'outlook_contacts';
        $name = $provider === 'google' ? 'name' : "COALESCE(NULLIF(display_name,''),TRIM(CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,''))))";
        $stmt = $pdo->prepare("SELECT id,$name AS name,email,phone,company,last_synced FROM `$table` WHERE admin_id=? AND provider_account=? ORDER BY last_synced DESC,id LIMIT 20");
        $stmt->execute([$owner,$account]);
        return $stmt->fetchAll();
    }

    public static function persist(PDO $pdo,string $provider,string $owner,string $account,array $contacts): array {
        $owner = resource_owner_id($owner); $prefix = self::prefix($provider);
        $table = $provider === 'google' ? 'gmail_contacts' : 'outlook_contacts';
        $rows = [];
        foreach ($contacts as $contact) {
            if (!is_array($contact)) throw new ProviderHttpFailure('Invalid provider contact');
            $external = self::text($provider === 'google' ? ($contact['resourceName'] ?? '') : ($contact['id'] ?? ''),512);
            if ($external === '') throw new ProviderHttpFailure('Provider contact identity missing');
            if ($provider === 'google') {
                $row = ['google_id'=>$external,'name'=>self::text($contact['names'][0]['displayName'] ?? '',255),'email'=>self::text($contact['emailAddresses'][0]['value'] ?? '',255),'phone'=>self::text($contact['phoneNumbers'][0]['value'] ?? '',255),'company'=>self::text($contact['organizations'][0]['name'] ?? '',255)];
            } else {
                $row = ['outlook_id'=>$external,'microsoft_id'=>$external,'first_name'=>self::text($contact['givenName'] ?? '',255),'last_name'=>self::text($contact['surname'] ?? '',255),'display_name'=>self::text($contact['displayName'] ?? '',255),'email'=>self::text($contact['emailAddresses'][0]['address'] ?? '',255),'phone'=>self::text($contact['businessPhones'][0] ?? $contact['mobilePhone'] ?? '',255),'company'=>self::text($contact['companyName'] ?? '',255),'title'=>self::text($contact['jobTitle'] ?? '',255),'job_title'=>self::text($contact['jobTitle'] ?? '',255)];
            }
            $row['raw'] = json_encode($contact,JSON_THROW_ON_ERROR);
            if (strlen($row['raw'])>262144) throw new ProviderHttpFailure('Provider contact exceeds the import size limit');
            $id = hash('sha256',json_encode([$owner,$provider,$account,$external],JSON_THROW_ON_ERROR));
            $rows[$id] = $row;
        }
        $owns = !$pdo->inTransaction();
        $savepoint = 'contact_import_'.bin2hex(random_bytes(6));
        if ($owns) $pdo->beginTransaction(); else $pdo->exec('SAVEPOINT '.$savepoint);
        try {
            $stmt = $pdo->prepare('SELECT id FROM admins WHERE id=? AND deleted_at IS NULL FOR UPDATE'); $stmt->execute([$owner]);
            if (!$stmt->fetchColumn()) throw new ResourceNotFound('Business not found');
            $stmt = $pdo->prepare('SELECT value FROM settings WHERE admin_id=? AND key_name=? FOR UPDATE'); $stmt->execute([$owner,$prefix.'_oauth_subject']);
            if ($stmt->fetchColumn() !== $account) throw new DomainException('Connected account changed during import; retry the import');
            $created = 0; $updated = 0;
            foreach ($rows as $id=>$row) {
                $stmt = $pdo->prepare("SELECT admin_id,provider_account FROM `$table` WHERE id=? FOR UPDATE"); $stmt->execute([$id]); $existing = $stmt->fetch();
                if ($existing && ($existing['admin_id'] !== $owner || $existing['provider_account'] !== $account)) throw new DomainException('Contact identity requires reconciliation');
                $fields = array_keys($row); $values = array_values($row);
                if ($existing) {
                    $sets = implode(',',array_map(static fn($field)=>"`$field`=?",$fields));
                    $pdo->prepare("UPDATE `$table` SET $sets,last_synced=NOW() WHERE id=? AND admin_id=? AND provider_account=?")->execute([...$values,$id,$owner,$account]);
                    $updated++;
                } else {
                    $columns = implode(',',array_map(static fn($field)=>"`$field`",$fields));
                    $placeholders = implode(',',array_fill(0,count($values),'?'));
                    $pdo->prepare("INSERT INTO `$table` (id,admin_id,provider_account,$columns,last_synced) VALUES (?,?,?,$placeholders,NOW())")->execute([$id,$owner,$account,...$values]);
                    $created++;
                }
            }
            $recent = self::recent($pdo,$provider,$owner,$account);
            if ($owns) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT '.$savepoint);
            return ['success'=>true,'synced'=>count($rows),'created'=>$created,'updated'=>$updated,'contacts'=>$recent];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                if ($owns) $pdo->rollBack();
                else { $pdo->exec('ROLLBACK TO SAVEPOINT '.$savepoint); $pdo->exec('RELEASE SAVEPOINT '.$savepoint); }
            }
            throw $error;
        }
    }
}
