<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/admin-records.php';
require_once __DIR__ . '/includes/store-pricing.php';


/* ESCAPE HTML */

function orderEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


/* GET FILTER VALUES */

function orderGet($key, $default = '') {

    $value = $_GET[$key] ?? $default;

    return is_string($value)
        ? trim($value)
        : $default;

}

$search = orderGet('search');

$paymentStatus = orderGet('payment_status');

$shipmentStatus = orderGet('shipment_status');

$limit = (int) orderGet('limit', '20');

$page = max(1, (int) orderGet('page', '1'));


/* ALLOWED VALUES */

$allowedLimits = [10, 20, 50, 100];

if (!in_array($limit, $allowedLimits, true)) {
    $limit = 20;
}

$paymentStatuses = [
    'pending',
    'captured',
    'failed',
    'canceled',
    'refunded'
];

$shipmentStatuses = [
    'pending',
    'processing',
    'shipped',
    'delivered',
    'canceled',
    'returned'
];


/* BUILD FILTER QUERY */

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "(
        order_number LIKE :order_search
        OR customer_email LIKE :email_search
        OR customer_name LIKE :name_search
        OR customer_phone LIKE :phone_search
    )";

    $params['order_search'] =
        '%' . ltrim($search, '#') . '%';

    $params['email_search'] =
        '%' . $search . '%';
    $params['name_search'] = '%' . $search . '%';
    $params['phone_search'] = '%' . $search . '%';

}

if (in_array($paymentStatus, $paymentStatuses, true)) {

    $where[] = "payment_status = :payment_status";

    $params['payment_status'] = $paymentStatus;

}

if (in_array($shipmentStatus, $shipmentStatuses, true)) {

    $where[] = "shipment_status = :shipment_status";

    $params['shipment_status'] = $shipmentStatus;

}

$whereSql = $where
    ? ' WHERE ' . implode(' AND ', $where)
    : '';


/* TOTAL ORDERS AFTER FILTER */

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM orders" . $whereSql
);

$countStmt->execute($params);

$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalRecords / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;


/* FETCH ORDERS */

$sql = "

    SELECT
        id,
        order_number,
        customer_name,
        customer_email,
        customer_phone,
        shipment_status,
        payment_status,
        payment_method,
        grand_total,
        currency,
        created_at

    FROM orders

    $whereSql

    ORDER BY created_at DESC, id DESC

    LIMIT :limit OFFSET :offset

";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {

    $stmt->bindValue(
        ':' . $key,
        $value,
        PDO::PARAM_STR
    );

}

$stmt->bindValue(
    ':limit',
    $limit,
    PDO::PARAM_INT
);

$stmt->bindValue(
    ':offset',
    $offset,
    PDO::PARAM_INT
);

$stmt->execute();

$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* ORDER STATISTICS */

