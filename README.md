# Nivis Labs shop backend

Our own replacement for the EverShop backend at `admin.nivislabs.in`.
Plain PHP 8.1+ and MySQL with no Composer step and no Node.js, so it runs on normal cPanel hosting.

It answers the **same API calls** the website already makes (`/api/graphql`, `/api/carts/...`,
`/api/razorpay/...`, `/api/customer/...`, `/api/gi-whatsapp/...`). The storefront code therefore stays
as it is. Switching over means changing **one line**: `EVERSHOP_BASE_URL` in `backend_config.php`.

| Part | What it does |
|---|---|
| Catalog | Products, categories, images, filters (concern / ingredient / type / size), search |
| Cart | Cart, coupons, shipping charges (flat rate + free above ₹X), COD on/off |
| Checkout | Order creation, stock is reserved at checkout and released if payment fails |
| Razorpay | Creates the Razorpay order and checks the payment signature. A webhook also catches payments when the customer closes the browser |
| Shiprocket | Paid and COD orders go to Shiprocket automatically. AWB, courier and delivery status sync back every hour |
| Customers | WhatsApp OTP sign-up and sign-in, profile, address, order history, tracking |
| Admin panel | `/admin/`: dashboard, orders, products, **bulk import (Excel/CSV + images)**, categories, coupons, customers, settings |

---

## 1. Deploy (one time, about 30 minutes)

### a) Subdomain
In cPanel → **Domains**, create a subdomain such as `shop-api.nivislabs.in`. Set its **document root**
to the `backend/public` folder, for example `/home/ACCOUNT/nivis-backend/public`. Turn on SSL (AutoSSL / Let's Encrypt).

Use a *new* subdomain so that the old backend keeps working until you switch.

### b) Upload the files
Upload the whole `backend` folder to `/home/ACCOUNT/nivis-backend/`. Keep it **outside** `public_html`.
Only `public/` may be reachable from the web.

### c) Database
cPanel → **MySQL Databases**: create a database and a user. Give the user ALL PRIVILEGES on the database.

### d) Config
Copy `config.sample.php` to `config.php` and fill in:
- `base_url`: `https://shop-api.nivislabs.in`
- `db`: the database name, user and password from step c
- `razorpay`: key id and secret. Use the **test** keys first (`rzp_test_...`)
- `shiprocket`: the API user email and password (Shiprocket → Settings → API → Configure)
  and the exact pickup location name
- `whatsapp`: see section 4. Until it is set up, use `'provider' => 'log'`
- `smtp`: optional, used for order confirmation and password emails
- `app_secret`: run `php -r "echo bin2hex(random_bytes(32));"` and paste the result

### e) Create the tables and your admin login
cPanel → **Terminal**:
```bash
cd ~/nivis-backend
php tools/setup.php you@nivislabs.in "Your Name"
```
The command asks you for a password. Then open `https://shop-api.nivislabs.in/admin/` and log in.

Make sure `public/assets/catalog` and `storage` are writable (`chmod -R 775 public/assets/catalog storage`).

### f) Cron job
cPanel → **Cron Jobs** → every 30 minutes:
```
php /home/ACCOUNT/nivis-backend/tools/cron.php > /dev/null 2>&1
```
The job releases stock of orders that were never paid (after 3 hours), retries Shiprocket failures and refreshes tracking.

### g) Razorpay webhook
Razorpay Dashboard → **Webhooks** → Add:
- URL: `https://shop-api.nivislabs.in/api/razorpay/webhook`
- Events: `payment.captured`, `order.paid`
- Secret: any strong text. Put the same text in `config.php` → `razorpay.webhook_secret`

---

## 2. Load products
Admin → **Bulk import** → *Download sample sheet*. Fill it in, or reuse your own sheet: the importer
recognises common column names.

| Column | Required | Notes |
|---|---|---|
| Product name | ✔ | |
| Price | ✔ | If **Offer price** is also filled, the offer price is charged and Price becomes the MRP |
| SKU | | Unique code. Re-importing the same SKU **updates** the product |
| Category | | Comma separated for several: `Brightening, Face Serum` |
| Stock quantity | | Sales stop at 0 |
| Weight (grams) | | Sent to Shiprocket. Default 200 g |
| Image file names | | `vc-1.jpg, vc-2.jpg`. The first image is the main image. `https://` links also work |
| Short description, Full description, Skin concern, Key ingredient, Product type, Size | | Used by the website's filters and product pages |

Upload the sheet together with the image files (select them all, or upload one ZIP).

**Category URL keys must match the website links.** The website asks for categories such as `skin-care`,
`hair-care`, `acne`, `brightening`, `sunscreen`, `hyper-pigmentation`, `anti-ageing`, `dehydration`, `grey-hair`,
`thin-hair`, `hair-fall`, `foot-care`, `baby-care`. Check them in Admin → **Categories**.

---

## 3. Test, then switch
1. On a copy of the website, or locally, set `EVERSHOP_BASE_URL` to `https://shop-api.nivislabs.in/` in `backend_config.php`.
2. With Razorpay **test** keys, test these flows:
   - Add to cart, apply a coupon and pay with the test card `4111 1111 1111 1111`
   - Check the order in Admin → Orders: payment should be *Paid*, and the order should appear in Shiprocket
   - Sign up with WhatsApp OTP, then check My Account → Orders and tracking
3. Switch: put the live Razorpay keys in `config.php` and change `backend_config.php` on the live site:
   ```php
   define('EVERSHOP_BASE_URL', getenv('EVERSHOP_BASE_URL') ?: 'https://shop-api.nivislabs.in/');
   ```
4. Delete the website's `cache/` folder so that old product data is not shown.

Rolling back means putting the old URL back in that same line.

---

## 4. WhatsApp OTP
Customer sign-in uses a 6-digit code sent on WhatsApp through the **Meta WhatsApp Cloud API**.
1. In Meta Business → WhatsApp Manager, add the business phone number.
2. Create an **Authentication** message template, for example `login_otp`, with a *Copy code* button. Wait for approval.
3. Copy the *Phone number ID* and create a permanent access token through a System User.
4. Fill in `config.php` → `whatsapp` and set `'provider' => 'meta'`.

While `'provider' => 'log'` is set, no message goes out: the codes are written to `storage/logs/otp-YYYY-MM.log`
for testing. Admin → Settings shows "TEST MODE" in that case.

---

## 5. Daily use
- **Orders**: the *To ship* tab lists paid orders. Shiprocket gets them automatically. Assign the courier and print labels in Shiprocket as usual.
  If an order shows *Shiprocket problem*, open it, read the error (usually the address or PIN code), fix it in Shiprocket or press **Send to Shiprocket** again.
- **Cancel**: set the status to *Canceled*. Stock goes back automatically. Refund the payment in the Razorpay dashboard.
- **Payment shows pending but the money came**: open the order and use *Mark as paid* with the `pay_...` ID from Razorpay. With the webhook set up, this is rarely needed.
- **Shipping charges / COD**: Admin → Settings.
- **Logs**: `storage/logs/` (errors, Razorpay, Shiprocket, OTP, mail).

## Local testing
```bash
# MySQL running, config.php filled in
php tools/setup.php admin@example.com "Admin"
php -S 127.0.0.1:8090 -t public tools/dev-router.php
# storefront, in the website folder:
EVERSHOP_BASE_URL=http://127.0.0.1:8090 php -S 127.0.0.1:8091
```
