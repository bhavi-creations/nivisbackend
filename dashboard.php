<?php

require_once __DIR__ . '/includes/admin-auth.php';

// Dashboard statistics
$dashboardStats = [
    'total_orders' => 194,
    'lifetime_sales' => 79357.82,
    'completed_percentage' => 1,
    'cancelled_percentage' => 0
];

$dashboardStats['other_percentage'] = max(
    0,
    100 - $dashboardStats['completed_percentage']
        - $dashboardStats['cancelled_percentage']
);

// Best selling products
$dashboardProducts = [
    [
        'name' => 'Foaming Face Wash',
        'image' => 'assets/images/foaming-face-wash.webp',
        'price' => 301,
        'sold' => 16
    ],
    [
        'name' => 'Vit C Face Wash',
        'image' => 'assets/images/vit-c-face-wash.webp',
        'price' => 360,
        'sold' => 15
    ],
    [
        'name' => 'Baby Oil',
        'image' => 'assets/images/baby-oil.webp',
        'price' => 234,
        'sold' => 14
    ],
    [
        'name' => 'Foot Cream',
        'image' => 'assets/images/foot-cream.webp',
        'price' => 405,
        'sold' => 13
    ],
    [
        'name' => 'Foaming Face Wash - Acne',
        'image' => 'assets/images/acne-face-wash.webp',
        'price' => 301,
        'sold' => 9
    ]
];

// Summary cards
$dashboardCards = [
    [
        'title' => 'Lifetime Sales',
        'value' => '₹' . number_format(
            $dashboardStats['lifetime_sales'], 2
        ),
        'icon' => 'bi-currency-rupee',
        'color' => 'navy',
        'description' => 'Total store sales'
    ],
    [
        'title' => 'Total Orders',
        'value' => number_format(
            $dashboardStats['total_orders']
        ),
        'icon' => 'bi-bag-check',
        'color' => 'blue',
        'description' => 'Lifetime orders received'
    ],
    [
        'title' => 'Completed Orders',
        'value' => $dashboardStats['completed_percentage'] . '%',
        'icon' => 'bi-check-circle',
        'color' => 'green',
        'description' => 'Order completion rate'
    ],
    [
        'title' => 'Cancelled Orders',
        'value' => $dashboardStats['cancelled_percentage'] . '%',
        'icon' => 'bi-x-circle',
        'color' => 'red',
        'description' => 'Order cancellation rate'
    ]
];

require __DIR__ . '/header.php';
?>

