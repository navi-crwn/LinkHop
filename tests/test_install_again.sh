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
mods='ctype curl dom fileinfo filter gd hash iconv intl json libxml mbstring openssl pcre PDO pdo_mysql pdo_sqlite session tokenizer xml zip'
newsecret=abcdefghijabcdefghijabcdefghijabcdefghij

fresh() {   # a clone, a hub in $tmp/hub, and stand-ins for the programs
  rm -rf "$tmp/bin" "$tmp/app" "$tmp/hub" "$tmp/hel-hub"; mkdir -p "$tmp/bin" "$tmp/app" "$tmp/hub/database"; rm -f "$tmp/cloned" "$tmp/php"
  stub composer :; stub npm :; stub node 'echo v24.0.0'
  # "git clone" fails, so an unasked download shows; with $tmp/source it copies that folder
  stub git 'case "$*" in *clone*) echo "$*" >>"'"$tmp"'/cloned"; [ -d "'"$tmp"'/source" ] || exit 1; for d in "$@"; do :; done; mkdir -p "$d"; cp -R "'"$tmp"'/source/." "$d/"; exit 0;; esac; echo v1'
  stub php 'mods="'"$mods"'"; echo "$*" >>"'"$tmp"'/php"
case "$*" in
  *PHP_VERSION*) echo 8.4.1 ;;
  -m) for m in ${LK_MODS:-$mods}; do echo $m; done ;;
  *"list --raw"*) echo "hop:app-add x" ;;
  *hop:app-add*) echo '"$newsecret"' ;;
esac'
  cp "$root/install.sh" "$root/.env.example" "$tmp/app/"; : >"$tmp/app/artisan"
  printf 'APP_URL=http://localhost:19200\nAPP_KEY=base64:hubkey\nDB_CONNECTION=sqlite\nDB_DATABASE=%s/hub/database/hub.sqlite\n' "$tmp" >"$tmp/hub/.env"
  : >"$tmp/hub/artisan"; : >"$tmp/hub/database/hub.sqlite"
}
inst() { rc=0; (cd "$tmp/app" && env -i LK_MODS="${LK_MODS:-}" HOP_DB_PASSWORD="${HOP_DB_PASSWORD:-}" HOME="$tmp" PATH="$tmp/bin:$PATH" PHP_BIN=php bash ./install.sh --yes --no-star "$@" </dev/null) >"$tmp/log" 2>&1 || rc=$?; }
has() { grep -qxF "$1" "$tmp/app/.env"; }
all() { [ "$rc" = 0 ] || { echo 0; return; }; for l in "$@"; do has "$l" || { echo "missing: $l" >>"$tmp/log"; echo 0; return; }; done; echo 1; }

fresh; inst --hub existing --hub-dir "$tmp/hub" --port 19201 --admin me@example.test
check "first install" "$(all APP_URL=http://localhost:19201 PUBLIC_URL=http://localhost:19201 LINKHOP_URL=http://localhost:19201 "HOP_HUB_DIR=$tmp/hub" HOP_HUB_URL=http://localhost:19200 "HOP_SSO_SECRET=$newsecret" "DB_DATABASE=$tmp/hub/database/hub.sqlite" DB_QUEUE=linkhop APP_ENV=local MAIL_MAILER=log)"
check "a new .env hides no app of the family" "$(is grep -qE '^(BIOHOP|PIXELHOP)_ENABLED=false' "$tmp/app/.env" | tr 01 10)"
echo 'APP_KEY=base64:mine' >"$tmp/key"; sed -i.bak 's#^APP_KEY=.*#APP_KEY=base64:mine#' "$tmp/app/.env"; cp "$tmp/app/.env" "$tmp/before"; rm -f "$tmp/php"

