<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';


/* ESCAPE HTML */

function customerEscape($value) {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );

}


/* GET REQUEST VALUES */

function customerGet($key, $default = '') {

    $value = $_GET[$key] ?? $default;

    return is_string($value)
        ? trim($value)
        : $default;

}


/* SEARCH AND FILTER */

$search = customerGet('search');

$status = customerGet('status');

$limit = (int) customerGet('limit', '20');

$page = max(
    1,
    (int) customerGet('page', '1')
);

$allowedLimits = [10, 20, 50, 100];

if (!in_array($limit, $allowedLimits, true)) {
    $limit = 20;
}

$allowedStatuses = [
    'active',
    'inactive'
];

$where = [];

$params = [];


/* SEARCH BY NAME, EMAIL OR PHONE */

if ($search !== '') {

    $where[] = "(
        full_name LIKE :name_search
        OR email LIKE :email_search
        OR phone LIKE :phone_search
    )";

    $params['name_search'] = '%' . $search . '%';

    $params['email_search'] = '%' . $search . '%';
    $params['phone_search'] = '%' . $search . '%';

}


/* STATUS FILTER */

if (in_array($status, $allowedStatuses, true)) {

    $where[] = "status = :status";

    $params['status'] = $status;

}

$whereSql = !empty($where)
    ? ' WHERE ' . implode(' AND ', $where)
    : '';


/* COUNT FILTERED CUSTOMERS */

$countStmt = $pdo->prepare(

    "SELECT COUNT(*) FROM customers" . $whereSql

);

$countStmt->execute($params);

$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalRecords / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;


/* FETCH CUSTOMERS */

$sql = "

    SELECT

        id,
        full_name,
        email,
        phone,
        status,
        created_at

    FROM customers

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

$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* CUSTOMER STATISTICS */

