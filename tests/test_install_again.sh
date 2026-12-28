#!/usr/bin/env bash
# install.sh run again over an install: the hub, database, address, port, mail and keys stay, unless a flag says
# otherwise. Runs in a scratch folder with stand-ins for php, composer, node, npm and git: nothing is downloaded, no hub is asked.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
bad=0
check() { if [ "$2" = 1 ]; then echo "ok   $1"; else echo "FAIL $1"; sed 's/^/     /' "$tmp/log"; bad=1; fi; }
is() { if "$@" >/dev/null 2>&1; then echo 1; else echo 0; fi; }
stub() { printf '#!/bin/sh\n%s\n' "$2" >"$tmp/bin/$1"; chmod +x "$tmp/bin/$1"; }
secret=0123456789012345678901234567890123456789
newsecret=abcdefghijabcdefghijabcdefghijabcdefghij

fresh() {   # a clone, a hub in $tmp/hub, and stand-ins for the programs
  rm -rf "$tmp/bin" "$tmp/app" "$tmp/hub" "$tmp/hel-hub"; mkdir -p "$tmp/bin" "$tmp/app" "$tmp/hub/database"; rm -f "$tmp/cloned" "$tmp/php"
  stub composer :; stub npm :; stub node 'echo v24.0.0'
  stub git 'case "$*" in *clone*) echo "$*" >>"'"$tmp"'/cloned"; exit 1;; esac; echo v1'
  stub php 'echo "$*" >>"'"$tmp"'/php"
case "$*" in
  *PHP_VERSION*) echo 8.4.1 ;;
  -m) for m in mbstring openssl pdo tokenizer xml ctype fileinfo curl dom intl; do echo $m; done ;;
  *"list --raw"*) echo "hop:app-add x" ;;
  *hop:app-add*) echo '"$newsecret"' ;;
esac'
  cp "$root/install.sh" "$root/.env.example" "$tmp/app/"; : >"$tmp/app/artisan"
  printf 'APP_URL=http://localhost:18930\nAPP_KEY=base64:hubkey\nDB_CONNECTION=sqlite\nDB_DATABASE=%s/hub/database/hub.sqlite\n' "$tmp" >"$tmp/hub/.env"
  : >"$tmp/hub/artisan"; : >"$tmp/hub/database/hub.sqlite"
}
inst() { rc=0; (cd "$tmp/app" && env -i HOME="$tmp" PATH="$tmp/bin:$PATH" PHP_BIN=php bash ./install.sh --yes --no-star "$@" </dev/null) >"$tmp/log" 2>&1 || rc=$?; }
has() { grep -qxF "$1" "$tmp/app/.env"; }
all() { [ "$rc" = 0 ] || { echo 0; return; }; for l in "$@"; do has "$l" || { echo "missing: $l" >>"$tmp/log"; echo 0; return; }; done; echo 1; }

fresh; inst --hub existing --hub-dir "$tmp/hub" --port 18931 --admin me@example.test
check "first install" "$(all APP_URL=http://localhost:18931 PUBLIC_URL=http://localhost:18931 LINKHOP_URL=http://localhost:18931 "HOP_HUB_DIR=$tmp/hub" HOP_HUB_URL=http://localhost:18930 "HOP_SSO_SECRET=$newsecret" "DB_DATABASE=$tmp/hub/database/hub.sqlite" DB_QUEUE=linkhop APP_ENV=local MAIL_MAILER=log)"
echo 'APP_KEY=base64:mine' >"$tmp/key"; sed -i.bak 's#^APP_KEY=.*#APP_KEY=base64:mine#' "$tmp/app/.env"; cp "$tmp/app/.env" "$tmp/before"; rm -f "$tmp/php"

inst
check "again with no flags: works, and .env stays as it was" "$([ "$rc" = 0 ] && is cmp "$tmp/before" "$tmp/app/.env" || echo 0)"
check "no second hub is installed" "$([ ! -e "$tmp/cloned" ] && [ ! -e "$tmp/hel-hub" ] && echo 1 || echo 0)"
check "the hub hears the same port" "$(is grep -q -- '--url http://localhost:18931 .*--port 18931' "$tmp/php")"
check "start.sh keeps the port" "$(is grep -q -- '--port=18931 ' "$tmp/app/start.sh")"

inst --port 18941
check "--port moves the server, its address and what the hub knows" "$([ "$(all APP_URL=http://localhost:18941 PUBLIC_URL=http://localhost:18941 LINKHOP_URL=http://localhost:18941)" = 1 ] && is grep -q -- '--url http://localhost:18941 .*--port 18941' "$tmp/php" || echo 0)"

sed -i.bak 's#^PUBLIC_URL=.*#PUBLIC_URL=https://s.example.test#' "$tmp/app/.env"; inst --url https://links.example.test
check "--url changes the address, and leaves another domain for short links alone" "$(all APP_URL=https://links.example.test PUBLIC_URL=https://s.example.test LINKHOP_URL=https://links.example.test APP_ENV=production SESSION_SECURE_COOKIE=true)"

# a hub on another computer, its database on MariaDB, and characters that need care
fresh; cat >"$tmp/app/.env" <<ENV
APP_NAME="My links"
APP_KEY=base64:mine
APP_URL=https://links.example.test
PUBLIC_URL=https://s.example.test
HOP_HUB_URL=https://hub.example.test
HOP_SSO_SECRET=$secret
HOP_HUB_APP_KEY=base64:hubkey
DB_CONNECTION=mariadb
DB_HOST=db.example.test
DB_PORT=3307
DB_DATABASE=hop
DB_USERNAME=hop
DB_PASSWORD="p\\\$a\"s\\\\s #1"
DB_QUEUE=mine
MAIL_MAILER=smtp
MAIL_HOST=mail.example.test
MAIL_PORT=2525
MAIL_USERNAME=me
MAIL_PASSWORD=mailpass
MAIL_FROM_ADDRESS=me@example.test
ENV
cp "$tmp/app/.env" "$tmp/before"; inst
check "a hub on another computer: kept, with its secret and its database" "$([ "$rc" = 0 ] && [ ! -e "$tmp/cloned" ] && is sh -c "grep -v '^HOP_APP=' '$tmp/app/.env' | cmp - '$tmp/before'" || echo 0)"
check "the database is asked with the password as it is" "$(is grep -qF 'db.example.test 3307 hop hop' "$tmp/php")"

fresh; inst --hub new --db mysql
check "a new hub with --db mysql: refused, nothing downloaded" "$([ "$rc" = 1 ] && [ ! -e "$tmp/cloned" ] && is grep -q 'install the hub first with its own install.sh --db mysql' "$tmp/log" || echo 0)"
for o in --port --hub-url --db --mail-host; do
  fresh; inst "$o"
  check "$o without a value: says so and stops" "$([ "$rc" = 2 ] && is grep -q -- "$o needs a value" "$tmp/log" || echo 0)"
done
exit "$bad"
