"""HTTP smoke checks against a disposable, installed BookMe instance.

BOOKME_TEST_URL, BOOKME_TEST_EMAIL and BOOKME_TEST_PASSWORD are required.
This script creates a test service and booking; never target a live database.
"""
import http.cookiejar
import json
import os
import re
import urllib.error
import urllib.parse
import urllib.request
import uuid
from datetime import date, timedelta

base = os.environ['BOOKME_TEST_URL'].rstrip('/')
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
failures = []
checks = 0
token = ''


def request(path, data=None, method=None, csrf=True):
    headers = {}
    if isinstance(data, dict):
        headers['Content-Type'] = 'application/json'
        data = json.dumps(data).encode()
    if csrf and token:
        headers['X-CSRF-Token'] = token
    req = urllib.request.Request(base + path, data=data, headers=headers, method=method)
    try:
        response = opener.open(req, timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    body = response.read().decode('utf-8', 'replace')
    return response.code, body


def check(name, condition, detail=''):
    global checks
    checks += 1
    print(('PASS ' if condition else 'FAIL ') + name + (': ' + detail[:500] if not condition else ''))
    if not condition:
        failures.append(name)


status, body = request('/login.php')
match = re.search(r'name="csrf_token" value="([^"]+)"', body)
check('login form', status == 200 and bool(match), body)
token = match[1]
payload = urllib.parse.urlencode({'email': os.environ['BOOKME_TEST_EMAIL'], 'password': os.environ['BOOKME_TEST_PASSWORD'], 'csrf_token': token}).encode()
status, body = request('/login.php', payload)
check('login and dashboard', status == 200 and 'Recent Bookings' in body and 'Fatal error' not in body, body)
match = re.search(r'name="csrf-token" content="([^"]+)"', body)
if match:
    token = match[1]

views = 'dashboard bookings pos inventory customers billing labels reports industry_templates landing_builder form_builder chat_wizard whatsapp meetings payments shipments google microsoft roles settings team finance marketing integrations resources tools shop'.split()
for path in ['/', '/api/', '/helper.php', '/pos/index.php', '/booking/', '/public/form.php', '/public/chat.php'] + ['/admin.php?view=' + view for view in views]:
    status, body = request(path)
    errors = re.findall(r'(?:Fatal error|Warning|Deprecated|Parse error).*?(?=<br|\n)', body, re.S)
    check('GET ' + path, status == 200 and not errors, ' '.join(errors) or str(status))

status, body = request('/api/services', {'name': 'Smoke test consultation', 'duration': 30, 'price': 100})
check('service creation', status == 200 and '"id"' in body, body)
service = json.loads(body).get('id')
walkin_name = 'Walk-in ' + uuid.uuid4().hex[:8]
walkin_day = (date.today() + timedelta(days=5)).isoformat()
status, body = request('/admin.php?view=bookings', urllib.parse.urlencode({'action':'create','customer_name':walkin_name,'date':walkin_day,'time':'10:00','duration':'30','status':'confirmed','csrf_token':token}).encode())
check('admin walk-in creation', status == 200 and walkin_name in body and not re.search('Fatal error|Warning|Deprecated', body), body)
status, body = request('/api/v2/api.php', {'endpoint':'bookings','action':'list'})
walkin = next((item for item in json.loads(body).get('bookings', []) if item.get('customer_name') == walkin_name), None)
check('admin booking owner and time saved', bool(walkin) and walkin['time_slot'].startswith('10:00'), body)
if walkin:
    status, body = request('/admin.php?view=bookings', urllib.parse.urlencode({'action':'delete','id':walkin['id'],'csrf_token':token}).encode())
    check('admin booking deletion with string ID', status == 200 and 'Booking deleted' in body, body)
service_name = 'UI service ' + uuid.uuid4().hex[:8]
status, body = request('/admin.php?view=bookings', urllib.parse.urlencode({'action':'create_service','name':service_name,'duration':'30','price':'100','color':'#3b82f6','csrf_token':token}).encode())
check('admin service form', status == 200 and 'Service created' in body and not re.search('Fatal error|Warning|Deprecated', body), body)
status, body = request('/api/services')
check('admin service visible in API', status == 200 and any(item['name'] == service_name for item in json.loads(body).get('data', [])), body)
day = (date.today() + timedelta(days=2)).isoformat()
availability = {'endpoint': 'availability', 'action': 'get_slots', 'service_id': service, 'date': day}
status, body = request('/api/v2/api.php', availability)
check('availability', status == 200 and bool(json.loads(body).get('slots')), body)
slots = json.loads(body).get('slots', [])
if slots:
    booking = {'endpoint': 'bookings', 'action': 'create', 'service_id': service, 'date': day, 'time_slot': slots[0]['time'], 'visitor_name': 'Smoke visitor', 'visitor_email': 'visitor@example.test'}
    status, body = request('/api/v2/api.php', booking, csrf=False)
    check('booking CSRF rejection', status == 403, body)
    status, body = request('/api/v2/api.php', booking)
    check('public booking creation', status == 201 and json.loads(body).get('success'), body)
    result = json.loads(body)
    if result.get('manage_token'):
        status, body = request('/manage/' + result['manage_token'])
        check('booking management link', status == 200 and 'Smoke visitor' in body and 'Fatal error' not in body, body)
    status, body = request('/api/v2/api.php', booking)
    check('duplicate booking rejection', status == 409, body)
    status, body = request('/api/v2/api.php', availability)
    remaining = [slot['time'] for slot in json.loads(body).get('slots', [])]
    check('overlapping slots excluded', slots[0]['time'] not in remaining and slots[1]['time'] not in remaining, body)

status, body = request('/api/v2/api.php', {'endpoint':'leads', 'action':'create', 'name':'Smoke visitor', 'email':'visitor@example.test', 'message':'Test inquiry'})
check('contact form submission', status == 201 and json.loads(body).get('success'), body)
status, body = request('/api/forms.php', {'action':'create','name':'Smoke contact form','fields':[{'name':'email','label':'Email','type':'email','required':True}]})
check('form builder persistence', status == 201 and json.loads(body).get('success'), body)
form_id = json.loads(body).get('id')
if form_id:
    status, body = request('/form.php?form=' + form_id)
    check('public form rendering', status == 200 and 'name="email"' in body and 'Smoke contact form' in body, body)
    status, body = request('/api/forms.php', {'form_id':form_id,'data':{'email':'visitor@example.test'}})
    check('form submission storage', status == 201 and json.loads(body).get('success'), body)
    status, body = request('/api/forms.php', {'form_id':form_id,'data':{}})
    check('required form field validation', status == 400, body)
slug = 'smoke-' + uuid.uuid4().hex[:10]
blocks = [{'type':'hero', 'content':{'heading':'Smoke published page', 'subtitle':'Publication test'}}]
status, body = request('/api/v2/api.php', {'endpoint':'pages','action':'create_landing','title':'Smoke page ' + slug,'slug':slug,'blocks':json.dumps(blocks),'theme':json.dumps({'bg_color':'#ffffff'})})
check('landing page creation', status == 200 and json.loads(body).get('success'), body)
page_id = json.loads(body).get('id')
if page_id:
    status, body = request('/api/v2/api.php', {'endpoint':'pages','action':'update_landing','id':page_id,'blocks':json.dumps(blocks)})
    check('landing page update', status == 200 and json.loads(body).get('success'), body)
    status, body = request('/api/v2/api.php', {'endpoint':'pages','action':'get','id':page_id})
    check('landing page JSON preserved', status == 200 and json.loads(json.loads(body)['page']['blocks']) == blocks, body)
    status, body = request('/api/v2/api.php', {'endpoint':'pages','action':'publish','id':page_id})
    check('landing page publication', status == 200 and json.loads(body).get('success'), body)
    status, body = request('/p/' + slug)
    check('published page route', status == 200 and 'Smoke published page' in body and not re.search('Fatal error|Warning|Deprecated', body), body)
    status, body = request('/api/v2/api.php', {'endpoint':'pages','action':'list'})
    check('landing page listing', status == 200 and any(page['id'] == page_id for page in json.loads(body).get('pages', [])), body)
for path in ['/.env', '/database/schema_current.sql', '/config/env.php', '/scripts/install.php']:
    status, body = request(path)
    check('private file blocked ' + path, status in (403, 404), str(status))
print(f'{checks} checks; {len(failures)} failure(s)')
raise SystemExit(bool(failures))
