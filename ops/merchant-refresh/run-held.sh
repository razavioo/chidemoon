#!/bin/bash
set -euo pipefail
umask 077
cd "$(dirname "$0")"
mkdir -p held
cd held
exec 9>runner.lock
flock -n 9 || exit 0
export CHIDEMOON_HELD=1
docker exec -i -e CHIDEMOON_HELD=1 chidemoon-wordpress-1 php <../merchant-list.php >list.tmp
mv list.tmp list.json
for source in collect collect-digi; do
  docker run --rm -v "$PWD/../resolve.cjs:/resolve.cjs:ro" -w / --read-only --cap-drop=ALL --security-opt=no-new-privileges -i node:24-slim node -e "$(cat "../$source.cjs")" <list.json >"$source.tmp"
done
python3 - <<'PY'
import json
rows = json.load(open('collect.tmp')) + json.load(open('collect-digi.tmp'))
with open('latest.json','w') as stream:
    json.dump(rows,stream)
PY
ln -sfn ../merchant-apply.php merchant-apply.php
python3 ../apply.py
