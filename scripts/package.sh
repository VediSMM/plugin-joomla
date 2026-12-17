#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD_DIR="$(mktemp -d "${TMPDIR:-/tmp}/vedismm-joomla-package.XXXXXX")"
DIST_DIR="$ROOT/dist"
ZIP_PATH="$DIST_DIR/pkg_vedismm.zip"
TMP_ZIP="$BUILD_DIR/pkg_vedismm.zip"
trap 'rm -rf "$BUILD_DIR"' EXIT

required_files=(
  "vedismm.xml"
  "language/en-GB/plg_system_vedismm.ini"
  "language/ru-RU/plg_system_vedismm.ini"
  "plugins/system/vedismm/forms/article.xml"
  "plugins/system/vedismm/src/Service/JoomlaTransport.php"
  "docs/en/guide.md"
  "docs/ru/guide.md"
  "marketplace/en/listing.md"
  "marketplace/ru/listing.md"
  "docker-compose.yml"
  "tests/fake-api/router.php"
  "tests/smoke.sh"
  ".github/workflows/ci.yml"
)

fail() {
  printf 'package check failed: %s\n' "$1" >&2
  exit 1
}

for file in "${required_files[@]}"; do
  [[ -f "$ROOT/$file" ]] || fail "missing $file"
done

grep -q 'PLG_SYSTEM_VEDISMM' "$ROOT/vedismm.xml" || fail "manifest misses plugin name"
grep -q 'VediSMM account' "$ROOT/marketplace/en/listing.md" || fail "listing misses external account disclosure"

rm -f "$ZIP_PATH"
mkdir -p "$BUILD_DIR" "$DIST_DIR"
cp "$ROOT/vedismm.xml" "$BUILD_DIR/vedismm.xml"
cp -R "$ROOT/plugins" "$BUILD_DIR/plugins"
cp "$ROOT/LICENSE" "$ROOT/README.md" "$ROOT/README.ru.md" "$BUILD_DIR/"
cp -R "$ROOT/docs" "$ROOT/media" "$BUILD_DIR/"
cp -R "$ROOT/language" "$BUILD_DIR/language"

(
  cd "$BUILD_DIR"
  find vedismm.xml plugins language media docs LICENSE README*.md -type f ! -name '._*' ! -name '.DS_Store'  | sort | zip -X -q "$TMP_ZIP" -@
)

entries="$(zipinfo -1 "$TMP_ZIP")"
printf '%s\n' "$entries" | grep -q '^vedismm.xml$' || fail "archive misses manifest"
printf '%s\n' "$entries" | grep -q '^plugins/system/vedismm/vedismm.php$' || fail "archive misses plugin entry"
printf '%s\n' "$entries" | grep -q '^language/en-GB/plg_system_vedismm.ini$' || fail "archive misses English language"
printf '%s\n' "$entries" | grep -q '^language/ru-RU/plg_system_vedismm.ini$' || fail "archive misses Russian language"
printf '%s\n' "$entries" | grep -q '^plugins/system/vedismm/forms/article.xml$' || fail "archive misses explicit article action"
printf '%s\n' "$entries" | grep -q '^plugins/system/vedismm/src/Service/JoomlaTransport.php$' || fail "archive misses Joomla HTTP transport"
printf '%s\n' "$entries" | grep -q '^tests/' && fail "archive contains tests"
printf '%s\n' "$entries" | grep -q '^composer.json$' && fail "archive contains composer.json"

for entry in media/vedi.png docs/{en,ru}/guide.md language/{en-GB,ru-RU}/plg_system_vedismm.sys.ini; do
  grep -Fxq "$entry" <<< "$entries" || fail "archive misses $entry"
done
mv "$TMP_ZIP" "$ZIP_PATH"
printf 'Built %s\n' "$ZIP_PATH"
