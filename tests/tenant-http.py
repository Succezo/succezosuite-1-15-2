"""Cross-account API/HTML checks, plus intended public invoice capabilities."""
import http.cookiejar
import json
import os
import re
import secrets
import subprocess
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

base=os.environ['BOOKME_TEST_URL'].rstrip('/')
assert urllib.parse.urlparse(base).hostname in ('127.0.0.1','localhost','::1')
password='Tenant-test-password-578219!'
owners=['auth-test-'+secrets.token_hex(8) for _ in range(2)]
tokens=[secrets.token_hex(32) for _ in owners]
checks=0

def fixture(script,action,owner,**values):
    result=subprocess.run([os.environ.get('BOOKME_PHP_BINARY','php'),str(Path(__file__).with_name(script)),action],input=json.dumps({'id':owner,'password':password,**values}),text=True,check=True,capture_output=True)
    return result.stdout

class Client:
    def __init__(self):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf=''
        self.test_ip='198.18.'+str(secrets.randbelow(255))+'.'+str(1+secrets.randbelow(254))
    def request(self,path,data=None,extra_headers=None):
        headers={'X-CSRF-Token':self.csrf} if self.csrf else {}
        headers['X-Forwarded-For']=self.test_ip
        headers.update(extra_headers or {})
        if data is not None: data=urllib.parse.urlencode(data).encode()
        try: response=self.opener.open(urllib.request.Request(base+path,data,headers),timeout=20)
        except urllib.error.HTTPError as exc: response=exc
        body=response.read().decode()
        match=re.search(r'(?:name="csrf_token" value|name="csrf-token" content)="([^"]+)"',body)
        if match: self.csrf=match[1]
        return response.code,body
    def login(self,owner):
        self.request('/login.php')
        status,body=self.request('/login.php',{'email':owner+'@example.test','password':password,'csrf_token':self.csrf})
        assert status==200 and 'Recent Bookings' in body,(status,body[:200])

def check(name,condition):
    global checks
    assert condition,name
    checks+=1
    print('PASS '+name)

