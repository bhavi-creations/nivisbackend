# NIVIS standalone admin prototype

Requires PHP 8+, PDO MySQL, MySQL or MariaDB, and the Bootstrap CDN.

## Local XAMPP setup

1. Start Apache and MySQL. Import `schema.sql` into a dedicated `nivis_admin` database. Create a database user with `SELECT`, `INSERT`, and `UPDATE` access to that database.
2. Create `config.local.php` returning a PHP array with the database `password`. Override `dsn` and `user` if they differ from `config.php`.
3. Run `php setup.php admin@example.com` and enter a password of at least 12 characters via stdin. For local browser setup, add `'local_admin_setup' => true` to `config.local.php`, open `http://localhost/nivis-admin/`, and select **Create your admin account**. The browser form closes after the first admin is created.

Keep `config.local.php` private. Apache uses `.htaccess` to restrict access to configuration and schema files. If you use a different server, configure equivalent rules. Use HTTPS beyond local development.

For a local admin password reset, keep `local_admin_setup` enabled and set `admin_recovery_key` in `config.local.php` to a private random value of at least 32 bytes. Run `php reset-admin.php <admin-id>` and open the resulting localhost link within one hour. Saving a new password invalidates the link and signs you in.

## Live database setup

1. Put the private `config.production.php` next to `config.php` on the hosting server. It overrides the local configuration. The MySQL DSN must use the host and database name shown in your hosting panel, and the configured user needs `SELECT`, `INSERT`, and `UPDATE` on that database.
2. Run `php setup.php --check` from the app folder on the server. If the database is empty or this app's import was interrupted, import `schema.sql` into the selected database through phpMyAdmin. The import creates missing tables and preserves existing rows. For a database from a different backend, check its tables before importing and migrate incompatible data separately.
3. Run `php setup.php --check` again. If the database has no admins, run `php setup.php admin@example.com` and provide the admin password via stdin. Then open the subdomain's `index.php` over HTTPS.

The admin page shows a database error code if startup fails. `NIVIS-DB-ACCESS` indicates a username, password or permissions issue. `NIVIS-DB-NAME` indicates a database name issue. `NIVIS-DB-SCHEMA` indicates missing or incompatible tables, and `NIVIS-DB-CONNECTION` indicates that MySQL could not be reached. The `--check` command also shows which configuration file was loaded.

Prices are integer paise; percent coupons use whole percent, fixed coupons use paise. API: GET api/index.php?action=products/categories/collections (one action at a time); POST JSON action=signup/login/quote/checkout/orders. Quote and checkout accept items [{product_id,quantity}], optional coupon; checkout requires session, csrf from login, address, payment_method=cod. Free shipping strictly above 500 rupees after coupon. Shipping defaults to 80 rupees. 
Prototype only: online payment, refunds, carrier API, roles, tax calculation, variant relationships, coupon usage limits, delete, image upload, advanced reports, pagination and existing EverShop API compatibility are not implemented. Admin CRUD is basic create/edit and read-only customer/payment/admin listings. Add rate limits, validation, audit logs, deployment hardening and integration tests before production.
