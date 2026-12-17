"""Legacy admin listing must paginate real owner records and reject invalid queries."""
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
owners = ['auth-test-'+secrets.token_hex(8) for _ in range(2)]
password = 'Admin-api-fixture-only-934821!'
checks = 0

def fixture(action, owner):
    subprocess.run([os.environ['BOOKME_PHP_BINARY'],str(Path(__file__).with_name('auth-fixtures.php')),action],input=json.dumps({'id':owner,'password':password,'role':'admin'}),text=True,capture_output=True,check=True)

class Client:
    def __init__(self):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ''
        self.ip = '198.18.'+str(secrets.randbelow(255))+'.'+str(1+secrets.randbelow(254))
    def request(self, path, data=None):
        headers = {'X-Forwarded-For':self.ip}
        if data is not None:
            headers['X-CSRF-Token'] = self.csrf
            if path.startswith('/api/auth.php'):
                data = urllib.parse.urlencode(data).encode()
            else:
                headers['Content-Type'] = 'application/json'
                data = json.dumps(data).encode()
        try: response = self.opener.open(urllib.request.Request(base+path,data,headers),timeout=20)
        except urllib.error.HTTPError as exc: response = exc
        body = response.read().decode()
        match = re.search(r'(?:name="csrf_token" value|name="csrf-token" content)="([^"]+)"',body)
        if match: self.csrf = match[1]
        return response.code, body
    def login(self, owner):
        self.request('/login.php')
        assert self.request('/api/auth.php?action=login',{'email':owner+'@example.test','password':password})[0] == 200
        self.request('/admin.php')

def check(name, ok, details=None):
    global checks
    assert ok, (name, details) if details else name
    checks += 1
    print('PASS '+name)

try:
    for owner in owners: fixture('setup',owner)
    a,b = Client(),Client()
    a.login(owners[0]); b.login(owners[1])
    for client, count in [(a,5),(b,1)]:
        for index in range(count):
            assert client.request('/api/admin.php',{'resource':'services','name':'Pagination '+str(index),'duration':30,'price':25})[0] == 200
    endpoint = '/api/admin.php?resource=services'
    status, body = a.request(endpoint+'&page=1&per_page=2')
    check('service listing returns real JSON instead of a missing-helper error',status == 200,(status,body[:500]))
    first = json.loads(body)
    check('first page contains only this business and accurate totals',len(first['data']) == 2 and all(row['admin_id'] == owners[0] for row in first['data']) and first['pagination'] == {'page':1,'per_page':2,'total':5,'total_pages':3})
    second = json.loads(a.request(endpoint+'&page=2&per_page=2')[1])
    check('adjacent pages do not repeat records',len(second['data']) == 2 and not ({row['id'] for row in first['data']} & {row['id'] for row in second['data']}))
    check('last page contains the remainder',len(json.loads(a.request(endpoint+'&page=3&per_page=2')[1])['data']) == 1)
    beyond = json.loads(a.request(endpoint+'&page=99&per_page=2')[1])
    check('beyond-last page is empty with correct totals',beyond['data'] == [] and beyond['pagination']['total'] == 5)
    own_b = json.loads(b.request(endpoint)[1])
    check('other business sees only its own service',len(own_b['data']) == 1 and own_b['pagination']['total'] == 1 and own_b['data'][0]['admin_id'] == owners[1])
    for query in ['per_page=0','per_page=abc','page=-1','page%5B%5D=1']:
        check('invalid pagination rejected '+query,a.request(endpoint+'&'+query)[0] == 422)
    check('page size is capped at fifty',json.loads(a.request(endpoint+'&per_page=500')[1])['pagination']['per_page'] == 50)
    check('unknown dashboard period is a validation error',a.request('/api/admin.php?resource=dashboard&period=unknown')[0] == 422)
    status, body = a.request('/api/admin.php?resource=dashboard&period=week')
    check('valid dashboard remains functional',status == 200,(status,body[:500]))
    check('new business dashboard excludes other owners conversations',json.loads(body)['chats'] == 0)
    title = 'Legacy page '+secrets.token_hex(5)
    pages = []
    for client in [a,b,a]:
        status, body = client.request('/api/admin.php',{'resource':'pages','title':title,'content':'[]'})
        check('legacy page creation persists a draft',status == 200,(status,body[:500]))
        pages.append(json.loads(body))
    check('businesses and repeated titles receive distinct public slugs',len({page['slug'] for page in pages}) == 3)
    status, body = a.request('/api/admin.php?resource=pages')
    saved_pages = json.loads(body)
    check('saved page listing is owner-scoped',status == 200 and len(saved_pages['data']) == 2 and pages[1]['id'] not in {page['id'] for page in saved_pages['data']})
    for payload in [{'title':''},{'title':'Bad JSON','content':'not-json'},{'title':'Empty publication','is_published':True,'content':[]}]:
        check('invalid page is rejected before persistence',a.request('/api/admin.php',{'resource':'pages',**payload})[0] == 422)
    status, body = a.request('/api/admin.php',{'resource':'pages','title':title+' published','is_published':True,'content':[{'type':'text','content':{'text':'Real legacy page content'}}]})
    check('page creation accepts and stores structured content',status == 200,(status,body[:500]))
    published_page = json.loads(body)
    status, body = Client().request('/page/'+published_page['slug'])
    check('published page displays the saved content publicly',status == 200 and 'Real legacy page content' in body)
    print(f'PASS {checks} admin pagination and query validation checks')
finally:
    for owner in owners: fixture('cleanup',owner)
