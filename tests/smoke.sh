#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

bash scripts/package.sh --check >/dev/null
php -l tests/fake-api/router.php >/dev/null

if command -v docker >/dev/null 2>&1; then
  docker compose config >/dev/null
fi

test -f dist/pkg_vedismm.zip
zipinfo -1 dist/pkg_vedismm.zip | grep -q '^plugins/system/vedismm/vedismm.php$'
printf 'Joomla smoke checks passed.\n'