inst
check "again with no flags: works, and .env stays as it was" "$([ "$rc" = 0 ] && is cmp "$tmp/before" "$tmp/app/.env" || echo 0)"
check "no second hub is installed" "$([ ! -e "$tmp/cloned" ] && [ ! -e "$tmp/hel-hub" ] && echo 1 || echo 0)"
check "the hub hears the same port" "$(is grep -q -- '--url http://localhost:19201 .*--port 19201' "$tmp/php")"
check "start.sh keeps the port" "$(is grep -q -- '--port=19201 ' "$tmp/app/start.sh")"

inst --port 19211
check "--port moves the server, its address and what the hub knows" "$([ "$(all APP_URL=http://localhost:19211 PUBLIC_URL=http://localhost:19211 LINKHOP_URL=http://localhost:19211)" = 1 ] && is grep -q -- '--url http://localhost:19211 .*--port 19211' "$tmp/php" || echo 0)"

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
# what is missing is named, with the package that brings it, before anything is downloaded
fresh; LK_MODS="$(echo "$mods" | sed 's/ gd / /; s/ zip$//')" inst --hub existing --hub-dir "$tmp/hub"
check "gd and zip missing: named, with their packages" "$([ "$rc" = 1 ] && is grep -qzE 'extensions missing: gd zip.*php-gd php-zip' "$tmp/log" || echo 0)"
fresh; LK_MODS="$(echo "$mods" | sed 's/ pdo_sqlite / /')" inst --hub existing --hub-dir "$tmp/hub"
check "no SQLite driver: says so and names its package" "$([ "$rc" = 1 ] && is grep -q 'sudo apt install php-sqlite3 ' "$tmp/log" || echo 0)"

# the script on its own, an empty folder: it downloads LinkHop there and starts without any .env
fresh; mkdir -p "$tmp/source" "$tmp/empty"; cp "$root/install.sh" "$root/.env.example" "$tmp/source/"; : >"$tmp/source/artisan"; rm "$tmp/app/.env.example" "$tmp/app/artisan"
inst --dir "$tmp/empty" --hub existing --hub-dir "$tmp/hub" --port 19201
check "first install in an empty folder" "$([ "$rc" = 0 ] && is grep -qxF APP_URL=http://localhost:19201 "$tmp/empty/.env" || echo 0)"
rm -rf "$tmp/source" "$tmp/empty"

# a password with a quote, a backslash and a dollar sign: written so that Laravel reads the same password, and still so after
# a second run. Straight from the file: get_env would undo a fault of set_env.
pass='a\b"c$d'; line='DB_PASSWORD="a\\b\"c\$d"'
fresh; HOP_DB_PASSWORD="$pass" inst --hub existing --hub-url https://hub.example.test --hub-secret "$secret" --db mysql --db-host db.example.test --db-name hop --db-user hop --url https://links.example.test
check "a password like $pass is written whole" "$([ "$rc" = 0 ] && has "$line" && echo 1 || echo 0)"
inst; check "and stays so when install.sh runs again" "$([ "$rc" = 0 ] && has "$line" && echo 1 || echo 0)"
for f in install update uninstall; do   # the three scripts carry the same two functions
  sed -n '/^cleanup_env_tmp()/p; /^set_env()/,/^}/p; /^get_env()/,/^}/p' "$root/$f.sh" >"$tmp/fn"; rm -f "$tmp/x"
  r="$(cd "$tmp" && P="$pass" bash -c 'set -eu; set -o pipefail; _ENV_TMP=""; . ./fn; v="$(get_env x A)"; [ -z "$v" ]; printf "DB_PASSWORD=\n" >x; set_env x DB_PASSWORD "$P"; [ "$(get_env x DB_PASSWORD)" = "$P" ]; cat x' 2>&1 || true)"
  echo "$r" >"$tmp/log"; check "$f.sh: no .env yet is no error, and the password goes in and out whole" "$([ "$r" = "$line" ] && echo 1 || echo 0)"
  printf '# MODE=off goes without it.\nMODE=on\n#OTHER=\n' >"$tmp/x"   # a sentence about a setting is not the setting
  (cd "$tmp" && bash -c 'set -eu; _ENV_TMP=""; . ./fn; set_env x MODE off; set_env x OTHER yes; set_env x NEW 1') 2>/dev/null; cp "$tmp/x" "$tmp/log"
  check "$f.sh: changes the line in use, not a comment above it" "$([ "$(cat "$tmp/x")" = "$(printf '# MODE=off goes without it.\nMODE=off\nOTHER=yes\nNEW=1')" ] && echo 1 || echo 0)"
done

# the hub's database is not there (its disk is not connected): no empty one takes its place
fresh; inst --hub existing --hub-dir "$tmp/hub"; cp "$tmp/app/.env" "$tmp/before"; mv "$tmp/hub/database" "$tmp/away"; rm -f "$tmp/php"; inst
check "the hub's database is missing: stops before anything changes" "$([ "$rc" = 1 ] && grep -q "$tmp/hub/database/hub.sqlite is not there" "$tmp/log" && [ ! -e "$tmp/hub/database" ] && cmp -s "$tmp/before" "$tmp/app/.env" && ! grep -q 'migrate\|app-add' "$tmp/php" && echo 1 || echo 0)"
rm -rf "$tmp/away"

# the helpers that the three scripts share, where a program is missing or does not see everything
for f in install update uninstall; do
  sed -n '/^have()/p; /^rand_hex()/p; /^port_free()/,/^}/p' "$root/$f.sh" >"$tmp/fn"
  mkdir -p "$tmp/few"; for c in od tr; do ln -sf "$(command -v "$c")" "$tmp/few/$c"; done
  r="$(PATH="$tmp/few" "$BASH" -c 'set -eu; set -o pipefail; . "$1"; a="$(rand_hex 32)"; b="$(rand_hex 32)"; [ "$a" != "$b" ]; echo "$a"' _ "$tmp/fn" 2>&1 || true)"; echo "$r" >"$tmp/log"
  check "$f.sh: a secret without openssl has 64 signs" "$(is grep -qxE '[0-9a-f]{64}' "$tmp/log")"
done

# the check against bots: off without keys, on with them, and the made-up keys of older installs go
fresh; inst --hub existing --hub-dir "$tmp/hub"; check "without captcha keys the check is switched off on purpose" "$(all TURNSTILE_ENABLED=false 'TURNSTILE_SITE_KEY=')"
sed -i.bak 's/^TURNSTILE_ENABLED=.*//; s/^TURNSTILE_SITE_KEY=.*/TURNSTILE_SITE_KEY=your-turnstile-site-key/; s/^TURNSTILE_SECRET_KEY=.*/TURNSTILE_SECRET_KEY=your-turnstile-secret-key/' "$tmp/app/.env"; inst
check "the made-up keys of an older install are taken out" "$([ "$rc" = 0 ] && ! grep -q your-turnstile "$tmp/app/.env" && has TURNSTILE_ENABLED=false && echo 1 || echo 0)"
sed -i.bak 's/^TURNSTILE_ENABLED=.*/TURNSTILE_ENABLED=true/; s/^TURNSTILE_SITE_KEY=.*/TURNSTILE_SITE_KEY=mine/; s/^TURNSTILE_SECRET_KEY=.*/TURNSTILE_SECRET_KEY=mine2/' "$tmp/app/.env"; inst
check "real keys stay" "$(all TURNSTILE_ENABLED=true TURNSTILE_SITE_KEY=mine TURNSTILE_SECRET_KEY=mine2)"

# older installers hid BioHop and PixelHop for everybody; a line that somebody wrote later stays
fresh; inst --hub existing --hub-dir "$tmp/hub"; sed -i.bak '/^DB_QUEUE=/d; s/^BIOHOP_ENABLED=.*/BIOHOP_ENABLED=false/; s/^PIXELHOP_ENABLED=.*/PIXELHOP_ENABLED=false/' "$tmp/app/.env"; inst
check "an older .env hides no app any more" "$(all BIOHOP_ENABLED=true PIXELHOP_ENABLED=true DB_QUEUE=linkhop)"
sed -i.bak 's/^BIOHOP_ENABLED=.*/BIOHOP_ENABLED=false/; s/^PIXELHOP_ENABLED=.*/PIXELHOP_ENABLED=false/' "$tmp/app/.env"; inst
check "an app that you leave out stays out" "$(all BIOHOP_ENABLED=false PIXELHOP_ENABLED=false)"

# lines to copy, for a folder with a space and a percent sign in its name; and start.sh next to a copy that still runs
fresh; mkdir -p "$tmp/my 50% links"; cp -R "$tmp/app/." "$tmp/my 50% links/"
rc=0; (cd "$tmp/my 50% links" && env -i LK_MODS="" HOME="$tmp" PATH="$tmp/bin:$PATH" PHP_BIN=php NO_FAMILY=1 bash ./install.sh --yes --no-star --hub existing --hub-dir "$tmp/hub" --port 19202 </dev/null) >"$tmp/log" 2>&1 || rc=$?
line="$(sed -n 's/.*Start it:[^c]*\(cd .*\) && .*/\1/p' "$tmp/log")"
check "the line to start it can be copied" "$([ "$rc" = 0 ] && (eval "$line" && [ "$(pwd -P)" = "$(cd "$tmp/my 50% links" && pwd -P)" ]) && echo 1 || echo 0)"
line="$(sed -n 's/.*cron line:.*\* \(cd .*\) && .*/\1/p' "$tmp/log")"   # cron turns \% into % before the shell sees the line
check "so can the cron line" "$(case "$line" in *\\%*) (eval "$(printf '%s' "$line" | sed 's/\\%/%/g')" && [ "$(pwd -P)" = "$(cd "$tmp/my 50% links" && pwd -P)" ]) && echo 1 || echo 0 ;; *) echo 0 ;; esac)"
if command -v python3 >/dev/null; then
  (cd "$tmp" && exec python3 -m http.server 19202 --bind 127.0.0.1 >/dev/null 2>&1) & old=$!; for i in 1 2 3 4 5 6 7 8 9 10; do (exec 3<>/dev/tcp/127.0.0.1/19202) 2>/dev/null && break; sleep 0.3; done
  printf '#!/bin/sh\nexit 1\n' >"$tmp/few/lsof"; chmod +x "$tmp/few/lsof"   # lsof does not see the program of another user
  for f in install update uninstall; do
    sed -n '/^have()/p; /^port_free()/,/^}/p' "$root/$f.sh" >"$tmp/fn"; : >"$tmp/log"
    check "$f.sh: a port that lsof does not see is still in use, another one is free" "$(PATH="$tmp/few:$PATH" "$BASH" -c '. "$1"; ! port_free 19202 && port_free 19204' _ "$tmp/fn" && echo 1 || echo 0)"
  done
  rc=0; (cd "$tmp/my 50% links" && env -i LK_MODS="" HOME="$tmp" PATH="$tmp/bin:$PATH" PHP_BIN=php NO_FAMILY=1 bash ./install.sh --yes --no-star </dev/null) >"$tmp/log" 2>&1 || rc=$?
  check "install.sh next to a copy that still runs says that the old one answers" "$([ "$rc" = 0 ] && grep -q 'Port 19202 is in use.*until then the old copy answers' "$tmp/log" && echo 1 || echo 0)"
  : >"$tmp/php"; rc=0; (cd / && PATH="$tmp/bin:$PATH" bash "$tmp/my 50% links/start.sh") >"$tmp/log" 2>&1 || rc=$?; kill "$old" 2>/dev/null || true
  check "start.sh next to a copy that still runs: says so and starts nothing" "$([ "$rc" = 1 ] && grep -q 'already answers on port 19202' "$tmp/log" && [ ! -s "$tmp/php" ] && echo 1 || echo 0)"
fi
exit "$bad"
