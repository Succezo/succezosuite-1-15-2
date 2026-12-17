"""Run the repository quality gate against an already-running disposable local server."""
import os
from pathlib import Path
import shutil
import subprocess
import sys
import time
import urllib.parse

root=Path(__file__).resolve().parents[1]
env=os.environ
assert env.get('APP_ENV')=='test', 'APP_ENV=test required'
assert env.get('BOOKME_TEST_DATABASE') and env['BOOKME_TEST_DATABASE']==env.get('DB_NAME'), 'Explicit disposable DB_NAME and BOOKME_TEST_DATABASE must match'
assert urllib.parse.urlparse(env['BOOKME_TEST_URL']).hostname in ('127.0.0.1','localhost','::1'), 'Use an isolated local server'
assert env.get('SESSION_SAVE_PATH') and env.get('RATE_LIMIT_DIR'), 'Use isolated session and rate-limit storage'
assert env.get('MEDIA_STORAGE_PATH') and env.get('BOOKME_TEST_MEDIA_DIR')==env.get('MEDIA_STORAGE_PATH'), 'Use explicitly isolated media storage'
assert '127.0.0.1' in env.get('TRUSTED_PROXIES','').split(','), 'Test server must trust its loopback proxy peer so synthetic clients have separate rate budgets'
php=env.get('BOOKME_PHP_BINARY') or shutil.which('php')
node=env.get('BOOKME_NODE_BINARY') or shutil.which('node')
assert php and node, 'PHP and Node binaries required'
commands=[
    [php,'scripts/check.php'],
    [php,'tests/environment-policy.php'],
    [php,'tests/appearance-policy.php'],
    [node,'scripts/build-assets.cjs'],
    [node,'node_modules/tailwindcss/lib/cli.js','-c','tailwind.config.cjs','-i','css/source.css','-o','css/app.css','--minify'],
    [php,'scripts/upgrade-business.php'],
    [php,'scripts/upgrade-business.php'],
    [php,'tests/migrations.php'],
    [sys.executable,'tests/smoke.py'],
    [php,'tests/domain.php'],
    [php,'tests/pos-access.php'],
    [sys.executable,'tests/pos-session.py'],
    [sys.executable,'tests/pos-http.py'],
    [node,'tests/browser.cjs'],
    [php,'tests/auth-policy.php'],
    [sys.executable,'tests/rate-limit.py'],
    [sys.executable,'tests/auth-security.py'],
    [sys.executable,'tests/public-security.py'],
    [php,'tests/tenant-domain.php'],
    [php,'tests/billing-policy.php'],
    [sys.executable,'tests/billing-concurrency.py'],
    [node,'tests/billing-browser.cjs'],
    [php,'tests/roles-policy.php'],
    [sys.executable,'tests/roles-http.py'],
    [sys.executable,'tests/admin-api.py'],
    [sys.executable,'tests/page-slugs.py'],
    [php,'tests/shipment-policy.php'],
    [sys.executable,'tests/chat-http.py'],
    [node,'tests/chat-browser.cjs'],
    [sys.executable,'tests/whatsapp-http.py'],
    [sys.executable,'tests/mailer.py'],
    [sys.executable,'tests/media-http.py'],
    [node,'tests/media-browser.cjs'],
    [php,'tests/oauth-policy.php'],
    [sys.executable,'tests/oauth-http.py'],
    [sys.executable,'tests/oauth-refresh.py'],
    [node,'tests/oauth-browser.cjs'],
    [php,'tests/provider-contracts.php'],
    [php,'tests/contact-imports.php'],
    [node,'tests/contact-browser.cjs'],
    [sys.executable,'tests/tenant-http.py'],
    [php,'tests/payment-policy.php'],
    [php,'tests/refund-policy.php'],
    [php,'tests/seo-fixtures.php'],
    [node,'tests/appearance-browser.cjs'],
    [node,'tests/branding-shop-browser.cjs'],
    [php,'tests/content-policy.php'],
    [php,'tests/seo-policy.php'],
    [php,'tests/images.php'],
    [sys.executable,'tests/discovery.py'],
    [node,'tests/seo.cjs'],
    [node,'tests/default-home.cjs'],
    [sys.executable,'tests/shop.py'],
    [node,'tests/observability.cjs'],
    [node,'tests/performance.cjs'],
]
started=time.monotonic()
for number,command in enumerate(commands,1):
    print(f'CHECK {number}/{len(commands)}: {" ".join(command[1:])}',flush=True)
    subprocess.run(command,cwd=root,check=True)
print(f'PASS {len(commands)} quality-gate commands in {time.monotonic()-started:.1f}s')
