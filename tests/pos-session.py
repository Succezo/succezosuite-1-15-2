"""Concurrent first access to a till must resolve to one persisted open session."""
import os
from pathlib import Path
import secrets
import subprocess

assert os.environ.get('APP_ENV') == 'test'
assert os.environ.get('BOOKME_TEST_DATABASE') == os.environ.get('DB_NAME')
php = os.environ['BOOKME_PHP_BINARY']
script = str(Path(__file__).with_name('pos-session-worker.php'))
owner = 'auth-test-' + secrets.token_hex(8)
workers = []
try:
    subprocess.run([php, script, 'setup', owner], check=True, capture_output=True)
    for _ in range(4):
        worker = subprocess.Popen([php, script, 'worker', owner], stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        workers.append(worker)
        assert worker.stdout.readline().strip() == 'READY'
    for worker in workers:
        worker.stdin.write('go\n'); worker.stdin.flush()
    results = [worker.communicate(timeout=15) for worker in workers]
    for worker, (output, error) in zip(workers, results):
        assert worker.returncode == 0, (output, error)
    assert len({output.strip() for output, error in results}) == 1, results
    count = subprocess.run([php, script, 'count', owner], check=True, capture_output=True, text=True).stdout
    assert count == '1', count
    print('PASS four simultaneous till requests share one persisted open session')
finally:
    for worker in workers:
        if worker.poll() is None: worker.kill(); worker.communicate()
    subprocess.run([php, script, 'cleanup', owner], check=True, capture_output=True)
