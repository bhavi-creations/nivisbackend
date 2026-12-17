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

## Product image upload errors

| Error | Hosting check |
| --- | --- |
| `NIVIS-PRODUCT-UPLOAD-STORAGE` | Give the web PHP user write access to `uploads/products` and check the account's disk quota. Keep images already in `uploads`. |
| `NIVIS-PRODUCT-UPLOAD-TEMP` | Check that PHP's temporary upload directory exists and is writable by web PHP. |
| `NIVIS-PRODUCT-UPLOAD-FILEINFO` | Enable the `fileinfo` extension for the subdomain's PHP version. |
| `NIVIS-PRODUCT-SCHEMA` | Run `php setup.php --check` from the live document root and apply the required migrations to the existing database. If `discount_is_override` or `catalog_discount_percent` is missing, apply `migrations/2026-12-17-product-discount-rules.sql`. |
| `NIVIS-PRODUCT-DB-ACCESS` | Check the app's database grants for `products` and `product_images`. |

The product form accepts JPG, PNG, and WebP images up to 10 MB each. If PHP rejects the file size, check `upload_max_filesize` for each image and `post_max_size` for the entire form.

## Storefront catalog API

Use `http://localhost/nivisbackend/` as the local backend URL. In production, use the HTTPS URL where this backend is deployed. Keep the trailing slash for relative URLs.

| GET path | Response |
| --- | --- |
| `api/categories.php` | `categories` array with active categories, parent IDs, and menu and product display settings |
| `api/products.php?category=skin-care&q=serum&page=1&limit=24` | `products` array and `pagination` object with `page`, `limit`, and `has_more`. All query parameters are optional. `category` takes a category slug, `q` searches names and SKUs, and `limit` accepts 1 to 100. |
| `api/product.php?slug=vitamin-c-serum` | `product` object with gallery, description HTML, and metadata. You can also look up a product with `?sku=YOUR-SKU`. |

Products must be active and catalog-visible, with an active category. Category-filtered listings honor the category's **Show Products** setting. IDs and INR price values are strings. Resolve `image_path` and each path in `product.images` against the backend URL. A missing primary image is `null`.

```js
const backendUrl = 'http://localhost/nivisbackend/';
const response = await fetch(new URL('api/products.php?page=1&limit=24', backendUrl));
const data = await response.json();
if (!response.ok) throw new Error(data.error);

const products = data.products.map(product => ({
    ...product,
    imageUrl: product.image_path ? new URL(product.image_path, backendUrl).href : null,
}));
```

These read-only endpoints accept cross-origin requests without an API key. Errors include an `error` message, with HTTP `400` for invalid query parameters, `404` for missing products, and `503` for a database connection failure.

## Storefront customer accounts

On an existing MariaDB database, import `migrations/2026-12-17-customer-accounts.sql`, then run `php setup.php --check`. A fresh import of `databash` includes the account schema.

The storefront PHP server posts JSON to `api/customers.php` over HTTPS. Set the same random `NIVIS_STOREFRONT_KEY` in both PHP environments and set `NIVIS_CATALOG_API_BASE_URL` on the storefront to the backend's HTTPS URL. The storefront sends the key in the `X-Nivis-Storefront-Key` request header. Local XAMPP can connect over loopback without a key.

| Action | Fields |
| --- | --- |
| `register` | `full_name`, `email`, `phone`, `address_line`, `state`, `postcode`, `password`, optional `city` |
| `login` | `identifier` and `password` |
| `profile` | `customer_id` from the authenticated storefront session |

The storefront creates its own customer session. Use the email as the username, store the phone as a contact number, and require a separate password of at least 15 characters. Customer records are available under **Sales → Customer Signups** in the admin sidebar.

## Product discounts

For an existing database, import `migrations/2026-12-17-product-discount-rules.sql` and run `php setup.php --check`. A fresh database gets the discount settings from `databash`. The migration preserves product prices and uses a uniform existing catalog discount as the default when one can be determined.

The **Discounts** page shows the all-products rate and the effective discount for each product. Product-specific rates take priority. Choose **Use all-products rate** to return a product to the catalog rate.

## Storefront checkout orders

For an existing database, import `migrations/2026-12-17-order-items.sql` and run `php setup.php --check`. New databases get `order_items` from `databash`.

Enable Cash on Delivery or Razorpay under **Settings → Payment**. Cash on delivery creates a confirmed order with a pending payment. Razorpay orders use the gateway's verified payment status. Open **Sales → Orders** and select the order number to see the saved customer information, addresses, line items, and totals.

## Admin account recovery

Signed-in admins can change their own password through **Admin account menu → Change password**. Enter the current password and confirm the new one.

The release's `schema.sql` includes the `admin_recovery_codes` table. If you migrated an existing database without this table, import `includes/admin-recovery.sql` to enable browser recovery. The app's database user needs the same permissions on `admin_recovery_codes`.

If you forget your admin email or password, run `php setup.php --recovery-code` from the deployed folder. Open the login page, select **Forgot your email or password?**, and enter the code with a new email and password. The code expires after 15 minutes and works once. Generating another code invalidates the previous one. Sign in with the new credentials after the account is created.
