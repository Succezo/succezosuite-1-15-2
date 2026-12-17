<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/functions.php';
require __DIR__.'/../includes/google/google_workspace.php';
require __DIR__.'/../includes/google/google_my_business.php';
require __DIR__.'/../includes/microsoft/microsoft365.php';
if (APP_ENV!=='test') throw new RuntimeException('Test environment required');
$checks=0; $calls=[]; $response=['status'=>200,'body'=>['id'=>'provider-id']];
function provider_check(bool $ok,string $message): void { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
$transport=function($url,$method,$headers,$body) use (&$calls,&$response) { $calls[]=compact('url','method','headers','body'); return $response; };
$google=new GoogleWorkspace('client','secret','http://localhost/callback','fixture-token',$transport);
$microsoft=new Microsoft365('client','secret','common','http://localhost/callback','fixture-token',$transport);
$business=new GoogleMyBusiness('fixture-token','','',$transport);
foreach ([fn()=>$google->listFiles(),fn()=>$microsoft->listDriveFiles(),fn()=>$business->listReviews('accounts/a/locations/b')] as $call) {
    foreach ([['status'=>401,'body'=>['error'=>['message'=>'invalid grant']]],['status'=>200,'body'=>['error'=>['message'=>'provider error']]],['status'=>200,'body'=>'<html>not JSON</html>']] as $failure) {
        $response=$failure;
        try { $call(); throw new LogicException('Provider error became a success'); } catch (ProviderHttpFailure) { $checks++; }
    }
    $response=['status'=>200,'body'=>['id'=>'provider-id']];
    provider_check($call()['id']==='provider-id','Successful provider response remains available');
}
$binary="raw\0bytes\r\n\xff";
$microsoft->uploadFile('report & notes.pdf',$binary);
$last=$calls[count($calls)-1];
provider_check($last['method']==='PUT' && $last['body']===$binary,'OneDrive upload sends exact binary bytes rather than JSON text');
provider_check(str_ends_with($last['url'],'/me/drive/root:/report%20%26%20notes.pdf:/content'),'OneDrive filename is encoded as one path segment');
$microsoft->uploadToSharePoint('site-id','drive-id','report.pdf',$binary);
provider_check($calls[count($calls)-1]['body']===$binary,'SharePoint upload preserves exact binary content');
$google->uploadFile('report.pdf',$binary);
$last=$calls[count($calls)-1];
provider_check($last['method']==='POST' && str_contains($last['body'],$binary) && str_contains($last['body'],'"name":"report.pdf"'),'Google Drive upload contains metadata and exact file bytes');
$business->replyToReview('accounts/a/locations/b','external-review','Verified reply');
$last=$calls[count($calls)-1];
provider_check($last['method']==='PUT' && $last['url']==='https://mybusiness.googleapis.com/v4/accounts/a/locations/b/reviews/external-review/reply','Business Profile reply uses the documented review resource and verb');
$response=['status'=>202,'body'=>''];
provider_check($microsoft->sendEmail('recipient@example.test','Fixture','Body')===[],'Provider acceptance without a JSON body is supported');
try { ProviderHttp::json('https://graph.microsoft.com/v1.0/me','GET',["Authorization: Bearer token\r\nX-Injected: yes"],null,$transport); throw new LogicException('Header injection accepted'); } catch (InvalidArgumentException) { $checks++; }
echo "PASS $checks provider response and wire-format checks (fixture transport only)\n";
