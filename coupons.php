<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';

/* ESCAPE HTML */

function couponEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* GET FILTER VALUES */

function couponGet($key, $default = '') {

    $value = $_GET[$key] ?? $default;

    return is_string($value)
        ? trim($value)
        : $default;
}

$search = couponGet('search');
$status = couponGet('status');
$freeShipping = couponGet('free_shipping');

$limit = (int) couponGet('limit', '20');
$page = max(1, (int) couponGet('page', '1'));

$allowedLimits = [10, 20, 50, 100];

if (!in_array($limit, $allowedLimits, true)) {
    $limit = 20;
}

/* FILTER CONDITIONS */

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "coupon_code LIKE :search";
    $params['search'] = '%' . $search . '%';

}

if (in_array($status, ['active', 'inactive'], true)) {

    $where[] = "status = :status";
    $params['status'] = $status === 'active' ? '1' : '0';

}

if (in_array($freeShipping, ['0', '1'], true)) {

    $where[] = "free_shipping = :free_shipping";
    $params['free_shipping'] = $freeShipping;

}

$whereSql = !empty($where)
    ? ' WHERE ' . implode(' AND ', $where)
    : '';

/* COUNT COUPONS */

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM coupons" . $whereSql
);

$countStmt->execute($params);

$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalRecords / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;


/* FETCH ALL COUPONS */

$sql = "

    SELECT

        id,
        coupon_code,
        description,
        discount_type,
        discount_amount,
        start_date,
        end_date,
        status,
        free_shipping,
        used_times

    FROM coupons

    $whereSql

    ORDER BY id DESC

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

$coupons = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* COUPON STATISTICS */

