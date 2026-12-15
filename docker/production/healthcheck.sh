#!/bin/sh
#
# Health probe for the application container.
#
# /status.php is the endpoint that answers the question a probe actually asks:
# is the database reachable, is the storage usable. It exists since 3.17. On an
# older release the script answers 404, and this probe falls back to the front
# page so a container is not marked unhealthy merely because the release predates
# the endpoint.
#
# A 503 from /status.php is a real failure and is deliberately not hidden by the
# fallback: that is the answer the probe exists to see.
#
# The base URL defaults to the internal listener; override with
# HEALTHCHECK_BASE if the container listens somewhere else.

set -eu

base="${HEALTHCHECK_BASE:-http://127.0.0.1:8080}"

code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 4 "$base/status.php" 2>/dev/null) || code=000
[ -n "$code" ] || code=000

case "$code" in
    200)
        exit 0
        ;;
    404|000)
        # 404: release without the endpoint. 000: could not reach it at all,
        # which for a probe inside the container usually means the web server
        # is not up yet, so ask the front page before declaring failure.
        curl -fsS -o /dev/null --max-time 4 "$base/" && exit 0
        exit 1
        ;;
    *)
        echo "status endpoint answered $code" >&2
        exit 1
        ;;
esac
