"""Real MySQL row locks serialize duplicate requests and competing balance updates."""
import json
import os
from pathlib import Path
import secrets
import subprocess

assert os.environ.get('APP_ENV') == 'test'
assert os.environ.get('BOOKME_TEST_DATABASE') == os.environ.get('DB_NAME')
php=os.environ['BOOKME_PHP_BINARY']
script=str(Path(__file__).with_name('billing-concurrency-worker.php'))
for duplicate in (True,False):
    owner='auth-test-'+secrets.token_hex(8)
    workers=[]
    try:
        invoice=subprocess.run([php,script,'setup',owner],check=True,capture_output=True,text=True).stdout
        for index in range(2):
            key='concurrent-payment-'+('same' if duplicate else str(index))
            worker=subprocess.Popen([php,script,'worker',owner,invoice,'70',key],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
            workers.append(worker)
            assert worker.stdout.readline().strip()=='READY'
        for worker in workers:
            worker.stdin.write('go\n'); worker.stdin.flush()
        outputs=[worker.communicate(timeout=15) for worker in workers]
        assert all(worker.returncode==0 for worker in workers),outputs
        expected=['accepted','accepted'] if duplicate else ['accepted','rejected']
        assert sorted(output.strip() for output,error in outputs)==expected,outputs
        snapshot=json.loads(subprocess.run([php,script,'snapshot',owner],check=True,capture_output=True,text=True).stdout)
        assert float(snapshot['paid_amount'])==70 and float(snapshot['balance_amount'])==30 and snapshot['ledger_count']==1,snapshot
        print('PASS concurrent '+('duplicate payment persists once' if duplicate else 'different payments cannot overpay'))
    finally:
        for worker in workers:
            if worker.poll() is None: worker.kill(); worker.communicate()
        subprocess.run([php,script,'cleanup',owner],check=True,capture_output=True)
