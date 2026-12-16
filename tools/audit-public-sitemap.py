import argparse
import collections
import concurrent.futures as cf
import csv
import datetime as dt
import json
import re
import xml.etree.ElementTree as ET
from urllib.parse import unquote
import requests

root = 'https://chidemoon.com/'
parser = argparse.ArgumentParser()
parser.add_argument('prefix', nargs='?', default='sitemap-check')
parser.add_argument('--live', action='store_true', help='Fail on any noindex after launch')
parser.add_argument('--resume', help='Reuse successful requests from the same audit')
args = parser.parse_args()


def read(url):
    if not url.startswith(root):
        raise ValueError(url)
    response = requests.get(url, timeout=60, allow_redirects=False)
    if response.status_code != 200:
        raise ValueError((url, response.status_code))
    return [(n.findtext('{*}loc'), n.findtext('{*}lastmod'))
            for n in ET.fromstring(response.content)]


def check(url):
    if not url.startswith(root):
        return [0, None, None]
    try:
        r = requests.get(url, timeout=45, allow_redirects=False)
        robots = re.findall(rb'<meta\b[^>]*>', r.content.lower())
        blocked = ('noindex' in r.headers.get('X-Robots-Tag', '').lower()
                   or any(b'noindex' in tag and (b'robots' in tag or b'googlebot' in tag)
                          for tag in robots))
        return [r.status_code, r.headers.get('Location'), blocked]
    except requests.RequestException:
        return [0, None, None]


def valid(date):
    try:
        return dt.datetime.fromisoformat(date.replace('Z', '+00:00')) <= dt.datetime.now(dt.timezone.utc)
    except (ValueError, TypeError, AttributeError):
        return False


seen = {}
if args.resume:
    with open(args.resume) as log:
        for line in log:
            url, result = json.loads(line)
            if result[0] == 200:
                seen[url] = result

index = read(root + 'sitemap_index.xml')
maps = [url for url, date in index]
if not maps or len(set(maps)) != len(maps) or any(not valid(t) for _, t in index):
    raise ValueError('Invalid sitemap index')
with cf.ThreadPoolExecutor(3) as pool:
    data = dict(zip(maps, pool.map(read, maps)))
    with open(args.prefix + '.json', 'w') as f:
        json.dump(data, f)
    urls = [url for entries in data.values() for url, date in entries]
    counts = collections.Counter(unquote(url).rstrip('/') for url in urls)
    print({k.split('/')[-1]: len(v) for k, v in data.items()}, flush=True)
    for name in ('product', 'chidemoon_look'):
        if not data.get(root + name + '-sitemap.xml'):
            raise ValueError('Missing ' + name)
    unique = dict.fromkeys(urls)
    with open(args.prefix + '.log', 'w') as log:
        for url, result in zip(unique, pool.map(lambda x: seen.get(x) or check(x), unique)):
            seen[url] = result
            print(json.dumps([url, result]), file=log, flush=True)

errors = collections.Counter()
with open(args.prefix + '.csv', 'w', newline='', encoding='utf-8-sig') as f:
    writer = csv.writer(f)
    writer.writerow(['sitemap', 'url', 'status', 'redirect', 'lastmod', 'noindex', 'issues'])
    for name, entries in data.items():
        for url, date in entries:
            status, redirect, blocked = seen[url]
            issues = []
            if status != 200:
                issues.append('HTTP ' + str(status))
            if counts[unquote(url).rstrip('/')] > 1:
                issues.append('duplicate')
            if not valid(date):
                issues.append('lastmod')
            if re.search(r'[?#]|/(search|filter|cart|checkout|my-account|product-comparison)(/|$)', url):
                issues.append('excluded')
            if blocked and args.live:
                issues.append('noindex')
            errors.update(issues)
            writer.writerow([name.split('/')[-1], url, status, redirect, date, blocked, ', '.join(issues)])
print('URLs', len(urls), 'noindex', sum(bool(seen[x][2]) for x in unique), 'errors', dict(errors))
raise SystemExit(int(bool(errors)))
