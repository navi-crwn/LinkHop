#!/usr/bin/env bash
# LinkHop: uninstall. Run it in the folder where LinkHop is installed. --help lists the options.
APP='LinkHop'; SLUG='linkhop'; HOP_SLUG='linkhop'; HUB_KEY='HOP_HUB_URL'; REPO='LinkHop'; PORT_DEFAULT=8001
# ---------------------------------------------------------------------------
# Shared helpers (the same in every HOP installer). Plain bash 3.2+, no extras.
# ---------------------------------------------------------------------------
set -eu
set -o pipefail

if [ -t 1 ]; then
  B=$'\033[1m'; D=$'\033[2m'; R=$'\033[31m'; G=$'\033[32m'; Y=$'\033[33m'; C=$'\033[36m'; Z=$'\033[0m'
else
  B=''; D=''; R=''; G=''; Y=''; C=''; Z=''
fi
say()  { printf '%s\n' "$*"; }
hdr()  { printf '\n%s== %s ==%s\n' "$B" "$*" "$Z"; }
ok()   { printf ' %s✓%s %s\n' "$G" "$Z" "$*"; }
warn() { printf ' %s!%s %s\n' "$Y" "$Z" "$*" >&2; }
bad()  { printf ' %s✗%s %s\n' "$R" "$Z" "$*" >&2; }
die()  { bad "$*"; exit 1; }
have() { command -v "$1" >/dev/null 2>&1; }

# PHP_BIN runs artisan and composer. Set PHP_BIN=/path/to/php to choose; by default php8.3 when it
# is installed (the version the apps run on), otherwise php.
if [ -z "${PHP_BIN:-}" ]; then if have php8.3; then PHP_BIN=php8.3; else PHP_BIN=php; fi; fi
composer_run() { "$PHP_BIN" "$(command -v composer)" "$@"; }

YES=0; DRY=0; STAR=ask; INTERACTIVE=0
[ -t 0 ] && INTERACTIVE=1
# Run through "curl ... | bash": stdin is the script, so ask on the terminal instead.
claim_tty() {
  [ "$INTERACTIVE" = 1 ] && return 0
  case " $* " in *" --yes "*|*" -y "*) return 0 ;; esac
  if (: </dev/tty) 2>/dev/null; then exec </dev/tty; INTERACTIVE=1; fi
}

# ask VAR "Question" "default": skips the question when VAR is already set
# (by a flag or the environment), and takes the default with --yes.
ask() {
  local var="$1" q="$2" def="${3-}" cur reply
  eval "cur=\${$var-}"
  [ -n "$cur" ] && return 0
  if [ "$YES" = 1 ] || [ "$INTERACTIVE" = 0 ]; then eval "$var=\$def"; return 0; fi
  if [ -n "$def" ]; then printf ' %s?%s %s %s[%s]%s ' "$C" "$Z" "$q" "$D" "$def" "$Z"; else printf ' %s?%s %s ' "$C" "$Z" "$q"; fi
  IFS= read -r reply || reply=''
  eval "$var=\${reply:-\$def}"
}
# ask_secret VAR "Question": no echo; empty means "generate" or "skip" for the caller.
ask_secret() {
  local var="$1" q="$2" cur reply
  eval "cur=\${$var-}"
  [ -n "$cur" ] && return 0
  if [ "$YES" = 1 ] || [ "$INTERACTIVE" = 0 ]; then eval "$var=''"; return 0; fi
  printf ' %s?%s %s ' "$C" "$Z" "$q"
  IFS= read -rs reply || reply=''; printf '\n'
  eval "$var=\$reply"
}
# choose VAR "Question" default opt...: the answer is one of the options.
choose() {
  local var="$1" q="$2" def="$3" cur a ok_=0; shift 3
  eval "cur=\${$var-}"
  if [ -n "$cur" ]; then for a in "$@"; do [ "$a" = "$cur" ] && ok_=1; done; [ $ok_ = 1 ] && return 0; die "--$var: '$cur' is not one of: $*"; fi
  if [ "$YES" = 1 ] || [ "$INTERACTIVE" = 0 ]; then eval "$var=\$def"; return 0; fi
  while :; do
    ask _pick "$q ($*)" "$def"; a="$_pick"; _pick=''
    for ok_ in "$@"; do [ "$ok_" = "$a" ] && { eval "$var=\$a"; return 0; }; done
    warn "Please type one of: $*"
  done
}
# confirm "Question" y|n: true when the answer is yes.
confirm() {
  local q="$1" def="${2:-y}" reply hint='[Y/n]'
  [ "$def" = n ] && hint='[y/N]'
  if [ "$YES" = 1 ] || [ "$INTERACTIVE" = 0 ]; then [ "$def" = y ]; return; fi
  printf ' %s?%s %s %s%s%s ' "$C" "$Z" "$q" "$D" "$hint" "$Z"
  IFS= read -r reply || reply=''
  case "${reply:-$def}" in y|Y|yes|YES|Yes) return 0 ;; *) return 1 ;; esac
}
# proceed "Question": like confirm (default no), but --yes means yes. For steps the person asked for by name.
proceed() { [ "$YES" = 1 ] && return 0; confirm "$1" n; }
rand_hex() { if have openssl; then openssl rand -hex "$1"; else od -An -N"$1" -tx1 /dev/urandom | tr -d ' \n'; fi; }