$stats = $pdo->query("

    SELECT

        COUNT(*) AS total_coupons,

        COALESCE(
            SUM(status = 1), 0
        ) AS active_coupons,

        COALESCE(
            SUM(used_times), 0
        ) AS total_used

    FROM coupons

")->fetch(PDO::FETCH_ASSOC);


/* PAGINATION URL */

function couponPageUrl($page) {

    $query = $_GET;
    $query['page'] = $page;

    return 'coupons.php?' . http_build_query($query);

}


/* DATE FORMAT */

function couponDate($date) {

    if (empty($date)) {
        return '—';
    }

    return date('M d, Y', strtotime($date));

}

require __DIR__ . '/header.php';
?>

<section class="coupon-secction">

    <div class="container-fluid">
        <?php require __DIR__ . '/includes/catalog-flash.php'; ?>


        <!-- PAGE HEADER -->

        <div class="coupon-secction-header">

            <div>

                <span class="coupon-secction-breadcrumb">
                    PROMOTION / COUPON MANAGEMENT
                </span>

                <h1>Coupons</h1>

                <p>
                    Manage your discounts and promotional campaigns.
                </p>

            </div>

            <a href="new-coupon.php"
               class="coupon-secction-add-btn">

                <i class="bi bi-plus-lg"></i>

                New Coupon

            </a>

        </div>


        <!-- STATISTICS CARDS -->

        <div class="row g-3 mb-4">

            <?php

            $statCards = [

                [
                    'label' => 'Total Coupons',
                    'value' => $stats['total_coupons'],
                    'icon' => 'bi-ticket-perforated',
                    'color' => 'navy'
                ],

                [
                    'label' => 'Enabled Coupons',
                    'value' => $stats['active_coupons'],
                    'icon' => 'bi-ticket-detailed',
                    'color' => 'green'
                ],

                [
                    'label' => 'Total Redemptions',
                    'value' => $stats['total_used'],
                    'icon' => 'bi-bag-check',
                    'color' => 'teal'
                ]

            ];

            ?>

            <?php foreach ($statCards as $card): ?>

                <div class="col-12 col-md-4">

                    <div class="coupon-secction-stat-card">

                        <div class="coupon-secction-stat-icon
                            coupon-secction-icon-<?= $card['color']; ?>">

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


        <!-- MAIN CARD -->

        <div class="coupon-secction-card">


            <!-- CARD HEADER -->

            <div class="coupon-secction-card-header">

                <div>

                    <h2>All Coupons</h2>

                    <p>
                        View and manage your promotional coupons.
                    </p>

                </div>

                <span class="coupon-secction-records">

                    <?= number_format($totalRecords); ?>

                    Records

                </span>

            </div>


            <!-- FILTERS -->

            <form method="GET"
                  action="coupons.php"
                  id="couponFilterForm">

                <input type="hidden"
                       name="limit"
                       value="<?= $limit; ?>">

                <div class="coupon-secction-filters">


                    <!-- SEARCH -->

                    <div class="coupon-secction-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               name="search"
                               class="form-control"
                               placeholder="Search coupon code..."
                               aria-label="Search coupon code"
                               value="<?= couponEscape($search); ?>">

                    </div>


                    <!-- STATUS FILTER -->

                    <select name="status"
                            id="couponStatusFilter"
                            aria-label="Coupon status"
                            class="form-select coupon-secction-select">

                        <option value="">All Status</option>

                        <option value="active"
                            <?= $status === 'active'
                                ? 'selected' : ''; ?>>

                            Active

                        </option>

                        <option value="inactive"
                            <?= $status === 'inactive'
                                ? 'selected' : ''; ?>>

                            Inactive

                        </option>

                    </select>


                    <!-- FREE SHIPPING FILTER -->

                    <select name="free_shipping"
                            id="couponShippingFilter"
                            aria-label="Free shipping"
                            class="form-select coupon-secction-select">

                        <option value="">Free Shipping?</option>

                        <option value="1"
                            <?= $freeShipping === '1'
                                ? 'selected' : ''; ?>>

                            Yes

                        </option>

                        <option value="0"
                            <?= $freeShipping === '0'
                                ? 'selected' : ''; ?>>

                            No

                        </option>

                    </select>


                    <button type="submit"
                            class="coupon-secction-filter-btn">

                        <i class="bi bi-funnel"></i>

                        Filter

                    </button>


                    <a href="coupons.php"
                       class="coupon-secction-clear">

                        <i class="bi bi-arrow-counterclockwise"></i>

                        Clear Filters

                    </a>

                </div>

            </form>


            <!-- SELECTED RECORDS -->

            <div class="coupon-secction-selected d-none"
                 id="couponSelectedBar">

                <i class="bi bi-check2-square"></i>

                <span id="couponSelectedCount">
                    0 coupons selected
                </span>

                <button type="button"
                        id="couponClearSelection">

                    Clear Selection

                </button>

            </div>


            <!-- COUPON TABLE -->

            <div class="table-responsive">

                <table class="table coupon-secction-table align-middle">

                    <thead>

                        <tr>

                            <th>

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="couponSelectAll"
                                       aria-label="Select all coupons">

                            </th>

                            <th>Coupon Code</th>

                            <th>Start Date</th>

                            <th>End Date</th>

                            <th>Status</th>

                            <th>Used Times</th>

                            <th class="text-center">Action</th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php if (!empty($coupons)): ?>

                            <?php foreach ($coupons as $coupon): ?>

                                <tr>


                                    <!-- CHECKBOX -->

                                    <td>

                                        <input type="checkbox"
                                               class="form-check-input coupon-secction-checkbox"
                                               aria-label="Select coupon"
                                               value="<?= (int)$coupon['id']; ?>">

                                    </td>


                                    <!-- COUPON CODE -->

                                    <td>

                                        <div class="coupon-secction-code">

                                            <div class="coupon-secction-ticket">

                                                <i class="bi bi-ticket-perforated"></i>

                                            </div>

                                            <div>

                                                <strong>

                                                    <?= couponEscape(
                                                        $coupon['coupon_code']
                                                    ); ?>

                                                </strong>

                                                <?php if ((int)$coupon['free_shipping'] === 1): ?>

                                                    <small class="coupon-secction-shipping">

                                                        <i class="bi bi-truck"></i>

                                                        Free Shipping

                                                    </small>

                                                <?php endif; ?>

                                            </div>

                                        </div>

                                    </td>


                                    <!-- START DATE -->

                                    <td>

                                        <?= couponEscape(
                                            couponDate($coupon['start_date'])
                                        ); ?>

                                    </td>


                                    <!-- END DATE -->

                                    <td>

                                        <?= couponEscape(
                                            couponDate($coupon['end_date'])
                                        ); ?>

                                    </td>


                                    <!-- STATUS -->

                                    <td>

                                        <?php if ((int) $coupon['status'] === 1): ?>

                                            <span class="coupon-secction-status coupon-secction-active">

                                                <span class="coupon-secction-dot"></span>

                                                Active

                                            </span>

                                        <?php else: ?>

                                            <span class="coupon-secction-status coupon-secction-inactive">

                                                <span class="coupon-secction-dot"></span>

                                                Inactive

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- USED TIMES -->

                                    <td>

                                        <span class="coupon-secction-used">

                                            <?= number_format(
                                                (int)$coupon['used_times']
                                            ); ?>

                                        </span>

                                    </td>


                                    <!-- ACTIONS -->

                                    <td>

                                        <div class="coupon-secction-actions">


                                            <!-- VIEW -->

                                            <button type="button"
                                                    class="coupon-secction-action coupon-secction-view"
                                                    title="View Coupon"
                                                    aria-label="View coupon"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#couponViewModal"
                                                    data-coupon="<?= couponEscape(
                                                        json_encode(
                                                            $coupon,
                                                            JSON_INVALID_UTF8_SUBSTITUTE
                                                        )
                                                    ); ?>">

                                                <i class="bi bi-eye"></i>

                                            </button>


                                            <!-- EDIT -->

                                            <a href="edit-record.php?type=coupon&amp;id=<?= (int)$coupon['id']; ?>"
                                               class="coupon-secction-action coupon-secction-edit"
                                               title="Edit Coupon"
                                               aria-label="Edit coupon">

                                                <i class="bi bi-pencil-square"></i>

                                            </a>


                                            <!-- COPY CODE -->

                                            <button type="button"
                                                    class="coupon-secction-action coupon-secction-copy"
                                                    title="Copy Coupon Code"
                                                    aria-label="Copy coupon code"
                                                    data-code="<?= couponEscape(
                                                        $coupon['coupon_code']
                                                    ); ?>">

                                                <i class="bi bi-copy"></i>

                                            </button>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="7">

                                    <div class="coupon-secction-empty">

                                        <div class="coupon-secction-empty-icon">

                                            <i class="bi bi-ticket-perforated"></i>

                                        </div>

                                        <h3>No coupons found</h3>

                                        <p>
                                            Create a coupon or change your filters.
                                        </p>

                                        <a href="new-coupon.php"
                                           class="coupon-secction-add-btn">

                                            <i class="bi bi-plus-lg"></i>

                                            New Coupon

                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION -->

            <div class="coupon-secction-pagination">

                <div class="coupon-secction-pagination-left">

                    <form method="GET"
                          action="coupons.php"
                          class="coupon-secction-limit-form">

                        <input type="hidden"
                               name="search"
                               value="<?= couponEscape($search); ?>">

                        <input type="hidden"
                               name="status"
                               value="<?= couponEscape($status); ?>">

                        <input type="hidden"
                               name="free_shipping"
                               value="<?= couponEscape($freeShipping); ?>">

                        <label for="couponLimit">Show</label>

                        <select name="limit"
                                id="couponLimit"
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

                    <span class="coupon-secction-pagination-info">

                        Showing

                        <?= $totalRecords ? $offset + 1 : 0; ?>

                        -

                        <?= min($offset + $limit, $totalRecords); ?>

                        of <?= $totalRecords; ?> coupons

                    </span>

                </div>


                <div class="coupon-secction-pagination-right">

                    <?php if ($page > 1): ?>

                        <a href="<?= couponEscape(
                            couponPageUrl($page - 1)
                        ); ?>"
                           class="coupon-secction-page-btn">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </a>

                    <?php else: ?>

                        <span class="coupon-secction-page-btn disabled">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </span>

                    <?php endif; ?>


                    <span class="coupon-secction-current-page">

                        <?= $page; ?>

                    </span>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= couponEscape(
                            couponPageUrl($page + 1)
                        ); ?>"
                           class="coupon-secction-page-btn">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </a>

                    <?php else: ?>

                        <span class="coupon-secction-page-btn disabled">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </span>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>


    <!-- VIEW COUPON MODAL -->

    <div class="modal fade"
         id="couponViewModal"
         tabindex="-1"
         aria-labelledby="couponViewTitle"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title" id="couponViewTitle">

                        Coupon Details

                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Close">

                    </button>

                </div>

                <div class="modal-body">

                    <div class="coupon-secction-modal-code">

                        <i class="bi bi-ticket-perforated"></i>

                        <h3 id="viewCouponCode"></h3>

                    </div>

                    <?php

                    $detailFields = [

                        'Description' => 'viewCouponDescription',

                        'Discount Type' => 'viewCouponType',

                        'Discount Amount' => 'viewCouponAmount',

                        'Start Date' => 'viewCouponStart',

                        'End Date' => 'viewCouponEnd',

                        'Status' => 'viewCouponStatus',

                        'Free Shipping' => 'viewCouponShipping',

                        'Used Times' => 'viewCouponUsed'

                    ];

                    ?>

                    <?php foreach ($detailFields as $label => $id): ?>

                        <div class="coupon-secction-detail-row">

                            <span><?= $label; ?></span>

                            <strong id="<?= $id; ?>"></strong>

                        </div>

                    <?php endforeach; ?>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-light"
                            data-bs-dismiss="modal">

                        Close

                    </button>

                </div>

            </div>

        </div>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {

    const section = document.querySelector('.coupon-secction');

    if (!section) return;


    /* AUTOMATIC FILTERS */

    const filterForm = section.querySelector('#couponFilterForm');

    const statusFilter = section.querySelector('#couponStatusFilter');

    const shippingFilter = section.querySelector('#couponShippingFilter');

    [statusFilter, shippingFilter].forEach(function (filter) {

        if (filter && filterForm) {

            filter.addEventListener('change', function () {

                filterForm.requestSubmit();

            });

        }

    });


    /* PAGINATION LIMIT */

    const limitSelect = section.querySelector('#couponLimit');

    if (limitSelect) {

        limitSelect.addEventListener('change', function () {

            this.form.requestSubmit();

        });

    }


    /* SELECT ALL COUPONS */

    const selectAll = section.querySelector('#couponSelectAll');

    const checkboxes = Array.from(

        section.querySelectorAll('.coupon-secction-checkbox')

    );

    const selectedBar = section.querySelector('#couponSelectedBar');

    const selectedCount = section.querySelector('#couponSelectedCount');

    const clearSelection = section.querySelector('#couponClearSelection');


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

        selectedBar.classList.toggle(
            'd-none',
            checked.length === 0
        );

        selectedCount.textContent =
            checked.length + ' coupons selected';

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

        checkbox.addEventListener('change', updateSelection);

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


    /* COPY COUPON CODE */

    section.querySelectorAll('.coupon-secction-copy')

        .forEach(function (button) {

            button.addEventListener('click', async function () {

                const code = this.dataset.code;

                try {

                    await navigator.clipboard.writeText(code);

                    const icon = this.querySelector('i');

                    icon.className = 'bi bi-check-lg';

                    this.title = 'Copied!';

                    setTimeout(() => {

                        icon.className = 'bi bi-copy';

                        this.title = 'Copy Coupon Code';

                    }, 1500);

                } catch (error) {

                    window.prompt('Copy coupon code:', code);

                }

            });

        });


    /* VIEW COUPON MODAL */

    const viewModal = section.querySelector('#couponViewModal');

    if (viewModal) {

        viewModal.addEventListener('show.bs.modal', function (event) {

            const button = event.relatedTarget;

            if (!button || !button.dataset.coupon) return;

            const coupon = JSON.parse(button.dataset.coupon);

            const discountTypes = {

                fixed_order: 'Fixed discount to entire order',

                percentage_order: 'Percentage discount to entire order',

                fixed_product: 'Fixed discount to specific products',

                percentage_product: 'Percentage discount to specific products',

                buy_x_get_y: 'Buy X Get Y'

            };

            const setText = (id, value) => {

                const element = section.querySelector('#' + id);

                if (element) {

                    element.textContent = value ?? '—';

                }

            };

            let discountAmount = '—';

            if (String(coupon.discount_type).includes('percentage')) {

                discountAmount = Number(coupon.discount_amount) + '%';

            } else if (String(coupon.discount_type).includes('fixed')) {

                discountAmount = '₹' + Number(
                    coupon.discount_amount
                ).toFixed(2);

            } else if (coupon.discount_type === 'buy_x_get_y') {

                discountAmount = 'See promotion conditions';

            }

            setText('viewCouponCode', coupon.coupon_code);

            setText(
                'viewCouponDescription',
                coupon.description || '—'
            );

            setText(
                'viewCouponType',
                discountTypes[coupon.discount_type]
                || coupon.discount_type
            );

            setText('viewCouponAmount', discountAmount);

            setText('viewCouponStart', coupon.start_date || '—');

            setText('viewCouponEnd', coupon.end_date || 'No expiry date');

            setText(
                'viewCouponStatus',
                Number(coupon.status) === 1 ? 'Active' : 'Inactive'
            );

            setText(
                'viewCouponShipping',
                Number(coupon.free_shipping) === 1 ? 'Yes' : 'No'
            );

            setText('viewCouponUsed', coupon.used_times);

        });

    }

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
