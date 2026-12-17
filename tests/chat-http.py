"""Visitor and operator chat isolation, using separate browser cookie jars."""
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
password='Chat-test-only-941832!'
checks=0

def fixture(script,action,owner,**extra):
    subprocess.run([os.environ['BOOKME_PHP_BINARY'],str(Path(__file__).with_name(script)),action],input=json.dumps({'id':owner,'password':password,**extra}),text=True,capture_output=True,check=True)

class Client:
    def __init__(self):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf=''
        self.ip='198.18.'+str(secrets.randbelow(255))+'.'+str(1+secrets.randbelow(254))
    def request(self,path,data=None,csrf=True):
        headers={'X-Forwarded-For':self.ip}
        if self.csrf and csrf: headers['X-CSRF-Token']=self.csrf
        if data is not None: data=urllib.parse.urlencode(data).encode()
        try: response=self.opener.open(urllib.request.Request(base+path,data,headers),timeout=20)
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
    checks+=1
    print('PASS '+name)

try:
    for owner in owners:
        fixture('auth-fixtures.php','setup',owner,role='admin')
        fixture('chat-fixtures.php','setup',owner)
    a,b=owners
    first,second,operator,other=[Client() for _ in range(4)]
    check('unguessed authority required for existing chat history',first.request('/api/chat/'+a+'-chat')[0]==404)
    first.request('/public/chat.php?page='+a+'-page')
    check('visitor cannot send without CSRF',first.request('/api/chat.php',{'page_id':a+'-page','message':'No CSRF'},csrf=False)[0]==403)
    status,body=first.request('/api/chat.php',{'page_id':a+'-page','message':'First private message','visitor_name':'First visitor'})
    check('visitor can start a persisted conversation',status==200 and bool(json.loads(body).get('session_id')))
    first_id=json.loads(body)['session_id']
    second.request('/public/chat.php?page='+a+'-page')
    status,body=second.request('/api/chat.php',{'page_id':a+'-page','message':'Second private message'})
    second_id=json.loads(body)['session_id']
    check('visitors receive separate conversations',status==200 and first_id!=second_id)
    check('second visitor cannot read first conversation',second.request('/api/chat/'+first_id)[0]==404)
    status,body=first.request('/api/chat/'+first_id)
    check('first visitor reads only own messages',status==200 and 'First private message' in body and 'Second private message' not in body and 'secret old conversation' not in body)
    status,body=first.request('/public/chat.php?page='+a+'-page')
    check('public chat HTML isolates history',status==200 and 'First private message' in body and 'Second private message' not in body and 'secret old conversation' not in body)
    operator.login(a); other.login(b)
    check('foreign operator cannot read conversation',other.request('/api/chat/'+first_id)[0]==404)
    check('foreign operator cannot reply',other.request('/api/chat/reply/'+first_id,{'message':'Forbidden','page_id':a+'-page'})[0]==404)
    check('owner operator can read conversation',operator.request('/api/chat/'+first_id)[0]==200)
    check('owner operator can reply',operator.request('/api/chat/reply/'+first_id,{'message':'Owner response','page_id':a+'-page'})[0]==200)
    check('visitor sees actual owner response','Owner response' in first.request('/api/chat/'+first_id)[1])
    check('other visitor cannot see owner response','Owner response' not in second.request('/api/chat/'+second_id)[1])
    status,body=operator.request('/admin.php?view=chat_wizard&session='+first_id)
    check('operator UI shows real conversation',status==200 and 'First private message' in body and 'Owner response' in body)
    check('unknown page cannot accept messages',first.request('/api/chat.php',{'page_id':'does-not-exist','message':'Invalid page'})[0]==404)
    check('empty message rejected',first.request('/api/chat.php',{'page_id':a+'-page','message':''})[0]==422)
    print(f'PASS {checks} visitor/operator chat checks')
finally:
    for owner in owners:
        fixture('chat-fixtures.php','cleanup',owner)
        fixture('auth-fixtures.php','cleanup',owner)
