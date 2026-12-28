"""Expire Chidemoon code bundles and completed WooCommerce maintenance tasks."""
import argparse
import fcntl
import json
from pathlib import Path
import re
import shutil
import subprocess
import time

ROOT = Path('/opt/chidemoon')
CODE = r'chidemoon-(?:release|code)-[a-zA-Z0-9._-]+|all-tab-20261117|home-arrow-cta-20261117|storefront-(?:all-20261117|db8026b)'
TRANSFER = r'(?:chidemoon-release-[a-zA-Z0-9._-]+\.tar\.gz(?:\.sha256)?|full-0afa89a\.tar\.gz|pre-0afa89a\.tar|deploy-0afa89a|review-(?:e4102ad|b626c5e|873b0e0|712cafc))'
HISTORY = """
define('DISABLE_WP_CRON', true);
require 'wp-load.php';
if (home_url() !== 'https://chidemoon.com') exit(1);
global $wpdb;
$store = ActionScheduler::store();
$ids = $wpdb->get_col("SELECT action_id FROM {$wpdb->actionscheduler_actions}
 WHERE status='complete' AND NOT EXISTS (
   SELECT 1 FROM {$wpdb->actionscheduler_claims} c
   WHERE c.claim_id = {$wpdb->actionscheduler_actions}.claim_id)
 AND last_attempt_gmt > '2000-01-01' AND last_attempt_gmt < UTC_TIMESTAMP() - INTERVAL 7 DAY
 AND hook IN ('woocommerce_run_product_attribute_lookup_update_callback',
 'woocommerce_refresh_order_count_cache', 'woocommerce_cleanup_sessions',
 'generate_category_lookup_table_wrapper', 'action_scheduler_run_actions_cleanup_hook',
 'woocommerce_cleanup_logs') ORDER BY action_id LIMIT 250");
if ($wpdb->last_error) exit(1);
$count = 0;
foreach ($ids as $id) {
    if ($store->get_status($id) === 'complete') {
        $store->delete_action($id);
        $count++;
    }
}
echo "Expired maintenance actions: $count\\n";
"""


def targets(root, protected, cutoff):
    releases = root / 'releases'
    incoming = root / 'incoming'
    current = (root / 'current').resolve(strict=True)
    if current.parent != releases or not (current / 'compose.yml').is_file():
        raise ValueError('Invalid current release')
    if releases.resolve() != releases or incoming.resolve() != incoming:
        raise ValueError('Unexpected storage symlink')
    older = [p for p in releases.iterdir() if not p.is_symlink() and
             re.fullmatch(CODE, p.name) and (p / 'compose.yml').is_file() and
             p.stat().st_mtime < current.stat().st_mtime]
    previous = max(older, key=lambda p: p.stat().st_mtime, default=None)
    transfers = [p for p in incoming.iterdir() if re.fullmatch(TRANSFER, p.name)]
    for p in transfers + older:
        if p.parent == incoming and p.name.endswith('.tar.gz') and not (releases / p.name[:-7] / 'compose.yml').is_file() and p.name != 'full-0afa89a.tar.gz':
            continue
        if p == previous or p.is_symlink() or p.stat().st_mtime >= cutoff:
            continue
        if any(p == q or p in q.parents or q in p.parents for q in protected):
            continue
        if p.is_dir() and any(f.name in {'.env', '.git', 'uploads', 'wp-content', 'runtime'}
                              or f.stat(follow_symlinks=False).st_mtime >= cutoff
                              for f in p.rglob('*')):
            continue
        yield p


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--apply', action='store_true')
    parser.add_argument('keep', nargs='*', type=Path)
    args = parser.parse_args()
    locks = []
    for name in ['.deploy', '.cover-panel-deploy', '.product-cards-deploy', '.footer-deploy', '.elementor-upgrade']:
        locks.append((ROOT / (name + '.lock')).open('a'))
        fcntl.flock(locks[-1], fcntl.LOCK_EX | fcntl.LOCK_NB)
    ids = subprocess.check_output(['docker', 'ps', '-aq'], text=True).split()
    containers = json.loads(subprocess.check_output(['docker', 'inspect', *ids]))
    wp = next(c for c in containers if c['Name'] == '/chidemoon-wordpress-1' and c['State']['Running'])
    protected = [Path(m['Source']).resolve() for c in containers for m in c['Mounts'] if m.get('Source')]
    protected += [p.resolve() for p in args.keep]
    protected += [Path(line.split()[4]) for line in Path('/proc/self/mountinfo').read_text().splitlines()
                  if line.split()[4].startswith(str(ROOT) + '/')]
    print('Free bytes before', shutil.disk_usage(ROOT).free)
    for path in targets(ROOT, protected, time.time() - 3 * 86400):
        print('Expired', path)
        if args.apply:
            shutil.rmtree(path) if path.is_dir() else path.unlink()
    print('Free bytes after', shutil.disk_usage(ROOT).free)
    if args.apply and not args.keep:
        for _ in range(10):
            result = subprocess.check_output(['docker', 'exec', '-u', 'www-data', wp['Id'],
                                              'php', '-r', HISTORY], text=True, timeout=60)
            print(result.strip())
            if not result.strip().endswith(': 250'):
                break
            time.sleep(1)
