#!/bin/sh

set -eu

fail()
{
    stage=$1
    message=$2

    printf '{"severity":"ERROR","event":"prod_startup_failed","stage":"%s","message":"%s"}\n' \
        "$stage" "$message" >&2
    exit 1
}

require_variable()
{
    variable_name=$1
    variable_value=$2

    if [ -z "$variable_value" ]; then
        fail "validation" "$variable_name is required."
    fi
}

require_writable_directory()
{
    directory=$1

    if [ ! -d "$directory" ] || [ ! -w "$directory" ]; then
        fail "permission" "A required runtime directory is not writable: $directory"
    fi
}

run_artisan_step()
{
    stage=$1
    message=$2
    shift 2

    if ! php artisan "$@"; then
        fail "$stage" "$message"
    fi
}

if [ "${DEMO_MODE:-false}" = "true" ]; then
    fail "validation" "DEMO_MODE must not be true in production."
fi

require_variable APP_KEY "${APP_KEY:-}"
require_variable APP_URL "${APP_URL:-}"
require_variable DB_CONNECTION "${DB_CONNECTION:-}"
require_variable DB_HOST "${DB_HOST:-}"
require_variable DB_DATABASE "${DB_DATABASE:-}"
require_variable DB_USERNAME "${DB_USERNAME:-}"
require_variable DB_PASSWORD "${DB_PASSWORD:-}"

for writable_directory in \
    /app/storage/framework/cache \
    /app/storage/framework/sessions \
    /app/storage/framework/views \
    /app/storage/logs \
    /app/bootstrap/cache
do
    require_writable_directory "$writable_directory"
done

# Cloud Run Jobs mode: pass Artisan arguments directly (e.g., migrate --force,
# drm:send-reminders, db:seed --class=ProductionReferenceSeeder --force, or
# tenant:provision ...). Never runs destructive database commands.
if [ "$#" -gt 0 ]; then
    exec php artisan "$@"
fi

run_artisan_step "cache_clear" "Laravel caches could not be cleared." optimize:clear
run_artisan_step "cache_build" "Laravel caches could not be built." optimize

exec frankenphp run --config /etc/frankenphp/Caddyfile
