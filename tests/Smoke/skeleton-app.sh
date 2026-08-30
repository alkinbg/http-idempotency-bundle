#!/usr/bin/env bash

set -euo pipefail

SYMFONY_VERSION="${1:?Symfony version constraint is required, e.g. 7.4.*}"
PACKAGE_DIR="${2:?Absolute package directory is required}"
PORT="${3:-8099}"
APP_DIR="$(mktemp -d)"
SERVER_PID=""

cleanup() {
    if [ -n "$SERVER_PID" ] && kill -0 "$SERVER_PID" 2>/dev/null; then
        kill "$SERVER_PID" 2>/dev/null || true
        wait "$SERVER_PID" 2>/dev/null || true
    fi

    rm -rf "$APP_DIR"
}
trap cleanup EXIT

git config --global --add safe.directory "$PACKAGE_DIR"

composer create-project \
    --no-interaction \
    --no-progress \
    "symfony/skeleton:${SYMFONY_VERSION}" \
    "$APP_DIR"

cd "$APP_DIR"

composer config minimum-stability dev
composer config prefer-stable true
composer config repositories.http-idempotency path "$PACKAGE_DIR"
composer require \
    --no-interaction \
    --no-progress \
    --with-all-dependencies \
    'alkinbg/http-idempotency-bundle:@dev'

php -r '
$file = "config/bundles.php";
$bundles = require $file;
$bundles[\Alkin\HttpIdempotencyBundle\AlkinHttpIdempotencyBundle::class] = ["all" => true];
file_put_contents($file, "<?php\n\nreturn ".var_export($bundles, true).";\n");
'

mkdir -p src/Controller var
cat > src/Controller/IdempotencySmokeController.php <<'PHP'
<?php

declare(strict_types=1);

namespace App\Controller;

use Alkin\HttpIdempotencyBundle\Attribute\Idempotent;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class IdempotencySmokeController
{
    #[Route('/idempotency-smoke', name: 'idempotency_smoke', methods: ['POST'])]
    #[Idempotent]
    public function __invoke(): Response
    {
        $counterFile = dirname(__DIR__, 2).'/var/idempotency-smoke-counter';
        $count = is_file($counterFile) ? (int) file_get_contents($counterFile) : 0;
        ++$count;
        file_put_contents($counterFile, (string) $count, LOCK_EX);

        return new Response(
            content: 'count='.$count,
            status: 201,
            headers: ['Content-Type' => 'text/plain'],
        );
    }
}
PHP

APP_ENV=prod APP_DEBUG=0 php bin/console cache:clear --no-warmup
APP_ENV=prod APP_DEBUG=0 php bin/console cache:warmup

APP_ENV=prod APP_DEBUG=0 php -S "127.0.0.1:${PORT}" -t public public/index.php >"$APP_DIR/server.log" 2>&1 &
SERVER_PID=$!

ready=0
for attempt in $(seq 1 30); do
    if curl -sS -o /dev/null "http://127.0.0.1:${PORT}/idempotency-smoke"; then
        ready=1
        break
    fi

    if ! kill -0 "$SERVER_PID" 2>/dev/null; then
        cat "$APP_DIR/server.log"
        exit 1
    fi

    sleep 1
done

if [ "$ready" -ne 1 ]; then
    cat "$APP_DIR/server.log"
    exit 1
fi

request() {
    local payload="$1"
    local output="$2"

    curl -sS \
        -o "$output" \
        -w '%{http_code}' \
        -X POST \
        -H 'Content-Type: application/json' \
        -H 'Idempotency-Key: skeleton-smoke-key' \
        --data "$payload" \
        "http://127.0.0.1:${PORT}/idempotency-smoke"
}

first_body="$APP_DIR/first.body"
first_status="$(request '{"value":1}' "$first_body")"
[ "$first_status" = '201' ]
[ "$(cat "$first_body")" = 'count=1' ]

replay_body="$APP_DIR/replay.body"
replay_status="$(request '{"value":1}' "$replay_body")"
[ "$replay_status" = '201' ]
[ "$(cat "$replay_body")" = 'count=1' ]

changed_body="$APP_DIR/changed.body"
changed_status="$(request '{"value":2}' "$changed_body")"
[ "$changed_status" = '422' ]
grep -q 'urn:alkinbg:http-idempotency:key-reused' "$changed_body"

[ "$(cat var/idempotency-smoke-counter)" = '1' ]

php bin/console about >/dev/null

echo "Symfony ${SYMFONY_VERSION} skeleton smoke test passed."
