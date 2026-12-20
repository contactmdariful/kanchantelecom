#!/usr/bin/env bash
# Runs ON THE SERVER (over SSH) to finish going live:
#  1. create+wire a subdomain to ~/dokan-laravel/current/public (idempotent)
#  2. add Supabase source-DB credentials to the persistent .env (idempotent,
#     only if not already present; never printed)
#  3. dry-run then real-run `migrate:from-supabase` against production MySQL
#     (idempotent upsert, safe to re-run any time to pick up new Supabase data)
#
# Expects env vars (passed via ssh-action `envs:`):
#   SUBDOMAIN_LABEL, ROOT_DOMAIN,
#   SUPABASE_DB_URL, SUPABASE_DB_HOST, SUPABASE_DB_PORT, SUPABASE_DB_DATABASE,
#   SUPABASE_DB_USERNAME, SUPABASE_DB_PASSWORD
set -uo pipefail  # NOT -e: we want to report each stage's own failure clearly

APP_ROOT="$HOME/dokan-laravel"
SHARED_ENV="$APP_ROOT/shared/.env"
FULL_DOMAIN="${SUBDOMAIN_LABEL}.${ROOT_DOMAIN}"

echo "== Step 1: wire existing subdomain ($FULL_DOMAIN) to $APP_ROOT/current/public =="
DOCROOT_DIR="$HOME/$FULL_DOMAIN"
if [ -L "$DOCROOT_DIR" ] && [ "$(readlink -f "$DOCROOT_DIR")" = "$(readlink -f "$APP_ROOT/current/public")" ]; then
  echo "$DOCROOT_DIR is already a symlink pointing at $APP_ROOT/current/public, nothing to do."
elif [ -L "$DOCROOT_DIR" ]; then
  echo "$DOCROOT_DIR is a symlink but points elsewhere ($(readlink -f "$DOCROOT_DIR")); re-pointing it."
  ln -sfn "$APP_ROOT/current/public" "$DOCROOT_DIR"
elif [ -d "$DOCROOT_DIR" ]; then
  BACKUP="${DOCROOT_DIR}.bak-$(date +%Y%m%d%H%M%S)"
  echo "$DOCROOT_DIR is a real directory (not yet wired) - moving it aside to $BACKUP (nothing deleted) and symlinking instead."
  mv "$DOCROOT_DIR" "$BACKUP"
  ln -s "$APP_ROOT/current/public" "$DOCROOT_DIR"
else
  echo "ERROR: $DOCROOT_DIR does not exist. This subdomain needs to already be created in cPanel (Domains) before this script can wire it - create it first, pointing it anywhere, then re-run."
  exit 1
fi
ls -la "$DOCROOT_DIR"

echo "== Step 2: Supabase source-DB credentials in persistent .env =="
if [ ! -f "$SHARED_ENV" ]; then
  echo "ERROR: $SHARED_ENV does not exist yet - run the normal deploy workflow at least once first."
  exit 1
fi
if grep -q '^SUPABASE_DB_URL=' "$SHARED_ENV" || grep -q '^SUPABASE_DB_HOST=' "$SHARED_ENV"; then
  echo "Supabase credentials already present in .env, leaving as-is."
else
  echo "Adding Supabase credentials to .env (values not echoed)."
  php -r '
    $path = $argv[1];
    $env = file_get_contents($path);
    $pairs = [
        "SUPABASE_DB_URL" => $argv[2],
        "SUPABASE_DB_HOST" => $argv[3],
        "SUPABASE_DB_PORT" => $argv[4],
        "SUPABASE_DB_DATABASE" => $argv[5],
        "SUPABASE_DB_USERNAME" => $argv[6],
        "SUPABASE_DB_PASSWORD" => $argv[7],
    ];
    foreach ($pairs as $key => $val) {
        if ($val === "") continue;
        $esc = addcslashes($val, "\"\\");
        $env .= "\n{$key}=\"{$esc}\"";
    }
    file_put_contents($path, $env . "\n");
  ' "$SHARED_ENV" "${SUPABASE_DB_URL:-}" "${SUPABASE_DB_HOST:-}" "${SUPABASE_DB_PORT:-}" "${SUPABASE_DB_DATABASE:-}" "${SUPABASE_DB_USERNAME:-}" "${SUPABASE_DB_PASSWORD:-}"
  chmod 600 "$SHARED_ENV"
fi

cd "$APP_ROOT/current" || { echo "ERROR: $APP_ROOT/current does not exist"; exit 1; }

echo "== Step 3: clear cached config so fresh Supabase env vars are read =="
php artisan config:clear

echo "== Step 4: dry-run migrate:from-supabase (no writes) =="
php artisan migrate:from-supabase --dry-run --chunk=200
DRYRUN_STATUS=$?
if [ $DRYRUN_STATUS -ne 0 ]; then
  echo "ERROR: dry run failed (exit $DRYRUN_STATUS). Not running the real migration. Likely cause: Supabase credentials missing/wrong, or no network from this server to the Supabase Postgres host."
  php artisan config:cache
  exit $DRYRUN_STATUS
fi

echo "== Step 5: REAL migrate:from-supabase (idempotent upsert into production MySQL) =="
php artisan migrate:from-supabase --chunk=200
REAL_STATUS=$?

echo "== Step 6: re-cache config for normal app traffic =="
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "== Step 7: post-migration row counts =="
mysql -h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" -e "select 'users' t, count(*) n from users union all select 'sales', count(*) from sales union all select 'sale_items', count(*) from sale_items union all select 'transactions', count(*) from transactions union all select 'customers', count(*) from customers union all select 'products', count(*) from products union all select 'expenses', count(*) from expenses union all select 'dues', count(*) from dues union all select 'shops', count(*) from shops union all select 'accounts', count(*) from accounts;"

if [ $REAL_STATUS -ne 0 ]; then
  echo "ERROR: real migration exited with status $REAL_STATUS - see output above for which table failed."
  exit $REAL_STATUS
fi

echo "== DONE: $FULL_DOMAIN is live at $APP_ROOT/current/public with production data synced from Supabase =="