try:
    for owner,token in zip(owners,tokens):
        fixture('auth-fixtures.php','setup',owner,role='admin')
        fixture('tenant-fixtures.php','setup',owner,token=token)
    a,b=owners
    client=Client(); client.login(b)
    for endpoint,collection,marker in [('forms','submissions','submission'),('notifications','notifications','notification')]:
        status,body=client.request('/api/v2/api.php',{'endpoint':endpoint,'action':'list'})
        rows=json.loads(body).get(collection,[])
        check('legacy '+endpoint+' listing is scoped',status==200 and b+'-'+marker in str(rows) and a+'-'+marker not in str(rows))
    check('payment creation GET is rejected',client.request('/api/payments/?action=create_order')[0]==405)
    check('UPI link GET is rejected',client.request('/api/payments/?action=upi_link')[0]==405)
    for path,marker in (
        ('/api/billing.php?action=invoices',a+'-invoice'),
        ('/api/inventory.php?action=items',a+'-product'),
        ('/api/customers.php?action=list',a+'-customer'),
        ('/admin.php?view=billing',a+' private customer'),
        ('/admin.php?view=inventory',a+' private product'),
        ('/admin.php?view=customers',a+' private customer'),
    ):
        status,body=client.request(path)
        check('other owner excluded from '+path,status==200 and marker not in body)
    for path,data in (
        ('/api/billing.php?action=invoice&id='+a+'-invoice',None),
        ('/api/billing.php?action=invoice_update',{'id':a+'-invoice','notes':'forbidden'}),
        ('/api/billing.php?action=payment',{'invoice_id':a+'-invoice','amount':10,'method':'cash'}),
        ('/api/inventory.php?action=item_update',{'id':a+'-product','name':'forbidden'}),
        ('/api/inventory.php?action=item_delete',{'id':a+'-product'}),
        ('/api/inventory.php?action=stock_adjust',{'item_id':a+'-product','quantity':-1,'type':'sale'}),
        ('/api/shipments/?action=create',{'invoice_id':a+'-invoice','courier':'delhivery'}),
    ):
        status,body=client.request(path,data)
        check('cross-account operation rejected '+path,status==404)
    status,body=client.request('/api/pos.php?action=barcode_scan&barcode='+a+'-barcode')
    check('cross-account barcode hidden',status==200 and not json.loads(body).get('item'))
    snapshot=json.loads(fixture('tenant-fixtures.php','snapshot',a))
    check('rejected requests leave stock and payment unchanged',snapshot['product']['stock_quantity']==5 and float(snapshot['paid_amount'])==0)
    anon=Client()
    for suffix in ('','&token='+tokens[1]):
        status,body=anon.request('/billing/view.php?id='+a+'-invoice'+suffix)
        check('invoice rejects missing or wrong capability '+suffix[:10],status==404 and a+' private customer' not in body)
    status,body=anon.request('/billing/view.php?id='+a+'-invoice&token='+tokens[0])
    check('customer capability displays intended invoice',status==200 and a+' private customer' in body)
    status,body=anon.request('/payment/success/?invoice_id='+a+'-invoice&gateway=razorpay')
    check('payment return cannot expose arbitrary invoice',status==404)
    status,body=anon.request('/payment/success/?invoice_id='+a+'-invoice&gateway=razorpay&token='+tokens[0])
    check('unpaid invoice return remains pending',status==200 and 'Payment Successful!' not in body and 'Payment Processing' in body)
    snapshot=json.loads(fixture('tenant-fixtures.php','snapshot',a))
    check('browser return does not settle invoice',float(snapshot['paid_amount'])==0)
    status,body=client.request('/api/payments/?action=verify&gateway=razorpay&txn_id='+a+'-attempt')
    check('GET cannot mark a transaction verified',status==405)
    status,body=client.request('/api/payments/?action=verify',{'gateway':'razorpay','txn_id':a+'-attempt','payment_id':'pay_forged'})
    check('payment verification rejects unowned attempt',status==404)
    status,body=client.request('/api/payments/?action=verify',{'gateway':'razorpay','txn_id':b+'-attempt','payment_id':'pay_forged'})
    check('unconfigured provider cannot verify caller assertion',status==409)
    snapshot=json.loads(fixture('tenant-fixtures.php','snapshot',b))
    check('forged payment leaves transaction pending',snapshot['transaction_status']=='pending' and float(snapshot['paid_amount'])==0)
    status,body=client.request('/api/inventory.php?action=item_update',{'id':b+'-product','name':b+' own edit'})
    check('owner can update own product',status==200 and json.loads(body).get('success'))
    status,body=client.request('/api/inventory.php?action=stock_adjust',{'item_id':b+'-product','quantity':-1,'type':'sale'})
    check('owner can adjust stock',status==200 and json.loads(body).get('success'))
    status,body=client.request('/api/billing.php?action=payment',{'invoice_id':b+'-invoice','amount':20,'method':'cash','idempotency_key':b+'-manual-payment'})
    check('owner can record payment',status==200 and json.loads(body).get('success'))
    snapshot=json.loads(fixture('tenant-fixtures.php','snapshot',b))
    check('authorized changes actually persisted',snapshot['product']['stock_quantity']==4 and float(snapshot['paid_amount'])==20)
    payment_path='/api/billing.php?action=payment'
    payment={'invoice_id':b+'-invoice','amount':20,'method':'cash','idempotency_key':b+'-manual-payment'}
    check('GET cannot record a manual payment',client.request(payment_path)[0]==405)
    check('exact payment replay acknowledges existing payment',client.request(payment_path,payment)[0]==200)
    check('changed payment payload conflicts with saved key',client.request(payment_path,{**payment,'amount':21})[0]==409)
    check('payment without stable retry key rejected',client.request(payment_path,{'invoice_id':b+'-invoice','amount':20})[0]==422)
    saved_csrf=client.csrf; client.csrf=''
    check('manual payment requires CSRF proof',client.request(payment_path,payment)[0]==403)
    client.csrf=saved_csrf
    final_payment={'invoice_id':b+'-invoice','amount':80,'method':'cash'}
    headers={'Idempotency-Key':b+'-final-payment'}
    check('header retry key records final payment',client.request(payment_path,final_payment,headers)[0]==200)
    check('header retry key acknowledges fully paid invoice replay',client.request(payment_path,final_payment,headers)[0]==200)
    snapshot=json.loads(fixture('tenant-fixtures.php','snapshot',b))
    check('all retries and rejected requests leave exact invoice total',float(snapshot['paid_amount'])==100)
    for view in ('billing','reports'):
        status,body=client.request('/admin.php?view='+view)
        check(view+' renders separate currency totals',status==200 and 'Billing totals by currency' in body and 'Net collected this month' in body)
    status,body=anon.request('/billing/view.php?id='+b+'-invoice&token='+tokens[1])
    check('public invoice styles use local assets',status==200 and '/css/app.css' in body and 'cdn.tailwindcss.com' not in body)
finally:
    for owner in owners:
        fixture('tenant-fixtures.php','cleanup',owner)
        fixture('auth-fixtures.php','cleanup',owner)
print(f'PASS {checks} cross-account and public capability HTTP checks')
