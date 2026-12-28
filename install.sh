#!/usr/bin/env bash
# LinkHop: one-command installer. Run it from a clone, or straight from GitHub:
#   curl -fsSL https://raw.githubusercontent.com/navi-crwn/LinkHop/main/install.sh | bash
# Add --yes to take every default. --help lists the options.
APP='LinkHop'; SLUG='linkhop'; HOP_SLUG='linkhop'; SHARES_DB=1; HUB_KEY=''; REPO='LinkHop'; PORT_DEFAULT=8001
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
      --hub MODE        new (install the HOP hub with this app; default) | existing (join a hub you run)
      --hub-dir DIR     The hub's folder on this computer (existing: join it; new: install it there)
      --hub-url URL     The hub's address, when it is on another computer (with --hub existing)
      --hub-secret S    This app's secret at that hub (or set HOP_SSO_SECRET in the environment)
      --hub-port N      Port of a new hub (default: the first free one from 8000)
      --apps LIST       Afterwards also install these HOP apps (comma list, e.g. pixelhop,notehop; "all")
      --star / --no-star
      --dry-run         Show the steps without running them
  -h, --help
USAGE
}
# ---------------------------------------------------------------------------
# HOP family (the same in every app installer): every app installs together with the HOP hub (HEL.ink,
# HOP ID) and signs people in through it. Two choices: join a hub that runs already, or install the hub
# with this app (and, if you like, pick more apps). There is no "standalone" any more.
# Each installer sets HOP_SLUG (its name at the hub), SHARES_DB (1: keeps its data in the hub's database)
# and, for an app that used to run on its own, HUB_KEY (its .env key for the hub address) and JOIN_NOTE.
# ---------------------------------------------------------------------------
HOP_GIT="${HOP_GIT_BASE:-https://github.com/navi-crwn}"
hub_standalone_gone() {
  bad "--hub standalone is not supported any more."
  {
    say "  Every HOP app now installs together with the HOP hub (HEL.ink): one HOP ID account for every app,"
    say "  and one place to switch apps on and off. Choose one of these instead:"
    say "    --hub new        install the hub next to $APP (all on this computer; a minute more)"
    say "    --hub existing   join a hub you already run: --hub-dir DIR (same computer) or --hub-url URL --hub-secret S"
    say "  An $APP that already runs on its own keeps running: its ./update.sh updates it and offers to join a hub."
  } >&2
  exit 2
}
hub_secret_prompt() {
  if [ "$SHARES_DB" = 1 ] || [ "$HOP_SLUG" = pixelhop ]; then echo "The hub's shared secret (HOP_SSO_SECRET in the hub's .env, hidden)?"
  else echo "The secret of $APP at the hub (hidden; the hub's Admin → Apps page gives it when you add $APP)?"; fi
}
hub_questions() {
  [ "$HUB" = standalone ] && hub_standalone_gone
  # A hub folder given on the command line without --hub: join it when it is installed, else install it there.
  if [ -z "$HUB" ] && [ -n "$HUB_DIR" ]; then if [ -f "$HUB_DIR/.env" ]; then HUB=existing; else HUB=new; fi; fi
  say ""
  say "  ${B}Accounts (HOP ID).${Z} $APP signs people in with the HOP hub (HEL.ink): one account for every HOP app."
  say "    existing  = join a HOP hub I already run"
  say "    new       = install the HOP hub together with $APP now (you can pick more HOP apps after)"
  choose HUB "Which one?" new existing new
  case "$HUB" in
    existing)
      ask HUB_DIR "The hub's folder, if the hub is on this computer (press Enter if it is on another one)?" ""
      case "$HUB_DIR" in "~"*) HUB_DIR="$HOME${HUB_DIR#\~}" ;; esac
      if [ -n "$HUB_DIR" ]; then
        [ -f "$HUB_DIR/artisan" ] && [ -f "$HUB_DIR/.env" ] || die "No installed hub in $HUB_DIR (artisan and .env not both there)."
        HUB_DIR="$(cd "$HUB_DIR" && pwd)"
        HUB_URL="$(get_env "$HUB_DIR/.env" APP_URL)"; HUB_URL="${HUB_URL%/}"
        say "  ${D}Hub: $HUB_URL ($HUB_DIR). $APP adds itself there.${Z}"
      else
        [ "$SHARES_DB" = 1 ] && say "  ${D}$APP keeps its data in the hub's database: from another computer that is the hub's MySQL/MariaDB database (asked next).${Z}"
        ask HUB_URL "Address of the hub (e.g. https://hub.example.com)?" ""
        [ -n "$HUB_URL" ] || die "The hub's address is needed (--hub-url), or its folder on this computer (--hub-dir)."
        HUB_URL="${HUB_URL%/}"
        [ -n "$HUB_SECRET" ] || ask_secret HUB_SECRET "$(hub_secret_prompt)"
        if [ "${#HUB_SECRET}" -lt 32 ]; then
          bad "The secret must be at least 32 characters."
          say "  ${D}Get it at the hub: Admin → Apps → Add $APP (it shows the secret once), or on the hub's computer:${Z}" >&2
          say "    php artisan hop:app-add $HOP_SLUG --url $URL" >&2
          exit 1
        fi
      fi ;;
    new)
      ask HUB_DIR "Install the hub into which folder?" "$(dirname "$DIR")/hel-hub"
      case "$HUB_DIR" in "~"*) HUB_DIR="$HOME${HUB_DIR#\~}" ;; esac ;;
  esac
}
# Before an app that ran on its own joins a hub: say what changes, keep a copy of its database.
hub_join_check() {
  [ -n "${HUB_KEY:-}" ] && [ -f "$DIR/.env" ] || return 0
  grep -qE "^${HUB_KEY}=.+" "$DIR/.env" 2>/dev/null && return 0
  say ""
  warn "This $APP runs on its own today. Joining a hub changes how people sign in:"
  printf '%s\n' "$JOIN_NOTE" | sed 's/^/     /' >&2
  confirm "Join the hub now?" y || { say "Nothing was changed."; exit 0; }
  JOINING=1
}
hub_join_backup() {
  [ "${JOINING:-0}" = 1 ] && [ "$DRY" = 0 ] && [ -n "${JOIN_DB:-}" ] && [ -f "$JOIN_DB" ] || return 0
  mkdir -p backups && chmod 700 backups
  local out; out="backups/$HOP_SLUG-before-hub-$(date +%Y%m%d-%H%M%S).db"
  if have sqlite3; then sqlite3 "$JOIN_DB" ".backup '$out'"; else cp "$JOIN_DB" "$out" && { [ ! -f "$JOIN_DB-wal" ] || cp "$JOIN_DB-wal" "$out-wal"; }; fi && chmod 600 "$out" && ok "Database copied to $out before joining the hub"
}
# HUB=new: install the hub (or use the one that is there), without its own app checklist.
hub_install_new() {
  hdr "Installing the hub first (HEL.ink)"
  if [ -f "$HUB_DIR/.env" ] && [ -f "$HUB_DIR/artisan" ]; then
    HUB_URL="$(get_env "$HUB_DIR/.env" APP_URL)"; HUB_URL="${HUB_URL%/}"
    ok "A hub is already installed in $HUB_DIR ($HUB_URL): using it"
  else
    if [ -z "$HUB_PORT" ]; then HUB_PORT="$(free_port 8000)"; [ "$HUB_PORT" = "$PORT" ] && HUB_PORT="$(free_port $((PORT + 1)))"; fi
    HUB_URL="http://localhost:$HUB_PORT"
    [ -f "$HUB_DIR/artisan" ] || step "Downloading HEL.ink into $HUB_DIR" git clone --depth 1 "$HOP_GIT/HEL.ink.git" "$HUB_DIR"
    NO_FAMILY=1 step "Installing the hub (needs PHP, Composer and Node)" bash "$HUB_DIR/install.sh" --yes --no-star --dir "$HUB_DIR" --name "HOP" --url "$HUB_URL" --port "$HUB_PORT" --db sqlite ${ADMIN:+--admin "$ADMIN"}
  fi
  [ "$DRY" = 1 ] || HUB_DIR="$(cd "$HUB_DIR" && pwd)"
}
# With the hub on this computer: add this app there (php artisan hop:app-add: registry row, secret, the hub's
# .env, family.list) and take the secret it answers with. Replaces the tinker lines of older installers.
hub_register() {
  [ -n "$HUB_DIR" ] || return 0
  local here; here="$(pwd)"
  if [ "$DRY" = 1 ]; then say "   (dry run) cd $(q "$HUB_DIR") && $(q "$PHP_BIN") artisan hop:app-add $HOP_SLUG --url $URL --dir $(q "$here") --port $PORT --print-secret"; return 0; fi
  have "$PHP_BIN" || die "PHP ($PHP_BIN) is needed to add $APP to the hub in $HUB_DIR."
  (cd "$HUB_DIR" && "$PHP_BIN" artisan list --raw 2>/dev/null | grep '^hop:app-add ' >/dev/null) \
    || die "The hub in $HUB_DIR is too old to add apps by itself. Update it first:  cd $HUB_DIR && ./update.sh   (then run this again)"
  local s
  s="$(cd "$HUB_DIR" && "$PHP_BIN" artisan hop:app-add "$HOP_SLUG" --url "$URL" --dir "$here" --port "$PORT" --print-secret)" \
    || die "Could not add $APP to the hub in $HUB_DIR (see above)."
  s="$(printf '%s\n' "$s" | tail -n 1)"
  [ "${#s}" -ge 32 ] || die "The hub gave no usable secret for $APP."
  HUB_SECRET="$s"
  ok "Added $APP to the hub ($HUB_URL)"
}
# LinkHop and BioHop: the database settings of the hub, whose database they share.
hub_db_from_hub() {
  [ -n "$HUB_DIR" ] && [ -f "$HUB_DIR/.env" ] || return 0
  DB="$(get_env "$HUB_DIR/.env" DB_CONNECTION)"
  case "$DB" in
    sqlite) DB_PATH="$(get_env "$HUB_DIR/.env" DB_DATABASE)"; [ -n "$DB_PATH" ] || DB_PATH="$HUB_DIR/database/database.sqlite"
            case "$DB_PATH" in /*) ;; *) DB_PATH="$HUB_DIR/$DB_PATH" ;; esac ;;
    mysql|mariadb) DB=mysql; DB_HOST="$(get_env "$HUB_DIR/.env" DB_HOST)"; DB_PORT="$(get_env "$HUB_DIR/.env" DB_PORT)"; DB_NAME="$(get_env "$HUB_DIR/.env" DB_DATABASE)"
                   DB_USER="$(get_env "$HUB_DIR/.env" DB_USERNAME)"; DB_PASS="$(get_env "$HUB_DIR/.env" DB_PASSWORD)" ;;
    *) die "The hub in $HUB_DIR uses a database $APP does not know ('$DB')." ;;
  esac
}
# The hub's SQLite file must be there before anything is changed: the migrations would make an empty database in its
# place, for example while its disk is not connected.
hub_file_there() {
  [ "$SHARES_DB" = 1 ] && [ "$DRY" = 0 ] && [ "$DB" = sqlite ] && [ ! -f "$DB_PATH" ] || return 0
  die "The hub's database $DB_PATH is not there, so nothing was changed. If it is on another disk, connect that disk first. If the hub was never installed completely, finish that first."
}
# LinkHop and BioHop: after the migrations, the hub's tables must be there, or every page would be an error.
hub_db_check() {
  [ "$SHARES_DB" = 1 ] && [ "$DRY" = 0 ] || return 0
  local c f
  c="$(get_env .env DB_CONNECTION)"; f="$(get_env .env DB_DATABASE)"
  if [ "$c" = sqlite ]; then
    "$PHP_BIN" -r '$p = new PDO("sqlite:".$argv[1]); foreach (["users", "sessions", "apps"] as $t) { $p->query("select 1 from $t limit 1"); }' "$f" >/dev/null 2>&1 && return 0
  else
    P="$(get_env .env DB_PASSWORD)" "$PHP_BIN" -r '$p = new PDO("mysql:host=".$argv[1].";port=".$argv[2].";dbname=".$argv[3], $argv[4], getenv("P")); foreach (["users", "sessions", "apps"] as $t) { $p->query("select 1 from $t limit 1"); }' \
      "$(get_env .env DB_HOST)" "$(get_env .env DB_PORT)" "$f" "$(get_env .env DB_USERNAME)" >/dev/null 2>&1 && return 0
  fi
  bad "$APP is not installed: its database ($f) is not the hub's (no users, sessions or apps table in it)."
  say "  $APP keeps its data in the hub's database. Run this again with the hub's folder (same computer):" >&2
  say "    ./install.sh --hub existing --hub-dir /path/to/the/hub" >&2
  say "  or, from another computer, the hub's MySQL/MariaDB details (--db mysql --db-host … --db-name …)." >&2
  exit 1
}
# LinkHop and BioHop with the hub on this computer: the database keys of .env are the hub's, also in a kept .env.
hub_db_to_env() {
  [ "$SHARES_DB" = 1 ] && [ -n "$HUB_DIR" ] && [ "$DRY" = 0 ] || return 0
  set_env .env DB_CONNECTION "$DB"
  if [ "$DB" = sqlite ]; then set_env .env DB_DATABASE "$DB_PATH"
  else set_env .env DB_HOST "$DB_HOST"; set_env .env DB_PORT "$DB_PORT"; set_env .env DB_DATABASE "$DB_NAME"; set_env .env DB_USERNAME "$DB_USER"; set_env .env DB_PASSWORD "$DB_PASS"; fi
  # The hub encrypts the app secrets in the shared `apps` table with its own APP_KEY; this app needs
  # that key to check signed requests from Imperium (config hop.hub_app_key).
  local hub_key; hub_key="$(get_env "$HUB_DIR/.env" APP_KEY)"
  if [ -n "$hub_key" ]; then set_env .env HOP_HUB_APP_KEY "$hub_key"
  else warn "The hub's .env has no APP_KEY yet. Set HOP_HUB_APP_KEY in $APP's .env to the hub's APP_KEY, or Imperium cannot reach $APP."; fi
}
hub_closing() {
  if [ -n "$HUB_DIR" ]; then
    say "  ${B}Start the hub and every app:${Z}  $(q "$HUB_DIR/start-all.sh")     (sign in at $HUB_URL${ADMIN:+ with $ADMIN}, then open $APP)"
  else
    say "  ${B}At the hub ($HUB_URL):${Z} $APP must be added there once, if that is not done yet: the hub's Admin → Apps page, or on the hub's computer:"
    say "    php artisan hop:app-add $HOP_SLUG --url $URL"
  fi
  say "  ${B}Admin tools:${Z} $APP is managed (users, reports, settings) in Imperium, the HOP admin panel."
  if [ -n "$HUB_DIR" ]; then say "    Install it with:  $(q "$HUB_DIR/install-family.sh") --add imperium"; else say "    See https://github.com/navi-crwn/Imperium"; fi
}
# HUB=new (or --apps): offer the family checklist to install more HOP apps next to this one.
hub_offer_family() {
  [ -z "${NO_FAMILY:-}" ] && [ -n "$HUB_DIR" ] && [ -f "$HUB_DIR/install-family.sh" ] || return 0
  local f; f=(--hub-dir "$HUB_DIR" --dir "$(dirname "$(pwd)")" --no-star)
  [ "$YES" = 1 ] && f+=(--yes); [ "$DRY" = 1 ] && f+=(--dry-run)
  if [ "$APPS_SET" = 1 ]; then
    hdr "More HOP apps"
    bash "$HUB_DIR/install-family.sh" "${f[@]}" --apps "$APPS" || warn "Not every app was installed (see above): $(q "$HUB_DIR/install-family.sh") --add APP"
  elif [ "$HUB" = new ] && [ "$YES" = 0 ] && [ "$INTERACTIVE" = 1 ]; then
    if confirm "Install other HOP apps next to $APP now? (you get a checklist)" n; then
      bash "$HUB_DIR/install-family.sh" "${f[@]}" || warn "Not every app was installed (see above): $(q "$HUB_DIR/install-family.sh") --add APP"
    else
      say "  ${D}Later: $(q "$HUB_DIR/install-family.sh") --add APP${Z}"
    fi
  fi
}

main() {
# ---------------------------------------------------------------------------
# Install LinkHop (Laravel). Safe to run again: it never overwrites an existing
# .env without asking, and never deletes anything.
# ---------------------------------------------------------------------------
trap cleanup_env_tmp EXIT
trap 'exit 130' INT; trap 'exit 143' TERM
claim_tty "$@"
SELF="${BASH_SOURCE[0]:-$0}"
SELF_DIR="$(cd "$(dirname "$SELF")" 2>/dev/null && pwd || pwd)"
DIR=''; NAME=''; URL=''; PORT=''; RUN=''; HUB=''; HUB_URL=''; HUB_SECRET="${HOP_SSO_SECRET:-}"
DB=''; DB_PATH=''; DB_HOST=''; DB_PORT=''; DB_NAME=''; DB_USER=''; DB_PASS="${HOP_DB_PASSWORD:-}"
ADMIN=''; HUB_DIR=''; HUB_PORT=''; APPS=''; APPS_SET=0; JOINING=0; PUBLIC_URL=''; MAIL_HOST=''; MAIL_PORT=''; MAIL_USER=''; MAIL_FROM=''; MAIL_PASS="${HOP_MAIL_PASSWORD:-}"
RUN_MODES='serve (built-in server, default) | none (I will set up nginx or Apache myself)'
HUB_NOTE=''

usage() { say "Usage: ./install.sh [options]"; say ""; common_usage; cat <<U
      --db sqlite|mysql   Database (default sqlite)
      --db-path FILE      SQLite file (default database/database.sqlite)
      --db-host H --db-port N --db-name N --db-user U   MySQL/MariaDB (password: HOP_DB_PASSWORD)
      --admin EMAIL       Owner e-mail
      --mail-host H --mail-port N --mail-user U --mail-from ADDR   Outgoing e-mail (password: HOP_MAIL_PASSWORD)
U
}
while [ $# -gt 0 ]; do
  case "$1" in
    --dir|--name|--url|--port|--run|--hub|--hub-*|--db|--db-*|--admin|--apps|--mail-*)
      case "${2:-}" in ''|--*) bad "$1 needs a value"; usage; exit 2 ;; esac ;;
  esac
  case "$1" in
    -y|--yes) YES=1 ;; --dry-run) DRY=1 ;; --star) STAR=yes ;; --no-star) STAR=no ;;
    --dir) DIR="$2"; shift ;; --name) NAME="$2"; shift ;; --url) URL="$2"; shift ;; --port) PORT="$2"; shift ;;
    --run) RUN="$2"; shift ;; --hub) HUB="$2"; shift ;; --hub-url) HUB_URL="$2"; shift ;; --hub-secret) HUB_SECRET="$2"; shift ;;
    --db) DB="$2"; shift ;; --db-path) DB_PATH="$2"; shift ;; --db-host) DB_HOST="$2"; shift ;; --db-port) DB_PORT="$2"; shift ;;
    --db-name) DB_NAME="$2"; shift ;; --db-user) DB_USER="$2"; shift ;; --admin) ADMIN="$2"; shift ;; --hub-dir) HUB_DIR="$2"; shift ;; --hub-port) HUB_PORT="$2"; shift ;; --apps) APPS="$2"; APPS_SET=1; shift ;; --mail-host) MAIL_HOST="$2"; shift ;; --mail-port) MAIL_PORT="$2"; shift ;; --mail-user) MAIL_USER="$2"; shift ;; --mail-from) MAIL_FROM="$2"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) bad "Unknown option: $1"; usage; exit 2 ;;
  esac; shift
done

say "${B}LinkHop${Z} installer"
say "${D}Free and open source. Nothing is sent anywhere; this script only runs on your machine.${Z}"
[ "$(id -u)" = 0 ] && warn "You are running as root. Not needed: the built-in server and the files work as a normal user."

# --- 1. Checks ---------------------------------------------------------------
hdr "Checking this computer"
PROBLEMS=0
APT_PHP="php-cli php-mbstring php-xml php-curl php-intl php-gd php-zip php-sqlite3 php-mysql"
need() { bad "$1"; say "     ${D}$2${Z}"; PROBLEMS=$((PROBLEMS + 1)); }
if have "$PHP_BIN"; then
  PHPV="$("$PHP_BIN" -r 'echo PHP_VERSION;')"
  if version_ge "$PHPV" "8.3"; then ok "PHP $PHPV ($PHP_BIN)"; else need "PHP $PHPV is too old (need 8.3 or newer)" "macOS: brew install php   ·   Debian/Ubuntu: https://deb.sury.org   ·   Windows: use WSL"; fi
  MISSING=''
  MODS="$("$PHP_BIN" -m 2>/dev/null)"
  # Everything composer.lock asks for (tests/Feature/InstallScriptsTest.php compares the two), and pdo.
  for e in ctype curl dom fileinfo filter gd hash iconv intl json libxml mbstring openssl pcre pdo session tokenizer xml zip; do printf '%s\n' "$MODS" | grep -i "^$e\$" >/dev/null || MISSING="$MISSING $e"; done
  [ -n "$MISSING" ] && need "PHP extensions missing:$MISSING" "Debian/Ubuntu: sudo apt install $APT_PHP   ·   macOS (brew) has them"
else
  need "PHP is not installed" "macOS: brew install php   ·   Debian/Ubuntu: sudo apt install $APT_PHP"
fi
have composer && ok "Composer $(composer_run --version 2>/dev/null | awk '{print $3}')" || need "Composer is not installed" "https://getcomposer.org/download/"
if have node && have npm; then
  NODEV="$(node -v | sed 's/^v//')"
  if version_ge "$NODEV" 20; then ok "Node $NODEV"; else need "Node $NODEV is too old (need 20+)" "https://nodejs.org or: nvm install 22"; fi
else need "Node.js and npm are not installed" "https://nodejs.org or: brew install node"; fi
have git && ok "git" || warn "git is not installed (only needed to download or update $APP)"
FREE="$(disk_free_mb "$SELF_DIR")"; [ "${FREE:-0}" -ge 1500 ] 2>/dev/null && ok "Disk: ${FREE} MB free" || warn "Less than 1.5 GB free (${FREE:-?} MB): the install needs about 1 GB"
[ "$PROBLEMS" -gt 0 ] && die "$PROBLEMS thing(s) to fix first (see above). Run this again when done; it is safe to repeat."

# --- 2. Questions ------------------------------------------------------------
hdr "A few questions (press Enter for the suggestion)"
if [ -f "$SELF_DIR/artisan" ] && [ -z "$DIR" ]; then DIR="$SELF_DIR"; fi
ask DIR "Install into which folder?" "$HOME/linkhop"
case "$DIR" in "~"*) DIR="$HOME${DIR#\~}" ;; esac
# Run again over an install: what is there stays (hub, database, address, port, mail) unless a flag says otherwise. A new
# hub next to the old one would leave everybody without their account and their links.
OLD_URL=''; OLD_PORT=''
if [ -f "$DIR/.env" ]; then
  old() { get_env "$DIR/.env" "$1"; }
  OLD_URL="$(old APP_URL)"; OLD_URL="${OLD_URL%/}"
  if [ -f "$DIR/start.sh" ]; then OLD_PORT="$(sed -n 's/.* serve .*--port=\([0-9]*\).*/\1/p' "$DIR/start.sh" | sed -n 1p)"; fi
  PORT="${PORT:-$OLD_PORT}"; NAME="${NAME:-$(old APP_NAME)}"; ADMIN="${ADMIN:-$(old SUPERADMIN_EMAIL)}"
  if [ -z "$MAIL_HOST" ] && [ "$(old MAIL_MAILER)" = smtp ]; then
    MAIL_HOST="$(old MAIL_HOST)"; MAIL_PORT="${MAIL_PORT:-$(old MAIL_PORT)}"; MAIL_USER="${MAIL_USER:-$(old MAIL_USERNAME)}"
    MAIL_PASS="${MAIL_PASS:-$(old MAIL_PASSWORD)}"; MAIL_FROM="${MAIL_FROM:-$(old MAIL_FROM_ADDRESS)}"
  fi
  OLD_HUB="$(old HOP_HUB_URL)"; OLD_SECRET="$(old HOP_SSO_SECRET)"
  if [ -n "$OLD_HUB" ] && [ "${#OLD_SECRET}" -ge 32 ] && [ -z "$HUB_DIR$HUB_URL" ] && { [ -z "$HUB" ] || [ "$HUB" = existing ]; }; then
    HUB=existing; HUB_DIR="$(old HOP_HUB_DIR)"
    if [ -z "$HUB_DIR" ] || [ ! -f "$HUB_DIR/artisan" ] || [ ! -f "$HUB_DIR/.env" ]; then
      HUB_DIR=''; HUB_URL="$OLD_HUB"; HUB_SECRET="${HUB_SECRET:-$OLD_SECRET}"
      # the hub's database, as this install reaches it
      OLD_DB="$(old DB_CONNECTION)"; [ "$OLD_DB" = mariadb ] && OLD_DB=mysql
      if [ "$OLD_DB" = "${DB:-$OLD_DB}" ]; then
        DB="$OLD_DB"
        if [ "$DB" = mysql ]; then
          DB_HOST="${DB_HOST:-$(old DB_HOST)}"; DB_PORT="${DB_PORT:-$(old DB_PORT)}"; DB_NAME="${DB_NAME:-$(old DB_DATABASE)}"
          DB_USER="${DB_USER:-$(old DB_USERNAME)}"; DB_PASS="${DB_PASS:-$(old DB_PASSWORD)}"
        else DB_PATH="${DB_PATH:-$(old DB_DATABASE)}"; DB_PATH="${DB_PATH:-$DIR/database/database.sqlite}"; fi
      fi
    fi
    say "  ${D}Keeping the hub from the existing .env: $OLD_HUB (--hub changes it)${Z}"
  fi
