"""Real HTTP regression checks, using only a disposable local test database."""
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

base = os.environ['BOOKME_TEST_URL'].rstrip('/')
assert urllib.parse.urlparse(base).hostname in ('127.0.0.1', 'localhost', '::1')
fixture_id = 'auth-test-' + secrets.token_hex(8)
password = 'Auth-test-Strong-934821!'
failures = []
checks = 0


def fixture(action, **values):
    subprocess.run([os.environ.get('BOOKME_PHP_BINARY', 'php'), str(Path(__file__).with_name('auth-fixtures.php')), action],
                   input=json.dumps({'id': fixture_id, 'password': password, **values}), text=True, check=True, capture_output=True)


class Client:
    def __init__(self):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ''
        self.test_ip = '198.18.' + str(secrets.randbelow(255)) + '.' + str(1 + secrets.randbelow(254))

    def request(self, path, data=None, csrf=True):
        if data is not None:
            data = urllib.parse.urlencode(data).encode()
        headers = {'X-CSRF-Token': self.csrf} if csrf and self.csrf else {}
        headers['X-Forwarded-For'] = self.test_ip
        try:
            response = self.opener.open(urllib.request.Request(base + path, data, headers), timeout=20)
        except urllib.error.HTTPError as exc:
            response = exc
        text = response.read().decode()
        match = re.search(r'(?:name="csrf_token" value|name="csrf-token" content)="([^"]+)"', text)
        if match:
            self.csrf = match[1]
        return response.code, text

    def login(self, route='/api/auth.php?action=login', csrf=True):
        self.request('/login.php')
        result = self.request(route, {'email': fixture_id + '@example.test', 'password': password, 'csrf_token': self.csrf if csrf else ''}, csrf)
        return result


def check(name, passed, detail=''):
    global checks
    checks += 1
    print(('PASS ' if passed else 'FAIL ') + name + (': ' + detail[:160] if not passed else ''))
    if not passed:
        failures.append(name)


fixture('setup')
try:
    c = Client()
    status, body = c.login(csrf=False)
    check('API login rejects missing CSRF', status == 403, str(status))
    fixture('lock')
    for route in ('/login.php', '/api/auth.php?action=login', '/auth/auth.php'):
        c = Client()
        status, body = c.login(route)
        status_api, body_api = c.request('/api/customers.php?action=list')
        check('locked account cannot authenticate at ' + route, status_api == 401, str(status_api))
    fixture('unlock')
    c = Client()
    status, body = c.login()
    check('valid API login succeeds', status == 200 and '"success":true' in body.replace(' ', ''), body)
    status, body = c.request('/api/customers.php?action=list')
    check('authenticated API read works', status == 200, body)
    c.request('/admin.php')  # Read the rotated CSRF token.
    status, body = c.request('/api/team')
    check('viewer cannot list platform accounts', status == 403, str(status))
    status, body = c.request('/api/team', {'name': 'Unauthorized', 'email': fixture_id + '-other@example.test', 'password': password, 'role': 'super_admin'})
    check('viewer cannot provision privileged account', status == 403, str(status))
    token = secrets.token_hex(32)
    fixture('reset_token', token=token)
    reset_client = Client()
    reset_client.request('/reset.php?token=' + token)
    status, body = reset_client.request('/reset.php?token=' + token, {'password': 'Reset-test-password-197345!', 'password_confirm': 'Reset-test-password-197345!'}, csrf=False)
    check('reset page rejects missing CSRF', status == 403, str(status))
    reset_client.request('/reset.php?token=' + token)
    status, body = reset_client.request('/reset.php?token=' + token, {'password': 'Reset-test-password-197345!', 'password_confirm': 'Reset-test-password-197345!', 'csrf_token': reset_client.csrf})
    check('reset page changes password', status == 200 and 'Password reset successfully' in body, body)
    status, body = reset_client.request('/api/auth.php?action=reset', {'token': token, 'password': 'Reset-again-password-197345!', 'csrf_token': reset_client.csrf})
    check('HTTP reset cannot reuse consumed capability', status == 400, str(status))
    fixture('password', password='Changed-test-password-578219!')
    status, body = c.request('/api/customers.php?action=list')
    check('password change revokes previous session', status == 401, str(status))
    fixture('password')
    c = Client()
    c.login()
    fixture('delete')
    status, body = c.request('/api/customers.php?action=list')
    check('deleted account cannot use a guarded API', status == 401, str(status))
finally:
    fixture('cleanup')
print(f'{checks - len(failures)}/{checks} authentication checks passed')
raise SystemExit(bool(failures))
