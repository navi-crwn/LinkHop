#!/usr/bin/env bash
# update.sh: a missing database stops it before anything changes, and it says so when an older copy still runs.
# Runs in a scratch clone with stand-ins for php, composer, node and npm: nothing is downloaded.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d); old=''; trap '[ -z "$old" ] || kill "$old" 2>/dev/null; rm -rf "$tmp"' EXIT
bad=0; app="$tmp/my links"; port=19203
check() { if [ "$2" = 1 ]; then echo "ok   $1"; else echo "FAIL $1"; sed 's/^/     /' "$tmp/log"; bad=1; fi; }
stub() { printf '#!/bin/sh\n%s\n' "$2" >"$tmp/bin/$1"; chmod +x "$tmp/bin/$1"; }
g() { git -c user.name=t -c user.email=t@example.test -c init.defaultBranch=main "$@"; }
mkdir -p "$tmp/bin" "$tmp/source"
stub composer :; stub npm :; stub node 'echo v24.0.0'; stub sqlite3 'case "$*" in *integrity*) echo ok ;; *.backup*) f=${2#*\'"'"'}; : >"${f%\'"'"'}" ;; esac'
stub php 'echo "$*" >>"'"$tmp"'/php"; [ ! -e "'"$tmp"'/broken" ] || case "$*" in *VACUUM*|*migrate*) exit 1 ;; esac; case "$*" in *PHP_VERSION*) echo 8.4.1 ;; -m) printf "pdo_sqlite\n" ;; esac'
cp "$root/update.sh" "$root/.gitignore" "$tmp/source/"; : >"$tmp/source/artisan"
(cd "$tmp/source" && g init -q && g add -A && g commit -qm one); g clone -q "$tmp/source" "$app"
(cd "$tmp/source" && echo new >news && g add -A && g commit -qm two)
printf 'APP_KEY=base64:mine\nDB_CONNECTION=sqlite\nDB_DATABASE="%s/disk/hub.sqlite"\nBIOHOP_ENABLED=false\nPIXELHOP_ENABLED=false\n' "$tmp" >"$app/.env"
printf 'php artisan serve --host=127.0.0.1 --port=%s &\n' "$port" >"$app/start.sh"
run() { rc=0; : >"$tmp/php"; (cd "$app" && env -i HOME="$tmp" PATH="$tmp/bin:$PATH" PHP_BIN=php bash ./update.sh --yes "$@" </dev/null) >"$tmp/log" 2>&1 || rc=$?; }

run
check "the database is not there: stops, and nothing is changed" "$([ "$rc" = 1 ] && grep -q "$tmp/disk/hub.sqlite is not there" "$tmp/log" && [ ! -e "$app/news" ] && [ ! -e "$tmp/disk" ] && ! grep -q 'migrate\|down' "$tmp/php" && echo 1 || echo 0)"
run --no-backup
check "also with --no-backup" "$([ "$rc" = 1 ] && [ ! -e "$app/news" ] && ! grep -q migrate "$tmp/php" && echo 1 || echo 0)"
mkdir "$tmp/disk"; echo data >"$tmp/disk/hub.sqlite"
if command -v python3 >/dev/null; then
  (cd "$tmp" && exec python3 -m http.server "$port" --bind 127.0.0.1 >/dev/null 2>&1) & old=$!
  for _ in 1 2 3 4 5 6 7 8 9 10; do (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null && break; sleep 0.3; done
  run
  check "shows the apps that an older installer hid" "$(grep -qx BIOHOP_ENABLED=true "$app/.env" && grep -qx PIXELHOP_ENABLED=true "$app/.env" && echo 1 || echo 0)"
  check "updates, and says that the copy from before still runs without its worker" "$([ "$rc" = 0 ] && [ -e "$app/news" ] && grep -q "still answers on port $port, and its queue worker has stopped" "$tmp/log" && echo 1 || echo 0)"
  kill "$old"; wait "$old" 2>/dev/null || true; old=''
fi
sed -i.bak 's/^BIOHOP_ENABLED=.*/BIOHOP_ENABLED=false/; s/^PIXELHOP_ENABLED=.*/PIXELHOP_ENABLED=false/' "$app/.env"
run
check "nothing runs: no such warning, and BioHop left out on purpose stays out" "$([ "$rc" = 0 ] && grep -qx BIOHOP_ENABLED=false "$app/.env" && grep -q migrate "$tmp/php" && ! grep -q 'still answers' "$tmp/log" && grep -q 'start it again' "$tmp/log" && echo 1 || echo 0)"

# the tables cannot be updated, and only a plain copy was possible: the steps back name the copy and its -wal file
stub sqlite3 'exit 1'; : >"$tmp/broken"; echo wal >"$tmp/disk/hub.sqlite-wal"; (cd "$tmp/source" && echo newer >news && g commit -qam three); run
line="$(sed -n 's/.*Restore the database:  \(.*\)   (stop.*/\1/p' "$tmp/log")"; copy="$(cd "$app" && ls -t backups/database-*.sqlite | sed -n 1p)"; db="$(printf %q "$tmp/disk/hub.sqlite")"
check "a failed update: the copy is whole, and the steps back are right" "$([ "$rc" = 1 ] && [ "$(cat "$app/$copy-wal")" = wal ] && [ "$line" = "rm -f $db-wal $db-shm && cp $copy $db && cp $copy-wal $db-wal" ] && echo 1 || { echo "$line" >>"$tmp/log"; echo 0; })"
exit "$bad"
