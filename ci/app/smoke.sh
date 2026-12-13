#!/usr/bin/env bash
# Creates a fresh Laravel application, installs this package from the
# checkout, caches the configuration as production does, and makes
# requests that use the cache store, the session driver and a lock.
# Needs the extension loaded and a server from ci/infinispan/setup.sh.

set -euo pipefail

package="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
app="${RUNNER_TEMP:-/tmp}/smoke-app"

rm -rf "$app"
composer create-project laravel/laravel "$app" --no-interaction --no-progress --quiet
cd "$app"
composer config repositories.package path "$package"
composer require marciopaiva/infinispan-laravel:@dev --no-interaction --no-progress --quiet

cat >> .env <<ENV
CACHE_STORE=infinispan
SESSION_DRIVER=infinispan
INFINISPAN_SERVERS=127.0.0.1:11222
INFINISPAN_USERNAME=testuser
INFINISPAN_PASSWORD=testpass
INFINISPAN_INTELLIGENCE=basic
ENV
cat "$package/ci/app/routes.php" | sed 1d >> routes/web.php

php artisan config:cache --quiet
php artisan infinispan:caches
php artisan cache:clear
php artisan serve --port=8123 --no-reload >"$app/serve.log" 2>&1 &
trap 'kill %1 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do curl -sf -o /dev/null http://127.0.0.1:8123/up && break; sleep 1; done

for _ in 1 2 3; do
  last="$(curl -sf -b "$app/cookies" -c "$app/cookies" http://127.0.0.1:8123/smoke)"
  echo "$last"
done

expected='{"store":"Infinispan\\Laravel\\InfinispanStore","session":"Infinispan\\Laravel\\InfinispanSessionHandler","hits":3,"mine":3,"remembered":"first","lock":"held"}'
if [ "$last" != "$expected" ]; then
  echo "expected $expected" >&2
  cat "$app/serve.log" >&2
  exit 1
fi
echo "a fresh Laravel $(php artisan --version | grep -oE '[0-9]+\.[0-9.]+') app works with the package"
