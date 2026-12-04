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
$completed = $totalOrders > 0 ? (int) round((int) $orders['completed'] * 100 / $totalOrders) : 0;
$canceled = $totalOrders > 0 ? min(100 - $completed, (int) round((int) $orders['canceled'] * 100 / $totalOrders)) : 0;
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

$dashboardProducts = [
    ['Foaming Face Wash', 'foaming-face-wash.webp', 30100, 16],
    ['Vit C Face Wash', 'vit-c-face-wash.webp', 36000, 15],
    ['Baby Oil', 'baby-oil.webp', 23400, 14],
    ['Foot Cream', 'foot-cream.webp', 40500, 13],
    ['Foaming Face Wash - Acne', 'acne-face-wash.webp', 30100, 9],
];

$dashboardCards = [
    ['Lifetime Sales', $sales, 'bi-currency-rupee', 'navy', 'Total sales excluding canceled orders'],
    ['Total Orders', number_format($totalOrders), 'bi-bag-check', 'blue', 'Lifetime orders received'],
    ['Completed Orders', $completed . '%', 'bi-check-circle', 'green', 'Order completion rate'],
    ['Cancelled Orders', $canceled . '%', 'bi-x-circle', 'red', 'Order cancellation rate'],
];

require __DIR__ . '/header.php';
?>
<section class="dashboard">
    <div class="dashboard-inner">
        <div class="dashboard-header">
            <h1 class="dashboard-title">Dashboard</h1>
            <div class="dashboard-date">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                <time datetime="<?= $today->format('Y-m-d') ?>"><?= $today->format('d M, Y') ?></time>
            </div>
        </div>

        <div class="dashboard-summary-grid">
            <?php foreach ($dashboardCards as [$title, $value, $icon, $color, $description]): ?>
                <div class="dashboard-summary-card">
                    <div class="dashboard-summary-top">
                        <h2 class="dashboard-summary-label"><?= headerEscape($title) ?></h2>
                        <div class="dashboard-summary-icon dashboard-icon-<?= $color ?>" aria-hidden="true">
                            <i class="bi <?= $icon ?>"></i>
                        </div>
                    </div>
                    <p class="dashboard-summary-value"><?= headerEscape($value) ?></p>
                    <p class="dashboard-summary-description"><?= headerEscape($description) ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="dashboard-content-grid">
            <article class="dashboard-card dashboard-sales-card">
                <div class="dashboard-card-header">
                    <div>
                        <h2 class="dashboard-card-title">Sales Statistics</h2>
                        <p class="dashboard-card-subtitle">Orders by period</p>
                    </div>
                    <nav class="dashboard-period-filter" aria-label="Sales period">
                        <?php foreach (array_keys($periods) as $option): ?>
                            <a href="?period=<?= $option ?>" class="dashboard-period-btn<?= $option === $period ? ' active' : '' ?>"
                               <?= $option === $period ? 'aria-current="page"' : '' ?>><?= ucfirst($option) ?></a>
                        <?php endforeach; ?>
                    </nav>
                </div>
                <div class="dashboard-sales-chart">
                    <?php if ($chartMax === 0): ?>
                        <p class="dashboard-chart-empty">No orders in this period.</p>
                    <?php else: ?>
                        <ul class="dashboard-chart-bars" aria-label="Order volumes">
                            <?php foreach ($chartCounts as $label => $count): ?>
                                <li>
                                    <span class="dashboard-bar-track" aria-hidden="true">
                                        <span style="--bar-height: <?= (int) round($count * 100 / $chartMax) ?>%"></span>
                                    </span>
                                    <strong><?= number_format($count) ?></strong>
                                    <span><?= headerEscape($label) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </article>

            <article class="dashboard-card">
                <div class="dashboard-card-header">
                    <div>
                        <h2 class="dashboard-card-title">Lifetime Sales</h2>
                        <p class="dashboard-card-subtitle">Sales and order status</p>
                    </div>
                    <div class="dashboard-small-icon" aria-hidden="true"><i class="bi bi-pie-chart"></i></div>
                </div>

                <div class="dashboard-lifetime-chart"
                     style="--orders-other: <?= $other ?>%; --orders-complete: <?= $totalOrders > 0 ? 100 - $canceled : 0 ?>%;
                            --orders-total: <?= $totalOrders > 0 ? 100 : 0 ?>%;">
                    <div class="dashboard-donut-center">
                        <strong><?= number_format($totalOrders) ?></strong>
                        <span>Total Orders</span>
                    </div>
                </div>

                <div class="dashboard-lifetime-details">
                    <?php foreach ([
                        ['Other Orders', 'navy', $other],
                        ['Completed', 'green', $completed],
                        ['Cancelled', 'red', $canceled],
                    ] as [$label, $color, $percent]): ?>
                        <div class="dashboard-lifetime-row">
                            <div><span class="dashboard-status-dot dashboard-dot-<?= $color ?>" aria-hidden="true"></span><?= $label ?></div>
                            <strong><?= $percent ?>%</strong>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="dashboard-lifetime-revenue">
                    <span>Total Lifetime Revenue</span>
                    <strong><?= headerEscape($sales) ?></strong>
                </div>
            </article>

            <article class="dashboard-card dashboard-best-sellers">
                <div class="dashboard-card-header">
                    <h2 class="dashboard-card-title">Sample Best Sellers</h2>
                    <a href="products.php" class="dashboard-view-btn">
                        View All Products <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                    </a>
                </div>
                <div class="table-responsive">
                    <table class="table dashboard-product-table align-middle">
                        <thead>
                            <tr>
                                <th scope="col">Product Name</th>
                                <th scope="col">Price</th>
                                <th scope="col">Units Sold</th>
                                <th scope="col">Sales Performance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $maxSold = max(array_column($dashboardProducts, 3)); ?>
                            <?php foreach ($dashboardProducts as [$name, $image, $price, $sold]): ?>
                                <?php
                                $imagePath = 'assets/images/' . $image;
                                $performance = (int) round($sold * 100 / $maxSold);
                                ?>
                                <tr>
                                    <td>
                                        <div class="dashboard-product-info">
                                            <div class="dashboard-product-image">
                                                <?php if (is_file(__DIR__ . '/' . $imagePath)): ?>
                                                    <img src="<?= headerEscape($imagePath) ?>" alt="" loading="lazy">
                                                <?php else: ?>
                                                    <i class="bi bi-box-seam" aria-hidden="true"></i>
                                                <?php endif; ?>
                                            </div>
                                            <span class="dashboard-product-name"><?= headerEscape($name) ?></span>
                                        </div>
                                    </td>
                                    <td class="dashboard-product-price"><?= storeMoney($price) ?></td>
                                    <td><span class="dashboard-sold-badge"><?= $sold ?> sold</span></td>
                                    <td>
                                        <div class="dashboard-performance">
                                            <div class="dashboard-progress-track" role="progressbar" aria-label="Sales relative to top seller"
                                                 aria-valuenow="<?= $performance ?>" aria-valuemin="0" aria-valuemax="100">
                                                <div class="dashboard-progress-fill" style="width: <?= $performance ?>%"></div>
                                            </div>
                                            <span><?= $performance ?>%</span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        </div>
    </div>
</section>
<?php require __DIR__ . '/footer.php'; ?>
