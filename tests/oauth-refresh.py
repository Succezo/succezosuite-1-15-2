"""Two synchronized PHP workers must perform one refresh and receive the same saved token."""
import os
from pathlib import Path
import secrets
import subprocess

assert os.environ.get('APP_ENV')=='test'
assert os.environ.get('MEDIA_STORAGE_PATH') and os.environ['MEDIA_STORAGE_PATH']==os.environ.get('BOOKME_TEST_MEDIA_DIR')
php=os.environ['BOOKME_PHP_BINARY']
script=str(Path(__file__).with_name('oauth-refresh-worker.php'))
root=Path(os.environ['MEDIA_STORAGE_PATH'])
root.mkdir(parents=True,exist_ok=True)
for provider in ['google','microsoft']:
    owner='auth-test-'+secrets.token_hex(8)
    workers=[]
    try:
        subprocess.run([php,script,'setup',owner,provider],check=True,capture_output=True,text=True)
        counter=root/('oauth-refresh-'+owner+'.json'); counter.write_text('0')
        for _ in range(2):
            worker=subprocess.Popen([php,script,'worker',owner,provider],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
            workers.append(worker)
            assert worker.stdout.readline().strip()=='READY'
        for worker in workers: worker.stdin.write('go\n'); worker.stdin.flush()
        results=[worker.communicate(timeout=15) for worker in workers]
        for worker,(output,error) in zip(workers,results):
            assert worker.returncode==0,(worker.returncode,error,output)
            assert output.strip()=='shared-refreshed-access',output
        assert counter.read_text().strip()=='1','Concurrent refresh calls reached the provider more than once'
        print('PASS '+provider+': two concurrent requests use one refresh and the same persisted token')
    finally:
        for worker in workers:
            if worker.poll() is None: worker.kill(); worker.communicate()
        subprocess.run([php,script,'cleanup',owner,provider],check=True,capture_output=True,text=True)