$stats = $pdo->query("

    SELECT

        COUNT(*) AS total_customers,

        SUM(
            status = 'active'
        ) AS active_customers,

        SUM(
            status = 'inactive'
        ) AS inactive_customers

    FROM customers

")->fetch(PDO::FETCH_ASSOC);


/* CUSTOMER INITIALS */

function customerInitials($name) {

    $parts = preg_split(
        '/\s+/u',
        trim($name)
    );

    $initials = '';

    foreach (array_slice($parts, 0, 2) as $part) {

        $initials .= mb_substr(
            $part,
            0,
            1,
            'UTF-8'
        );

    }

    return mb_strtoupper($initials, 'UTF-8');

}


/* PAGINATION URL */

function customerPageUrl($page) {

    $query = $_GET;

    $query['page'] = $page;

    return 'customers.php?' . http_build_query($query);

}

require __DIR__ . '/header.php';
?>

<section class="customer-section">

    <div class="container-fluid">


        <!-- PAGE HEADER -->

        <div class="customer-section-header">

            <div>

                <span class="customer-section-breadcrumb">

                    CUSTOMER / CUSTOMER MANAGEMENT

                </span>

                <h1><?= customerEscape($adminPage['name']); ?></h1>

                <p>
                    View customers who signed up on the website.
                </p>

            </div>

            <div class="customer-section-total">

                <i class="bi bi-people"></i>

                <?= number_format(
                    (int)$stats['total_customers']
                ); ?>

                Customers

            </div>

        </div>


        <!-- STATISTICS CARDS -->

        <div class="row g-3 mb-4">

            <?php

            $statCards = [

                [
                    'label' => 'Total Customers',
                    'value' => $stats['total_customers'],
                    'icon' => 'bi-people',
                    'color' => 'navy'
                ],

                [
                    'label' => 'Active Customers',
                    'value' => $stats['active_customers'],
                    'icon' => 'bi-person-check',
                    'color' => 'green'
                ],

                [
                    'label' => 'Inactive Customers',
                    'value' => $stats['inactive_customers'],
                    'icon' => 'bi-person-x',
                    'color' => 'gray'
                ]

            ];

            ?>

            <?php foreach ($statCards as $card): ?>

                <div class="col-12 col-md-4">

                    <div class="customer-section-stat-card">

                        <div class="customer-section-stat-icon
                            customer-section-icon-<?= $card['color']; ?>">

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


        <!-- MAIN CUSTOMER CARD -->

        <div class="customer-section-card">


            <!-- CARD HEADER -->

            <div class="customer-section-card-header">

                <div>

                    <h2>All Customers</h2>

                    <p>
                        Open a customer to view their contact and address details.
                    </p>

                </div>

                <span class="customer-section-records">

                    <?= number_format($totalRecords); ?>

                    Records

                </span>

            </div>


            <!-- FILTERS -->

            <form method="GET"
                  action="customers.php"
                  id="customerFilterForm">

                <input type="hidden"
                       name="limit"
                       value="<?= $limit; ?>">

                <div class="customer-section-filters">


                    <!-- SEARCH -->

                    <div class="customer-section-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               name="search"
                               class="form-control"
                               placeholder="Search name, email or phone"
                               aria-label="Search by name, email or phone"
                               value="<?= customerEscape($search); ?>">

                    </div>


                    <!-- STATUS -->

                    <select name="status"
                            id="customerStatusFilter"
                            class="form-select customer-section-filter-select">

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


                    <button type="submit"
                            class="customer-section-filter-btn">

                        <i class="bi bi-funnel"></i>

                        Filter

                    </button>


                    <a href="customers.php"
                       class="customer-section-clear">

                        <i class="bi bi-arrow-counterclockwise"></i>

                        Clear Filters

                    </a>

                </div>

            </form>


            <!-- SELECTED CUSTOMERS -->

            <div class="customer-section-selected d-none"
                 id="customerSelectedBar">

                <i class="bi bi-check2-square"></i>

                <span id="customerSelectedCount">

                    0 customers selected

                </span>

                <button type="button"
                        id="customerClearSelection">

                    Clear Selection

                </button>

            </div>


            <!-- CUSTOMER TABLE -->

            <div class="table-responsive">

                <table class="table customer-section-table align-middle">

                    <thead>

                        <tr>

                            <th>

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="customerSelectAll"
                                       aria-label="Select all customers">

                            </th>

                            <th>Full Name</th>

                            <th>Contact</th>

                            <th>Status</th>

                            <th>Created At</th>

                            <th class="text-center">

                                Action

                            </th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($customers)): ?>

                            <?php foreach ($customers as $customer): ?>

                                <tr>

                                    <!-- CHECKBOX -->

                                    <td>

                                        <input type="checkbox"
                                               class="form-check-input customer-section-checkbox"
                                               value="<?= (int)$customer['id']; ?>"
                                               aria-label="Select customer">

                                    </td>


                                    <!-- CUSTOMER NAME -->

                                    <td>

                                        <div class="customer-section-profile">

                                            <div class="customer-section-avatar">

                                                <?= customerEscape(
                                                    customerInitials(
                                                        $customer['full_name']
                                                    )
                                                ); ?>

                                            </div>

                                            <div>

                                                <a href="view-record.php?type=customer&amp;id=<?= (int)$customer['id']; ?>"
                                                   class="customer-section-name">

                                                    <?= customerEscape(
                                                        $customer['full_name']
                                                    ); ?>

                                                </a>

                                            </div>

                                        </div>

                                    </td>


                                    <!-- CONTACT -->

                                    <td>

                                        <span class="customer-section-email">

                                            <?= customerEscape(
                                                $customer['email']
                                            ); ?>

                                        </span>
                                        <?php if (!empty($customer['phone'])): ?>
                                            <small class="d-block text-muted"><?= customerEscape($customer['phone']); ?></small>
                                        <?php endif; ?>

                                    </td>


                                    <!-- STATUS -->

                                    <td>

                                        <?php if ($customer['status'] === 'active'): ?>

                                            <span class="customer-section-status customer-section-active">

                                                <span class="customer-section-dot"></span>

                                                Active

                                            </span>

                                        <?php else: ?>

                                            <span class="customer-section-status customer-section-inactive">

                                                <span class="customer-section-dot"></span>

                                                Inactive

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- CREATED DATE -->

                                    <td>

                                        <span class="customer-section-date">

                                            <?= date(
                                                'M d, Y',
                                                strtotime($customer['created_at'])
                                            ); ?>

                                        </span>

                                    </td>


                                    <!-- ACTION -->

                                    <td>

                                        <div class="customer-section-actions">

                                            <a href="view-record.php?type=customer&amp;id=<?= (int)$customer['id']; ?>"
                                               class="customer-section-view w-auto gap-2 px-2">
                                                <i class="bi bi-eye" aria-hidden="true"></i> View details

                                            </a>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="6">

                                    <div class="customer-section-empty">

                                        <div class="customer-section-empty-icon">

                                            <i class="bi bi-people"></i>

                                        </div>

                                        <?php if ((int) $stats['total_customers'] === 0): ?>
                                            <h3>No customer signups yet</h3>
                                            <p>New website signups will appear here.</p>
                                        <?php else: ?>
                                            <h3>No customers found</h3>
                                            <p>No customers match your current filters.</p>
                                            <a href="customers.php" class="customer-section-filter-btn">Clear Filters</a>
                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION -->

            <div class="customer-section-pagination">


                <div class="customer-section-pagination-left">

                    <form method="GET"
                          action="customers.php"
                          class="customer-section-limit-form">

                        <input type="hidden"
                               name="search"
                               value="<?= customerEscape($search); ?>">

                        <input type="hidden"
                               name="status"
                               value="<?= customerEscape($status); ?>">

                        <label for="customerLimit">

                            Show

                        </label>

                        <select name="limit"
                                id="customerLimit"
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


                    <span class="customer-section-pagination-info">

                        Showing

                        <?= $totalRecords
                            ? $offset + 1 : 0; ?>

                        -

                        <?= min(
                            $offset + $limit,
                            $totalRecords
                        ); ?>

                        of <?= $totalRecords; ?> customers

                    </span>

                </div>


                <div class="customer-section-pagination-right">

                    <?php if ($page > 1): ?>

                        <a href="<?= customerEscape(
                            customerPageUrl($page - 1)
                        ); ?>"
                           class="customer-section-page-btn">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </a>

                    <?php else: ?>

                        <span class="customer-section-page-btn disabled">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </span>

                    <?php endif; ?>


                    <span class="customer-section-current-page">

                        <?= $page; ?>

                    </span>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= customerEscape(
                            customerPageUrl($page + 1)
                        ); ?>"
                           class="customer-section-page-btn">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </a>

                    <?php else: ?>

                        <span class="customer-section-page-btn disabled">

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

    const section = document.querySelector(
        '.customer-section'
    );

    if (!section) return;


    /* AUTOMATIC STATUS FILTER */

    const filterForm = section.querySelector(
        '#customerFilterForm'
    );

    const statusFilter = section.querySelector(
        '#customerStatusFilter'
    );

    if (filterForm && statusFilter) {

        statusFilter.addEventListener('change', function () {

            filterForm.requestSubmit();

        });

    }


    /* PAGINATION LIMIT */

    const limitSelect = section.querySelector(
        '#customerLimit'
    );

    if (limitSelect) {

        limitSelect.addEventListener('change', function () {

            this.form.requestSubmit();

        });

    }


    /* SELECT ALL CUSTOMERS */

    const selectAll = section.querySelector(
        '#customerSelectAll'
    );

    const checkboxes = Array.from(

        section.querySelectorAll(
            '.customer-section-checkbox'
        )

    );

    const selectedBar = section.querySelector(
        '#customerSelectedBar'
    );

    const selectedCount = section.querySelector(
        '#customerSelectedCount'
    );

    const clearSelection = section.querySelector(
        '#customerClearSelection'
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
                checked.length + ' customers selected';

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
