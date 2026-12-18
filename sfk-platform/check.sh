#!/bin/sh
# The one command before a push — what CI (../.github/workflows/ci.yml) checks: code style (Pint), static analysis
# (PHPStan), every Blade view compiles, all tests (browser tests included) on SQLite and on PostgreSQL, and the
# production image builds. Stops at the first failure. Run from sfk-platform/:   sh check.sh
#
# The tests run in the dev container on the LOCAL database only (-e DB_URL= keeps them off Neon), from a copy of the
# code inside the container: Windows bind mounts make them about ten times slower.
set -e
cd "$(dirname "$0")"

docker compose up -d --wait pgsql
MSYS_NO_PATHCONV=1 docker compose run --rm --no-deps -T -e DB_URL= app sh -c '
    set -e
    mkdir -p /tmp/cache    # APP_ROUTES_CACHE of the dev containers (docker-compose.yml)
    rm -rf /tmp/check && mkdir /tmp/check
    tar --exclude=./node_modules --exclude=./.git -cf - . | tar -C /tmp/check -xf -
    ln -s /var/www/html/node_modules /tmp/check/node_modules
    cd /tmp/check && composer check'

# the image Render deploys (docker/render/Dockerfile); kept by Docker's layer cache, so a rerun is quick
docker build --quiet -f docker/render/Dockerfile -t sfk-platform-check . > /dev/null
echo "All checks passed."
