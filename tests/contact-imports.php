<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/google/google_workspace.php';
require __DIR__.'/../includes/microsoft/microsoft365.php';
require_once __DIR__.'/../includes/functions.php';
if (APP_ENV !== 'test' || getenv('BOOKME_TEST_DATABASE') !== DB_NAME) throw new RuntimeException('Disposable database required');
$pdo = Database::getConnection(); $pdo->beginTransaction();
$checks = 0;
function contact_check(bool $ok, string $message): void { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
try {
    $a = generate_token(); $b = generate_token();
    foreach ([$a,$b] as $owner) {
        $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'Contacts fixture','unused','admin')")->execute([$owner,$owner.'@example.test']);
        foreach (['google','ms'] as $prefix) {
            set_setting($pdo,$prefix.'_oauth_subject','verified-account-'.$owner,$owner);
            set_setting($pdo,$prefix.'_access_token','fixture-token',$owner);
        }
    }
    $calls = []; $version = 1; $failSecond = false; $badLink = false; $cycle = false; $malformed = false;
    $transport = function($url) use (&$calls,&$version,&$failSecond,&$badLink,&$cycle,&$malformed) {
        $calls[] = $url;
        if (str_contains($url,'googleapis.com')) {
            contact_check(str_starts_with($url,'https://people.googleapis.com/v1/people/me/connections?'),'Google uses the documented People connections resource');
            parse_str(parse_url($url,PHP_URL_QUERY),$query);
            $second = isset($query['pageToken']);
            if ($second && $failSecond) throw new ProviderHttpFailure('Fixture second-page failure');
            $body = ['connections'=>[['resourceName'=>$second ? 'people/phone-only' : 'people/first','names'=>[['displayName'=>'Google contact '.$version]],'phoneNumbers'=>[['value'=>'+1 555 123 4567 ext 12345']],'organizations'=>[['name'=>'Fixture company']]]]];
            if (!$second || $cycle) $body['nextPageToken'] = 'opaque+/= token';
            if ($malformed) $body['connections'] = [['names'=>[['displayName'=>'Missing provider identity']]]];
        } else {
            contact_check(str_starts_with($url,'https://graph.microsoft.com/v1.0/me/contacts?'),'Microsoft uses the documented signed-in contacts resource');
            $second = str_contains($url,'skiptoken');
            if ($second && $failSecond) throw new ProviderHttpFailure('Fixture second-page failure');
            $body = ['value'=>[['id'=>$second ? str_repeat('A',180).'second' : str_repeat('A',180).'first','givenName'=>'Microsoft '.$version,'surname'=>'Fixture','displayName'=>'Microsoft '.$version.' Fixture','businessPhones'=>['+1 555 123 4567 ext 12345'],'companyName'=>'Fixture company']]];
            if (!$second || $cycle) $body['@odata.nextLink'] = $badLink ? 'https://attacker.example.test/steal' : 'https://graph.microsoft.com/v1.0/me/contacts?$skiptoken=opaque';
            if ($malformed) $body['value'] = [['givenName'=>'Missing provider identity']];
        }
        return ['status'=>200,'body'=>$body];
    };
    $google = new GoogleWorkspace('client','secret','http://localhost/callback','fixture-token',$transport);
    $ms = new Microsoft365('client','secret','common','http://localhost/callback','fixture-token',$transport);
    foreach (['google'=>[$google,'gmail_contacts','name'],'microsoft'=>[$ms,'outlook_contacts','first_name']] as $provider=>[$client,$table,$nameColumn]) {
        $version = 1; $calls = [];
        $result = $client->syncContacts($pdo,$a);
        contact_check($result['synced'] === 2 && $result['created'] === 2 && count($calls) === 2,$provider.' imports all pages including contacts without email');
        $stmt = $pdo->prepare("SELECT * FROM $table WHERE admin_id=? ORDER BY id"); $stmt->execute([$a]); $before = $stmt->fetchAll();
        contact_check(count($before) === 2 && $before[0]['phone'] === '+1 555 123 4567 ext 12345',$provider.' retains full phone values');
        if ($provider === 'microsoft') contact_check(strlen($before[0]['outlook_id'])>64 && $before[0]['microsoft_id']===$before[0]['outlook_id'],'Microsoft retains full opaque contact IDs');
        $version = 2; $client->syncContacts($pdo,$a); $stmt->execute([$a]); $after = $stmt->fetchAll();
        contact_check(count($after) === 2 && array_column($after,'id') === array_column($before,'id') && str_contains($after[0][$nameColumn],'2'),$provider.' updates stable rows on repeated sync');
        $client->syncContacts($pdo,$b); $stmt->execute([$b]);
        contact_check(count($stmt->fetchAll()) === 2,$provider.' keeps another business separate');
        $prefix = $provider === 'google' ? 'google' : 'ms';
        set_setting($pdo,$prefix.'_oauth_subject','replacement-account',$a);
        $client->syncContacts($pdo,$a); $stmt->execute([$a]); $accountRows = $stmt->fetchAll();
        contact_check(count($accountRows) === 4,$provider.' does not overwrite contacts from a different connected account');
        $recent = ContactImports::recent($pdo,$provider,$a,'replacement-account');
        contact_check(count($recent) === 2 && !array_key_exists('raw',$recent[0]),$provider.' saved-contact view selects only the connected account and display fields');
        contact_check(ContactImports::recent($pdo,$provider,$b,'replacement-account') === [],$provider.' saved-contact view cannot read another business');
        $version = 3; $failSecond = true;
        try { $client->syncContacts($pdo,$a); throw new LogicException('Partial provider failure became success'); } catch (ProviderHttpFailure) { $checks++; }
        $failSecond = false; $stmt->execute([$a]);
        contact_check($stmt->fetchAll() === $accountRows,$provider.' second-page failure leaves existing contacts unchanged');
        $cycle = true;
        try { $client->syncContacts($pdo,$a); throw new LogicException('Pagination cycle became success'); } catch (ProviderHttpFailure) { $checks++; }
        $cycle = false; $malformed = true;
        try { $client->syncContacts($pdo,$a); throw new LogicException('Missing contact identity accepted'); } catch (ProviderHttpFailure) { $checks++; }
        $malformed = false;
        // Force a conflict on the second persisted row after the first would have updated.
        $externalColumn = $provider === 'google' ? 'google_id' : 'outlook_id';
        $target = array_values(array_filter($accountRows,fn($row)=>$row['provider_account']==='replacement-account' && str_ends_with($row[$externalColumn],$provider === 'google' ? 'phone-only' : 'second')))[0]['id'];
        $pdo->prepare("UPDATE $table SET admin_id=? WHERE id=?")->execute([$b,$target]);
        $snapshot = $pdo->query("SELECT * FROM $table ORDER BY id")->fetchAll();
        try { $client->syncContacts($pdo,$a); throw new LogicException('Foreign row conflict accepted'); } catch (DomainException) { $checks++; }
        contact_check($pdo->query("SELECT * FROM $table ORDER BY id")->fetchAll() === $snapshot,$provider.' conflict rolls back earlier writes without changing another owner');
        $pdo->prepare("UPDATE $table SET admin_id=? WHERE id=?")->execute([$a,$target]);
        set_setting($pdo,$prefix.'_access_token','replacement-token',$a); $calls = [];
        try { $client->syncContacts($pdo,$a); throw new LogicException('Stale account token accepted'); } catch (DomainException) { $checks++; }
        contact_check(count($calls) === 0,$provider.' stale token cannot import into a newly connected account');
        set_setting($pdo,$prefix.'_access_token','fixture-token',$a);
    }
    $badLink = true; $calls = [];
    try { $ms->syncContacts($pdo,$a); throw new LogicException('Foreign next link accepted'); } catch (ProviderHttpFailure) { $checks++; }
    contact_check(count($calls) === 1,'Foreign pagination URL never receives the bearer token');
    echo "PASS $checks paginated, atomic and account-scoped contact import checks (fixture transport only)\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
