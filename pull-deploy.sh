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
# Geen volle migrate: die maakt users opnieuw aan zolang de migrations-tabel leeg is.
php artisan migrate --force --path=database/migrations/2026_11_26_220000_add_translations_enabled_to_tenants_table.php
php artisan migrate --force --path=database/migrations/2026_11_27_120000_add_backoffice_phone_login.php
php artisan migrate --force --path=database/migrations/2026_11_27_143000_make_login_challenge_user_nullable.php
php artisan migrate --force --path=database/migrations/2026_11_26_223500_comment_database_tables.php
php artisan migrate --force --path=database/migrations/2026_11_28_150000_add_display_locale_to_sense_points.php
php artisan migrate --force --path=database/migrations/2026_11_28_162200_add_screen_device_token.php
php artisan migrate --force --path=database/migrations/2026_11_28_190000_add_wifi_to_cameras.php
php artisan migrate --force --path=database/migrations/2026_11_29_001600_move_camera_wifi_to_platform.php
php artisan migrate --force --path=database/migrations/2026_11_29_004600_add_wifi_to_hardware_devices.php
php artisan migrate --force --path=database/migrations/2026_11_29_011000_ensure_wifi_columns_on_hardware_devices.php
php artisan migrate --force --path=database/migrations/2026_11_29_124500_add_camera_card_files.php
php artisan migrate --force --path=database/migrations/2026_11_29_185500_add_ble_until_to_hardware_devices.php
php artisan migrate --force --path=database/migrations/2026_11_29_201500_link_box_camera_to_clock_point.php
php artisan migrate --force --path=database/migrations/2026_11_29_220000_add_camera_enrollment_tickets.php
php artisan migrate --force --path=database/migrations/2026_11_29_233000_drop_camera_box_arrivals.php
php artisan migrate --force --path=database/migrations/2026_11_30_000500_add_box_camera_photos.php
php artisan migrate --force --path=database/migrations/2026_11_30_010000_add_unit_to_camera_enrollment_tickets.php
php artisan migrate --force --path=database/migrations/2026_11_30_120000_add_photo_range_to_cameras.php
php artisan migrate --force --path=database/migrations/2026_11_30_180000_add_unit_id_to_clock_points.php
php artisan migrate --force --path=database/migrations/2026_11_30_210000_add_camera_photos_staff_enabled_to_tenants.php
php artisan migrate --force --path=database/migrations/2026_12_01_130000_add_bytes_to_camera_photos.php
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
