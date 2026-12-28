#!/usr/bin/env bash
set -euo pipefail
[[ $EUID == 0 && $(uname) == Linux ]]
cd "$(dirname "$0")"
unit=chidemoon-storage
dest=/usr/local/lib/$unit
install -d -m755 "$dest"
install -m755 storage.py "$dest/.storage.tmp"
mv -T "$dest/.storage.tmp" "$dest/storage.py"
cat > "/etc/systemd/system/$unit.service" <<EOF
[Unit]
Description=chidemoon deployment retention
After=docker.service
[Service]
Type=oneshot
ExecStart=/usr/bin/python3 $dest/storage.py --apply
TimeoutStartSec=10min
Nice=10
EOF
cat > "/etc/systemd/system/$unit.timer" <<EOF
[Unit]
Description=Daily chidemoon storage review
[Timer]
OnCalendar=daily
RandomizedDelaySec=1h
Persistent=true
[Install]
WantedBy=timers.target
EOF
systemctl daemon-reload
systemctl enable --now "$unit.timer"
systemctl start "$unit.service"
