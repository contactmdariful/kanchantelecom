# cPanel deploy setup (one-time, manual)

This repo deploys itself to the `dokan.kanchantelecom.com` subdomain via
`.github/workflows/deploy.yml` on every push to `main` (or manually via the
"Run workflow" button on the Actions tab). The workflow is written and
committed, but **it has never been run against the real cPanel account** —
no live SSH access was available while building it. Before (or during) the
first real deploy attempt, confirm/do the following on the cPanel account
that the `SSH_HOST` / `SSH_USER` secrets point at:

## 1. SSH access
- cPanel → **SSH Access** → the account must have SSH enabled, and the
  deploy key (whatever public key corresponds to the `SSH_PRIVATE_KEY` +
  `SSH_KEY_PASSPHRASE` secrets already set in GitHub) must be **authorized**
  there. If the repo secrets were populated from a key the user already had
  working for other projects, this is presumably already done — just
  double check with: `ssh -p <SSH_PORT> <SSH_USER>@<SSH_HOST> 'echo ok'`
  works non-interactively (no password prompt) from somewhere you control.

## 2. PHP version
- cPanel → **MultiPHP Manager** (or **Select PHP Version**) → set this
  subdomain/account to **PHP 8.2, 8.3, or 8.4**.
- Separately confirm the `php` binary found over an **SSH shell** is the
  same version — on some cPanel accounts the SSH shell's default `php` is
  an older system PHP even after MultiPHP Manager changes the web-facing
  version. If they differ, the user's cPanel provider support (or a
  `.bash_profile` PATH adjustment, or calling a version-specific binary
  like `php83`) will be needed. **The deploy workflow checks this itself
  on every run** and fails loudly with a clear message if the SSH `php` is
  below 8.2 — the first deploy attempt will surface this immediately if
  it's a problem.

## 3. Composer
- The workflow tries, in order: `composer` on PATH → `~/composer.phar` →
  downloads `composer.phar` into `$HOME` itself if neither exists. The
  last option needs outbound HTTPS from the SSH shell to
  `getcomposer.org`, which ordinary cPanel shared hosting normally allows,
  but isn't guaranteed on every host/firewall. If the auto-download step
  fails, install Composer manually once over SSH and the workflow will
  find it on subsequent runs.

## 4. MySQL database
- cPanel → **MySQL Databases** → confirm a database and a database user
  already exist whose name/username/password **exactly match** the
  `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` GitHub secrets, and that
  the user is added to the database with **all privileges**.
- The workflow assumes the database is reachable at `127.0.0.1:3306` (the
  cPanel-local MySQL, almost always correct). If this account's MySQL is
  genuinely elsewhere, add a `DB_HOST` (and `DB_PORT` if non-default)
  repository secret and update `deploy.yml` / the `.env` template
  generation step to use it — this can't be done without the user adding
  that secret, since this workflow cannot create secrets itself.

## 5. Subdomain document root — **the one step most likely to need a manual fix**
Laravel's web-facing code is `public/` inside the app, not the app root.
The deploy script keeps every release under
`~/dokan-laravel/releases/<timestamp>/` and flips a symlink
`~/dokan-laravel/current` to the latest one after each successful deploy.
**The `dokan.kanchantelecom.com` subdomain's document root must ultimately
serve `~/dokan-laravel/current/public`.** Two ways to get there, in order
of preference:

**Option A (preferred) — point the subdomain straight at it.**
cPanel → **Subdomains** → edit `dokan.kanchantelecom.com` → set
**Document Root** to:
```
dokan-laravel/current/public
```
(cPanel subdomain document roots are relative to the account's home
directory, so this resolves to `~/dokan-laravel/current/public`.) Since
`current` is a symlink that changes on every deploy, and cPanel/Apache
follows the symlink at request time, this keeps working across deploys
with no further action.

**Option B — subdomain root is fixed to something else already (e.g. an
existing `~/dokan.kanchantelecom.com/` or `~/public_html/dokan/`
directory you don't want to change in cPanel).** In that existing
directory, replace its contents with a single symlink instead of real
files:
```
rm -rf ~/dokan.kanchantelecom.com/*      # back this up first if anything is there
ln -s ~/dokan-laravel/current/public ~/dokan.kanchantelecom.com/public_html_link
```
...and set an `.htaccess` or an `index.php` redirector in that root that
includes `~/dokan-laravel/current/public/index.php`, OR more simply just
point cPanel's **Document Root** setting itself at the symlink target —
Option A is simpler and should be used unless cPanel/the hosting setup
specifically disallows changing an existing subdomain's document root.

**This step cannot be verified without live access to the account** — it
depends on exactly how the user already created the `dokan.kanchantelecom.com`
subdomain. Check this FIRST if the first deploy's files land correctly on
the server (the SSH/SCP/composer/migrate steps all succeed) but the site
still 404s or shows a default cPanel page.

## 6. First real deploy — expect one fix-it round
Trigger it via **Actions → Deploy to cPanel → Run workflow** (don't wait
for a push) so the first attempt can be watched and re-run quickly. Read
the job log top to bottom — every step echoes clearly what it's doing
(`== ... ==` banners) and the script stops at the first real error
(`set -euo pipefail`). Most likely first-run issues, in likelihood order:
1. SSH auth failure (key not authorized yet — see §1)
2. PHP version too old over SSH (script catches this explicitly — see §2)
3. Document root not pointing at `current/public` yet (see §5) — the
   deploy itself may report success while the site still doesn't load;
   this is the step to check if everything in the log says OK but the
   browser shows nothing useful
4. Composer extensions missing on the server (e.g. `pdo_mysql`,
   `mbstring`, `bcmath`, `fileinfo` — standard for cPanel PHP but confirm
   via **MultiPHP INI Editor** if composer install reports missing
   extensions)

None of steps 5/6 touch the live Supabase/Lovable production site at
`dokan.kanchantelecom.com`'s *current* DNS target — this all happens on
the new cPanel account, reachable only once DNS is deliberately pointed
there later. See the project's migration plan doc for the cutover step.
