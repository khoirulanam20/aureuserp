#!/bin/bash
set -euo pipefail

APP_DIR="/var/www/html"
cd "$APP_DIR"

log() { echo "[aureus-entrypoint] $(date '+%Y-%m-%d %H:%M:%S') $*"; }
fail() { log "ERROR: $*" >&2; exit 1; }

as_app() { HOME=/tmp setpriv --reuid=www-data --regid=www-data --init-groups "$@"; }
artisan() { as_app php artisan "$@" --no-interaction; }

require_env() {
    local key
    for key in "$@"; do
        [ -n "${!key:-}" ] || fail "environment variable ${key} is required."
    done
}

[ -n "${APP_KEY:-}" ] || fail "APP_KEY is required. Generate one with 'php artisan key:generate --show' and keep it stable: changing it breaks sessions and encrypted data."
require_env APP_URL DB_HOST DB_DATABASE DB_USERNAME

export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export DB_CONNECTION="${DB_CONNECTION:-mysql}"
export DB_PORT="${DB_PORT:-3306}"
export DB_PASSWORD="${DB_PASSWORD:-}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"
export LOG_LEVEL="${LOG_LEVEL:-info}"

# Overrides come first so that references such as "${APP_NAME}" further down in
# the template resolve to the value given to the container.
write_env() {
    local key value overridden="" tmp
    tmp=$(mktemp)

    for key in $(sed -nE 's/^#? ?([A-Z][A-Z0-9_]*)=.*/\1/p' .env.example); do
        value="${!key:-}"
        [ -n "$value" ] || continue
        value=$(printf '%s' "$value" | sed -e 's/[\\"$]/\\&/g')
        printf '%s="%s"\n' "$key" "$value" >> "$tmp"
        overridden="${overridden:+${overridden}|}${key}"
    done

    grep -vE "^(${overridden})=" .env.example >> "$tmp"
    install -o root -g www-data -m 640 "$tmp" .env
    rm -f "$tmp"
}

# Prints the number of users, or 0 when the database has not been migrated yet.
count_users() {
    php -r '
        $pdo = new PDO(sprintf("mysql:host=%s;port=%s;dbname=%s", getenv("DB_HOST"), getenv("DB_PORT"), getenv("DB_DATABASE")), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));
        $exists = $pdo->query("SHOW TABLES LIKE \"users\"")->fetchColumn();
        echo $exists ? (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() : 0;
    '
}

wait_for_database() {
    local attempt error=""
    log "Waiting for MySQL at ${DB_HOST}:${DB_PORT}..."
    for attempt in $(seq 1 60); do
        if error=$(php -r '
            try {
                new PDO(sprintf("mysql:host=%s;port=%s;dbname=%s", getenv("DB_HOST"), getenv("DB_PORT"), getenv("DB_DATABASE")), getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 3]);
            } catch (Throwable $e) {
                echo $e->getMessage();
                exit(1);
            }
        ' 2>/dev/null); then
            log "MySQL is reachable."
            return
        fi
        sleep 1
    done
    fail "cannot connect to MySQL at ${DB_HOST}:${DB_PORT}: ${error}"
}

log "Preparing storage and environment..."
# An empty volume hides the directories shipped in the image.
mkdir -p storage/app/public storage/logs \
    storage/framework/cache/data storage/framework/sessions storage/framework/views
chown -R www-data:www-data storage

# Caches left by a previous run of this container would hide environment changes.
rm -f bootstrap/cache/config.php bootstrap/cache/events.php bootstrap/cache/routes-*.php
write_env

wait_for_database

if [ ! -f storage/installed ]; then
    users=$(count_users)

    if [ "$users" -gt 0 ]; then
        # Re-running the installer would seed over live data.
        log "WARNING: storage/installed is missing but the database already has ${users} user(s)."
        log "WARNING: skipping the installer. Check that ${APP_DIR}/storage is a persistent volume."
        as_app sh -c 'echo "Marker restored by the container entrypoint." > storage/installed'
    else
        require_env ADMIN_NAME ADMIN_EMAIL ADMIN_PASSWORD
        log "Installing AureusERP, this can take several minutes..."
        # The installer runs "migrate" without --force, which production blocks.
        APP_ENV=local artisan erp:install --force \
            --admin-name="$ADMIN_NAME" \
            --admin-email="$ADMIN_EMAIL" \
            --admin-password="$ADMIN_PASSWORD"
        [ -f storage/installed ] || fail "erp:install did not complete."
    fi
fi

log "Running pending migrations..."
artisan migrate --force

# Routes stay uncached: plugins register theirs from the database.
log "Refreshing caches..."
artisan storage:link --force
artisan config:cache
artisan view:cache

log "Starting services..."
exec "$@"
