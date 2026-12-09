#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
while IFS= read -r -d '' file; do php -l "$file" >/dev/null; done < <(find . -name '*.php' -print0)
echo 'PASS — PHP lint'
while IFS= read -r -d '' file; do node --check "$file" >/dev/null; done < <(find assets/js tests deploy -type f \( -name '*.js' -o -name '*.mjs' -o -name '*.cjs' \) -print0)
echo 'PASS — JavaScript syntax'
php tests/security_regressions.php
php tests/runtime_regressions.php
php tests/ai_cache_scope.php
php tests/view_privacy.php
node tests/action_intents.mjs
node tests/client_regressions.mjs
node tests/clock_source.mjs
node tests/release_static.mjs
