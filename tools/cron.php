<?php
// Run every 30–60 minutes from cPanel → Cron Jobs:
//   php /home/ACCOUNT/backend/tools/cron.php
// 1. Releases stock of online orders that were never paid (after 3 hours).
// 2. Retries orders that failed to reach Shiprocket.
// 3. Refreshes AWB / courier / delivery status from Shiprocket.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/catalog.php';
require __DIR__ . '/../src/cart.php';
require __DIR__ . '/../src/customer.php';
require __DIR__ . '/../src/order.php';
require __DIR__ . '/../src/integrations.php';

$lock = fopen(__DIR__ . '/../storage/cron.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { exit("Another run is in progress.\n"); }

foreach (rows("SELECT * FROM orders WHERE payment_status = 'pending' AND status = 'new' AND created_at < NOW() - INTERVAL 3 HOUR") as $o) {
    if ($o['razorpay_order_id'] && cfg('razorpay.key_id')) {
        try {
            // Last check with Razorpay before canceling.
            $payments = razorpay_api('GET', 'orders/' . $o['razorpay_order_id'] . '/payments');
            foreach ($payments['items'] ?? [] as $p) {
                if ($p['status'] === 'captured') {
                    order_mark_paid($o, $p['id'], 'Payment found during scheduled check (' . $p['id'] . ').');
                    continue 2;
                }
            }
        } catch (Throwable $e) { echo "Razorpay check failed for {$o['order_number']}: {$e->getMessage()}\n"; continue; }
    }
    order_cancel($o, 'payment not completed within 3 hours');
    echo "Canceled unpaid order {$o['order_number']}\n";
}

if (cfg('shiprocket.email')) {
    foreach (rows("SELECT * FROM orders WHERE shiprocket_order_id IS NULL AND payment_status IN ('paid','cod') AND status NOT IN ('canceled') AND created_at > NOW() - INTERVAL 7 DAY") as $o) {
        try { shiprocket_create_order($o); echo "Sent {$o['order_number']} to Shiprocket\n"; }
        catch (Throwable $e) { q('UPDATE orders SET shiprocket_error = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 500), $o['id']]); }
    }
    foreach (rows("SELECT * FROM orders WHERE shiprocket_order_id IS NOT NULL AND shipment_status NOT IN ('delivered','canceled') AND created_at > NOW() - INTERVAL 45 DAY") as $o) {
        try { shiprocket_sync($o); } catch (Throwable $e) { echo "Sync failed {$o['order_number']}: {$e->getMessage()}\n"; }
    }
}
echo "Done " . date('c') . "\n";