fi
ask NAME "What do you want to call your site?" "LinkHop"
ask PORT "Port for the built-in server?" "8001"
case "$PORT" in ''|*[!0-9]*) die "Port must be a number" ;; esac
if [ -z "$URL" ] && [ -n "$OLD_URL" ]; then
  URL="$OLD_URL"
  if [ -n "$OLD_PORT" ]; then case "$URL" in "http://localhost:$OLD_PORT"|"http://127.0.0.1:$OLD_PORT") URL="${URL%:*}:$PORT" ;; esac; fi   # it names the port
  say "  ${D}Keeping the address from the existing .env: $URL${Z}"
fi
ask URL "Public address of LinkHop?" "http://localhost:$PORT"
URL="${URL%/}"
if [ -z "${NO_HUB_QUESTION:-}" ]; then
  hub_questions
  case "$HUB" in
    new)
      if [ "$DB" = mysql ] && [ ! -f "$HUB_DIR/.env" ]; then
        die "$APP uses the hub's database, and a new hub made here gets SQLite. For MySQL or MariaDB install the hub first with its own install.sh --db mysql, then run this with --hub existing --hub-dir DIR."
      fi
      DB=sqlite; DB_PATH="(the hub's database)" ;;
    existing) hub_db_from_hub ;;   # with the hub's folder: its database settings (shared database)
  esac
