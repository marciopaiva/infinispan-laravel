#!/bin/sh
# Runs a fresh Laravel application under Laravel Octane on one server
# (frankenphp, roadrunner or swoole) and checks that the cache store,
# the session driver and locks work across many requests served by
# long-lived workers, and that each worker connects to Infinispan once.
#
# Runs as root inside a container that has PHP and the infinispan
# extension, with this repository at /package and a server from
# ci/infinispan/setup.sh on the host network:
#
#   docker run --rm --network host -v "$PWD:/package" -e SERVER=swoole \
#     php:8.4-cli-bookworm sh /package/ci/octane/run.sh
#
# FrankenPHP must be the one in the dunglas/frankenphp image: the static
# binary Octane would download embeds its own PHP, without the extension.
set -eu

: "${SERVER:?set SERVER to frankenphp, roadrunner or swoole}"
REQUESTS=40

if command -v apk >/dev/null 2>&1; then
    apk add --no-cache curl git unzip >/dev/null
else
    apt-get update -qq
    apt-get install -y -qq --no-install-recommends curl ca-certificates git unzip >/dev/null
fi
# Octane's start command needs pcntl, and RoadRunner's worker sockets;
# the php images leave both out.
for ext in pcntl $([ "$SERVER" = roadrunner ] && echo sockets); do
    php -m | grep -qx "$ext" || docker-php-ext-install "$ext" >/dev/null 2>&1 || install-php-extensions "$ext" >/dev/null
done
if [ "$SERVER" = swoole ] && ! php -m | grep -qx swoole; then
    command -v install-php-extensions >/dev/null || {
        curl -sSfLo /usr/local/bin/install-php-extensions \
            https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions
        chmod +x /usr/local/bin/install-php-extensions
    }
    install-php-extensions swoole >/dev/null
fi
php -m | grep -qx infinispan || { echo "the infinispan extension is not loaded" >&2; exit 1; }
curl -sSf https://getcomposer.org/installer | php -- --quiet --install-dir=/usr/local/bin --filename=composer
export COMPOSER_ALLOW_SUPERUSER=1

app=/tmp/octane-app
rm -rf "$app"
composer create-project laravel/laravel "$app" --no-interaction --no-progress --quiet
cd "$app"
composer config repositories.package path /package
composer require marciopaiva/infinispan-laravel:@dev laravel/octane --no-interaction --no-progress --quiet
if [ "$SERVER" = roadrunner ]; then
    # octane:install only offers these when it can ask.
    composer require spiral/roadrunner-cli spiral/roadrunner-http --no-interaction --no-progress --quiet
    # The binary to match spiral/roadrunner when Composer installed it:
    # get-binary looks for 3.* unless told otherwise. GITHUB_TOKEN, when
    # set, keeps its GitHub API calls out of the anonymous rate limit.
    rr_version=$(composer show spiral/roadrunner 2>/dev/null | sed -n 's/^versions *: \* v\{0,1\}\([0-9]*\)\..*/\1/p')
    vendor/bin/rr get-binary --no-interaction ${rr_version:+--filter="$rr_version.*"} >/dev/null
fi
php artisan octane:install --server="$SERVER" --no-interaction >/dev/null

cat >> .env <<ENV
CACHE_STORE=infinispan
SESSION_DRIVER=infinispan
INFINISPAN_SERVERS=127.0.0.1:11222
INFINISPAN_USERNAME=testuser
INFINISPAN_PASSWORD=testpass
OCTANE_SERVER=$SERVER
ENV
sed 1d /package/ci/app/routes.php >> routes/web.php
sed 1d /package/ci/octane/routes.php >> routes/web.php

php artisan config:cache --quiet
php artisan infinispan:caches >/dev/null
php artisan cache:clear --quiet
php artisan octane:start --server="$SERVER" --host=127.0.0.1 --port=8124 --workers=2 \
    > "$app/octane.log" 2>&1 &
SERVER_PID=$!
up=
for _ in $(seq 1 60); do
    if curl -sf -m 2 -o /dev/null http://127.0.0.1:8124/up; then up=1; break; fi
    sleep 1
done
[ -n "$up" ] || { echo "Octane did not start" >&2; cat "$app/octane.log" >&2; exit 1; }

# One browser session, many requests: the session must carry its counter
# from worker to worker, and the cache must count every request.
for _ in $(seq 1 "$REQUESTS"); do
    curl -sf -m 20 -b "$app/cookies" -c "$app/cookies" http://127.0.0.1:8124/smoke
    echo
done > "$app/smoke.jsonl" || { cat "$app/octane.log" >&2; exit 1; }
# Pairs of concurrent requests, so both workers serve some.
for n in $(seq 1 $((REQUESTS / 2))); do
    curl -sf -m 20 -o "$app/worker-$n-a.json" http://127.0.0.1:8124/worker &
    a=$!
    curl -sf -m 20 -o "$app/worker-$n-b.json" http://127.0.0.1:8124/worker &
    b=$!
    wait "$a" && wait "$b" || { cat "$app/octane.log" >&2; exit 1; }
done
for f in "$app"/worker-*.json; do cat "$f"; echo; done > "$app/workers.jsonl"

php artisan octane:stop --server="$SERVER" >/dev/null 2>&1 || kill "$SERVER_PID" 2>/dev/null || true
( sleep 30; kill -KILL "$SERVER_PID" 2>/dev/null ) &
WATCHDOG=$!
wait "$SERVER_PID" || true
kill "$WATCHDOG" 2>/dev/null || true

php -r '
[, $smoke, $workers, $requests, $server] = $argv;
$fail = 0;
$rows = array_map(fn ($l) => json_decode($l, true), file($smoke, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
$last = end($rows);
$expected = ["store" => "Infinispan\\Laravel\\InfinispanStore", "session" => "Infinispan\\Laravel\\InfinispanSessionHandler",
    "hits" => (int) $requests, "mine" => (int) $requests, "remembered" => "first", "lock" => "held"];
if (count($rows) !== (int) $requests || $last !== $expected) {
    echo "FAIL the last request answered ", json_encode($last), "\n";
    $fail++;
}
$seen = [];
foreach (file($workers, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $info = json_decode($line, true);
    $seen[$info["pid"] . "/" . $info["thread"]][] = $info["connects"];
}
foreach ($seen as $worker => $connects) {
    printf("%s worker %s: %d requests, connects=%d\n", $server, $worker, count($connects), max($connects));
    if (max($connects) !== 1) { echo "FAIL worker $worker connected ", max($connects), " times\n"; $fail++; }
}
printf("%s: %d requests kept one session and one cache count\n", $server, count($rows));
exit($fail ? 1 : 0);
' "$app/smoke.jsonl" "$app/workers.jsonl" "$REQUESTS" "$SERVER" || { cat "$app/octane.log" >&2; exit 1; }
