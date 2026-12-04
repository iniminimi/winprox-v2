#!/usr/bin/env bash
# WinProx productie-deploy — geen .git in app-dir; cache buiten httpdocs.
# Gebruik (vanuit ~/httpdocs/winprox):
#   ./pull-deploy.sh             laatste versie van main
#   ./pull-deploy.sh --van-test  exact de versie die nu op test.winprox.app draait
#   ./pull-deploy.sh <commit>    een vaste commit (volledige sha van 40 tekens)
# Na de deploy staat de versie in storage/app/deployed-version.txt en onderaan de pagina.
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")" && pwd)"
cd "$APP_DIR"

REPO_URL="${WINPROX_REPO_URL:-https://github.com/iniminimi/winprox-v2.git}"
BRANCH="${WINPROX_DEPLOY_BRANCH:-main}"
CACHE_DIR="${WINPROX_DEPLOY_CACHE:-$HOME/deploy-cache/winprox}"
LOCK_HASH_FILE="$CACHE_DIR/.composer-lock-sha256"
TEST_APP_DIR="${WINPROX_TEST_APP_DIR:-$HOME/test.winprox.app/winprox}"
VERSION_FILE="storage/app/deployed-version.txt"
COMPOSER="$(command -v composer)"

# De rsync hieronder overschrijft dit script terwijl bash het nog uitvoert; bash
# draait dan de oude versie verder en mist nieuwe regels (zoals een nieuwe
# migratie). Daarom na de sync één keer opnieuw starten met de nieuwe versie.
if [[ "${WINPROX_DEPLOY_SYNCED:-}" != "1" ]]; then
TARGET="$BRANCH"
case "${1:-}" in
    "")
        ;;
    --van-test)
        if [[ ! -f "$TEST_APP_DIR/$VERSION_FILE" ]]; then
            echo "!! Geen versie gevonden op test ($TEST_APP_DIR/$VERSION_FILE)." >&2
            echo "!! Deploy eerst naar test met ~/deploy-test.sh." >&2
            exit 1
        fi
        TARGET="$(awk '{print $1; exit}' "$TEST_APP_DIR/$VERSION_FILE")"
        if [[ ! "$TARGET" =~ ^[0-9a-f]{40}$ ]]; then
            echo "!! Versiebestand van test is onleesbaar: $TEST_APP_DIR/$VERSION_FILE" >&2
            exit 1
        fi
        echo "==> Versie van test: $TARGET"
        ;;
    *)
        if [[ ! "$1" =~ ^[0-9a-f]{40}$ ]]; then
            echo "!! Onbekend argument: $1" >&2
            echo "!! Gebruik: ./pull-deploy.sh [--van-test | <volledige commit-sha>]" >&2
            exit 1
        fi
        TARGET="$1"
        ;;
esac

echo "==> Fetch ${TARGET}"
mkdir -p "$(dirname "$CACHE_DIR")"
if [[ ! -d "$CACHE_DIR/.git" ]]; then
    rm -rf "$CACHE_DIR"
    git clone --depth 1 --branch "$BRANCH" "$REPO_URL" "$CACHE_DIR"
fi
git -C "$CACHE_DIR" fetch --depth 1 origin "$TARGET"
git -C "$CACHE_DIR" reset --hard FETCH_HEAD
git -C "$CACHE_DIR" clean -fdx

echo "==> Sync code (behoud .env, storage, mysql-data, vendor)"
rsync -a --delete \
    --exclude '.env' \
    --exclude 'storage/' \
    --exclude 'mysql-data/' \
    --exclude 'node_modules/' \
    --exclude 'vendor/' \
    --exclude '.git/' \
    "$CACHE_DIR/" "$APP_DIR/"

echo "==> Opnieuw starten met het nieuwe deployscript"
WINPROX_DEPLOY_SYNCED=1 exec bash "$APP_DIR/pull-deploy.sh"
fi

echo "==> Versie vastleggen"
mkdir -p "$(dirname "$VERSION_FILE")"
printf '%s %s\n' \
    "$(git -C "$CACHE_DIR" rev-parse HEAD)" \
    "$(git -C "$CACHE_DIR" log -1 --format=%cd --date=format:'%Y-%m-%d %H:%M')" \
    > "$VERSION_FILE"
echo "    $(cat "$VERSION_FILE")"

if [[ -f composer.lock ]] && [[ -n "$COMPOSER" ]]; then
    LOCK_HASH="$(sha256sum composer.lock | awk '{print $1}')"
    if [[ ! -d vendor ]] || [[ ! -f "$LOCK_HASH_FILE" ]] || [[ "$(cat "$LOCK_HASH_FILE")" != "$LOCK_HASH" ]]; then
        echo "==> composer install (lock gewijzigd of vendor ontbreekt)"
        "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction
        echo "$LOCK_HASH" > "$LOCK_HASH_FILE"
    else
        echo "==> composer overgeslagen (lock ongewijzigd)"
    fi
fi

echo "==> Laravel"
# Migratielijst op productie is aangevuld (1 december 2026): gewone migrate draait alleen nieuwe migraties.
php artisan migrate --force
echo "==> Controle: openstaande migraties"
PENDING="$(php artisan migrate:status 2>&1 | grep -E 'Pending' || true)"
if [[ -n "$PENDING" ]]; then
    printf '\033[1;41;97m%s\033[0m\n' "!! DEPLOY NIET VOLLEDIG: deze migraties zijn NIET gedraaid:" >&2
    echo "$PENDING" >&2
    echo "!! Draai op de server: php artisan migrate --force   en kijk naar de fout." >&2
    exit 1
fi
echo "    Geen openstaande migraties."
php artisan schedule:clear-cache
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "==> LiteSpeed page-cache legen (anders blijft oude HTML zichtbaar)"
# Plesk/Cloud86: gebruikerscache + purge-header naar localhost.
rm -rf "${HOME}/lscache/"* 2>/dev/null || true
rm -rf /tmp/lshttpd/*/cache 2>/dev/null || true
if command -v curl >/dev/null; then
    curl -sS -o /dev/null -H "X-LiteSpeed-Purge: *" "http://127.0.0.1/" 2>/dev/null || true
    curl -sS -o /dev/null -H "X-LiteSpeed-Purge: *" "https://winprox.app/" 2>/dev/null || true
    curl -sS -o /dev/null -H "X-LiteSpeed-Purge: *" "https://www.winprox.app/" 2>/dev/null || true
fi

if [[ -d .git ]]; then
    echo "==> Verwijder .git uit app-dir"
    rm -rf .git
fi

echo "==> Klaar."
