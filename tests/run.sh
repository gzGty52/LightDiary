#!/usr/bin/env bash
# Run only disposable containers in an isolated network namespace. No host port is published.
set -euo pipefail
cd "$(dirname "$0")/.."
driver="${1:-sqlite}"
case "$driver" in sqlite|mysql) ;; *) echo 'Usage: tests/run.sh [sqlite|mysql]' >&2; exit 2 ;; esac
export TYPECHO_USER_PASSWORD="$(openssl rand -hex 18)"
export DIARY_TEST_CONTAINER="lightdiary-test-$(openssl rand -hex 6)"
db="${DIARY_TEST_CONTAINER}-db"
containers=()
cleanup() {
  for container in "${containers[@]}"; do
    docker stop --time 3 "$container" >/dev/null || true
  done
}
trap cleanup EXIT
network=none
config=(-e TYPECHO_DB_ADAPTER=Pdo_SQLite -e TYPECHO_DB_FILE=/app/usr/diary.db)
if [[ "$driver" == mysql ]]; then
  export MYSQL_PASSWORD="$(openssl rand -hex 18)" MYSQL_ROOT_PASSWORD="$(openssl rand -hex 18)"
  export TYPECHO_DB_PASSWORD="$MYSQL_PASSWORD"
  docker run --rm -d --name "$db" --network none --tmpfs /var/lib/mysql:rw,size=768m \
    -e MYSQL_DATABASE=diary_test -e MYSQL_USER=diary_test -e MYSQL_PASSWORD -e MYSQL_ROOT_PASSWORD \
    mysql:8.0 --bind-address=127.0.0.1 --mysqlx=OFF --performance-schema=OFF
  containers+=("$db")
  for i in {1..100}; do
    if docker exec "$db" sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -h127.0.0.1 -udiary_test -D diary_test -e "SELECT version()"' 2>/dev/null; then break; fi
    sleep .5
  done
  network="container:$db"
  config=(-e TYPECHO_DB_ADAPTER=Pdo_Mysql -e TYPECHO_DB_HOST=127.0.0.1 -e TYPECHO_DB_PORT=3306
          -e TYPECHO_DB_USER=diary_test -e TYPECHO_DB_PASSWORD -e TYPECHO_DB_DATABASE=diary_test
          -e TYPECHO_DB_PREFIX=qa_ -e TYPECHO_DB_CHARSET=utf8mb4 -e TYPECHO_DB_ENGINE=InnoDB)
fi
name="$DIARY_TEST_CONTAINER"
docker run --rm -d --name "$name" --network "$network" \
  -v "$PWD/tests/http-fixture.php:/tmp/fixture.php:ro" -v "$PWD/usr:/opt/diary:ro" -e TYPECHO_INSTALL=1 \
  "${config[@]}" -e TYPECHO_SITE_URL=http://127.0.0.1:20109 -e TYPECHO_USER_NAME=testsite \
  -e TYPECHO_USER_PASSWORD -e TYPECHO_USER_MAIL=test@example.com \
  --entrypoint bash joyqi/typecho:1.3.0-php8.2-apache -ec '
   init_typecho cli </dev/null >/tmp/init.log
   ln -s /opt/diary/plugins/FilmDiary /app/usr/plugins/FilmDiary
   ln -s /opt/diary/themes/LightDiary /app/usr/themes/LightDiary
   exec su -p www-data -s /bin/bash -c "php -d auto_prepend_file=/tmp/fixture.php -S 127.0.0.1:20109 -t /app"'
containers=("$name" "${containers[@]}")
for i in {1..40}; do
  if docker exec "$name" curl -sf http://127.0.0.1:20109/admin/login.php >/dev/null; then break; fi
  sleep .25
done
docker exec "$name" sh -ec 'for f in /opt/diary/*/*/*.php; do php -l "$f"; done'
docker exec -u www-data -i "$name" php -d zend.assertions=1 -d assert.exception=1 < tests/tmdb.php
python3 tests/site.py
node tests/browser.cjs
node tests/recommend.cjs
