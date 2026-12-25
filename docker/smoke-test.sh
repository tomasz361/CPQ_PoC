#!/bin/sh
# Runs a built image the way each host would and checks that it works: smoke-test.sh IMAGE [POSTGRES_URL]
# Without a database address: one copy with SQLite, as on Render.
# With one: two copies on a read-only disk sharing Postgres, as on Vercel.
set -eu
image=$1
db=${2:-}
base=http://127.0.0.1:18080
jar=$(mktemp)
fail() { # one line, in the form GitHub shows on the run's summary page
  logs=$(for c in cpq-a cpq-b; do echo "--- $c"; docker logs $c 2>&1 | tail -12 | cut -c1-400; done)
  printf '::error::%s\n' "$(printf '%s\n%s' "$1" "$logs" | sed 's/%/%25/g' | awk '{printf "%s%%0A", $0}')"
  exit 1
}
clean() { docker rm -f cpq-a cpq-b >/dev/null 2>&1 || true; }
trap 'clean; rm -f "$jar"' EXIT
wait_for() {
  i=0
  until [ "$(curl -s -o /dev/null -w '%{http_code}' "$1")" = "$2" ]; do i=$((i+1)); [ $i -lt 30 ] || fail "$1 did not answer $2"; sleep 1; done
}
start() { # name port, then more docker options
  name=$1; port=$2; shift 2
  docker run -d --name "$name" --add-host host.docker.internal:host-gateway -p "$port:80" \
    -e APP_SECRET=smoke-secret -e SALES_PASSWORD=smoke-test-pass "$@" "$image" >/dev/null
}

if [ -z "$db" ]; then
  if docker run --rm -e APP_SECRET=x -e SALES_PASSWORD=downlight-demo "$image"; then fail "started with the published password"; fi
  start cpq-a 18080 -e SYMFONY_TRUSTED_PROXIES=private_ranges
else
  vercel="--read-only --tmpfs /tmp -e VERCEL=1"
  start cpq-a 18080 $vercel
  wait_for "$base/login" 503
  curl -s "$base/login" | grep -q 'Connect a Postgres database' || fail "missing database is not explained"
  clean
  start cpq-a 18080 $vercel -e DATABASE_URL="$db"
  start cpq-b 18081 $vercel -e DATABASE_URL="$db"
  wait_for http://127.0.0.1:18081/login 200
fi
wait_for "$base/login" 200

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

if [ -n "$db" ]; then
  # Save on one copy, read on the other with the same sign-in.
  csrf=$(web "$base/" | sed -n 's/.*data-csrf="\([^"]*\)".*/\1/p' | head -1)
  url=$(web -H "X-CSRF-Token: $csrf" -H 'Content-Type: application/json' "$base/api/quotes" -d '{"customer":"Shared Ltd","quantity":40,"discount_bp":0,"ral_code":"","selections":{"size":"D95","flux":"F12","cct":"K30","cri":"R80","optic":"B36","control":"DA","ip":"IP20","trim":"FIX","finish":"BLK","emergency":"NOE"}}' | sed -n 's/.*"url":"\([^"]*\)".*/\1/p' | tr -d '\\')
  [ -n "$url" ] || fail "saving a quote"
  web "http://127.0.0.1:18081$url" | grep -q 'Shared Ltd' || fail "the second copy can't see the sign-in or the quote"
  [ "$(web http://127.0.0.1:18081/quotes | grep -o 'Example Hotels Ltd' | wc -l)" = 1 ] || fail "sample quotes were added twice"
fi
[ -n "$db" ] && mode="Postgres, two copies" || mode=SQLite
echo "Container checks passed ($mode)."
