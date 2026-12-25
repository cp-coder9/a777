# Release runbook (manual, repeatable)

Module 3 of the December 2026 audit. This replaces the unfinished automated rehearsal for now. Do every step, in order, and write down the time and result of each one. Rehearse it on `test.architex.co.za` against a copy of the live database before using it on `php.architex.co.za`.

Nothing here runs on live without the owner's sign-off.

## 0. Before the day

- The release commit is on `master`, the full PHPUnit suite and the front-end tests are green in GitHub Actions (`.github/workflows/tests.yml`).
- You have read the list of new migrations since the live build (`ls app/database/migrations`, compare with `SELECT version FROM schema_migrations` on live).
- The new migrations have been run against a restored copy of the live database (step 2 on test) and the time they took is written down.

## 1. Backup (live)

1. cPanel > Backup > Download a full account backup, or at minimum:
   - cPanel > Backup > Download a MySQL database backup of the live database.
   - Archive the live document root folder and the private app folder (File Manager > Compress).
2. Download both files off the server. Check each opens (unzip -l, `gunzip -t`).
3. Write down the file names and sizes.

## 2. Restore a copy and dry-run migrations (on test)

1. Create a scratch database in cPanel (for example `archite4_rehearsal_YYYYMMDD`).
2. Import the live database backup into it (phpMyAdmin > Import, or `mysql scratch < live.sql`).
3. Point the test site's `config/env.php` at the scratch database.
4. Upload the release to the test site (step 4 below), then run:
   `php app/bin/migrate.php`
5. Write down: migrations applied, time taken, any errors. Stop here if there are errors.
6. Smoke test on test (step 6). Point test back at its own database when done and drop the scratch database.

## 3. Maintenance page (live)

Put `public/maintenance.html` in place and enable the maintenance rewrite in `.htaccess` (or the cPanel redirect) so visitors see the notice and no new writes land during the switch.

## 4. Upload the release to a new folder

1. Build the release artefact from the release commit: `php app/bin/build-release.php` (or download the `dist` artefact from the Actions run).
2. Upload it to a NEW folder next to the current one, for example `~/releases/YYYYMMDD-<shortcommit>/`. Never overwrite the running folder.
3. Copy `config/env.php` and the private `storage/` link from the current release into the new folder. Do not copy them from git.
4. `composer install --no-dev --optimize-autoloader` if vendor is not in the artefact.

## 5. Migrate and switch

1. From the new folder: `php app/bin/migrate.php`. Write down what it applied.
2. Grant any platform roles needed (`php app/bin/platform-role.php`, see `platform-roles.md`).
3. Switch the document root (cPanel > Domains > php.architex.co.za > Document Root) to the new folder's `app/public`.
4. Make sure the dispatcher cron points at the new folder's `cron/dispatch.php` (see `cron.md`).
5. Remove the maintenance page.

## 6. Smoke test (write down each result)

- `GET /api/v1/health` returns 200.
- `GET /api/v1/readiness` returns 200 `{"status":"ready"}`. If 503, sign in as a platform admin and open it again to see which component is down.
- Register a new account with a real mailbox. The verification email arrives within two minutes (proves cron and SMTP). Click the link, sign in.
- Sign in with an existing account. Open a project.
- As a member who is not on a project, open its URL: expect "not found".
- Check `~/test-architex-dispatch.log` (or the live equivalent) shows a run every minute.

## 7. Roll back

If any smoke test fails and cannot be fixed in minutes:

1. Switch the document root back to the previous release folder.
2. Point the cron back at the previous folder.
3. If migrations changed data in a way the old build cannot read, restore the database backup from step 1.
4. Write down what failed.

The previous release folder stays on the server until the next release has run for a week.