# set_env FILE KEY VALUE: replace "KEY=" or "#KEY=", or append. The new content is built in a
# temporary file next to FILE (same owner, group and mode) and moved over it, so FILE is never
# truncated half way: if anything fails, the old file is still there untouched.
_ENV_TMP=''
cleanup_env_tmp() { [ -n "$_ENV_TMP" ] && rm -f "$_ENV_TMP"; _ENV_TMP=''; return 0; }
set_env() {
  local f="$1" k="$2" v="$3" pat
  case "$v" in *[[:space:]\#\"\'\$\\]*|'') v="\"$(printf '%s' "$v" | sed 's/[\\"$]/\\&/g')\"" ;; esac
  _ENV_TMP="$(umask 077; mktemp "$f.XXXXXX")" || return 1
  # cp -p carries over mode and group (and the owner when allowed); its content is replaced next
  if [ -f "$f" ]; then cp -p "$f" "$_ENV_TMP" 2>/dev/null || chmod 600 "$_ENV_TMP"; fi
  # A line in use comes before one behind a #: that one can be a sentence about the setting.
  pat="^#?[ $(printf '\t')]*${k}="; if grep -q "^${k}=" "$f" 2>/dev/null; then pat="^${k}="; fi
  if grep -qE "$pat" "$f" 2>/dev/null; then
    # through the environment: awk -v would read the backslashes in the value as escapes
    K="$k" V="$v" P="$pat" awk 'BEGIN{d=0; k=ENVIRON["K"]; v=ENVIRON["V"]; p=ENVIRON["P"]} { if (!d && $0 ~ p) { print k "=" v; d=1 } else print }' "$f" >"$_ENV_TMP" || { cleanup_env_tmp; return 1; }
  else
    { cat "$f" 2>/dev/null || true; printf '%s=%s\n' "$k" "$v"; } >"$_ENV_TMP" || { cleanup_env_tmp; return 1; }
  fi
  mv -f "$_ENV_TMP" "$f" || { cleanup_env_tmp; return 1; }
  _ENV_TMP=''
}
# The reverse of set_env. No file yet: nothing, not an error (set -e would end the script without a word).
get_env() {
  [ -f "$1" ] || return 0
  sed -n "s/^$2=//p" "$1" 2>/dev/null | sed -n 1p | sed -e '/^"/!b' -e 's/^"//; s/"$//; s/\\\(["$\\]\)/\1/g'
}
# A path in a line that is printed for copying: quoted, so that a space in it does not cut it in two.
q() { printf '%q' "$1"; }

port_free() {
  # Knock first: lsof does not see a port that a program of another user (Docker) has.
  if (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null; then return 1; fi
  if have lsof; then ! lsof -nP -iTCP:"$1" -sTCP:LISTEN >/dev/null 2>&1
  elif have ss; then ! ss -ltn "sport = :$1" 2>/dev/null | grep LISTEN >/dev/null; fi
}
free_port() { local p="$1"; while ! port_free "$p"; do p=$((p + 1)); done; echo "$p"; }
disk_free_mb() { df -Pm "${1:-.}" 2>/dev/null | awk 'NR==2{print $4}'; }
version_ge() { [ "$(printf '%s\n%s\n' "$2" "$1" | sort -V | sed -n 1p)" = "$2" ]; }  # version_ge HAVE NEED
open_url() { if have open; then open "$1" >/dev/null 2>&1 || true; elif have xdg-open; then xdg-open "$1" >/dev/null 2>&1 || true; else say "   $1"; fi; }

# After a good install: one question, never silent, never repeated, nothing sent anywhere.
star_prompt() {
  local url="https://github.com/navi-crwn/$REPO"
  [ "$STAR" = no ] && { say "   ${D}If you like $APP: $url${Z}"; return 0; }
  if [ "$STAR" = yes ] || confirm "Open the GitHub page of $APP so you can star it?" y; then
    if have gh && gh auth status >/dev/null 2>&1 && confirm "Star it right now with your GitHub login (gh)?" n; then
      gh api -X PUT "user/starred/navi-crwn/$REPO" >/dev/null 2>&1 && ok "Starred. Thank you!" || { warn "Could not star it; opening the page instead."; open_url "$url"; }
    else
      open_url "$url"
    fi
  fi
  say "   ${D}GitHub: $url${Z}"
}

# Run a step, show it, stop with a clear message when it fails.
step() { local msg="$1"; shift; printf ' %s…%s %s\n' "$D" "$Z" "$msg"; if [ "$DRY" = 1 ]; then say "   (dry run)$(printf ' %q' "$@")"; return 0; fi; "$@" || die "Step failed: $msg"; }

common_usage() {
cat <<USAGE
Options:
  -y, --yes             No questions: use the defaults and any flags below
      --dir DIR         Install into DIR (default: this folder, or ~/$SLUG when run from a download)
      --name NAME       Name of your site, shown in the pages
      --url URL         Public address (default http://localhost:PORT)
      --port N          Port for the built-in server (default $PORT_DEFAULT)
      --run MODE        $RUN_MODES
      --hub MODE        existing | new | standalone$HUB_NOTE
      --hub-url URL     Address of the HOP ID hub (with --hub existing)
      --hub-secret S    Shared app secret (or set HOP_SSO_SECRET in the environment)
      --star / --no-star
      --dry-run         Show the steps without running them
  -h, --help
USAGE
}
# HOP family: take this app off the hub it was added to (php artisan hop:app-remove there: the registry row is
# switched off, the hub's .env says disabled, family.list and so start-all.sh drop it). Without the hub on this
# computer, say what to do there.
hop_leave_hub() {
  local hd c php="${PHP_BIN:-php}"
  hd="$(get_env .env HOP_HUB_DIR 2>/dev/null || true)"
  if [ -z "$hd" ]; then
    for c in "$(dirname "$SELF_DIR")/hel-hub" "$(dirname "$SELF_DIR")/hub"; do
      if [ -f "$c/family.list" ] && grep -qE "^$HOP_SLUG [0-9]+ $SELF_DIR\$" "$c/family.list"; then hd="$c"; break; fi
    done
  fi
  if [ -n "$hd" ] && [ -f "$hd/artisan" ]; then
    if [ "$DRY" = 1 ]; then say "   (dry run) cd $(q "$hd") && $(q "$php") artisan hop:app-remove $HOP_SLUG"
    elif (cd "$hd" && "$php" artisan hop:app-remove "$HOP_SLUG" >/dev/null 2>&1); then ok "Taken off the hub in $hd: its launcher and start-all.sh no longer list $APP"
    else warn "Could not take $APP off the hub in $hd. There, run:  php artisan hop:app-remove $HOP_SLUG"; fi
  elif grep -qE "^$HUB_KEY=.+" .env 2>/dev/null; then
    say "  At the hub ($(get_env .env "$HUB_KEY")), take $APP off the list: Admin → Apps → Turn off, or there:  php artisan hop:app-remove $HOP_SLUG"
  fi
}
main() {
# ---------------------------------------------------------------------------
# Uninstall LinkHop (Laravel). By default only the generated parts go (installed
# packages, built files, start script). Your data goes only if you say so.
# ---------------------------------------------------------------------------
PURGE=0
while [ $# -gt 0 ]; do
  case "$1" in
    -y|--yes) YES=1 ;; --dry-run) DRY=1 ;; --purge) PURGE=1 ;;
    -h|--help) say "Usage: ./uninstall.sh [--purge] [--yes] [--dry-run]"; say "  --purge  also delete .env and its copies, uploads, logs and backups (asks you to type the site name). The database is the hub's and stays."; exit 0 ;;
    *) bad "Unknown option: $1"; exit 2 ;;
  esac; shift