fi
choose DB "Database?" sqlite sqlite mysql
if [ "$DB" = mysql ]; then
  ask DB_HOST "MySQL/MariaDB host?" 127.0.0.1
  ask DB_PORT "MySQL/MariaDB port?" 3306
  ask DB_NAME "Database name?" "helink"
  ask DB_USER "Database user?" "helink"
  [ -n "$DB_PASS" ] || ask_secret DB_PASS "Database password (hidden)?"
  if have "$PHP_BIN" && [ "$DRY" = 0 ]; then
    if P="$DB_PASS" "$PHP_BIN" -r 'new PDO("mysql:host=".$argv[1].";port=".$argv[2].";dbname=".$argv[3],$argv[4],getenv("P"));' "$DB_HOST" "$DB_PORT" "$DB_NAME" "$DB_USER" 2>/dev/null; then ok "Connected to the database"; else die "Cannot connect to MySQL with those details. Create the database and user first, then run this again."; fi
  fi
elif [ "$HUB" = existing ] && [ -z "$HUB_DIR" ]; then
  ask DB_PATH "The hub's SQLite file (DB_DATABASE in the hub's .env)?" ""
  [ -n "$DB_PATH" ] || die "$APP keeps its data in the hub's database: give the hub's SQLite file (--db-path), its folder (--hub-dir), or MySQL details."
