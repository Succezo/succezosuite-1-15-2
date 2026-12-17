"""Validate production discovery output using a reserved fixture origin and a disposable database."""
import json, os, subprocess, urllib.request, xml.etree.ElementTree as ET
env={**os.environ,'APP_URL':'https://booking.example.org','APP_ENV':'production','FORCE_HTTPS':'false'}
php=os.environ['BOOKME_PHP_BINARY']
def export(path): return subprocess.check_output([php,'tests/export-discovery.php',path],env=env).decode()
xml=ET.fromstring(export('/sitemap.xml'))
ns={'s':'http://www.sitemaps.org/schemas/sitemap/0.9'}
urls=[n.text for n in xml.findall('s:url/s:loc',ns)]
assert urls and len(urls)==len(set(urls))
paths=json.load(open('tests/seo-routes.json'))
assert set(urls)=={'https://booking.example.org'+path for path in paths}
for url in urls:
    assert url.startswith('https://booking.example.org/')
    response=urllib.request.urlopen(os.environ['BOOKME_TEST_URL']+url.removeprefix('https://booking.example.org'))
    assert response.status==200
robots=export('/robots.txt')
assert 'Allow: /' in robots and 'Disallow: /\n' not in robots
assert 'Sitemap: https://booking.example.org/sitemap.xml' in robots
assert 'Disallow: /css' not in robots and 'Disallow: /js' not in robots
print(f'PASS production sitemap XML, {len(urls)} unique published HTTPS URLs, route parity and robots (fixture origin)')
