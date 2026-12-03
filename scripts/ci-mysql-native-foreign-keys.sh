#!/usr/bin/env bash
set -euo pipefail

# Only the GitHub Actions job-owned service may be configured and restarted.
container_id="${1:?Pass job.services.mysql.id}"
expected_owner="${2:?Pass run_id-run_attempt-core, full, browser-core or browser-full}"
if [[ ! "$container_id" =~ ^[a-f0-9]{12,64}$ ]] || [[ ! "$expected_owner" =~ ^[0-9]+-[0-9]+-(core|full|browser|browser-core|browser-full)$ ]]; then
  echo 'Invalid CI MySQL service identity.' >&2
  exit 1
fi
actual_image="$(docker inspect --format '{{.Config.Image}}' "$container_id")"
actual_owner="$(docker inspect --format '{{index .Config.Labels "marketcrm.ci.owner"}}' "$container_id")"
if [[ "$actual_image" != 'mysql:9.6.0' ]] || [[ "$actual_owner" != "$expected_owner" ]]; then
  echo 'Refusing to configure a container outside this job-owned MySQL 9.6.0 service.' >&2
  exit 1
fi

# The official Oracle Linux image includes this directory from /etc/my.cnf.
# Fail if that image contract changes, instead of claiming an unused file works.
docker exec --user 0 "$container_id" sh -eu -c '
  grep -Eq "^!includedir[[:space:]]+/etc/mysql/conf.d/?[[:space:]]*$" /etc/my.cnf
  test -d /etc/mysql/conf.d
  umask 022
  printf "[mysqld]\ninnodb_native_foreign_keys=ON\n" > /etc/mysql/conf.d/marketcrm-native-foreign-keys.cnf
'
docker restart "$container_id" >/dev/null

for ((attempt=0; attempt<60; attempt++)); do
  # The password stays in the container environment, never in argv or output.
  if actual="$(docker exec "$container_id" sh -eu -c '
    test -n "$MYSQL_ROOT_PASSWORD"
    MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql --protocol=socket --user=root --batch --skip-column-names --execute="SELECT VERSION(), @@GLOBAL.innodb_native_foreign_keys, @@SESSION.foreign_key_checks"
  ' 2>/dev/null)"; then
    if [[ "$actual" == $'9.6.0\t1\t1' ]]; then
      echo 'Job-owned MySQL 9.6.0 verified: native foreign keys ON; session checks 1.'
      exit 0
    fi
    echo 'Job-owned MySQL did not satisfy the native foreign-key preflight after restart.' >&2
    exit 1
  fi
  sleep 2
done
echo 'Job-owned MySQL did not become ready after its native foreign-key restart.' >&2
exit 1