else
  ask DB_PATH "SQLite file?" "$DIR/database/database.sqlite"
fi
[ "$HUB" = new ] || hub_file_there

if have "$PHP_BIN"; then
  DRIVER=pdo_sqlite; [ "$DB" = mysql ] && DRIVER=pdo_mysql
  "$PHP_BIN" -m 2>/dev/null | grep -ix "$DRIVER" >/dev/null || die "PHP has no $DRIVER, which this database needs. Debian/Ubuntu: sudo apt install $([ "$DB" = mysql ] && echo php-mysql || echo php-sqlite3)   (then run this again)"
fi
# The nightly backup (artisan backup:run) copies the database with these programs. Everything else works without them.
if [ "$DB" = mysql ]; then
  have mysqldump || have mariadb-dump || warn "mysqldump is not installed: the nightly backup needs it. Debian/Ubuntu: sudo apt install mariadb-client"
else
  have sqlite3 || warn "sqlite3 is not installed: the nightly backup needs it. Debian/Ubuntu: sudo apt install sqlite3   ·   macOS has it"
fi

ask ADMIN "Your e-mail (you become the owner)?" ""
if [ -z "$MAIL_HOST" ] && confirm "Set up outgoing e-mail now? (sign-up confirmation and password reset need it; you can do it later in .env)" n; then
  ask MAIL_HOST "SMTP host?" ""
