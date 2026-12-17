"""Anonymous storefront integration checks. Requires tests/seo-fixtures.php in a disposable DB."""
import http.cookiejar, json, os, re, urllib.request, urllib.error, urllib.parse
base = os.environ['BOOKME_TEST_URL'].rstrip('/')
def client(): return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
shop = client()
def request(opener, path, data=None, token=''):
    headers = {'Content-Type':'application/json','X-CSRF-Token':token}
    req = urllib.request.Request(base+path,data=json.dumps(data).encode() if data else None,headers=headers)
    try: response=opener.open(req)
    except urllib.error.HTTPError as error: response=error
    text=response.read().decode()
    try: body=json.loads(text)
    except ValueError: body=text
    return response.status,body
status,html=request(shop,'/shop')
token=re.search(r'window.BOOKME_CSRF = \'([^\']+)\'',html)[1]
assert request(shop,'/api/shop.php',{'action':'add_to_cart','product_id':'seo-product'})[0]==403
assert request(shop,'/api/shop.php',{'action':'add_to_cart','product_id':'seo-product'},token)[1].get('added')
status,cart=request(shop,'/api/shop.php',{'action':'list_cart'},token)
assert status==200 and len(cart.get('items',[]))==1, cart
item=cart['items'][0]
other=client(); _,html=request(other,'/shop'); other_token=re.search(r'window.BOOKME_CSRF = \'([^\']+)\'',html)[1]
request(other,'/api/shop.php',{'action':'remove_from_cart','id':item['id']},other_token)
assert len(request(shop,'/api/shop.php',{'action':'list_cart'},token)[1]['items'])==1
request(shop,'/api/shop.php',{'action':'update_cart','id':item['id'],'quantity':2},token)
assert request(shop,'/api/shop.php',{'action':'list_cart'},token)[1]['subtotal']==250
status,order=request(shop,'/api/shop.php',{'action':'create_order','customer_name':'Disposable test customer','customer_email':'shop-test@example.test','tax_rate':-100,'shipping_cost':-1000,'shipping_address':{'address':'Disposable test street','city':'Test city'}},token)
assert status==200 and order.get('order_id') and order['total']==250, order
assert request(shop,'/api/shop.php',{'action':'list_cart'},token)[1]['item_count']==0
print('PASS anonymous cart, CSRF rejection, session ownership, quantity, server totals and transactional order')
if os.environ.get('BOOKME_TEST_EMAIL') and os.environ.get('BOOKME_TEST_PASSWORD'):
    admin=client(); _,html=request(admin,'/login.php')
    login_token=re.search(r'name="csrf_token" value="([^"]+)"',html)[1]
    login=urllib.parse.urlencode({'email':os.environ['BOOKME_TEST_EMAIL'],'password':os.environ['BOOKME_TEST_PASSWORD'],'csrf_token':login_token}).encode()
    html=admin.open(urllib.request.Request(base+'/login.php',data=login)).read().decode()
    admin_token=re.search(r'name="csrf-token" content="([^"]+)"',html)[1]
    status,created=request(admin,'/api/shop.php',{'action':'create_product','name':'Disposable catalog test','price':20,'seo_title':'Catalog test','seo_description':'Product metadata test'},admin_token)
    assert status==200 and created.get('id'), created
    status,updated=request(admin,'/api/shop.php',{'action':'update_product','id':created['id'],'price':25,'seo_title':'Updated catalog test'},admin_token)
    assert status==200 and updated.get('updated'),updated
    status,deleted=request(admin,'/api/shop.php',{'action':'delete_product','id':created['id']},admin_token)
    assert status==200,deleted
    print('PASS authenticated product creation, metadata update and deletion with string IDs')
