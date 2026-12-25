#!/bin/sh
# Runs a built image the way a host would, behind HTTPS, and checks that it works: smoke-test.sh IMAGE
set -eu
image=$1
base=http://127.0.0.1:18080
jar=$(mktemp)
fail() { echo "FAIL: $1"; docker logs cpq-smoke 2>&1 | tail -30; exit 1; }
trap 'docker rm -f cpq-smoke >/dev/null 2>&1; rm -f "$jar"' EXIT

if docker run --rm -e APP_SECRET=x -e SALES_PASSWORD=downlight-demo "$image"; then fail "started with the published password"; fi

docker run -d --name cpq-smoke -p 18080:10000 -e PORT=10000 -e APP_SECRET=smoke-secret \
  -e SALES_PASSWORD=smoke-test-pass -e SYMFONY_TRUSTED_PROXIES=private_ranges "$image" >/dev/null
i=0
until curl -fs -o /dev/null "$base/login"; do i=$((i+1)); [ $i -lt 30 ] || fail "did not start"; sleep 1; done

# The session cookie is Secure, so curl won't send it back over plain HTTP. Pass it by hand.
web() { curl -s -H 'X-Forwarded-Proto: https' -H "Cookie: $cookie" "$@"; }
session() { sed -n 's/^[Ss]et-[Cc]ookie: \(PHPSESSID=[^;]*\).*/\1/p' "$jar" | tail -1; }
sign_in() {
  cookie=
  page=$(web -D "$jar" "$base/login")
  grep -i '^set-cookie: PHPSESSID' "$jar" | grep -qi 'secure' || fail "session cookie is not Secure"
  cookie=$(session)
  token=$(printf '%s' "$page" | sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p')
  web -o /dev/null -D "$jar" --data-urlencode "_csrf_token=$token" -d _username=sales --data-urlencode "_password=$1" "$base/login"
  new=$(session); [ -z "$new" ] || cookie=$new
}
sign_in downlight-demo
[ "$(web -o /dev/null -w '%{http_code}' "$base/quotes")" = 302 ] || fail "accepted the published password"
sign_in smoke-test-pass
web "$base/quotes" | grep -q 'Example Hotels Ltd' || fail "sign-in or sample quotes"
[ "$(web "$base/quotes/1/quotation.pdf" | head -c 5)" = "%PDF-" ] || fail "quotation PDF"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$base/app.css")" = 200 ] || fail "stylesheet"
for path in .env ../.env var/demo.sqlite; do
  if curl -s --path-as-is "$base/$path" | grep -qE 'APP_ENV|SQLite format'; then fail "$path is exposed"; fi
done
echo "Container checks passed."
