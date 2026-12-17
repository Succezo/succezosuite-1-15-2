"""OAuth boundary checks; authorization URLs are inspected locally without provider calls."""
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
owners=['auth-test-'+secrets.token_hex(8) for _ in range(3)]
password='OAuth-test-only-934821!'
checks=0

def fixture(action,owner,role='admin'):
    subprocess.run([os.environ['BOOKME_PHP_BINARY'],str(Path(__file__).with_name('auth-fixtures.php')),action],input=json.dumps({'id':owner,'password':password,'role':role}),capture_output=True,text=True,check=True)

class Client:
    def __init__(self):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf=''
        self.ip='198.18.'+str(secrets.randbelow(255))+'.'+str(1+secrets.randbelow(254))
    def request(self,path,data=None,method=None,csrf=True,headers=None):
        headers={'X-Forwarded-For':self.ip,**(headers or {})}
        if csrf and self.csrf: headers['X-CSRF-Token']=self.csrf
        if data is not None:
            if method=='PUT': data=json.dumps(data).encode(); headers['Content-Type']='application/json'
            else: data=urllib.parse.urlencode(data).encode()
        try: response=self.opener.open(urllib.request.Request(base+path,data,headers,method=method),timeout=20)
        except urllib.error.HTTPError as e: response=e
        body=response.read().decode()
        match=re.search(r'(?:name="csrf_token" value|name="csrf-token" content)="([^"]+)"',body)
        if match: self.csrf=match[1]
        return response.code,body
    def login(self,owner):
        self.request('/login.php')
        assert self.request('/api/auth.php?action=login',{'email':owner+'@example.test','password':password})[0]==200
        self.request('/admin.php')

def check(name,ok):
    global checks
    assert ok,name
    checks+=1; print('PASS '+name)

try:
    for owner,role in zip(owners,['admin','admin','viewer']): fixture('setup',owner,role)
    a,b,v=[Client() for _ in owners]
    for client,owner in zip([a,b,v],owners): client.login(owner)
    status,body=a.request('/api/settings',{'google_client_id':'fixture-google-client','google_client_secret':'fixture-google-secret','ms_client_id':'fixture-ms-client','ms_client_secret':'fixture-ms-secret','ms_tenant_id':'common'},method='PUT')
    assert status==200,(status,body)
    for provider in ['google','microsoft']:
        auth='/api/'+provider+'/auth.php'
        callback='/api/google/auth/callback' if provider=='google' else '/api/microsoft/callback.php'
        check(provider+' connect rejects GET',a.request(auth+'?action=connect')[0]==405)
        check(provider+' connect requires CSRF',a.request(auth+'?action=connect',{},csrf=False)[0]==403)
        check(provider+' connect rejects viewer',v.request(auth+'?action=connect',{})[0]==403)
        check(provider+' callback rejects unknown state',a.request(callback+'?state=unknown&code=not-submitted-to-provider')[0]==400)
        status,body=a.request(auth+'?action=connect',{})
        result=json.loads(body); check(provider+' produces an authorization URL',status==200 and result.get('auth_url'))
        url=urllib.parse.urlparse(result['auth_url']); query=urllib.parse.parse_qs(url.query)
        check(provider+' URL contains S256 and random state',query.get('code_challenge_method')==['S256'] and len(query.get('state',[''])[0])>=43 and len(query.get('code_challenge',[''])[0])==43)
        check(provider+' URL does not expose the verifier or client secret','code_verifier' not in query and 'client_secret' not in query and 'fixture-'+('google' if provider=='google' else 'ms')+'-secret' not in result['auth_url'])
        check(provider+' callback uses configured trusted origin',query['redirect_uri']==[base+callback])
        if provider=='microsoft': check('default Microsoft consent omits directory administration','Directory.ReadWrite.All' not in query['scope'][0] and 'User.ReadWrite.All' not in query['scope'][0])
        check(provider+' callback rejects array parameters',a.request(callback+'?state%5B%5D=invalid&code=not-submitted')[0]==400)
        state=query['state'][0]
        check(provider+' state cannot be used by another administrator',b.request(callback+'?'+urllib.parse.urlencode({'state':state,'code':'not-submitted-to-provider'}))[0]==400)
        wrong='/api/microsoft/callback.php' if provider=='google' else '/api/google/auth/callback'
        check(provider+' state cannot cross providers',a.request(wrong+'?'+urllib.parse.urlencode({'state':state,'code':'not-submitted-to-provider'}))[0]==400)
        status,body=a.request(callback+'?'+urllib.parse.urlencode({'state':state,'error':'access_denied'}))
        check(provider+' cancellation returns a truthful status',status==200 and 'Connection cancelled' in body)
        check(provider+' cancelled state cannot be replayed',a.request(callback+'?'+urllib.parse.urlencode({'state':state,'code':'not-submitted-to-provider'}))[0]==400)
        check(provider+' disconnect rejects GET',a.request(auth+'?action=disconnect')[0]==405)
        check(provider+' disconnect succeeds',a.request(auth+'?action=disconnect',{})[0]==200)
    for path in ['/api/google/workspace.php?action=sync_contacts','/api/google/gmb.php?action=sync','/api/microsoft/contacts.php?action=sync','/api/microsoft/teams.php?action=create_meeting','/api/microsoft/config.php?action=save_config']:
        check('integration mutation GET rejected '+path,a.request(path)[0]==405)
        check('integration viewer access rejected '+path,v.request(path)[0]==403)
    status,body=a.request('/api/settings'); settings=json.loads(body)
    check('disconnect retains client configuration',settings.get('google_client_id')=='fixture-google-client' and settings.get('ms_client_id')=='fixture-ms-client')
    check('other administrator settings remain separate','fixture-google-secret' not in b.request('/api/settings')[1])
    check('connected query parameter cannot invent a successful connection','Account connected.' not in a.request('/admin.php?view=google&oauth=connected')[1])
    status,body=a.request('/api/google/auth.php?action=connect',{},headers={'Host':'untrusted.example.test'})
    check('request Host header cannot change the OAuth callback origin',status==200 and urllib.parse.parse_qs(urllib.parse.urlparse(json.loads(body)['auth_url']).query)['redirect_uri']==[base+'/api/google/auth/callback'])
    print(f'PASS {checks} OAuth HTTP checks (no provider requests)')
finally:
    for owner in owners: fixture('cleanup',owner)
