#!/bin/sh
# Starts the online copy. Refuses to run with a missing setting or the password published in the README.
set -eu

stop() {
  echo "NOT STARTED: $1" >&2
  [ -n "${VERCEL:-}" ] || exit 1
  # Vercel shows a bare error page when a container exits, so say what is missing instead.
  export PROBLEM="$1" PORT
  exec php -S "0.0.0.0:$PORT" docker/setup-needed.php
}

export DATABASE_URL="${DATABASE_URL:-${POSTGRES_URL:-}}"
[ -n "${APP_SECRET:-}" ] || stop "Add APP_SECRET, a long random value."
[ -n "${SALES_PASSWORD:-}" ] || stop "Add SALES_PASSWORD, the password for the sales user."
if [ "$SALES_PASSWORD" = "downlight-demo" ] || [ "${#SALES_PASSWORD}" -lt 12 ]; then
  stop "SALES_PASSWORD must have at least 12 characters and must not be the demo password."
fi
if [ -n "${VERCEL:-}" ]; then
  [ -n "$DATABASE_URL" ] || stop "Connect a Postgres database, which sets DATABASE_URL. Vercel doesn't keep local files."
  export SYMFONY_TRUSTED_PROXIES="${SYMFONY_TRUSTED_PROXIES:-REMOTE_ADDR}" # only Vercel's proxy can reach the container
fi

SALES_PASSWORD_HASH=$(php -r 'echo password_hash(getenv("SALES_PASSWORD"), PASSWORD_BCRYPT);')
export SALES_PASSWORD_HASH PORT
unset SALES_PASSWORD
php bin/console app:setup || stop "The database could not be prepared. The log has the reason."
[ -n "$DATABASE_URL" ] || chown -R www-data:www-data var
exec apache2-foreground
