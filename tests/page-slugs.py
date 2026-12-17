"""Public slug allocation spans concurrent businesses; legacy ambiguous URLs fail closed."""
import json
import os
from pathlib import Path
import secrets
import subprocess
import urllib.error
import urllib.parse
import urllib.request

assert os.environ.get('APP_ENV') == 'test'
assert os.environ.get('BOOKME_TEST_DATABASE') == os.environ.get('DB_NAME')
base = os.environ['BOOKME_TEST_URL'].rstrip('/')
assert urllib.parse.urlparse(base).hostname in ('127.0.0.1','localhost','::1')
php = os.environ['BOOKME_PHP_BINARY']
script = str(Path(__file__).with_name('page-slug-worker.php'))
owner = 'auth-test-'+secrets.token_hex(8)
workers = []
def fixture(action):
    return subprocess.run([php,script,action,owner],check=True,capture_output=True,text=True).stdout
try:
    fixture('setup')
    for index in range(4):
        actor = owner if index % 2 == 0 else owner+'-b'
        worker = subprocess.Popen([php,script,'worker',owner,actor],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
        workers.append(worker)
        assert worker.stdout.readline().strip() == 'READY'
    for worker in workers:
        worker.stdin.write('go\n'); worker.stdin.flush()
    results = [worker.communicate(timeout=15) for worker in workers]
    for worker,(output,error) in zip(workers,results):
        assert worker.returncode == 0,(output,error)
    slugs = json.loads(fixture('list'))
    assert len(slugs) == len(set(slugs)) == 4,slugs
    assert owner+'-shared-page' in slugs
    print('PASS four concurrent page writers across two businesses persist distinct public URLs')
    fixture('ambiguous')
    try: response = urllib.request.urlopen(base+'/page/'+owner+'-ambiguous',timeout=20)
    except urllib.error.HTTPError as exc: response = exc
    body = response.read().decode()
    assert response.code == 404 and 'Private ambiguous owner' not in body,(response.code,body[:200])
    print('PASS legacy ambiguous public URL cannot select another business page')
    retained = json.loads(fixture('long'))
    assert retained['actual'] == retained['expected'], retained
    print('PASS saving an existing valid long URL preserves its underscores and full slug')
finally:
    for worker in workers:
        if worker.poll() is None: worker.kill(); worker.communicate()
    fixture('cleanup')
