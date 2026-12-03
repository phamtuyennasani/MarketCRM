#!/usr/bin/env bash
set -euo pipefail
script_dir="$(CDPATH='' cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
php_binary="${CRM_PHP_BINARY:-php}"
exec "$php_binary" "$script_dir/backup-restore-check.php" "$@"
