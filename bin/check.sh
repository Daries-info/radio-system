#!/usr/bin/env bash
# All checks before a pull request. Needs bin/prepare-forenkern.sh once.
set -euo pipefail
cd "$(dirname "$0")/.."
php=${PHP:-php8.4}

npm run --silent typecheck
npm run --silent test
npm run --silent build
find package bin tests -name '*.php' -print0 | xargs -0 -n1 "$php" -l > /dev/null
"$php" vendor/bin/phpstan analyse --no-progress --memory-limit=512M
"$php" vendor/bin/phpunit

# The exit code of the package checker is 0 even if it could not run.
result=$("$php" .cache/forenkern/werkzeuge/paketpruefer.php dist/forenkern.daries.radio-system.zip)
echo "$result"
grep -q '^Das Paket ist in Ordnung' <<< "$result"
