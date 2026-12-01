#!/usr/bin/env bash
# WinProx productie-deploy — geen .git in app-dir; cache buiten httpdocs.
# Gebruik: ./pull-deploy.sh   (vanuit ~/httpdocs/winprox)
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")" && pwd)"
cd "$APP_DIR"

REPO_URL="${WINPROX_REPO_URL:-https://github.com/iniminimi/winprox-v2.git}"
BRANCH="${WINPROX_DEPLOY_BRANCH:-main}"
CACHE_DIR="${WINPROX_DEPLOY_CACHE:-$HOME/deploy-cache/winprox}"
LOCK_HASH_FILE="$CACHE_DIR/.composer-lock-sha256"
COMPOSER="$(command -v composer)"

# De rsync hieronder overschrijft dit script terwijl bash het nog uitvoert; bash
# draait dan de oude versie verder en mist nieuwe regels (zoals een nieuwe
# migratie). Daarom na de sync één keer opnieuw starten met de nieuwe versie.
if [[ "${WINPROX_DEPLOY_SYNCED:-}" != "1" ]]; then
echo "==> Fetch ${BRANCH}"
mkdir -p "$(dirname "$CACHE_DIR")"
if [[ -d "$CACHE_DIR/.git" ]]; then
    git -C "$CACHE_DIR" fetch --depth 1 origin "$BRANCH"
    git -C "$CACHE_DIR" reset --hard "origin/$BRANCH"
    git -C "$CACHE_DIR" clean -fdx
else
    rm -rf "$CACHE_DIR"
    git clone --depth 1 --branch "$BRANCH" "$REPO_URL" "$CACHE_DIR"
fi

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
