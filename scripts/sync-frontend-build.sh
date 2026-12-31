#!/usr/bin/env bash
# Safely copies the dokan-managment Vite build output (dist/) into this
# repo's public/ directory, which is what deploy.yml actually ships.
#
# WHY THIS SCRIPT EXISTS (2026-12-22):
# dokan-managment has no CI of its own — the live frontend bundle is built
# locally (`npm run build` in that repo) and its dist/ output is manually
# copied into this repo's public/, then committed/pushed here to trigger
# deploy.yml. A plain `rsync -a --delete dist/ public/` is DANGEROUS: the
# Vite build ships its own generic .htaccess (meant for a plain static SPA,
# with no Laravel knowledge at all) and has no index.php — so a naive sync
# silently overwrites this app's carefully-tuned production .htaccess
# (Laravel front-controller rewrite, LiteSpeed cache-bypass, no-cache on
# index.html/sw.js) and DELETES public/index.php (Laravel's actual front
# controller) outright. This happened for real during this date's session,
# caught only by reviewing `git status` before committing. This script
# exists so that near-miss can't happen silently again.
#
# Usage:
#   scripts/sync-frontend-build.sh /path/to/dokan-managment/dist
#
# Then review `git status`/`git diff` as usual before committing — this
# script does not commit or push anything itself.
set -euo pipefail

if [ $# -ne 1 ]; then
  echo "Usage: $0 /path/to/dokan-managment/dist" >&2
  exit 1
fi

SRC="$1"
REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEST="$REPO_ROOT/public"

if [ ! -f "$SRC/index.html" ]; then
  echo "ERROR: $SRC does not look like a Vite dist/ output (no index.html found)." >&2
  exit 1
fi

# 2026-12-31 (UTC) outage: a bundle built without VITE_API_BASE_URL silently
# talked to the old Supabase backend, so nobody could sign in. Refuse it.
# Build with: VITE_API_BASE_URL=https://dokan.kanchantelecom.com/api npm run build
if ! grep -qF 'https://dokan.kanchantelecom.com/api' "$SRC"/assets/*.js ||
   grep -qE 'https://[a-z0-9]+\.supabase\.co' "$SRC"/assets/*.js; then
  echo "ERROR: this build does not point at the live API (VITE_API_BASE_URL was not set)." >&2
  exit 1
fi

if [ ! -f "$DEST/index.php" ]; then
  echo "ERROR: $DEST/index.php is missing BEFORE the sync even starts — refusing to run" \
       "(this script's whole purpose is to protect that file; something else already" \
       "removed it)." >&2
  exit 1
fi

# Files/paths that belong to the Laravel app, not the SPA build, and must
# NEVER be touched by this sync no matter what dist/ does or doesn't contain.
PROTECTED=(
  ".htaccess"
  "index.php"
  "storage"       # symlink to shared/storage, created by `artisan storage:link`
  ".well-known"   # e.g. ACME/SSL verification files some hosts place here
)

EXCLUDE_ARGS=()
for p in "${PROTECTED[@]}"; do
  EXCLUDE_ARGS+=(--exclude "$p")
done

echo "Syncing $SRC -> $DEST"
echo "Protected (never touched): ${PROTECTED[*]}"

# --delete removes stale files from previous builds, but the --exclude list
# above means it will never remove a protected path even though it doesn't
# exist in $SRC. assets/ is handled separately below.
rsync -a --delete "${EXCLUDE_ARGS[@]}" --exclude "assets" "$SRC"/ "$DEST"/

# Screens left open keep running the previous version (the app never reloads
# them), so their hashed files must stay available: keep the assets of the last
# 5 released builds and drop only older ones.
rsync -a "$SRC"/assets/ "$DEST"/assets/
KEEP="$(mktemp)"
{
  (cd "$SRC/assets" && ls)
  for c in $(git -C "$REPO_ROOT" log -5 --format=%H -- public/index.html); do
    git -C "$REPO_ROOT" ls-tree --name-only "$c" public/assets/ | sed 's#^public/assets/##'
  done
} | sort -u > "$KEEP"
(cd "$DEST/assets" && ls | sort | comm -23 - "$KEEP" | xargs -r rm -f --)
rm -f "$KEEP"

# Hard verification, independent of rsync's own exclude logic: fail loudly
# if either protected file is somehow gone after the sync, rather than
# letting a broken site reach git/deploy unnoticed.
for f in ".htaccess" "index.php"; do
  if [ ! -f "$DEST/$f" ]; then
    echo "ERROR: $DEST/$f is missing AFTER the sync. Do not commit this state." >&2
    echo "Restore it with: git -C \"$REPO_ROOT\" checkout -- public/$f" >&2
    exit 1
  fi
done

echo "OK: $DEST/.htaccess and $DEST/index.php are both still present."
echo "Next: cd \"$REPO_ROOT\" && git status --short   # review before committing"
