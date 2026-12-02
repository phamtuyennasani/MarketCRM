#!/usr/bin/env bash
set -euo pipefail
PROJECT_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
RUNTIME_DIR="$PROJECT_ROOT/.runtime"
mkdir -p "$RUNTIME_DIR"
chmod 700 "$RUNTIME_DIR"
if [ ! -d "$RUNTIME_DIR/mysql/mysql" ]; then
  mysqld --no-defaults --initialize-insecure --datadir="$RUNTIME_DIR/mysql" --log-error="$RUNTIME_DIR/mysql-init.log"
fi
if [ ! -f "$RUNTIME_DIR/mysql.pid" ] || ! kill -0 "$(cat "$RUNTIME_DIR/mysql.pid")" 2>/dev/null; then
  mysqld --no-defaults --datadir="$RUNTIME_DIR/mysql" --socket="$RUNTIME_DIR/mysql.sock" --port=13306 --bind-address=127.0.0.1 --mysqlx=OFF --pid-file="$RUNTIME_DIR/mysql.pid" --log-error="$RUNTIME_DIR/mysql.log" --daemonize
fi
"$PROJECT_ROOT/scripts/php.sh" "$PROJECT_ROOT/scripts/configure-local-database.php"
