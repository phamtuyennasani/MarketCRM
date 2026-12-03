#!/usr/bin/env bash
set -euo pipefail
PROJECT_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$PROJECT_ROOT/backend"
if [ ! -f .env.browser ]; then
  echo 'Create backend/.env.browser with an isolated browser database before running Dusk.' >&2
  exit 1
fi
"$PROJECT_ROOT/scripts/php.sh" -r '$socket = @fsockopen("127.0.0.1", 8001); if ($socket) { fclose($socket); fwrite(STDERR, "Port 8001 is already in use. Stop the test server first.\n"); exit(1); }'
"$PROJECT_ROOT/scripts/php.sh" artisan config:clear --env=browser
"$PROJECT_ROOT/scripts/php.sh" artisan crm:assert-test-database --env=browser
if [ -n "${DUSK_CHROMEDRIVER_PATH:-}" ]; then
  if [ ! -x "$DUSK_CHROMEDRIVER_PATH" ]; then
    echo 'DUSK_CHROMEDRIVER_PATH must name an executable driver.' >&2
    exit 1
  fi
  "$DUSK_CHROMEDRIVER_PATH" --version
else
  "$PROJECT_ROOT/scripts/php.sh" artisan dusk:chrome-driver --detect
fi
if [ -n "${CHROME_BINARY:-}" ]; then
  if [ ! -x "$CHROME_BINARY" ]; then
    echo 'CHROME_BINARY must name an executable browser.' >&2
    exit 1
  fi
  "$CHROME_BINARY" --version
fi
"$PROJECT_ROOT/scripts/php.sh" artisan serve --env=browser --host=127.0.0.1 --port=8001 --no-reload > storage/logs/browser-server.log 2>&1 &
CRM_SERVER_PID=$!
trap 'kill "$CRM_SERVER_PID" 2>/dev/null || true' EXIT
for attempt in {1..50}; do
  if curl --silent --fail http://127.0.0.1:8001/api/v1/health >/dev/null; then break; fi
  if ! kill -0 "$CRM_SERVER_PID" 2>/dev/null; then cat storage/logs/browser-server.log; exit 1; fi
  sleep 0.1
done
selection=()
if [ "$#" -gt 0 ]; then selection+=(--group="$1"); fi
"$PROJECT_ROOT/scripts/php.sh" vendor/bin/phpunit --configuration=phpunit.dusk.xml "${selection[@]}"