$stats = $pdo->query("

    SELECT

        COUNT(*) AS total_orders,

        SUM(
            payment_status = 'captured'
        ) AS captured_orders,

        SUM(
            shipment_status = 'pending'
        ) AS pending_orders,

        SUM(
            shipment_status = 'canceled'
        ) AS canceled_orders

    FROM orders

")->fetch(PDO::FETCH_ASSOC);


/* STATUS CSS CLASS */

function orderStatusClass($status) {

    switch ($status) {

        case 'captured':
        case 'delivered':
            return 'order-status-success';

        case 'shipped':
            return 'order-status-warning';

        case 'processing':
            return 'order-status-info';

        case 'canceled':
        case 'failed':
            return 'order-status-danger';

        case 'refunded':
        case 'returned':
            return 'order-status-purple';

        default:
            return 'order-status-pending';

    }

}


/* PAGINATION URL */

function orderPageUrl($page) {

    $query = $_GET;

    $query['page'] = $page;

    return 'orders.php?' . http_build_query($query);

}

require __DIR__ . '/header.php';
?>

<section class="order">

    <div class="container-fluid">


        <!-- PAGE HEADER -->

        <div class="order-header">

            <div>

                <span class="order-breadcrumb">
                    SALES / ORDER MANAGEMENT
                </span>

                <h1>Orders</h1>

                <p>
                    Manage and monitor all your customer orders.
                </p>

            </div>

            <div class="order-total-label">

                <i class="bi bi-bag-check"></i>

                <?= number_format(
                    (int)$stats['total_orders']
                ); ?> Orders

            </div>

        </div>


        <!-- ORDER STATISTICS -->

        <div class="row g-3 mb-4">

            <?php

            $statCards = [

                [
                    'label' => 'Total Orders',
                    'value' => $stats['total_orders'],
                    'icon' => 'bi-bag-check',
                    'color' => 'navy'
                ],

                [
                    'label' => 'Payment Captured',
                    'value' => $stats['captured_orders'],
                    'icon' => 'bi-wallet2',
                    'color' => 'green'
                ],

                [
                    'label' => 'Pending Shipments',
                    'value' => $stats['pending_orders'],
                    'icon' => 'bi-clock-history',
                    'color' => 'orange'
                ],

                [
                    'label' => 'Canceled Orders',
                    'value' => $stats['canceled_orders'],
                    'icon' => 'bi-x-circle',
                    'color' => 'red'
                ]

            ];

            ?>

            <?php foreach ($statCards as $card): ?>

                <div class="col-6 col-xl-3">

                    <div class="order-stat-card">

                        <div class="order-stat-icon order-icon-<?= $card['color']; ?>">

                            <i class="bi <?= $card['icon']; ?>"></i>

                        </div>

                        <div>

                            <p><?= $card['label']; ?></p>

                            <h2>

                                <?= number_format(
                                    (int)$card['value']
                                ); ?>

                            </h2>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>


        <!-- MAIN ORDER CARD -->

        <div class="order-card">


            <!-- CARD HEADER -->

            <div class="order-card-header">

                <div>

                    <h2>All Orders</h2>

                    <p>
                        View and track your store transactions.
                    </p>

                </div>

                <span class="order-record-count">

                    <?= number_format($totalRecords); ?>
                    Records

                </span>

            </div>


            <!-- FILTER SECTION -->

            <form method="GET"
                  action="orders.php"
                  id="orderFilterForm">

                <input type="hidden"
                       name="limit"
                       value="<?= $limit; ?>">

                <div class="order-filters">

                    <div class="order-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               class="form-control"
                               name="search"
                               placeholder="Search order, customer, email or phone"
                               aria-label="Search by order number, customer, email or phone"
                               value="<?= orderEscape($search); ?>">

                    </div>


                    <!-- PAYMENT STATUS FILTER -->

                    <select name="payment_status"
                            class="form-select order-filter-select">

                        <option value="">
                            Payment Status
                        </option>

                        <?php foreach ($paymentStatuses as $status): ?>

                            <option value="<?= $status; ?>"
                                <?= $paymentStatus === $status
                                    ? 'selected' : ''; ?>>

                                <?= ucfirst($status); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>


                    <!-- SHIPMENT STATUS FILTER -->

                    <select name="shipment_status"
                            class="form-select order-filter-select">

                        <option value="">
                            Shipment Status
                        </option>

                        <?php foreach ($shipmentStatuses as $status): ?>

                            <option value="<?= $status; ?>"
                                <?= $shipmentStatus === $status
                                    ? 'selected' : ''; ?>>

                                <?= ucfirst($status); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>


                    <button type="submit"
                            class="order-filter-btn">

                        <i class="bi bi-funnel"></i>

                        Filter

                    </button>


                    <a href="orders.php"
                       class="order-clear-filter">

                        <i class="bi bi-arrow-counterclockwise"></i>

                        Clear Filters

                    </a>

                </div>

            </form>


            <!-- SELECTED ORDERS -->

            <div class="order-selected-bar d-none"
                 id="orderSelectedBar">

                <i class="bi bi-check2-square"></i>

                <span id="orderSelectedCount">
                    0 orders selected
                </span>

                <button type="button"
                        id="orderClearSelection">

                    Clear selection

                </button>

            </div>


            <!-- ORDER TABLE -->

            <div class="table-responsive">

                <table class="table order-table align-middle">

                    <thead>

                        <tr>

                            <th>

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="orderSelectAll"
                                       aria-label="Select all orders">

                            </th>

                            <th>Order Number</th>

                            <th>Date</th>

                            <th>Customer</th>

                            <th>Shipment Status</th>

                            <th>Payment Status</th>

                            <th>Total</th>

                            <th class="text-center">
                                Action
                            </th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($orders)): ?>

                            <?php foreach ($orders as $item): ?>

                                <tr>

                                    <td>

                                        <input type="checkbox"
                                               class="form-check-input order-checkbox"
                                               value="<?= (int)$item['id']; ?>"
                                               aria-label="Select order">

                                    </td>


                                    <!-- ORDER NUMBER -->

                                    <td>

                                        <a href="view-record.php?type=order&amp;id=<?= (int)$item['id']; ?>"
                                           class="order-number">

                                            #<?= orderEscape(
                                                ltrim($item['order_number'], '#')
                                            ); ?>

                                        </a>

                                    </td>


                                    <!-- ORDER DATE -->

                                    <td class="order-date">

                                        <?= date(
                                            'M d, Y',
                                            strtotime($item['created_at'])
                                        ); ?>

                                    </td>


                                    <!-- CUSTOMER EMAIL -->

                                    <td>

                                        <strong class="d-block"><?= orderEscape($item['customer_name']); ?></strong>
                                        <div class="order-customer-email">

                                            <?= orderEscape(
                                                $item['customer_email']
                                            ); ?>

                                        </div>
                                        <?php if (!empty($item['customer_phone'])): ?>
                                            <small class="d-block text-muted"><?= orderEscape($item['customer_phone']); ?></small>
                                        <?php endif; ?>

                                    </td>


                                    <!-- SHIPMENT STATUS -->

                                    <td>

                                        <span class="order-status <?= orderStatusClass(
                                            $item['shipment_status']
                                        ); ?>">

                                            <span class="order-status-dot"></span>

                                            <?= orderEscape(
                                                ucfirst($item['shipment_status'])
                                            ); ?>

                                        </span>

                                    </td>


                                    <!-- PAYMENT STATUS -->

                                    <td>

                                        <span class="order-status <?= orderStatusClass(
                                            $item['payment_status']
                                        ); ?>">

                                            <span class="order-status-dot"></span>

                                            <?= orderEscape(
                                                ucfirst($item['payment_status'])
                                            ); ?>

                                        </span>
                                        <small class="d-block mt-1 text-muted"><?= orderEscape(adminOrderPaymentLabel($item['payment_method'])); ?></small>

                                    </td>


                                    <!-- ORDER TOTAL -->

                                    <td>

                                        <span class="order-amount">

                                            <?= orderEscape(storeMoney(storePaise($item['grand_total']), $item['currency'])); ?>

                                        </span>

                                    </td>


                                    <!-- VIEW ORDER -->

                                    <td>

                                        <div class="order-actions">

                                            <a href="view-record.php?type=order&amp;id=<?= (int)$item['id']; ?>"
                                               class="order-view-btn w-auto gap-2 px-2">
                                                <i class="bi bi-eye" aria-hidden="true"></i> View details

                                            </a>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="8">

                                    <div class="order-empty">

                                        <div class="order-empty-icon">

                                            <i class="bi bi-box-seam"></i>

                                        </div>

                                        <h3>No orders found</h3>

                                        <p>
                                            No orders match your current filters.
                                        </p>

                                        <a href="orders.php"
                                           class="order-filter-btn">

                                            Clear Filters

                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION -->

            <div class="order-pagination">

                <div class="order-pagination-left">

                    <form method="GET"
                          action="orders.php"
                          class="order-limit-form">

                        <input type="hidden"
                               name="search"
                               value="<?= orderEscape($search); ?>">

                        <input type="hidden"
                               name="payment_status"
                               value="<?= orderEscape($paymentStatus); ?>">

                        <input type="hidden"
                               name="shipment_status"
                               value="<?= orderEscape($shipmentStatus); ?>">

                        <label for="orderLimit">Show</label>

                        <select name="limit"
                                id="orderLimit"
                                class="form-select">

                            <?php foreach ($allowedLimits as $value): ?>

                                <option value="<?= $value; ?>"
                                    <?= $limit === $value
                                        ? 'selected' : ''; ?>>

                                    <?= $value; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </form>

                    <span class="order-pagination-info">

                        Showing

                        <?= $totalRecords
                            ? $offset + 1 : 0; ?>

                        -

                        <?= min(
                            $offset + $limit,
                            $totalRecords
                        ); ?>

                        of <?= $totalRecords; ?> orders

                    </span>

                </div>


                <div class="order-pagination-right">

                    <?php if ($page > 1): ?>

                        <a href="<?= orderEscape(
                            orderPageUrl($page - 1)
                        ); ?>"
                           class="order-page-btn">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </a>

                    <?php else: ?>

                        <span class="order-page-btn disabled">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </span>

                    <?php endif; ?>


                    <span class="order-current-page">

                        <?= $page; ?>

                    </span>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= orderEscape(
                            orderPageUrl($page + 1)
                        ); ?>"
                           class="order-page-btn">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </a>

                    <?php else: ?>

                        <span class="order-page-btn disabled">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </span>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {

    const section = document.querySelector('.order');

    if (!section) return;


    /* AUTOMATIC FILTER */

    const filterForm = section.querySelector(
        '#orderFilterForm'
    );

    if (filterForm) {

        const filters = filterForm.querySelectorAll(
            '.order-filter-select'
        );

        filters.forEach(function (filter) {

            filter.addEventListener('change', function () {

                filterForm.requestSubmit();

            });

        });

    }


    /* PAGINATION LIMIT */

    const limitSelect = section.querySelector(
        '#orderLimit'
    );

    if (limitSelect) {

        limitSelect.addEventListener('change', function () {

            this.form.requestSubmit();

        });

    }


    /* ORDER CHECKBOX SELECTION */

    const selectAll = section.querySelector(
        '#orderSelectAll'
    );

    const checkboxes = Array.from(
        section.querySelectorAll('.order-checkbox')
    );

    const selectedBar = section.querySelector(
        '#orderSelectedBar'
    );

    const selectedCount = section.querySelector(
        '#orderSelectedCount'
    );

    const clearSelection = section.querySelector(
        '#orderClearSelection'
    );


    function updateSelection() {

        const checked = checkboxes.filter(
            checkbox => checkbox.checked
        );

        if (selectAll) {

            selectAll.checked =
                checkboxes.length > 0 &&
                checked.length === checkboxes.length;

            selectAll.indeterminate =
                checked.length > 0 &&
                checked.length < checkboxes.length;

        }

        if (selectedBar) {

            selectedBar.classList.toggle(
                'd-none',
                checked.length === 0
            );

        }

        if (selectedCount) {

            selectedCount.textContent =
                checked.length + ' orders selected';

        }

    }


    if (selectAll) {

        selectAll.disabled = checkboxes.length === 0;

        selectAll.addEventListener('change', function () {

            checkboxes.forEach(checkbox => {

                checkbox.checked = this.checked;

            });

            updateSelection();

        });

    }


    checkboxes.forEach(function (checkbox) {

        checkbox.addEventListener(
            'change',
            updateSelection
        );

    });


    if (clearSelection) {

        clearSelection.addEventListener('click', function () {

            checkboxes.forEach(checkbox => {

                checkbox.checked = false;

            });

            updateSelection();

        });

    }

    updateSelection();

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
