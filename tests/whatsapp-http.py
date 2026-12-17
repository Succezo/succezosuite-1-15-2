"""WhatsApp authentication, signature, owner resolution and replay checks; no outbound provider calls."""
import hashlib
import hmac
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import urllib.error
import urllib.parse
import urllib.request

base=os.environ['BOOKME_TEST_URL'].rstrip('/')
assert urllib.parse.urlparse(base).hostname in ('127.0.0.1','localhost','::1')
owners=['auth-test-'+secrets.token_hex(8) for _ in range(2)]
phones=[str(10**14+secrets.randbelow(10**14)) for _ in owners]
secret=secrets.token_hex(32)
verify=secrets.token_hex(32)
password='WhatsApp-test-only-93218!'
checks=0

def fixture(script,action,owner,**extra):
    return subprocess.run([os.environ['BOOKME_PHP_BINARY'],str(Path(__file__).with_name(script)),action],input=json.dumps({'id':owner,'password':password,**extra}),capture_output=True,text=True,check=True).stdout

class Client:
    def __init__(self):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf=''
        self.ip='198.18.'+str(secrets.randbelow(255))+'.'+str(1+secrets.randbelow(254))
    def request(self,path,data=None,headers=None):
        headers={'X-Forwarded-For':self.ip,**(headers or {})}
        if self.csrf: headers['X-CSRF-Token']=self.csrf
        if isinstance(data,dict): data=urllib.parse.urlencode(data).encode()
        try: response=self.opener.open(urllib.request.Request(base+path,data,headers),timeout=20)
        except urllib.error.HTTPError as e: response=e
        body=response.read().decode()
        match=re.search(r'(?:name="csrf_token" value|name="csrf-token" content)="([^"]+)"',body)
        if match: self.csrf=match[1]
        return response.code,body

def check(name,ok):
    global checks
    assert ok,name
    checks+=1
    print('PASS '+name)

def payload(phone, message_id='external-message-1', status=None):
    value={'metadata':{'phone_number_id':phone}}
    if status: value['statuses']=[{'id':'provider-'+owners[0],'status':status}]
    else: value['messages']=[{'id':message_id,'from':'919876543210','type':'text','text':{'body':'Private inbound WhatsApp message'}}]
    return json.dumps({'object':'whatsapp_business_account','entry':[{'changes':[{'field':'messages','value':value}]}]},separators=(',',':')).encode()

def webhook(raw, signing_secret=secret):
    signature='sha256='+hmac.new(signing_secret.encode(),raw,hashlib.sha256).hexdigest()
    return Client().request('/api/whatsapp.php?action=webhook',raw,{'Content-Type':'application/json','X-Hub-Signature-256':signature})

try:
    for owner,phone in zip(owners,phones):
        fixture('auth-fixtures.php','setup',owner,role='admin')
        fixture('whatsapp-fixtures.php','setup',owner,phone_id=phone,secret=secret,verify=verify if owner==owners[0] else secrets.token_hex(32))
    anon=Client()
    for action in ['send','send_template']:
        check('anonymous '+action+' rejected',anon.request('/api/whatsapp.php?action='+action,{'phone':'919876543210','message':'Unauthorized'})[0]==401)
    check('unsigned webhook rejected',anon.request('/api/whatsapp.php?action=webhook',b'{}',{'Content-Type':'application/json'})[0]==401)
    check('empty challenge token rejected',anon.request('/api/whatsapp.php?action=webhook_verify&hub.mode=subscribe&hub.verify_token=&hub.challenge=123')[0]==403)
    query=urllib.parse.urlencode({'action':'webhook_verify','hub.mode':'subscribe','hub.verify_token':verify,'hub.challenge':'123456'})
    check('configured challenge token accepted',anon.request('/api/whatsapp.php?'+query)==(200,'123456'))
    raw=payload(phones[0])
    check('wrong signature rejected',webhook(raw,'wrong-secret')[0]==401)
    check('unknown business phone rejected',webhook(payload('999999999999999'))[0]==401)
    status,body=webhook(raw)
    check('signed inbound message stored',status==200 and json.loads(body)['received']==1)
    status,body=webhook(raw)
    check('repeated delivery deduplicated',status==200 and json.loads(body)['received']==0)
    a=json.loads(fixture('whatsapp-fixtures.php','snapshot',owners[0]))
    b=json.loads(fixture('whatsapp-fixtures.php','snapshot',owners[1]))
    check('message belongs only to resolved owner',sum(r['direction']=='inbound' for r in a)==1 and not any(r['direction']=='inbound' for r in b))
    check('delivery receipt accepted',webhook(payload(phones[0],status='delivered'))[0]==200)
    webhook(payload(phones[0],status='sent'))
    a=json.loads(fixture('whatsapp-fixtures.php','snapshot',owners[0]))
    check('late receipt cannot regress delivered status',next(r for r in a if r['direction']=='outbound')['status']=='delivered')
    fixture('whatsapp-fixtures.php','phone',owners[1],phone_id=phones[0])
    check('ambiguous phone ownership rejected',webhook(payload(phones[0],message_id='ambiguous'))[0]==401)
    fixture('whatsapp-fixtures.php','phone',owners[1],phone_id=phones[1])
    actor=Client(); actor.request('/login.php')
    assert actor.request('/api/auth.php?action=login',{'email':owners[1]+'@example.test','password':password})[0]==200
    actor.request('/admin.php')
    status,body=actor.request('/api/whatsapp.php?action=list')
    check('business message API excludes other owners',status==200 and 'Private inbound WhatsApp message' not in body)
    check('unconfigured provider cannot fake send success',actor.request('/api/whatsapp.php?action=send',{'phone':'919876543210','message':'No actual provider call'})[0]==503)
    print(f'PASS {checks} WhatsApp security/persistence checks (no outbound provider calls)')
finally:
    for owner in owners:
        fixture('whatsapp-fixtures.php','cleanup',owner)
        fixture('auth-fixtures.php','cleanup',owner)
