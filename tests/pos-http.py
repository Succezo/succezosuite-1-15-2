"""A real till cart retains rejected sales and settles server-calculated totals once."""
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
assert urllib.parse.urlparse(base).hostname in ('127.0.0.1', 'localhost', '::1')
owner = 'auth-test-' + secrets.token_hex(8)
password = 'POS-fixture-only-349281!'
php = os.environ['BOOKME_PHP_BINARY']
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
csrf = ''
ip = '198.18.' + str(secrets.randbelow(255)) + '.' + str(1+secrets.randbelow(254))
checks = 0

def request(path, data=None):
    global csrf
    headers = {'X-Forwarded-For': ip}
    if data is not None:
        data = urllib.parse.urlencode({'csrf_token': csrf, **data}).encode()
    try: response = opener.open(urllib.request.Request(base+path, data, headers), timeout=20)
    except urllib.error.HTTPError as exc: response = exc
    body = response.read().decode()
    match = re.search(r'(?:name="csrf_token" value|name="csrf-token" content)="([^"]+)"', body)
    if match: csrf = match[1]
    return response.code, body

def fixture(action):
    result = subprocess.run([php,str(Path(__file__).with_name('pos-http-fixtures.php')),action,owner], check=True, capture_output=True, text=True)
    return json.loads(result.stdout) if action == 'snapshot' else None

def auth_fixture(action):
    subprocess.run([php,str(Path(__file__).with_name('auth-fixtures.php')),action], input=json.dumps({'id':owner,'password':password,'role':'admin'}), check=True, capture_output=True, text=True)

def check(name, condition):
    global checks
    assert condition, name
    checks += 1
    print('PASS ' + name)

try:
    auth_fixture('setup'); fixture('setup')
    request('/login.php')
    check('till operator can sign in', request('/api/auth.php?action=login', {'email':owner+'@example.test','password':password})[0] == 200)
    request('/pos/index.php')
    status, body = request('/pos/index.php', {'action':'add_to_cart','product_id':owner+'-product','quantity':10})
    check('excess quantity displays a stock error', status == 422 and 'Insufficient stock' in body and 'Cart (0)' in body)
    status, body = request('/pos/index.php', {'action':'add_to_cart','product_id':owner+'-product','quantity':-1})
    check('negative quantity is rejected', status == 422 and 'Cart (0)' in body)
    for _ in range(2):
        status, body = request('/pos/index.php', {'action':'add_to_cart','product_id':owner+'-product','quantity':1})
    check('repeated additions merge into one cart line', status == 200 and 'Cart (1)' in body and 'x 2' in body)
    check('cart changes do not deduct stock', fixture('snapshot')['stock'] == 5)
    status, body = request('/pos/index.php', {'action':'checkout','payment_method':'cash','total_amount':1})
    snapshot = fixture('snapshot')
    check('checkout displays the persisted invoice', status == 200 and 'Invoice' in body)
    check('checkout uses actual product prices and tax', len(snapshot['invoices']) == 1 and float(snapshot['invoices'][0]['total_amount']) == 55 and float(snapshot['invoices'][0]['paid_amount']) == 55)
    check('checkout deducts the sold quantity', snapshot['stock'] == 3)
    status, body = request('/pos/index.php', {'action':'checkout','payment_method':'cash'})
    check('repeated checkout gives a useful error', status == 422 and 'Cart is empty' in body)
    check('repeated checkout cannot create a duplicate invoice', len(fixture('snapshot')['invoices']) == 1)
    request('/pos/index.php', {'action':'add_to_cart','product_id':owner+'-product','quantity':1})
    fixture('stock')
    status, body = request('/pos/index.php', {'action':'checkout','payment_method':'cash'})
    check('stock changed after adding to cart is rejected without losing the cart', status == 422 and 'Insufficient stock' in body and 'Cart (1)' in body)
    check('failed checkout leaves invoices unchanged', len(fixture('snapshot')['invoices']) == 1)
    print(f'PASS {checks} real POS cart and checkout checks')
finally:
    fixture('cleanup'); auth_fixture('cleanup')
