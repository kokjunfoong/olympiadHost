#!/usr/bin/env bash
# The suite against a throwaway MySQL 8.4. Never reuses local-mysql or any other database.
set -euo pipefail
cd "$(dirname "$0")/.."

name=olym-mysql-suite
port=33098

cleanup() {
  docker rm -f "$name" >/dev/null 2>&1 || true
}
trap cleanup EXIT

docker rm -f "$name" >/dev/null 2>&1 || true
docker run -d --rm --name "$name" --tmpfs /var/lib/mysql \
  -e MYSQL_ALLOW_EMPTY_PASSWORD=yes \
  -e MYSQL_DATABASE=olym \
  -p "127.0.0.1:${port}:3306" \
  mysql:8.4 >/dev/null

ready=0
for _ in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30 31 32 33 34 35 36 37 38 39 40 41 42 43 44 45; do
  if docker exec "$name" mysqladmin ping -h 127.0.0.1 -uroot --silent >/dev/null 2>&1; then
    ready=1
    break
  fi
  sleep 2
done
if [ "$ready" -ne 1 ]; then
  echo "MySQL 8.4 did not become ready on 127.0.0.1:${port}" >&2
  exit 1
fi

export DB_CONNECTION=mysql
export DB_HOST=127.0.0.1
export DB_PORT="$port"
export DB_DATABASE=olym
export DB_USERNAME=root
export DB_PASSWORD=

php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config("database.connections.mysql");
$ok = config("database.default") === "mysql"
    && ($c["host"] ?? null) === "127.0.0.1"
    && (string) ($c["port"] ?? "") === "33098"
    && ($c["database"] ?? null) === "olym"
    && ($c["username"] ?? null) === "root"
    && ($c["password"] ?? null) === "";
if (!$ok) {
    fwrite(STDERR, "Refusing to run: database config is not the throwaway MySQL container\n");
    exit(1);
}
'

php artisan test --parallel --processes=8
