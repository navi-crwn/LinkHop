#!/usr/bin/env bash
# uninstall.sh: what it says it deletes is what goes, and the copy can be updated afterwards. Runs in a scratch clone with a stand-in for php.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
bad=0
check() { if [ "$2" = 1 ]; then echo "ok   $1"; else echo "FAIL $1"; sed 's/^/     /' "$tmp/log"; bad=1; fi; }
gone() { for f in "$@"; do [ ! -e "$tmp/app/$f" ] || { echo "still there: $f" >>"$tmp/log"; echo 0; return; }; done; echo 1; }
there() { for f in "$@"; do [ -e "$tmp/app/$f" ] || { echo "gone: $f" >>"$tmp/log"; echo 0; return; }; done; echo 1; }
mkdir -p "$tmp/bin"; printf '#!/bin/sh\n:\n' >"$tmp/bin/php"; chmod +x "$tmp/bin/php"
installed() {
  rm -rf "$tmp/app"; mkdir -p "$tmp/app/storage/app/public/qrcodes" "$tmp/app/storage/logs" "$tmp/app/storage/framework/sessions" "$tmp/app/storage/framework/cache/data/ab" "$tmp/app/vendor" "$tmp/app/backups"
  cp "$root/uninstall.sh" "$root/.gitignore" "$tmp/app/"; : >"$tmp/app/artisan"
  for d in app app/public logs framework/sessions framework/cache framework/cache/data; do printf '*\n!.gitignore\n' >"$tmp/app/storage/$d/.gitignore"; done
  (cd "$tmp/app" && git init -q . && git add -Af . && git -c user.name=t -c user.email=t@example.test commit -qm x)
  printf 'DB_CONNECTION=sqlite\nDB_DATABASE=%s/hub.sqlite\n' "$tmp" >"$tmp/app/.env"; : >"$tmp/hub.sqlite"
  for f in .env.backup-20260101000000 storage/app/public/qrcodes/a.png storage/logs/laravel.log storage/framework/cache/data/ab/x backups/b.sqlite vendor/x start.sh; do echo x >"$tmp/app/$f"; done
}
run() { (cd "$tmp/app" && PATH="$tmp/bin:$PATH" PHP_BIN=php bash ./uninstall.sh --yes "$@" </dev/null) >"$tmp/log" 2>&1; }

installed; run
check "without --purge the data stays" "$([ "$(gone vendor start.sh)" = 1 ] && there .env .env.backup-20260101000000 storage/app/public/qrcodes/a.png backups/b.sqlite || echo 0)"
installed; run --purge
check "--purge deletes settings, uploads, logs, cache and backups" "$(gone .env .env.backup-20260101000000 storage/app/public/qrcodes storage/logs/laravel.log storage/framework/cache/data/ab backups vendor)"
check "the hub's database stays, and it says so" "$([ -f "$tmp/hub.sqlite" ] && grep -q "Will keep: .*$tmp/hub.sqlite" "$tmp/log" && ! grep -qi 'delete: .*database' "$tmp/log" && echo 1 || echo 0)"
check "no file of the program is gone, so update.sh works" "$([ -z "$(cd "$tmp/app" && git status --porcelain --untracked-files=no)" ] && echo 1 || echo 0)"
exit "$bad"
