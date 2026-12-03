# NIVIS standalone admin prototype

Requires PHP 8+, PDO MySQL, MySQL or MariaDB, and the Bootstrap CDN.

## Local XAMPP setup

1. Start Apache and MySQL. Import `schema.sql` into a dedicated `nivis_admin` database. Create a database user with `SELECT`, `INSERT`, and `UPDATE` access to that database.
2. Create `config.local.php` returning a PHP array with the database `password`. Override `dsn` and `user` if they differ from `config.php`.
3. Run `php setup.php admin@example.com` and enter a password of at least 12 characters via stdin. For local browser setup, add `'local_admin_setup' => true` to `config.local.php`, open `http://localhost/nivis-admin/`, and select **Create your admin account**. The browser form closes after the first admin is created.

Keep `config.local.php` private. Apache uses `.htaccess` to restrict access to configuration and schema files. If you use a different server, configure equivalent rules. Use HTTPS beyond local development.

For a local admin password reset, keep `local_admin_setup` enabled and set `admin_recovery_key` in `config.local.php` to a private random value of at least 32 bytes. Run `php reset-admin.php <admin-id>` and open the resulting localhost link within one hour. Saving a new password invalidates the link and signs you in.

Prices are integer paise; percent coupons use whole percent, fixed coupons use paise. API: GET api/index.php?action=products/categories/collections (one action at a time); POST JSON action=signup/login/quote/checkout/orders. Quote and checkout accept items [{product_id,quantity}], optional coupon; checkout requires session, csrf from login, address, payment_method=cod. Free shipping strictly above 500 rupees after coupon. Shipping defaults to 80 rupees. 
Prototype only: online payment, refunds, carrier API, roles, tax calculation, variant relationships, coupon usage limits, delete, image upload, advanced reports, pagination and existing EverShop API compatibility are not implemented. Admin CRUD is basic create/edit and read-only customer/payment/admin listings. Add rate limits, validation, audit logs, deployment hardening and integration tests before production.