fi
if [ -n "$MAIL_HOST" ]; then
  ask MAIL_PORT "SMTP port?" 587
  ask MAIL_USER "SMTP user name?" ""
  [ -n "$MAIL_PASS" ] || ask_secret MAIL_PASS "SMTP password (hidden)?"
  ask MAIL_FROM "Send e-mail from which address?" "${ADMIN:-hello@${MAIL_HOST#*.}}"
fi
choose RUN "How will it run?" serve serve none

# --- 3. Summary --------------------------------------------------------------
hdr "Summary"
say "  Site name   $NAME"
say "  Folder      $DIR"
say "  Address     $URL   (built-in server on port $PORT)"
say "  Accounts    $([ "$HUB" = new ] && echo "HOP ID from a new hub in $HUB_DIR" || echo "HOP ID from the hub ${HUB_URL:-in $HUB_DIR}")"
say "  Database    $DB${DB_PATH:+ ($DB_PATH)}"
say "  Owner       ${ADMIN:-(not set)}"
say "  E-mail      ${MAIL_HOST:-not set up (confirmation links are written to storage/logs instead)}"
say "  Run         $RUN"
confirm "Install now?" y || { say "Nothing was changed."; exit 0; }
[ "$DRY" = 1 ] && say "${Y}Dry run: nothing below is executed.${Z}"

