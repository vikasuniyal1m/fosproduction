#!/usr/bin/env bash
# Dependency audit for the PHP backend (admin/) and the Flutter app.
# Usage: ./admin/scripts/dependency-audit.sh
# Exit code is non-zero if composer reports known vulnerabilities.

set -uo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
status=0

echo "== Composer audit (admin/) =="
if command -v composer >/dev/null 2>&1; then
  composer audit --working-dir="$ROOT/admin" --no-interaction || status=1
else
  echo "composer not found - install it from https://getcomposer.org"
  status=1
fi

echo
echo "== Flutter outdated packages =="
if command -v flutter >/dev/null 2>&1; then
  (cd "$ROOT" && flutter pub outdated) || true
else
  echo "flutter not found - skipping"
fi

exit $status
