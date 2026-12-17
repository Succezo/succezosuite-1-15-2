"""Anonymous HTTP security regressions; requires an isolated local test server."""
import os
import urllib.error
import urllib.parse
import urllib.request

base = os.environ['BOOKME_TEST_URL'].rstrip('/')
assert urllib.parse.urlparse(base).hostname in ('127.0.0.1', 'localhost', '::1')
for path, expected in (
    ('/cron.php', 403),
    ('/cron.php?key=', 403),
    ('/cron.php?key=incorrect', 403),
    ('/helper.php', 401),
    ('/payment/success/?gateway=' + urllib.parse.quote('<script>alert(document.domain)</script>'), 400),
):
    try:
        response = urllib.request.urlopen(base + path, timeout=20)
    except urllib.error.HTTPError as exc:
        response = exc
    body = response.read().decode()
    assert response.code == expected, (path, response.code, body[:200])
    assert '<script>alert(document.domain)</script>' not in body
    assert 'cron_secret' not in body
    print('PASS ' + path)
print('PASS 5 anonymous security checks')
for gateway in ('razorpay', 'phonepe', 'paytm'):
    request=urllib.request.Request(base+'/api/payments/webhook/'+gateway, data=b'{}', headers={'Content-Type':'application/json'})
    try:
        response=urllib.request.urlopen(request,timeout=20)
    except urllib.error.HTTPError as exc:
        response=exc
    assert response.code==401, (gateway,response.code,response.read().decode()[:200])
    print('PASS unsigned '+gateway+' webhook rejected without redirect or browser login')
