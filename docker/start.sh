#!/bin/sh
# Starts the online copy. Refuses to run with a missing secret or the password published in the README.
set -eu
: "${APP_SECRET:?Set APP_SECRET to a long random value}"
: "${SALES_PASSWORD:?Set SALES_PASSWORD, the password for the sales user}"
if [ "$SALES_PASSWORD" = "downlight-demo" ] || [ "${#SALES_PASSWORD}" -lt 12 ]; then
  echo "SALES_PASSWORD must have at least 12 characters and must not be the demo password." >&2
  exit 1
fi
SALES_PASSWORD_HASH=$(php -r 'echo password_hash(getenv("SALES_PASSWORD"), PASSWORD_BCRYPT);')
export SALES_PASSWORD_HASH PORT
unset SALES_PASSWORD
echo "Listen ${PORT}" > /etc/apache2/ports.conf
mkdir -p var
php bin/console cache:clear -q
php bin/console app:setup
chown -R www-data:www-data var
exec apache2-foreground
