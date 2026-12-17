<?php
declare(strict_types=1);
final class ProviderHttpFailure extends RuntimeException {}

final class ProviderHttp {
    public static function json(string $url,string $method,array $headers,?string $body=null,mixed $transport=null): array {
        $parts=parse_url($url);
        if (($parts['scheme'] ?? '')!=='https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || !in_array($method,['GET','POST','PUT','PATCH','DELETE'],true)) throw new InvalidArgumentException('Invalid provider request');
        foreach ($headers as $header) if (!is_string($header) || preg_match('/[\r\n]/',$header)) throw new InvalidArgumentException('Invalid provider header');
        if ($transport) $response=$transport($url,$method,$headers,$body);
        else {
            $ch=curl_init($url);
            curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
            if ($body!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,$body);
            $raw=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_HTTP_CODE);
            if ($raw===false) throw new ProviderHttpFailure('Provider response was not received');
            $response=['status'=>$status,'body'=>$raw];
        }
        $status=(int)($response['status'] ?? 0);
        if ($status<200 || $status>=300) throw new ProviderHttpFailure('Provider rejected the request');
        $decoded=$response['body'] ?? null;
        if ($decoded==='' && in_array($status,[202,204],true)) return [];
        if (is_string($decoded)) {
            try { $decoded=json_decode($decoded,true,64,JSON_THROW_ON_ERROR); } catch (JsonException) { throw new ProviderHttpFailure('Invalid provider JSON response'); }
        }
        if (!is_array($decoded) || isset($decoded['error'])) throw new ProviderHttpFailure('Invalid provider response');
        return $decoded;
    }
}