# --- 4. Get the code (when run from a download) ---------------------------------
if [ ! -f "$DIR/artisan" ]; then
  have git || die "git is needed to download LinkHop"
  step "Downloading LinkHop into $DIR" git clone --depth 1 "$HOP_GIT"/LinkHop.git "$DIR"
fi
if ! cd "$DIR" 2>/dev/null; then
  # A dry run of a fresh install has nothing downloaded: show the remaining steps anyway.
  if [ "$DRY" = 1 ]; then say "   (dry run) the steps below run in $DIR once it is downloaded"; else die "Cannot enter $DIR"; fi
fi


if [ "$HUB" = new ]; then
  hub_install_new
  hub_db_from_hub   # the hub's database is this app's database too
  hub_file_there
  hdr "Back to $APP"
fi
hub_register   # with the hub on this computer: add this app there (php artisan hop:app-add)

# --- 5. Install --------------------------------------------------------------
hdr "Installing"
step "PHP packages (composer)" composer_run install --no-dev --optimize-autoloader --no-interaction --no-progress
step "Front end (npm)" npm ci --no-audit --no-fund --loglevel=error
step "Building the front end" npm run build --silent

if [ -f .env ] && [ "$DRY" = 0 ]; then
  if confirm ".env already exists. Keep it and only add what is missing?" y; then KEEP_ENV=1; else (umask 077; cp .env ".env.backup-$(date +%Y%m%d%H%M%S)"); KEEP_ENV=0; ok "Old .env saved next to it"; fi
