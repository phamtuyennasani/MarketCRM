#!/usr/bin/env bash
set -euo pipefail
CRM_PHP="${CRM_PHP_BINARY:-php}"
if [ "$("$CRM_PHP" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')" != '8.4' ]; then
  if [ -z "${CRM_PHP_BINARY:-}" ] && command -v php84 >/dev/null 2>&1; then
    CRM_PHP=php84
  else
    echo 'MarketCRM requires PHP 8.4. Set CRM_PHP_BINARY to a compatible PHP executable.' >&2
    exit 1
  fi
fi
exec "$CRM_PHP" "$@"