done
SELF_DIR="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")" && pwd)"
cd "$SELF_DIR"
[ -f artisan ] || die "Run this from the LinkHop folder (artisan not found here)."
hdr "Uninstalling LinkHop from $SELF_DIR"

DBF="$(get_env .env DB_DATABASE 2>/dev/null || true)"
say "  Will remove:     vendor/  node_modules/  public/build  public/storage (link)  start.sh  cached files"
if [ "$PURGE" = 1 ]; then
  case "$DBF" in "$SELF_DIR"/storage/*|"$SELF_DIR"/backups/*|storage/*|./storage/*|backups/*|./backups/*)
    die "The database ($DBF) is in a folder that --purge empties, and it is the hub's too. Move it first, or run this without --purge. Nothing was changed." ;; esac
  say "  ${R}Will also delete your data:${Z}  .env and its copies"
  say "                   storage/app/public, storage/app/private (uploads, nightly backups)  storage/logs  storage/framework (sessions, cache)"
  say "                   the copies update.sh made in backups/"
  say "  Will keep:       the database${DBF:+ ($DBF)}. It is the hub's too; the tables of LinkHop stay in it, unused."
else
  say "  Will keep:       .env  database  uploads  logs  (run with --purge to remove them too)"
fi
proceed "Continue?" || { say "Nothing was changed."; exit 0; }
if [ "$PURGE" = 1 ] && [ "$YES" = 0 ]; then
  NAME="$(get_env .env APP_NAME 2>/dev/null || echo 'LinkHop')"
  ask CONFIRM_NAME "Type the site name ($NAME) to confirm deleting your data" ""
  [ "$CONFIRM_NAME" = "$NAME" ] || die "Not confirmed: nothing was changed."
fi

hop_leave_hub
rm_() { for p in "$@"; do if [ -e "$p" ] || [ -L "$p" ]; then if [ "$DRY" = 1 ]; then say "   (dry run) rm -rf $p"; else rm -rf "$p" && ok "Removed $p"; fi; fi; done; }
[ "$DRY" = 1 ] || "$PHP_BIN" artisan queue:restart >/dev/null 2>&1 || true
rm_ vendor node_modules public/build public/hot public/storage start.sh bootstrap/cache/*.php
if [ "$PURGE" = 1 ]; then
  rm_ .env .env.backup-* backups/database-*.sqlite backups/database-*.sqlite-wal backups/database-*.sql backups/local-changes-*.patch storage/app/changelog.json storage/app/GeoLite2-*.mmdb
  [ "$DRY" = 1 ] || rmdir backups 2>/dev/null || true
  # The .gitignore files in these folders belong to the program: without them update.sh sees a changed copy and stops.
  for d in storage/app/public storage/app/private storage/app/backup-temp storage/logs storage/framework/sessions storage/framework/cache; do
    [ -d "$d" ] || continue
    if [ -L "$d" ] || { have mountpoint && mountpoint -q "$d"; }; then warn "Left alone: $SELF_DIR/$d is a link or a disk of its own. Delete what is in it yourself."; continue; fi
    if [ "$DRY" = 1 ]; then say "   (dry run) empty $d"; continue; fi
    find "$d" -xdev -mindepth 1 ! -type d ! -name .gitignore -exec rm -f {} +
    find "$d" -xdev -mindepth 1 -depth -type d -exec rmdir {} + 2>/dev/null || true
    ok "Emptied $d"
  done
  [ "$DRY" = 1 ] || rmdir storage/app/backup-temp 2>/dev/null || true
  LEFT="$(find storage/app backups -mindepth 1 -maxdepth 1 ! -name .gitignore ! -name public ! -name private 2>/dev/null || true)"
  [ -z "$LEFT" ] || { say "  Not made by LinkHop, so still there:"; printf '%s\n' "$LEFT" | while IFS= read -r p; do say "    $SELF_DIR/$p"; done; }
fi
hdr "Done"
if [ "$DRY" = 1 ]; then ok "Dry run finished: nothing was removed"; else ok "LinkHop was removed from this folder."; fi
say "  The folder itself ($SELF_DIR) is still here: delete it yourself when you are sure:  rm -rf $(q "$SELF_DIR")"
say "  Services you created by hand (systemd, supervisor, nginx, cron lines) are not touched: remove those yourself."

}
main "$@"; exit $?
