# NIVIS Admin hosting setup

NIVIS Admin runs in the document root of `nivislabsbackend.bhavicreations.com`. Use a trusted HTTPS certificate, PHP 8.1 or newer, and the PDO MySQL, mbstring, and fileinfo extensions.

## Deploy from Git on AWS

Set up the database connection once in the server's `config.production.php` beside `index.php`, or set `NIVIS_DB_CONFIG_FILE` in the PHP runtime to point to a private file. Use `nivissoftware` and the MySQL user assigned to it. The default host is `localhost`. If the database runs on a separate server, use its database endpoint.

On a fresh checkout, run `composer install --no-dev` to populate `dependencies`. Run it again when `composer.lock` changes. For an empty database, import the repository's `databash` file.

Run these commands from the AWS checkout when deploying an update.

```bash
git pull --ff-only origin main
NIVIS_APP_ENV=production php setup.php --check
```

The check should report `Database connected in production mode (nivissoftware)` and that the schema and PHP dependencies passed.

## Deploy from a ZIP

1. Extract the release into the subdomain's document root. If you received a private hosting ZIP, upload the ZIP to your hosting home directory outside the web root and choose the subdomain's document root as the extraction destination. Keep `.htaccess`, the `includes/.htaccess` file, and the bundled `dependencies` directory. Back up an existing deployment and retain its upload directory.
2. Use `nivissoftware` on hosting and grant the `bhavicreations` MySQL user access to it. If the database is empty, import the release's `schema.sql` through phpMyAdmin. To move an existing installation, export its current database and import that export into the new database before switching the connection settings. Existing tables with different columns need a migration that preserves their data.
3. The private hosting ZIP includes `config.production.php` alongside `index.php`. For a standard release, upload that file alongside `index.php`, or place it outside the document root and set `NIVIS_DB_CONFIG_FILE` to its absolute path. To create the file manually, copy `config.production.example.php` and fill in the MySQL password. The connection defaults to `localhost` on port `3306`. Use the exact values from the hosting panel, including any database name prefix. Run `php setup.php --check` from the deployed folder to verify the connection and schema.
4. Use an existing admin account to sign in. On a fresh database, run `php setup.php admin@example.com` in the hosting terminal and supply the admin password via standard input. Then open the subdomain's login page.

Hosting environment variables can override private settings. The supported values are `NIVIS_APP_ENV`, `NIVIS_DB_HOST`, `NIVIS_DB_PORT`, `NIVIS_DB_NAME`, `NIVIS_DB_USER`, and `NIVIS_DB_PASSWORD`. Keep the production password out of Git and public release archives. Store any private hosting ZIP outside web-accessible directories.

For `NIVIS-DB-CONFIG`, run `NIVIS_APP_ENV=production php setup.php --check` from the deployed folder. The check reports the exact private config path and whether the credential variables are available. In production, empty username and password variables fall back to the private config file.

For `NIVIS-DB-CONNECTION`, run the same check on the hosting server. It reports the attempted MySQL target and numeric driver error without printing credentials. A `localhost` connection retries over local TCP when the initial connection cannot be opened. To connect to MySQL on a separate server, set its host and port in the private configuration or through `NIVIS_DB_HOST` and `NIVIS_DB_PORT`.

Local XAMPP uses `127.0.0.1` and port `3306` by default. For a local database on a different port, use a private `config.local.php` beside `index.php` that returns an array with a `port` setting. This file is used in local mode.

The app's database user needs `SELECT`, `INSERT`, `UPDATE`, and `DELETE` permissions. Use a database account with schema permissions for imports, and give PHP write access to the upload directory.

## Admin account recovery

Signed-in admins can change their own password through **Admin account menu → Change password**. Enter the current password and confirm the new one.

The release's `schema.sql` includes the `admin_recovery_codes` table. If you migrated an existing database without this table, import `includes/admin-recovery.sql` to enable browser recovery. The app's database user needs the same permissions on `admin_recovery_codes`.

If you forget your admin email or password, run `php setup.php --recovery-code` from the deployed folder. Open the login page, select **Forgot your email or password?**, and enter the code with a new email and password. The code expires after 15 minutes and works once. Generating another code invalidates the previous one. Sign in with the new credentials after the account is created.
