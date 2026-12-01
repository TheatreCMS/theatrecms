# Deployment Guide

TheatreCMS is a custom PHP application (Slim 4 + Doctrine ORM 3 + [delight-im/auth](https://github.com/delight-im/PHP-Auth) + Twig) rather than a mainstream framework, so it doesn't come with all the batteries a Laravel/Symfony deploy would have out of the box: there's no migration runner. This guide walks through provisioning a new production instance end-to-end, including the manual steps that gap requires.

**THIS IS ALPHA SOFTWARE** — see the [project README](README.md). Review the hardening steps below carefully before exposing an instance publicly.

## Requirements

- **PHP 8.2+** with extensions: `ctype`, `json`, `openssl`, `pdo_mysql`, `mbstring`, `xml`, `curl`, `intl`, `zip`, `gd`, `opcache`
- **MariaDB 11.8** or **MySQL 8** (MariaDB 11.8 matches the project's `.ddev/config.yaml` dev environment)
- **nginx** + **PHP-FPM**
- **Composer 2**
- `certbot` (or equivalent) for TLS

## 1. Provision the server

Install the packages above. Create a dedicated OS user (or reuse `www-data`) that will own the app's writable directories and run PHP-FPM.

## 2. Get the code onto the server

```bash
git clone <repo-url> /var/www/theatrecms
cd /var/www/theatrecms
composer install --no-dev --optimize-autoloader
```

No JS build step is required — `www/assets` and `www/themes/default` are pre-built and tracked in git.

## 3. Create `config.yaml`

This file is gitignored and **not shipped with real values**, so it must be created on every new instance. It's read by `app/settings.php` (database connection, Doctrine, Twig, active theme) and `src/Settings/SiteSettings.php` (site branding, editable later from `/admin/settings`).

It lives in the project root (next to `composer.json`). Older versions read it from `app/config.yaml`; when upgrading an existing instance, move it with `mv app/config.yaml config.yaml`.

Copy the committed example and fill in real values:

```bash
cp config.yaml.example config.yaml
```

```yaml
site:
    organization_name: "Your Org"
    name: "Your Theatre"
    site_url: 'https://your-domain.example'
    logo_url: /assets/images/logo.svg
    contact_email: 'admin@your-domain.example'
    social: { facebook: '', twitter: '', instagram: '' }
database:
    driver: pdo_mysql
    host: 127.0.0.1
    port: 3306
    dbname: theatrecms_prod
    user: theatrecms
    password: '<strong random password>'
    charset: utf8mb4
```

Restrict its permissions since it holds database credentials:

```bash
chmod 640 config.yaml
```

## 4. Create the database

```sql
CREATE DATABASE theatrecms_prod CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'theatrecms'@'127.0.0.1' IDENTIFIED BY '<same password as config.yaml>';
GRANT ALL PRIVILEGES ON theatrecms_prod.* TO 'theatrecms'@'127.0.0.1';
FLUSH PRIVILEGES;
```

## 5. Initialize or upgrade the schema

Schema changes ship as hand-written, timestamp-named `.sql` files in `migrations/` (and in
plugins' migration directories). `bin/theatrecms migrate` applies the ones not yet applied, in
filename order, and records each in the `schema_migrations` table. See
`documentation/console.md` for writing migrations.

### Fresh install

```bash
bin/theatrecms migrate
```

On an empty database this applies `migrations/20261001_baseline.sql`, the complete schema
(including delight-im/auth's `users` tables), then any later core and plugin migrations.

### Upgrade an installation that already uses `migrate`

Back up the database, deploy the new code, run `composer install --no-dev --optimize-autoloader`,
then:

```bash
bin/theatrecms migrate --dry-run   # review what will run
bin/theatrecms migrate
```

A migration that fails stops the run and is not recorded. MySQL commits DDL immediately, so
statements before the failing one may have taken effect: fix the database or the file, then re-run.

### Upgrade an installation from before the migration runner

These installs got their schema from `./doctrine orm:schema-tool:create` plus hand-applied files,
and have no `schema_migrations` table; `migrate` refuses to run on them until they are baselined.

1. Bring the schema up to date by hand with the files in `migrations/legacy/`, as before (including
   the media transition below, if the install still has `featured_image_url` columns). The last
   legacy file is `20261001_create_scheduled_task_runs_table.sql`.
2. Run `bin/theatrecms migrate --baseline` once. It records `migrations/20261001_baseline.sql`
   as applied without running it, since the schema already matches that snapshot.
3. Run `bin/theatrecms migrate` to apply every migration added after the baseline.
4. Confirm `./doctrine orm:schema-tool:update --dump-sql` reports nothing to update. From then on,
   use `bin/theatrecms migrate`.

#### Legacy media transition

Back up the database and `www/uploads` first. For an installation that still has legacy
`featured_image_url` columns and no `images` table:

1. While the previous application release is still deployed, apply
   `migrations/legacy/20260903_create_images_table.sql` and
   `migrations/legacy/20260903_add_featured_image_id_to_content_tables.sql`.
2. Run that release's `./backfill-images` to register existing uploads and copy
   legacy URL references. It is safe to repeat before cutover.
3. Put the site in maintenance mode or otherwise stop uploads and content
   writes. Run the previous release's `./backfill-images` one final time.
4. Deploy the new code and run `composer install --no-dev --optimize-autoloader`.
   Keep the site stopped until the remaining database steps are complete.
5. Apply these transition migrations in order:

   ```bash
   mysql -u theatrecms -p theatrecms_prod < migrations/legacy/20260912_rename_images_table_to_media.sql
   mysql -u theatrecms -p theatrecms_prod < migrations/legacy/20260915_add_caption_to_media.sql
   mysql -u theatrecms -p theatrecms_prod < migrations/legacy/20260915_create_media_variants_table.sql
   ```

   The rename preserves rows and repoints existing featured-image foreign keys.
   All three files are idempotent for interrupted/repeated deployments.
6. Before generating variants, run the new release's `bin/theatrecms media:backfill` once
   to register any source uploads that were not represented in the database.
7. Preview and then perform SEO filename renames:
   `bin/theatrecms media:rename-filenames --dry-run`, followed by
   `bin/theatrecms media:rename-filenames`. This command regenerates variants for renamed
   images, so it must run before the general regeneration pass.
8. Run `bin/theatrecms media:regenerate-thumbnails` to fill every remaining registered image
   size. Re-run it with `--size=<name>` when a new size is registered.
9. Start the application and verify it. Once the deployment is healthy, apply
   `migrations/legacy/20260903_drop_featured_image_url_columns.sql` as a follow-up cleanup for
   installations that still have those legacy columns.

Installations that already completed part of this sequence should start at
their first unapplied step. The conditional transition migrations may safely
be re-run, but older migrations are not generally idempotent.

`bin/theatrecms media:rename-filenames [--dry-run]` changes stored files from generated names
to slugs based on the original upload filename (for example,
`/uploads/3ddfb7a0765f10f8c7b6c495.jpg` to
`/uploads/pride-and-prejudice-poster.jpg`). Rows without a known original
filename are skipped. Old URLs stop resolving after a rename because this setup
has no redirect layer.

## 6. Harden settings for production

`app/settings.php` currently hardcodes several dev-only values regardless of environment. Edit them directly on the deploy target:

- `'displayErrorDetails' => false`
- `'doctrine' => ['dev_mode' => false, ...]` — this activates Doctrine's metadata cache at `var/doctrine`
- `'view' => ['cache_enabled' => true, 'debug' => false, ...]`

## 7. Create writable runtime directories

```bash
mkdir -p var/twig var/doctrine var/locks var/log
chown -R www-data:www-data var/ www/uploads
chmod -R 750 var/ www/uploads
```

- `var/twig` — Twig template cache
- `var/doctrine` — Doctrine metadata cache (used once `dev_mode` is `false`)
- `var/sessions` — PHP session storage
- `var/locks` — scheduler locks, one per task (created on first `schedule:run` if missing)
- `var/log` — the scheduler's cron log (see below)
- `www/uploads/` — user-uploaded images (`src/Services/ImageUploadService.php`)

### Schedule recurring tasks

Plugins and themes register recurring tasks (e.g. box-office syncs) that `bin/theatrecms schedule:run`
runs when due. Add one crontab entry for the user that owns `var/`:

```cron
* * * * * cd /path/to/theatrecms && php bin/theatrecms schedule:run >> var/log/schedule.log 2>&1
```

`bin/theatrecms schedule:list` shows each task's last run and status. See `documentation/console.md`.

## 8. Configure nginx + PHP-FPM

- Point the vhost's docroot at `www/` (the front controller is `www/index.php`, analogous to Laravel's `public/`), with a standard rewrite-all-to-`index.php` rule.
- Run the PHP-FPM pool as the same user that owns `var/` and `www/uploads`.
- Once DNS points at the server, obtain a certificate: `certbot --nginx`.

## 9. Create the first administrator

Use `bin/theatrecms user:create-admin` — it boots the app container (reading `config.yaml` the same way `app/bootstrap.php` does) and creates a user with the admin role directly via `UserRepository`, so it works before any admin exists and doesn't depend on `/admin/register`. It's idempotent: if an admin already exists it does nothing unless you pass `--force`.

```bash
bin/theatrecms user:create-admin --email=admin@your-domain.example --username=admin --password='<strong password>'
```

Omit any of `--email`, `--username`, `--password` to be prompted for it interactively (password entry is hidden), or supply them via `THEATRECMS_ADMIN_EMAIL` / `THEATRECMS_ADMIN_USERNAME` / `THEATRECMS_ADMIN_PASSWORD` environment variables instead of flags.

Log in at `https://your-domain.example/admin/login` and confirm you can reach `/admin/users` (gated by the `MANAGE_USERS` capability) to verify the role took effect. Create any further users from that in-app UI from here on.

## 10. Lock down `/admin/register`

Nothing in the app gates this endpoint after the first admin exists — it has no capability check and no "first user only" logic, so it stays open to the public. Block it at the web server once bootstrap is complete:

```nginx
location = /admin/register { return 404; }
```

## Verification checklist

- `curl -I https://your-domain.example/` returns `200` and the homepage renders — confirms nginx, PHP-FPM, the database connection, and Doctrine metadata are all wired correctly.
- Log in at `/admin/login` with the bootstrapped admin credentials.
- From the admin UI, confirm each content area loads without SQL errors: Seasons/Productions, Pages, Posts, Menus, People, Settings (`/admin/settings`) — this exercises both the Doctrine-managed tables and the hand-migrated `migrations/*.sql` tables.
- Upload an image (exercises `www/uploads` permissions) and confirm theme assets load (exercises `www/themes/default`).
- Confirm `/admin/register` now returns 404.
- Tail the PHP-FPM/nginx error logs while testing to confirm `displayErrorDetails: false` isn't masking a real misconfiguration.