else KEEP_ENV=0; fi
# .env.example held made-up Turnstile keys, and older installs copied them: Cloudflare refused every guest link and report.
no_made_up_keys() {
  [ "$(get_env .env TURNSTILE_SECRET_KEY)" = your-turnstile-secret-key ] || return 0
  set_env .env TURNSTILE_SITE_KEY ""; set_env .env TURNSTILE_SECRET_KEY ""; set_env .env TURNSTILE_ENABLED false
  ok "Took the made-up Turnstile keys out of .env: the guest form works, with rate limits only"
}
# Older installers wrote these two for everybody, installed or not. Now an app shows up when it is installed, and "false"
# leaves it out on purpose. Without DB_QUEUE this .env is still from an older installer.
old_hidden_apps() {
  [ -z "$(get_env .env DB_QUEUE)" ] && [ "$(get_env .env BIOHOP_ENABLED)" = false ] && [ "$(get_env .env PIXELHOP_ENABLED)" = false ] || return 0
  set_env .env BIOHOP_ENABLED true; set_env .env PIXELHOP_ENABLED true
  ok "BioHop and PixelHop are in the app menu when they are installed here (BIOHOP_ENABLED=false or PIXELHOP_ENABLED=false in .env leaves one out)"
}
put() { [ "$(get_env .env "$1")" = "$2" ] || set_env .env "$1" "$2"; }   # a line that is right already stays as it is written
if [ "$KEEP_ENV" = 0 ] && [ "$DRY" = 0 ]; then
  # Without these keys nothing that is stored encrypted could be read again.
  OLD_KEY=''; OLD_HUB_KEY=''
  if [ -f .env ]; then OLD_KEY="$(get_env .env APP_KEY)"; OLD_HUB_KEY="$(get_env .env HOP_HUB_APP_KEY)"; fi
  # private from the first byte: the secrets below are written into a file only the owner can read
  (umask 077; cp .env.example .env) && chmod 600 .env
  [ -n "$OLD_KEY" ] && set_env .env APP_KEY "$OLD_KEY"
  [ -n "$OLD_HUB_KEY" ] && set_env .env HOP_HUB_APP_KEY "$OLD_HUB_KEY"
  set_env .env APP_DEBUG false
  # The reverse proxy (nginx or Apache) runs on this machine; trust only it for X-Forwarded-For.
  set_env .env TRUSTED_PROXIES 127.0.0.1
  set_env .env LOG_CHANNEL daily
  if [ -z "$MAIL_HOST" ]; then
    # No mail server yet: messages go to the log (shown at the debug level, so on a local trial only).
    set_env .env MAIL_MAILER log
    case "$URL" in https://*) warn "No mail server set: in production the e-mail log is off, so confirmation and reset messages are not delivered. Set MAIL_* in .env." ;; esac
  fi
  set_env .env PUBLIC_URL "$URL"; set_env .env LINKHOP_URL "$URL"
  set_env .env SESSION_COOKIE linkhop_session
  [ "$DB" = sqlite ] && set_env .env DB_MIGRATIONS_TABLE migrations
  set_env .env LEGACY_SLUG_UNTIL ""
  set_env .env BIO_ENABLED false   # bio pages are BioHop's now; its old copy in packages/bio stays off
  # The check against bots needs keys from Cloudflare. Without them it is switched off on purpose, or no guest could make a link.
  if [ -n "${TURNSTILE_SITE_KEY:-}" ] && [ -n "${TURNSTILE_SECRET_KEY:-}" ]; then
    set_env .env TURNSTILE_ENABLED true; set_env .env TURNSTILE_SITE_KEY "$TURNSTILE_SITE_KEY"; set_env .env TURNSTILE_SECRET_KEY "$TURNSTILE_SECRET_KEY"
  else
    set_env .env TURNSTILE_ENABLED false
    case "$URL" in https://*) warn "No check against bots on the guest form (Cloudflare Turnstile): rate limits only. To add it, set TURNSTILE_SITE_KEY, TURNSTILE_SECRET_KEY and TURNSTILE_ENABLED=true in .env." ;; esac
  fi
  OLD_URL=''
  ok "Wrote .env (private to you; never committed)"
