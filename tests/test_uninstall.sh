#!/usr/bin/env bash
# uninstall.sh: what it says it deletes is what goes, and the copy can be updated afterwards. Runs in a scratch clone with a stand-in for php.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d); app="$tmp/my links"; trap 'rm -rf "$tmp"' EXIT
bad=0
check() { if [ "$2" = 1 ]; then echo "ok   $1"; else echo "FAIL $1"; sed 's/^/     /' "$tmp/log"; bad=1; fi; }
gone() { for f in "$@"; do [ ! -e "$app/$f" ] || { echo "still there: $f" >>"$tmp/log"; echo 0; return; }; done; echo 1; }
there() { for f in "$@"; do [ -e "$app/$f" ] || { echo "gone: $f" >>"$tmp/log"; echo 0; return; }; done; echo 1; }
mkdir -p "$tmp/bin"; printf '#!/bin/sh\n:\n' >"$tmp/bin/php"; chmod +x "$tmp/bin/php"
installed() {
  rm -rf "$app"; mkdir -p "$app/storage/app/public/qrcodes" "$app/storage/logs" "$app/storage/framework/sessions" "$app/storage/framework/cache/data/ab" "$app/vendor" "$app/backups"
  cp "$root/uninstall.sh" "$root/.gitignore" "$app/"; : >"$app/artisan"
  for d in app app/public logs framework/sessions framework/cache framework/cache/data; do mkdir -p "$app/storage/$d"; printf '*\n!.gitignore\n' >"$app/storage/$d/.gitignore"; done
  (cd "$app" && git init -q . && git add -Af . && git -c user.name=t -c user.email=t@example.test commit -qm x)
  printf 'DB_CONNECTION=sqlite\nDB_DATABASE=%s/hub.sqlite\n' "$tmp" >"$app/.env"; : >"$tmp/hub.sqlite"
  for f in .env.backup-20260101000000 storage/app/public/qrcodes/a.png storage/logs/laravel.log storage/framework/cache/data/ab/x backups/database-20260101-000000.sqlite vendor/x start.sh; do echo x >"$app/$f"; done
}
run() { (cd "$app" && PATH="$tmp/bin:$PATH" PHP_BIN=php bash ./uninstall.sh --yes "$@" </dev/null) >"$tmp/log" 2>&1; }

installed; run
check "without --purge the data stays" "$([ "$(gone vendor start.sh)" = 1 ] && there .env .env.backup-20260101000000 storage/app/public/qrcodes/a.png backups/database-20260101-000000.sqlite || echo 0)"
installed; run --purge
check "--purge deletes settings, uploads, logs, cache and backups" "$(gone .env .env.backup-20260101000000 storage/app/public/qrcodes storage/logs/laravel.log storage/framework/cache/data/ab backups vendor)"
check "the hub's database stays, and it says so" "$([ -f "$tmp/hub.sqlite" ] && grep -q "Will keep: .*$tmp/hub.sqlite" "$tmp/log" && ! grep -qi 'delete: .*database' "$tmp/log" && echo 1 || echo 0)"
check "no file of the program is gone, so update.sh works" "$([ -z "$(cd "$app" && git status --porcelain --untracked-files=no)" ] && echo 1 || echo 0)"
check "the line to delete the folder can be copied, also with a space in its name" "$(line="$(sed -n 's/.*when you are sure:  //p' "$tmp/log")"; eval "set -- $line"; [ "$#" = 3 ] && [ "$3" = "$app" ] && echo 1 || echo 0)"

# by name: what somebody else put next to it stays, and is listed
installed; mkdir -p "$tmp/disk/photos" "$app/storage/app/backup-temp"; echo x >"$tmp/disk/photos/mine.jpg"; echo x >"$app/storage/app/thesis.doc"; echo x >"$app/backups/holiday.zip"
rm -rf "$app/storage/app/public"; ln -s "$tmp/disk" "$app/storage/app/public"; run --purge
check "files that are not LinkHop's stay" "$(there storage/app/thesis.doc backups/holiday.zip)"
check "and are listed" "$(grep -q "$app/storage/app/thesis.doc" "$tmp/log" && grep -q "$app/backups/holiday.zip" "$tmp/log" && ! grep -q "$app/storage/app/backup-temp" "$tmp/log" && echo 1 || echo 0)"
check "a linked folder keeps what is in it, and it says so" "$([ -f "$tmp/disk/photos/mine.jpg" ] && grep -q "Left alone: .*storage/app/public" "$tmp/log" && echo 1 || echo 0)"
for at in "$app/storage/app/private/hub.sqlite" storage/app/private/hub.sqlite; do
  installed; mkdir -p "$app/storage/app/private"; echo x >"$app/storage/app/private/hub.sqlite"; printf 'DB_CONNECTION=sqlite\nDB_DATABASE="%s"\n' "$at" >"$app/.env"
  r=0; run --purge || r=$?
  check "a database inside storage/ stops --purge before anything is deleted ($([ "$at" = "$app/storage/app/private/hub.sqlite" ] && echo whole || echo short) path)" "$([ "$r" = 1 ] && there .env vendor storage/app/private/hub.sqlite storage/app/public/qrcodes/a.png || echo 0)"
done
exit "$bad"
