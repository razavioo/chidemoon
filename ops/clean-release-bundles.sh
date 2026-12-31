#!/bin/bash
# Preview archived release files, or delete them with --delete.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ -d .deploy-artifacts && ! -L .deploy-artifacts ]] || exit 0
case ${1:-} in ""|--delete) ;; *) echo 'Usage: ops/clean-release-bundles.sh [--delete]' >&2; exit 2 ;; esac
for f in .deploy-artifacts/chidemoon-release-*.tar.gz{,.sha256}; do
  [[ -f $f && ! -L $f ]] || continue
  echo "$f"
  if [[ ${1:-} == --delete ]]; then unlink "$f"; fi
done