<section class="dashboard">

    <div class="container-fluid">

        <!-- Dashboard Header -->

        <div class="dashboard-header">

            <div>
                <div class="dashboard-eyebrow">
                    STORE OVERVIEW
                </div>

                <h1 class="dashboard-title">
                    Dashboard
                </h1>

                <p class="dashboard-subtitle">
                    Monitor your store performance,
                    sales and orders.
                </p>
            </div>

            <div class="dashboard-date">
                <i class="bi bi-calendar3"></i>

                <span>
                    <?= date('d M, Y'); ?>
                </span>
            </div>

        </div>


        <!-- Summary Cards -->

        <div class="row g-3 g-xl-4 mb-4">

            <?php foreach ($dashboardCards as $card): ?>

                <div class="col-12 col-sm-6 col-xl-3">

                    <div class="dashboard-summary-card">

                        <div class="dashboard-summary-top">

                            <span class="dashboard-summary-label">
                                <?= htmlspecialchars($card['title']); ?>
                            </span>

                            <div class="dashboard-summary-icon
                                dashboard-icon-<?= htmlspecialchars($card['color']); ?>">

                                <i class="bi <?= htmlspecialchars($card['icon']); ?>"></i>

                            </div>

                        </div>

                        <h2 class="dashboard-summary-value">
                            <?= htmlspecialchars($card['value']); ?>
                        </h2>

                        <p class="dashboard-summary-description">
                            <?= htmlspecialchars($card['description']); ?>
                        </p>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>


        <!-- Sales and Lifetime Statistics -->

        <div class="row g-4">

            <!-- Sales Statistics -->

            <div class="col-12 col-xl-8">

                <div class="dashboard-card h-100">

                    <div class="dashboard-card-header">

                        <div>

                            <h3 class="dashboard-card-title">
                                Sales Statistics
                            </h3>

                            <p class="dashboard-card-subtitle">
                                Overview of sales data
                                over selected periods
                            </p>

                        </div>

                        <div class="dashboard-period-filter">

                            <button type="button"
                                    class="dashboard-period-btn"
                                    data-period="daily"
                                    aria-pressed="false">
                                Daily
                            </button>

                            <button type="button"
                                    class="dashboard-period-btn"
                                    data-period="weekly"
                                    aria-pressed="false">
                                Weekly
                            </button>

                            <button type="button"
                                    class="dashboard-period-btn active"
                                    data-period="monthly"
                                    aria-pressed="true">
                                Monthly
                            </button>

                        </div>

                    </div>

                    <div class="dashboard-chart-info">

                        <span class="dashboard-chart-dot"></span>

                        <span>Order Volume</span>

                    </div>

                    <div class="dashboard-sales-chart">

                        <canvas id="dashboardSalesChart"></canvas>

                    </div>

                </div>

            </div>


            <!-- Lifetime Sales -->

            <div class="col-12 col-xl-4">

                <div class="dashboard-card h-100">

                    <div class="dashboard-card-header">

                        <div>

                            <h3 class="dashboard-card-title">
                                Lifetime Sales
                            </h3>

                            <p class="dashboard-card-subtitle">
                                Overview of total sales
                                and order status
                            </p>

                        </div>

                        <div class="dashboard-small-icon">
                            <i class="bi bi-pie-chart"></i>
                        </div>

                    </div>

                    <div class="dashboard-lifetime-chart">

                        <canvas id="dashboardLifetimeChart"></canvas>

                        <div class="dashboard-donut-center">

                            <strong>
                                <?= number_format($dashboardStats['total_orders']); ?>
                            </strong>

                            <span>Total Orders</span>

                        </div>

                    </div>

                    <div class="dashboard-lifetime-details">

                        <div class="dashboard-lifetime-row">

                            <div>
                                <span class="dashboard-status-dot dashboard-dot-navy"></span>
                                Other Orders
                            </div>

                            <strong>
                                <?= $dashboardStats['other_percentage']; ?>%
                            </strong>

                        </div>

                        <div class="dashboard-lifetime-row">

                            <div>
                                <span class="dashboard-status-dot dashboard-dot-green"></span>
                                Completed
                            </div>

                            <strong>
                                <?= $dashboardStats['completed_percentage']; ?>%
                            </strong>

                        </div>

                        <div class="dashboard-lifetime-row">

                            <div>
                                <span class="dashboard-status-dot dashboard-dot-red"></span>
                                Cancelled
                            </div>

                            <strong>
                                <?= $dashboardStats['cancelled_percentage']; ?>%
                            </strong>

                        </div>

                    </div>

                    <div class="dashboard-lifetime-revenue">

                        <span>Total Lifetime Revenue</span>

                        <strong>
                            ₹<?= number_format($dashboardStats['lifetime_sales'], 2); ?>
                        </strong>

                    </div>

                </div>

            </div>


            <!-- Best Sellers -->

            <div class="col-12">

                <div class="dashboard-card">

                    <div class="dashboard-card-header">

                        <div>

                            <h3 class="dashboard-card-title">
                                Best Sellers
                            </h3>

                            <p class="dashboard-card-subtitle">
                                A list of your best selling products
                            </p>

                        </div>

                        <a href="products.php"
                           class="dashboard-view-btn">

                            View All Products

                            <i class="bi bi-arrow-up-right"></i>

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

                                <?php

                                $dashboardMaxSold = max(
                                    1,
                                    ...array_column(
                                        $dashboardProducts,
                                        'sold'
                                    )
                                );

                                foreach ($dashboardProducts as $product):

                                    $performance = (
                                        $product['sold'] /
                                        $dashboardMaxSold
                                    ) * 100;

                                ?>

                                    <tr>

                                        <td>

                                            <div class="dashboard-product-info">

                                                <div class="dashboard-product-image">

                                                    <?php if (is_file(__DIR__ . '/' . $product['image'])): ?>

                                                        <img
                                                            src="<?= htmlspecialchars($product['image']); ?>"
                                                            alt="<?= htmlspecialchars($product['name']); ?>"
                                                            loading="lazy">

                                                    <?php else: ?>

                                                        <i class="bi bi-box-seam"></i>

                                                    <?php endif; ?>

                                                </div>

                                                <span class="dashboard-product-name">
                                                    <?= htmlspecialchars($product['name']); ?>
                                                </span>

                                            </div>

                                        </td>

                                        <td class="dashboard-product-price">

                                            ₹<?= number_format($product['price'], 2); ?>

                                        </td>

                                        <td>

                                            <span class="dashboard-sold-badge">

                                                <?= (int) $product['sold']; ?> sold

                                            </span>

                                        </td>

                                        <td>

                                            <div class="dashboard-performance">

                                                <div class="dashboard-progress-track"
                                                     role="progressbar"
                                                     aria-label="Sales relative to top seller"
                                                     aria-valuenow="<?= round($performance); ?>"
                                                     aria-valuemin="0"
                                                     aria-valuemax="100">

                                                    <div class="dashboard-progress-fill"
                                                         style="width: <?= round($performance); ?>%">

                                                    </div>

                                                </div>

                                                <span>
                                                    <?= round($performance); ?>%
                                                </span>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- PHP data for JavaScript -->

<script type="application/json" id="dashboardStatsData">
    <?= json_encode(
        $dashboardStats,
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ); ?>
</script>

<?php require __DIR__ . '/footer.php'; ?>
