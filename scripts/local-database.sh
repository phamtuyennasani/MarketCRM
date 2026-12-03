#!/usr/bin/env bash
set -euo pipefail
PROJECT_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
RUNTIME_DIR="$PROJECT_ROOT/.runtime"
CRM_MYSQL_VERSION="$(mysqld --version)"
case "$CRM_MYSQL_VERSION" in
  *"Ver 9.6.0 "*) ;;
  *) echo 'MarketCRM requires MySQL 9.6.0; select that server binary before provisioning.' >&2; exit 1 ;;
esac
# Never start a new major version on an older instance's existing data.
if [ -d "$RUNTIME_DIR/mysql/mysql" ] && [ ! -f "$RUNTIME_DIR/mysql-9.6.0.initialized" ]; then
  echo 'Existing MySQL data has no 9.6.0 initialization marker. Restore a backup into a separately managed MySQL 9.6.0 instance; this helper will not upgrade it in place.' >&2
  exit 1
fi
mkdir -p "$RUNTIME_DIR"
chmod 700 "$RUNTIME_DIR"
if [ ! -d "$RUNTIME_DIR/mysql/mysql" ]; then
  mysqld --no-defaults --initialize-insecure --datadir="$RUNTIME_DIR/mysql" --log-error="$RUNTIME_DIR/mysql-init.log"
  touch "$RUNTIME_DIR/mysql-9.6.0.initialized"
fi
if [ ! -f "$RUNTIME_DIR/mysql.pid" ] || ! kill -0 "$(cat "$RUNTIME_DIR/mysql.pid")" 2>/dev/null; then
  mysqld --no-defaults --datadir="$RUNTIME_DIR/mysql" --socket="$RUNTIME_DIR/mysql.sock" --port=13306 --bind-address=127.0.0.1 --mysqlx=OFF --innodb-native-foreign-keys=ON --pid-file="$RUNTIME_DIR/mysql.pid" --log-error="$RUNTIME_DIR/mysql.log" --daemonize
fi
"$PROJECT_ROOT/scripts/php.sh" "$PROJECT_ROOT/scripts/configure-local-database.php"
