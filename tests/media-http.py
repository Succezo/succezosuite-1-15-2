"""Real multipart uploads, private downloads and owner deletion in isolated storage."""
import base64
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import struct
import zlib
import urllib.error
import urllib.parse
import urllib.request

base=os.environ['BOOKME_TEST_URL'].rstrip('/')
assert urllib.parse.urlparse(base).hostname in ('127.0.0.1','localhost','::1')
assert os.environ.get('BOOKME_TEST_MEDIA_DIR')==os.environ.get('MEDIA_STORAGE_PATH') and os.environ['MEDIA_STORAGE_PATH']
owners=['auth-test-'+secrets.token_hex(8) for _ in range(2)]
password='Media-test-only-943821!'
checks=0
created=[]

def fixture(action,owner):
    subprocess.run([os.environ['BOOKME_PHP_BINARY'],str(Path(__file__).with_name('auth-fixtures.php')),action],input=json.dumps({'id':owner,'password':password,'role':'admin'}),text=True,capture_output=True,check=True)

class Client:
    def __init__(self):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf=''
        self.ip='198.18.'+str(secrets.randbelow(255))+'.'+str(1+secrets.randbelow(254))
    def request(self,path,data=None,headers=None,method=None,csrf=True):
        headers={'X-Forwarded-For':self.ip,**(headers or {})}
        if self.csrf and csrf: headers['X-CSRF-Token']=self.csrf
        if isinstance(data,dict): data=urllib.parse.urlencode(data).encode()
        try: response=self.opener.open(urllib.request.Request(base+path,data,headers,method=method),timeout=20)
        except urllib.error.HTTPError as e: response=e
        body=response.read()
        match=re.search(rb'(?:name="csrf_token" value|name="csrf-token" content)="([^"]+)"',body)
        if match: self.csrf=match[1].decode()
        return response.code,body,response.headers
    def login(self,owner):
        self.request('/login.php')
        assert self.request('/api/auth.php?action=login',{'email':owner+'@example.test','password':password})[0]==200
        self.request('/admin.php')
    def upload(self,name,mime,content):
        boundary='bookme-'+secrets.token_hex(16)
        body=(f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="{name}"\r\nContent-Type: {mime}\r\n\r\n').encode()+content+f'\r\n--{boundary}--\r\n'.encode()
        return self.request('/api/media.php',body,{'Content-Type':'multipart/form-data; boundary='+boundary})

def check(name,ok):
    global checks
    assert ok,name
    checks+=1
    print('PASS '+name)

try:
    for owner in owners: fixture('setup',owner)
    a,b=Client(),Client(); a.login(owners[0]); b.login(owners[1]); anon=Client()
    check('owner can open an actual media listing',a.request('/api/media.php')[0]==200)
    check('anonymous upload is rejected',anon.upload('test.png','image/png',b'bad')[0]==401)
    check('PHP renamed as image is rejected',a.upload('attack.jpg','image/jpeg',b'<?php echo "executed"; ?>')[0]==422)
    check('SVG script payload is rejected',a.upload('attack.svg','image/svg+xml',b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')[0]==422)
    check('SVG external resource is rejected',a.upload('external.svg','image/svg+xml',b'<svg xmlns="http://www.w3.org/2000/svg"><use href="https://example.test/file.svg#x"/></svg>')[0]==422)
    check('SVG document entities are rejected',a.upload('entity.svg','image/svg+xml',b'<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///not-read">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>')[0]==422)
    def chunk(kind,content): return struct.pack('!I',len(content))+kind+content+struct.pack('!I',zlib.crc32(kind+content)&0xffffffff)
    png=b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('!IIBBBBB',1,1,8,6,0,0,0))+chunk(b'IDAT',zlib.compress(b'\x00\xff\x00\x00\xff'))+chunk(b'IEND',b'')
    svg=b'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><rect width="20" height="20" fill="#123456"/></svg>'
    for name,mime,content,public in [
        ('pixel.png','image/png',png,True),
        ('safe.svg','image/svg+xml',svg,True),
        ('private.pdf','application/pdf',b'%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF',False),
    ]:
        status,body,headers=a.upload(name,mime,content)
        check('valid '+name+' upload persists',status==201)
        row=json.loads(body); created.append(row['id'])
        status,body,headers=a.request(row['url'])
        check('owner can retrieve '+name,status==200 and body and headers.get_content_type()==mime)
        status,body,headers=anon.request(row['url'])
        check('public/private access for '+name,status==(200 if public else 401))
        if not public:
            check('other business cannot retrieve private document',b.request(row['url'])[0]==404)
            check('private data path is inaccessible',anon.request('/data/media/'+row['id']+'.pdf')[0]==404)
        check('other business cannot delete '+name,b.request('/api/media.php?id='+row['id'],method='DELETE')[0]==404)
        check('deletion without CSRF is rejected',a.request('/api/media.php?id='+row['id'],method='DELETE',csrf=False)[0]==403)
        status,body,_=a.request('/api/media.php?id='+row['id'],method='DELETE')
        check('owner deletion succeeds',status==200 and not json.loads(body)['cleanup_pending'])
        check('deleted file cannot be retrieved',a.request(row['url'])[0]==404)
    owner_directory=Path(os.environ['MEDIA_STORAGE_PATH'])/__import__('hashlib').sha256(owners[0].encode()).hexdigest()
    check('deleted fixture files are removed from private storage',not owner_directory.exists() or not any(owner_directory.iterdir()))
    print(f'PASS {checks} media upload/access/deletion checks')
finally:
    for media_id in created:
        try: a.request('/api/media.php?id='+media_id,method='DELETE')
        except Exception: pass
    for owner in owners:
        subprocess.run([os.environ['BOOKME_PHP_BINARY'],str(Path(__file__).with_name('media-cleanup.php'))],input=json.dumps({'id':owner}),text=True,capture_output=True,check=True)
        fixture('cleanup',owner)
