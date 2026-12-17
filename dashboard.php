<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/store-pricing.php';

$orders = $pdo->query(
    "SELECT COUNT(*) AS total, SUM(order_status = 'completed') AS completed,
            SUM(order_status = 'canceled') AS canceled,
            COALESCE(SUM(CASE WHEN order_status <> 'canceled' THEN grand_total ELSE 0 END), 0) AS sales
     FROM orders"
)->fetch();

$totalOrders = (int) $orders['total'];
$completedCount = (int) $orders['completed'];
$canceledCount = (int) $orders['canceled'];
$completed = $totalOrders > 0 ? (int) round($completedCount * 100 / $totalOrders) : 0;
$canceled = $totalOrders > 0 ? min(100 - $completed, (int) round($canceledCount * 100 / $totalOrders)) : 0;
$other = $totalOrders > 0 ? 100 - $completed - $canceled : 0;
$sales = storeMoney(storePaise($orders['sales']));

$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
$tomorrow = $today->modify('+1 day');
$periods = [
    'daily' => [$today->modify('-6 days'), '+1 day', 'D d', 7],
    'weekly' => [$today->modify('monday this week')->modify('-5 weeks'), '+1 week', 'd M', 6],
    'monthly' => [$today->modify('first day of this month')->modify('-5 months'), '+1 month', 'M Y', 6],
];
$period = $_GET['period'] ?? 'monthly';
if (!is_string($period) || !isset($periods[$period])) {
    $period = 'monthly';
}

[$periodStart, $interval, $labelFormat, $bucketCount] = $periods[$period];
$ordersByDay = $pdo->prepare(
    'SELECT DATE(created_at), COUNT(*) FROM orders WHERE created_at >= ? AND created_at < ? GROUP BY DATE(created_at)'
);
$ordersByDay->execute([$periodStart->format('Y-m-d'), $tomorrow->format('Y-m-d')]);
$dailyCounts = $ordersByDay->fetchAll(PDO::FETCH_KEY_PAIR);
$chartCounts = [];
$start = $periodStart;
for ($index = 0; $index < $bucketCount; $index++) {
    $end = $start->modify($interval);
    $count = 0;
    for ($day = $start; $day < $end && $day < $tomorrow; $day = $day->modify('+1 day')) {
        $count += (int) ($dailyCounts[$day->format('Y-m-d')] ?? 0);
    }
    $chartCounts[$start->format($labelFormat)] = $count;
    $start = $end;
}
$chartMax = max($chartCounts);

$dashboardProducts = $pdo->query(
    'SELECT id, product_name, sku, price, discount_percent, status
     FROM products WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 5'
)->fetchAll();

$dashboardCards = [
    ['Lifetime sales', $sales, 'bi-currency-rupee'],
    ['Total orders', number_format($totalOrders), 'bi-bag-check'],
    ['Completion rate', $completed . '%', 'bi-check-circle'],
    ['Cancellation rate', $canceled . '%', 'bi-x-circle'],
];
$orderStatuses = [
    ['Completed', 'complete', $completedCount, $completed],
    ['In progress', 'progress', $totalOrders - $completedCount - $canceledCount, $other],
    ['Canceled', 'canceled', $canceledCount, $canceled],
];

require __DIR__ . '/header.php';
?>
<section class="dashboard">
    <div class="dashboard-inner">
        <header class="dashboard-header">
            <div>
                <h1>Dashboard</h1>
                <time datetime="<?= $today->format('Y-m-d') ?>"><?= $today->format('l, j F Y') ?></time>
            </div>
            <a class="admin-primary-button" href="new-product.php">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Add product
            </a>
        </header>

        <dl class="dashboard-summary" aria-label="Store totals">
            <?php foreach ($dashboardCards as [$title, $value, $icon]): ?>
                <div>
                    <dt><i class="bi <?= $icon ?>" aria-hidden="true"></i> <?= headerEscape($title) ?></dt>
                    <dd><?= headerEscape($value) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>

        <div class="dashboard-content-grid">
            <section class="dashboard-panel" aria-labelledby="orderTrendTitle">
                <header class="dashboard-panel-header">
                    <h2 id="orderTrendTitle">Orders over time</h2>
                    <nav class="dashboard-period-filter" aria-label="Order period">
                        <?php foreach (array_keys($periods) as $option): ?>
                            <a href="?period=<?= $option ?>"
                               <?= $option === $period ? 'aria-current="page"' : '' ?>><?= ucfirst($option) ?></a>
                        <?php endforeach; ?>
                    </nav>
                </header>
                <div class="dashboard-chart">
                    <?php if ($chartMax === 0): ?>
                        <p class="dashboard-chart-empty"><i class="bi bi-bar-chart" aria-hidden="true"></i>No orders in this period.</p>
                    <?php endif; ?>
                    <ul class="dashboard-chart-bars" aria-label="Order counts by date">
                        <?php foreach ($chartCounts as $label => $count): ?>
                            <li>
                                <div class="dashboard-chart-column">
                                    <?php if ($chartMax > 0): ?>
                                        <strong><?= number_format($count) ?></strong>
                                        <span style="--bar-height: <?= (int) round($count * 100 / $chartMax) ?>%" aria-hidden="true"></span>
                                    <?php endif; ?>
                                </div>
                                <span><?= headerEscape($label) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </section>

            <section class="dashboard-panel" aria-labelledby="orderStatusTitle">
                <header class="dashboard-panel-header">
                    <h2 id="orderStatusTitle">Order status</h2>
                    <a class="dashboard-panel-link" href="orders.php">View orders <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                </header>

                <div class="dashboard-status-track" aria-hidden="true">
                    <?php foreach ($orderStatuses as [, $status, , $percent]): ?>
                        <span class="dashboard-status-<?= $status ?>" style="width: <?= $percent ?>%"></span>
                    <?php endforeach; ?>
                </div>
                <dl class="dashboard-status-list">
                    <?php foreach ($orderStatuses as [$label, $status, $count]): ?>
                        <div>
                            <dt><span class="dashboard-status-<?= $status ?>" aria-hidden="true"></span><?= $label ?></dt>
                            <dd><?= number_format($count) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>
        </div>

        <section class="dashboard-panel dashboard-products" aria-labelledby="recentProductsTitle">
            <header class="dashboard-panel-header">
                <h2 id="recentProductsTitle">Recent products</h2>
                <a class="dashboard-panel-link" href="products.php">View products <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </header>
            <?php if (!$dashboardProducts): ?>
                <p class="dashboard-products-empty"><i class="bi bi-box-seam" aria-hidden="true"></i> No products yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="dashboard-product-table">
                        <thead>
                            <tr>
                                <th scope="col">Product</th>
                                <th scope="col">SKU</th>
                                <th scope="col">Price</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dashboardProducts as $product): ?>
                                <?php $price = productSellingPrice(storePaise($product['price']), storePaise($product['discount_percent'])); ?>
                                <tr>
                                    <th scope="row"><a href="view-record.php?type=product&amp;id=<?= (int) $product['id'] ?>&amp;from=dashboard"><?= headerEscape($product['product_name']) ?></a></th>
                                    <td><?= headerEscape($product['sku']) ?></td>
                                    <td><?= headerEscape(storeMoney($price)) ?></td>
                                    <td><?= $product['status'] ? 'Active' : 'Disabled' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>
