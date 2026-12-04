# NIVIS Admin hosting setup

The release package is for the document root of `nivislabsbackend.bhavicreations.com`. Use a trusted HTTPS certificate, PHP 8.1 or newer, and the PDO MySQL, mbstring, and fileinfo extensions.

1. Extract the release into the subdomain's document root. Keep `.htaccess`, the `includes/.htaccess` file, and the bundled `dependencies` directory. Back up an existing deployment and retain its upload directory.
2. On the hosting server, copy `config.production.example.php` to `config.production.php` and set the production MySQL password privately. You can also place the config outside the document root and set `NIVIS_DB_CONFIG_FILE` to its absolute path. The settings default to `localhost` on port `3306`, database `nivislabsbackend`, and user `bhavicreations`. Use the hosting panel values if its MySQL hostname or username differs.
3. After connecting to the selected database, run `php setup.php --check`. For an empty database, import the release's `schema.sql` through phpMyAdmin and run the check again. For an existing database, back it up before import. The schema adds the pricing columns to the current NIVIS schema. Existing tables with different columns need a migration that preserves their data.
4. Use an existing admin account to sign in. On a fresh database, run `php setup.php admin@example.com` in the hosting terminal and supply the admin password via standard input. Then open the subdomain's login page.

Hosting environment variables can override private settings. The supported values are `NIVIS_APP_ENV`, `NIVIS_DB_HOST`, `NIVIS_DB_PORT`, `NIVIS_DB_NAME`, `NIVIS_DB_USER`, and `NIVIS_DB_PASSWORD`. Keep the production password out of Git and release archives.

For `NIVIS-DB-CONFIG`, run `NIVIS_APP_ENV=production php setup.php --check` from the deployed folder. The check reports the exact private config path and whether the credential variables are available. In production, empty username and password variables fall back to the private config file.

The app's database user needs `SELECT`, `INSERT`, `UPDATE`, and `DELETE` permissions. Use a database account with schema permissions for imports, and give PHP write access to the upload directory.
