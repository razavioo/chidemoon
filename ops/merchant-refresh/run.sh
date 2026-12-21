#!/bin/bash
set -euo pipefail
umask 077
cd "$(dirname "$0")"
exec 9>runner.lock
flock -n 9 || exit 0
docker exec -i chidemoon-wordpress-1 php <merchant-list.php >list.tmp
mv list.tmp list.json
docker run --rm -v "$PWD/resolve.cjs:/resolve.cjs:ro" -w / --read-only --cap-drop=ALL --security-opt=no-new-privileges -i node:24-slim node -e "$(cat collect.cjs)" <list.json >latest.tmp
mv latest.tmp latest.json
python3 apply.py
