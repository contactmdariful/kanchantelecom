#!/usr/bin/env bash
# Runs ON THE SERVER (over SSH) to activate a newly-uploaded release.
#
# This lives as its own file (uploaded alongside release.tar.gz) rather than
# being embedded inline in the GitHub Actions workflow YAML, because
# appleboy/ssh-action's inline multi-line `script:` input does not survive
# this script's embedded quotes intact across the ssh transport — bash on
# the server reported a syntax error partway through when it was inlined.
# Running a real uploaded script file avoids that whole class of problem.
#
# Expects these environment variables to already be set (passed via the
# ssh-action `envs:` input): RELEASE_TS, DB_DATABASE, DB_USERNAME, DB_PASSWORD
set -euo pipefail

# --- Layout -----------------------------------------------------
# ~/dokan-laravel/
#   releases/<timestamp>/   one folder per deploy, immutable after release
#   shared/.env             persistent config, survives every deploy
#   shared/storage/         persistent Laravel storage/, survives every deploy
#   current -> releases/<timestamp>   symlink flipped atomically at the end
# The dokan.kanchantelecom.com subdomain's document root must point at
# ~/dokan-laravel/current/public (see docs/cpanel-deploy-setup.md).
APP_ROOT="$HOME/dokan-laravel"
RELEASES_DIR="$APP_ROOT/releases"
SHARED_DIR="$APP_ROOT/shared"
NEW_RELEASE="$RELEASES_DIR/$RELEASE_TS"

echo "== PHP in use =="
php -v
PHP_MAJOR_MINOR=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
case "$PHP_MAJOR_MINOR" in
  8.2|8.3|8.4) ;;
  *)
    echo "ERROR: this app needs PHP 8.2+ but the 'php' on PATH over SSH is $PHP_MAJOR_MINOR."
    echo "Set the correct PHP version for this cPanel account/SSH session (see docs/cpanel-deploy-setup.md) and re-run."
    exit 1
    ;;
esac

mkdir -p "$RELEASES_DIR" "$SHARED_DIR/storage/app/public" \
         "$SHARED_DIR/storage/framework/cache/data" \
         "$SHARED_DIR/storage/framework/sessions" \
         "$SHARED_DIR/storage/framework/views" \
         "$SHARED_DIR/storage/logs"
mkdir -p "$NEW_RELEASE"

echo "== Unpacking release $RELEASE_TS =="
tar -xzf "$HOME/deploy_incoming/release.tar.gz" -C "$NEW_RELEASE"
rm -f "$HOME/deploy_incoming/release.tar.gz"

# Persistent storage/ — replace the shipped empty one with a symlink to shared/storage
rm -rf "$NEW_RELEASE/storage"
ln -s "$SHARED_DIR/storage" "$NEW_RELEASE/storage"

# Persistent .env — created once on first deploy, reused (and never printed) after
if [ ! -f "$SHARED_DIR/.env" ]; then
  echo "== First deploy: creating $SHARED_DIR/.env from .env.example + secrets =="
  cp "$NEW_RELEASE/.env.example" "$SHARED_DIR/.env"
  # Fill in the DB_* values without ever echoing the resulting file.
  php -r '
    $path = $argv[1];
    $db = $argv[2]; $user = $argv[3]; $pass = $argv[4];
    $env = file_get_contents($path);
    $set = function ($env, $key, $val) {
        $val = addcslashes($val, "\"\\");
        return preg_match("/^{$key}=.*/m", $env)
            ? preg_replace("/^{$key}=.*/m", "{$key}=\"{$val}\"", $env)
            : $env . "\n{$key}=\"{$val}\"\n";
    };
    $env = $set($env, "DB_DATABASE", $db);
    $env = $set($env, "DB_USERNAME", $user);
    $env = $set($env, "DB_PASSWORD", $pass);
    file_put_contents($path, $env);
  ' "$SHARED_DIR/.env" "$DB_DATABASE" "$DB_USERNAME" "$DB_PASSWORD"
  chmod 600 "$SHARED_DIR/.env"
fi
ln -sf "$SHARED_DIR/.env" "$NEW_RELEASE/.env"

cd "$NEW_RELEASE"

echo "== Installing Composer dependencies on server (matches server's PHP build) =="
if command -v composer >/dev/null 2>&1; then
  composer install --no-dev --optimize-autoloader --no-interaction
elif [ -f "$HOME/composer.phar" ]; then
  php "$HOME/composer.phar" install --no-dev --optimize-autoloader --no-interaction
else
  echo "== composer not found on PATH; fetching composer.phar into \$HOME =="
  php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
  php composer-setup.php --install-dir="$HOME" --filename=composer.phar
  rm -f composer-setup.php
  php "$HOME/composer.phar" install --no-dev --optimize-autoloader --no-interaction
fi

if ! grep -q '^APP_KEY=base64' "$SHARED_DIR/.env"; then
  echo "== Generating APP_KEY (first deploy only) =="
  php artisan key:generate --force
fi

echo "== Running migrations =="
php artisan migrate --force

echo "== Invalidating cached FK relation map (RelationResolver) in case schema changed =="
php artisan cache:forget db.foreign_keys || true

echo "== Caching config/routes/views =="
php artisan config:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "== Fixing permissions =="
chmod -R ug+rwx storage bootstrap/cache

echo "== Flipping current symlink to new release =="
ln -sfn "$NEW_RELEASE" "$APP_ROOT/current"

echo "== Pruning old releases (keeping last 5, and never one less than 10 minutes old) =="
# Straight count-based pruning (keep last 5, delete the rest immediately) is
# unsafe: LiteSpeed's lsphp worker processes are long-lived and keep
# OPcache-compiled bytecode + open file handles pointing at whatever release
# directory they last served from. A burst of deploys in a short window (as
# happened once - several in ~15 minutes from unrelated pushes before
# deploy.yml had a paths-ignore filter) can rm -rf a release a still-running
# worker is actively using, which crashes that worker on every subsequent
# request with no Laravel-level error (it dies before the app ever boots)
# until it's manually recycled. A 10-minute grace period gives workers time
# to naturally cycle onto newer code (LSAPI recycles workers over time/by
# request count) before their old release directory can be deleted.
cd "$RELEASES_DIR"
ls -1t | tail -n +6 | while read -r old_release; do
  if [ -n "$(find "$old_release" -maxdepth 0 -mmin +10)" ]; then
    rm -rf "$old_release"
  else
    echo "  skipping prune of $old_release (less than 10 minutes old, might still be in use)"
  fi
done

echo "== Deploy of $RELEASE_TS complete. Live at: $APP_ROOT/current =="