fi
if [ "$DRY" = 0 ]; then   # the answers above, in a new .env and in one that is kept
  put APP_NAME "$NAME"
  if [ "$URL" != "$OLD_URL" ]; then
    set_env .env APP_URL "$URL"
    for k in PUBLIC_URL LINKHOP_URL; do case "$(get_env .env $k)" in ''|"$OLD_URL") put $k "$URL" ;; esac; done   # another domain for short links stays
    # A plain http address (a trial on this computer, a home network) runs as "local".
    # Production logs warnings and up; only a trial on this computer (local) keeps the debug level.
    case "$URL" in https://*) put APP_ENV production; put LOG_LEVEL warning; put SESSION_SECURE_COOKIE true ;; *) put APP_ENV local; put LOG_LEVEL debug; put SESSION_SECURE_COOKIE false ;; esac
  fi
  if [ -n "$ADMIN" ]; then put SUPERADMIN_EMAIL "$ADMIN"; [ -n "$(get_env .env ADMIN_EMAIL)" ] && [ "$KEEP_ENV" = 1 ] || put ADMIN_EMAIL "$ADMIN"; fi
  if [ -n "$MAIL_HOST" ]; then
    put MAIL_MAILER smtp; put MAIL_HOST "$MAIL_HOST"; put MAIL_PORT "$MAIL_PORT"
    put MAIL_USERNAME "$MAIL_USER"; put MAIL_PASSWORD "$MAIL_PASS"; put MAIL_FROM_ADDRESS "$MAIL_FROM"
  fi
  if [ "$DB" = sqlite ]; then
    put DB_CONNECTION sqlite
    put DB_DATABASE "$DB_PATH"
  else
    [ "$(get_env .env DB_CONNECTION)" = mariadb ] || put DB_CONNECTION mysql
    put DB_HOST "$DB_HOST"; put DB_PORT "$DB_PORT"; put DB_DATABASE "$DB_NAME"
    put DB_USERNAME "$DB_USER"; put DB_PASSWORD "$DB_PASS"
  fi
fi
if [ "$DRY" = 0 ]; then
  no_made_up_keys
  old_hidden_apps
  set_env .env HOP_APP linkhop
  [ -n "$(get_env .env DB_QUEUE)" ] || set_env .env DB_QUEUE linkhop   # its own queue: the hub and BioHop use the same jobs table
  set_env .env HOP_HUB_URL "$HUB_URL"
  set_env .env HOP_SSO_SECRET "$HUB_SECRET"
  put HOP_HUB_DIR "$HUB_DIR"   # for update.sh and uninstall.sh; empty for a hub on another computer
  hub_db_to_env
fi
grep -qE '^APP_KEY=.+' .env 2>/dev/null || step "Creating the app key" "$PHP_BIN" artisan key:generate --force
step "Creating the database tables" "$PHP_BIN" artisan migrate --force
hub_db_check   # the hub's tables must be in this database, or every page would fail
step "Linking the storage folder" "$PHP_BIN" artisan storage:link --force
step "Warming caches" "$PHP_BIN" artisan optimize



# --- 6. How to keep it running -------------------------------------------------
[ "$DRY" = 1 ] || cat >start.sh <<START
#!/usr/bin/env bash
# Start LinkHop: the web server, the queue worker and the scheduler. Stop with Ctrl+C.
cd "\$(dirname "\$0")" || exit 1
# An older copy that still runs would keep answering at the address, next to a second worker and scheduler.
if (exec 3<>/dev/tcp/127.0.0.1/$PORT) 2>/dev/null; then
  echo "Something already answers on port $PORT, probably LinkHop started earlier. Stop that first (Ctrl+C in its window), then run this again." >&2
  exit 1
fi
$(q "$PHP_BIN") artisan serve --host=127.0.0.1 --port=$PORT &
$(q "$PHP_BIN") artisan queue:work --tries=3 --sleep=3 &
$(q "$PHP_BIN") artisan schedule:work &
trap 'kill 0' INT TERM
wait
START
[ "$DRY" = 1 ] || chmod +x start.sh

hdr "Done"
if [ "$DRY" = 1 ]; then ok "Dry run finished: nothing was installed"; else ok "LinkHop is installed in $DIR"; fi
say ""
if [ "$DRY" = 0 ]; then
  for p in "$PORT" ${OLD_PORT:+"$OLD_PORT"}; do
    port_free "$p" || { warn "Port $p is in use. If that is LinkHop from before, stop it first (Ctrl+C in its window, or stop its service), then start it as below: until then the old copy answers."; break; }
  done
fi
say "  ${B}Start it:${Z}   cd $(q "$DIR") && ./start.sh"
say "  ${B}Open it:${Z}    $URL"
hub_closing
say ""
say "  ${B}Behind nginx (your own domain):${Z} point the web root at $DIR/public, use PHP-FPM, and run these two"
say "  in the background (a systemd service or supervisor):"
say "    $(q "$PHP_BIN") artisan queue:work --tries=3        and        $(q "$PHP_BIN") artisan schedule:work"
CRON="cd $(q "$DIR") && $(q "$PHP_BIN") artisan schedule:run"   # cron reads a % as the end of the line
say "  or the single cron line:  * * * * * ${CRON//%/\\%} >> /dev/null 2>&1"
say "  Update later with ./update.sh · remove with ./uninstall.sh"
say ""
hub_offer_family
if [ "$DRY" = 0 ]; then star_prompt; fi

}
main "$@"; exit $?
