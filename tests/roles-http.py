"""Real HTTP role administration and business settings isolation."""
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

base = os.environ['BOOKME_TEST_URL'].rstrip('/')
assert urllib.parse.urlparse(base).hostname in ('127.0.0.1','localhost','::1')
owners = ['auth-test-'+secrets.token_hex(8) for _ in range(3)]
password = 'Role-test-only-932189!'
checks = 0

def fixture(action, owner, **extra):
    subprocess.run([os.environ['BOOKME_PHP_BINARY'],str(Path(__file__).with_name('auth-fixtures.php')),action],input=json.dumps({'id':owner,'password':password,**extra}),text=True,capture_output=True,check=True)

class Client:
    def __init__(self):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf=''
        self.ip='198.18.'+str(secrets.randbelow(255))+'.'+str(1+secrets.randbelow(254))
    def request(self,path,data=None,method=None,csrf=True):
        headers={'X-Forwarded-For':self.ip}
        if csrf and self.csrf: headers['X-CSRF-Token']=self.csrf
        if data is not None:
            if method=='PUT':
                headers['Content-Type']='application/json'
                data=json.dumps(data).encode()
            else: data=urllib.parse.urlencode(data).encode()
        try: response=self.opener.open(urllib.request.Request(base+path,data,headers,method=method),timeout=20)
        except urllib.error.HTTPError as exc: response=exc
        body=response.read().decode()
        match=re.search(r'(?:name="csrf_token" value|name="csrf-token" content)="([^"]+)"',body)
        if match: self.csrf=match[1]
        return response.code,body
    def login(self,owner):
        self.request('/login.php')
        status,body=self.request('/api/auth.php?action=login',{'email':owner+'@example.test','password':password})
        assert status==200,(status,body)
        # Authentication rotates the token.
        self.request('/admin.php')

def check(name,ok):
    global checks
    assert ok,name
    checks+=1
    print('PASS '+name)

try:
    for owner,role in zip(owners,['admin','admin','viewer']): fixture('setup',owner,role=role)
    a,b,v=[Client() for _ in owners]
    for client,owner in zip([a,b,v],owners): client.login(owner)
    check('anonymous roles rejected',Client().request('/api/roles/?action=list')[0]==401)
    check('viewer roles rejected',v.request('/api/roles/?action=list')[0]==403)
    check('viewer settings rejected',v.request('/api/settings')[0]==403)
    check('seed GET rejected',a.request('/api/roles/?action=seed')[0]==405)
    check('seed without CSRF rejected',a.request('/api/roles/?action=seed',{},csrf=False)[0]==403)
    status,body=a.request('/api/roles/?action=save',{'name':'HTTP private role','permissions':json.dumps(['bookings'])})
    check('owner creates persisted role',status==200 and json.loads(body).get('id'))
    role=json.loads(body)['id']
    status,body=b.request('/api/roles/?action=list')
    check('other business cannot list role',status==200 and role not in body)
    check('other business cannot update role',b.request('/api/roles/?action=save',{'role_id':role,'name':'Forbidden'})[0]==404)
    check('other business cannot delete role',b.request('/api/roles/?action=delete',{'role_id':role})[0]==404)
    check('other business cannot assign role',b.request('/api/roles/?action=assign',{'user_id':owners[1],'roles':json.dumps([role])})[0]==404)
    check('foreign administrator cannot be member',a.request('/api/roles/?action=assign',{'user_id':owners[1],'roles':json.dumps([role])})[0]==404)
    check('wildcard permission rejected',a.request('/api/roles/?action=save',{'name':'Bad role','permissions':'["*"]'})[0]==422)
    check('owner can assign own role',a.request('/api/roles/?action=assign',{'user_id':owners[0],'roles':json.dumps([role])})[0]==200)
    check('seed preserves base privileges',a.request('/api/roles/?action=seed',{})[0]==200 and a.request('/api/team')[0]==403)
    check('real roles page shows saved role', 'HTTP private role' in a.request('/admin.php?view=roles')[1])
    check('viewer cannot open roles page',v.request('/admin.php?view=roles')[0]==403)
    check('viewer cannot open payment data',v.request('/admin.php?view=payments')[0]==403)
    check('viewer cannot use direct POS entry',v.request('/pos/index.php')[0]==403)
    check('anonymous cannot clear the POS cart',Client().request('/pos/clear_cart.php',{},csrf=False)[0]==401)
    check('viewer cannot clear the POS cart',v.request('/pos/clear_cart.php',{})[0]==403)
    check('GET cannot clear the POS cart',a.request('/pos/clear_cart.php')[0]==405)
    check('cart clearing requires CSRF',a.request('/pos/clear_cart.php',{},csrf=False)[0]==403)
    check('owner can clear the cart using POST',a.request('/pos/clear_cart.php',{'csrf_token':a.csrf})[0]==200)
    check('viewer cannot mutate own customers API',v.request('/api/customers.php?action=create',{'name':'Forbidden'})[0]==403)
    check('viewer cannot mutate bookings HTML',v.request('/admin.php?view=bookings',{'action':'create'})[0]==403)
    check('viewer can read own customer API',v.request('/api/customers.php?action=list')[0]==200)
    check('direct views cannot bypass controller authority',v.request('/views/whatsapp.php')[0]==404)
    check('templates cannot run as direct endpoints',v.request('/templates/layout.php')[0]==404)
    check('owner settings persist',a.request('/api/settings',{'site_name':'Private business '+owners[0],'razorpay_key_secret':'Private-key-'+owners[0]},method='PUT')[0]==200)
    status,body=b.request('/api/settings')
    check('other business settings exclude private credentials',status==200 and owners[0] not in body)
    status,body=a.request('/api/settings')
    check('owner settings read back saved values',status==200 and json.loads(body)['site_name']=='Private business '+owners[0])
    check('missing settings return 404',a.request('/api/settings/999999999')[0]==404)
    check('owner can delete role',a.request('/api/roles/?action=delete',{'role_id':role})[0]==200)
    print(f'PASS {checks} role/settings HTTP checks')
finally:
    for owner in owners: fixture('cleanup',owner)
