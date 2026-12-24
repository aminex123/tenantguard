#!/bin/sh
set -eu

case "${1:-}" in
    12|13) major=$1 ;;
    *) echo 'Usage: sh tests/compatibility.sh 12|13' >&2; exit 2 ;;
esac

adapter=$(cd "$(dirname "$0")/.." && pwd)
consumer=$(mktemp -d)
trap 'rm -rf "$consumer"' EXIT
cd "$consumer"
# Resolve as a consuming application, without the adapter's lock or vendor tree.
unset COMPOSER COMPOSER_VENDOR_DIR
composer init --no-interaction --name=fixture/consumer \
    --require="laravel/framework:^$major.0" --require='dalguard/tenantguard:@dev' \
    --require-dev='phpstan/phpstan:^2.1' --require-dev='ext-pdo_sqlite:*'
composer config repositories.tenantguard path "$adapter"
composer install --no-interaction --no-plugins --no-scripts --prefer-dist
composer check-platform-reqs
composer audit
vendor/bin/phpstan analyse "$adapter/src" --level=6 --no-progress
export TG_TEST_MAJOR="$major" COMPOSER_VENDOR_DIR="$consumer/vendor"
php "$adapter/tests/run.php"
