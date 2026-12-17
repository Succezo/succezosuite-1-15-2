"""Concurrent processes must share one atomic rate-limit budget."""
import concurrent.futures
import os
import secrets
import subprocess
from pathlib import Path

key = 'rate-regression-' + secrets.token_hex(16)
def call(_):
    result = subprocess.run([os.environ.get('BOOKME_PHP_BINARY', 'php'), str(Path(__file__).with_name('rate-limit-worker.php')), key], capture_output=True, text=True, check=True)
    return result.stdout

with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
    results = list(pool.map(call, range(12)))
assert results.count('ALLOWED') == 3, results
assert sum('Rate limit exceeded' in r for r in results) == 9, results
print('PASS concurrent rate limiter: 3 admitted, 9 rejected across 12 processes')
