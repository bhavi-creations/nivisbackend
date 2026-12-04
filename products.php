<?php

require_once __DIR__ . '/includes/admin-auth.php';

require_once 'includes/db.php';
require_once __DIR__ . '/includes/store-pricing.php';

// Expected database connection: $pdo (PDO)

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function productPageEscape($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Product Filters

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';
$type = $_GET['type'] ?? '';

$limit = (int) ($_GET['limit'] ?? 20);

if (!in_array($limit, [10, 20, 50, 100], true)) {
    $limit = 20;
}

$page = max(1, (int) ($_GET['page'] ?? 1));

$where = ['p.deleted_at IS NULL'];
$params = [];

if ($search !== '') {

    $where[] = '(p.product_name LIKE :name_search
                 OR p.sku LIKE :sku_search)';

    $params['name_search'] = '%' . $search . '%';
    $params['sku_search'] = '%' . $search . '%';

}

if (in_array($status, ['0', '1'], true)) {

    $where[] = 'p.status = :status';
    $params['status'] = (int) $status;

}

if (in_array($type, ['simple', 'variable'], true)) {

    $where[] = 'p.product_type = :product_type';
    $params['product_type'] = $type;

}

$whereSQL = ' WHERE ' . implode(' AND ', $where);


// Column Sorting

$allowedSorts = [
    'name'   => 'p.product_name',
    'price'  => 'ROUND(p.price * (100 - p.discount_percent) / 100, 2)',
    'stock'  => 'p.quantity',
    'status' => 'p.status',
    'latest' => 'p.id'
];

$sort = $_GET['sort'] ?? 'latest';

if (!isset($allowedSorts[$sort])) {
    $sort = 'latest';
}

$direction = strtolower($_GET['direction'] ?? 'desc');

$direction = $direction === 'asc'
    ? 'ASC'
    : 'DESC';


// Product Statistics

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total_products,
        COALESCE(SUM(status = 1), 0) AS active_products,
        COALESCE(SUM(status = 0), 0) AS disabled_products,
        COALESCE(SUM(
            stock_status = 'out_of_stock'
            OR (manage_stock = 1 AND quantity <= 0)
        ), 0) AS out_of_stock
    FROM products
    WHERE deleted_at IS NULL
")->fetch(PDO::FETCH_ASSOC);


// Total Filtered Products

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM products p
    $whereSQL
");

$countStmt->execute($params);

$totalProducts = (int) $countStmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalProducts / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;


// Fetch Products With Primary Image

$sql = "
    SELECT
        p.*,
        (
            SELECT pi.image_path
            FROM product_images pi
            WHERE pi.product_id = p.id
            ORDER BY
                pi.is_primary DESC,
                pi.sort_order ASC,
                pi.id ASC
            LIMIT 1
        ) AS thumbnail
    FROM products p

    $whereSQL

    ORDER BY {$allowedSorts[$sort]} $direction, p.id DESC

    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {

    $stmt->bindValue(
        ':' . $key,
        $value,
        is_int($value)
            ? PDO::PARAM_INT
            : PDO::PARAM_STR
    );

}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);

$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);


// URL Generator

function productPageUrl($changes = []) {

    $query = array_merge($_GET, $changes);

    return 'products.php?' . http_build_query($query);

}

function productPageSortUrl($column) {

    global $sort, $direction;

    return productPageUrl([
        'sort' => $column,
        'direction' => (
            $sort === $column && $direction === 'ASC'
        ) ? 'desc' : 'asc',
        'page' => 1
    ]);

}

require __DIR__ . '/header.php';
?>

<section class="product-page">

    <div class="container-fluid">
        <?php require __DIR__ . '/includes/catalog-flash.php'; ?>

        <!-- PAGE HEADER -->

        <div class="product-page-header">

            <div>

                <span class="product-page-eyebrow">
                    CATALOG MANAGEMENT
                </span>

                <h1>Products</h1>

                <p>
                    Manage your products, pricing and inventory.
                </p>

            </div>

            <a href="new-product.php"
               class="product-page-primary-btn">

                <i class="bi bi-plus-lg"></i>

                New Product

            </a>

        </div>


        <!-- PRODUCT STATISTICS -->

        <div class="row g-3 mb-4">

            <?php

            $productPageStats = [

                [
                    'label' => 'Total Products',
                    'value' => $stats['total_products'],
                    'icon'  => 'bi-box-seam',
                    'color' => 'navy'
                ],

                [
                    'label' => 'Active Products',
                    'value' => $stats['active_products'],
                    'icon'  => 'bi-check-circle',
                    'color' => 'green'
                ],

                [
                    'label' => 'Disabled Products',
                    'value' => $stats['disabled_products'],
                    'icon'  => 'bi-pause-circle',
                    'color' => 'gray'
                ],

                [
                    'label' => 'Out of Stock',
                    'value' => $stats['out_of_stock'],
                    'icon'  => 'bi-exclamation-circle',
                    'color' => 'red'
                ]

            ];

            foreach ($productPageStats as $item):

            ?>

                <div class="col-6 col-xl-3">

                    <div class="product-page-stat-card">

                        <div class="product-page-stat-icon
                                    <?= productPageEscape($item['color']); ?>">

                            <i class="bi <?= productPageEscape($item['icon']); ?>"></i>

                        </div>

                        <span class="product-page-stat-label">

                            <?= productPageEscape($item['label']); ?>

                        </span>

                        <h2>

                            <?= number_format((int) $item['value']); ?>

                        </h2>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>


        <!-- MAIN PRODUCT CARD -->

        <div class="product-page-card">

            <div class="product-page-card-header">

                <div>

                    <h2>All Products</h2>

                    <p>
                        Manage and organize your product catalogue.
                    </p>

                </div>

                <span class="product-page-count">

                    <?= number_format($totalProducts); ?> Products

                </span>

            </div>


            <!-- SEARCH AND FILTERS -->

            <form action="products.php"
                  method="GET"
                  class="product-page-filter"
                  id="productPageFilterForm">

                <input type="hidden"
                       name="limit"
                       value="<?= $limit; ?>">

                <input type="hidden"
                       name="sort"
                       value="<?= productPageEscape($sort); ?>">

                <input type="hidden"
                       name="direction"
                       value="<?= strtolower($direction); ?>">

                <div class="row g-3 align-items-center">

                    <!-- Search -->

                    <div class="col-12 col-lg-4">

                        <div class="product-page-search">

                            <i class="bi bi-search"></i>

                            <input type="search"
                                   name="search"
                                   class="form-control"
                                   value="<?= productPageEscape($search); ?>"
                                   placeholder="Search product name or SKU...">

                        </div>

                    </div>


                    <!-- Status -->

                    <div class="col-6 col-lg-2">

                        <select name="status"
                                class="form-select"
                                aria-label="Filter by status">

                            <option value="">
                                All Status
                            </option>

                            <option value="1"
                                <?= $status === '1' ? 'selected' : ''; ?>>

                                Active

                            </option>

                            <option value="0"
                                <?= $status === '0' ? 'selected' : ''; ?>>

                                Disabled

                            </option>

                        </select>

                    </div>


                    <!-- Product Type -->

                    <div class="col-6 col-lg-2">

                        <select name="type"
                                class="form-select"
                                aria-label="Filter by product type">

                            <option value="">
                                Product Type
                            </option>

                            <option value="simple"
                                <?= $type === 'simple' ? 'selected' : ''; ?>>

                                Simple Product

                            </option>

                            <option value="variable"
                                <?= $type === 'variable' ? 'selected' : ''; ?>>

                                Variable Product

                            </option>

                        </select>

                    </div>


                    <!-- Filter Button -->

                    <div class="col-auto">

                        <button type="submit"
                                class="product-page-primary-btn">

                            <i class="bi bi-funnel"></i>

                            Filter

                        </button>

                    </div>


                    <!-- Clear Filters -->

                    <div class="col-auto ms-lg-auto">

                        <a href="products.php"
                           class="product-page-clear-filter">

                            <i class="bi bi-arrow-counterclockwise"></i>

                            Clear Filters

                        </a>

                    </div>

                </div>

            </form>


            <!-- SELECTED PRODUCT INFORMATION -->

            <div class="product-page-selection"
                 id="productPageSelection"
                 hidden>

                <span>

                    <strong id="productPageSelectedCount">
                        0
                    </strong>

                    products selected

                </span>

                <button type="button"
                        id="productPageClearSelection"
                        class="product-page-clear-filter">

                    Clear Selection

                </button>

            </div>


            <!-- PRODUCT TABLE -->

            <div class="table-responsive">

                <table class="table product-page-table">

                    <thead>

                        <tr>

                            <th class="product-page-checkbox-column">

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="productPageSelectAll"
                                       aria-label="Select all products">

                            </th>

                            <th>Thumbnail</th>

                            <th>

                                <a href="<?= productPageEscape(productPageSortUrl('name')); ?>">

                                    Name

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th>

                                <a href="<?= productPageEscape(productPageSortUrl('price')); ?>">

                                    Price

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th>SKU</th>

                            <th>

                                <a href="<?= productPageEscape(productPageSortUrl('stock')); ?>">

                                    Stock

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th>

                                <a href="<?= productPageEscape(productPageSortUrl('status')); ?>">

                                    Status

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th>Action</th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php if (!empty($products)): ?>

                            <?php foreach ($products as $product): ?>

                                <?php

                                $productId = (int) $product['id'];

                                $mrp = storePaise($product['price']);
                                $discount = storePaise($product['discount_percent']);

                                $sellingPrice = productSellingPrice($mrp, $discount);

                                $stock = (int) $product['quantity'];

                                $isActive = (int) $product['status'] === 1;

                                ?>

                                <tr>

                                    <!-- Checkbox -->

                                    <td>

                                        <input type="checkbox"
                                               class="form-check-input product-page-row-check"
                                               value="<?= $productId; ?>"
                                               aria-label="Select product <?= $productId; ?>">

                                    </td>


                                    <!-- Thumbnail -->

                                    <td>

                                        <div class="product-page-thumbnail">

                                            <?php if (!empty($product['thumbnail'])): ?>

                                                <img src="<?= productPageEscape($product['thumbnail']); ?>"
                                                     alt="<?= productPageEscape($product['product_name']); ?>"
                                                     loading="lazy">

                                            <?php else: ?>

                                                <i class="bi bi-image"></i>

                                            <?php endif; ?>

                                        </div>

                                    </td>


                                    <!-- Product Name -->

                                    <td>

                                        <a href="view-record.php?type=product&amp;id=<?= $productId; ?>"
                                           class="product-page-product-name">

                                            <?= productPageEscape($product['product_name']); ?>

                                        </a>

                                        <span class="product-page-product-type">

                                            <?= productPageEscape(ucfirst($product['product_type'])); ?> Product

                                        </span>

                                    </td>


                                    <!-- Price -->

                                    <td>

                                        <div class="product-page-price">
                                            <?php if ($sellingPrice < $mrp): ?>
                                                <del><?= storeMoney($mrp); ?></del>
                                            <?php endif; ?>
                                            <strong><?= storeMoney($sellingPrice); ?></strong>
                                            <?php if ($sellingPrice < $mrp): ?>
                                                <span class="product-page-discount"><?= storePercent($discount); ?> OFF</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>


                                    <!-- SKU -->

                                    <td>

                                        <span class="product-page-sku">

                                            <?= productPageEscape($product['sku']); ?>

                                        </span>

                                    </td>


                                    <!-- Stock -->

                                    <td>

                                        <?php if (
                                            $product['stock_status'] === 'out_of_stock'
                                            || (
                                                (int) $product['manage_stock'] === 1
                                                && $stock <= 0
                                            )
                                        ): ?>

                                            <span class="product-page-stock-out">

                                                Out of Stock

                                            </span>

                                        <?php elseif (!(int) $product['manage_stock']): ?>

                                            <span class="product-page-stock">

                                                In Stock

                                            </span>

                                        <?php else: ?>

                                            <span class="product-page-stock">

                                                <?= $stock; ?>

                                            </span>

                                            <small class="product-page-stock-label">

                                                In Stock

                                            </small>

                                        <?php endif; ?>

                                    </td>


                                    <!-- Status -->

                                    <td>

                                        <?php if ($isActive): ?>

                                            <span class="product-page-status active">

                                                <span></span>

                                                Active

                                            </span>

                                        <?php else: ?>

                                            <span class="product-page-status disabled">

                                                <span></span>

                                                Disabled

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- ACTION BUTTONS -->

                                    <td>

                                        <div class="product-page-actions">

                                            <!-- View -->

                                            <a href="view-record.php?type=product&amp;id=<?= $productId; ?>"
                                               class="product-page-action-btn view"
                                               title="View Product"
                                               aria-label="View Product">

                                                <i class="bi bi-eye"></i>

                                            </a>


                                            <!-- Edit -->

                                            <a href="edit-record.php?type=product&amp;id=<?= $productId; ?>"
                                               class="product-page-action-btn edit"
                                               title="Edit Product"
                                               aria-label="Edit Product">

                                                <i class="bi bi-pencil-square"></i>

                                            </a>


                                            <!-- Delete -->

                                            <button type="button"
                                                    class="product-page-action-btn delete"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#productPageDeleteModal"
                                                    data-product-id="<?= $productId; ?>"
                                                    data-product-name="<?= productPageEscape($product['product_name']); ?>"
                                                    title="Delete Product"
                                                    aria-label="Delete Product">

                                                <i class="bi bi-trash3"></i>

                                            </button>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="8">

                                    <div class="product-page-empty">

                                        <div class="product-page-empty-icon">

                                            <i class="bi bi-box-seam"></i>

                                        </div>

                                        <h3>No products found</h3>

                                        <p>

                                            Try changing your filters
                                            or add a new product.

                                        </p>

                                        <a href="new-product.php"
                                           class="product-page-primary-btn">

                                            <i class="bi bi-plus-lg"></i>

                                            Add Product

                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION FOOTER -->

            <div class="product-page-footer">

                <div class="product-page-pagination-info">

                    <span>Show</span>

                    <select id="productPageLimit"
                            class="form-select"
                            aria-label="Products per page">

                        <?php foreach ([10, 20, 50, 100] as $size): ?>

                            <option value="<?= $size; ?>"
                                <?= $limit === $size ? 'selected' : ''; ?>>

                                <?= $size; ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <span class="product-page-showing">

                        Showing

                        <?= $totalProducts > 0 ? $offset + 1 : 0; ?>

                        -

                        <?= min($offset + $limit, $totalProducts); ?>

                        of

                        <?= $totalProducts; ?> products

                    </span>

                </div>


                <nav aria-label="Product pagination">

                    <ul class="pagination mb-0">

                        <!-- Previous -->

                        <li class="page-item <?= $page <= 1 ? 'disabled' : ''; ?>">

                            <a class="page-link"
                               href="<?= $page > 1
                                   ? productPageEscape(productPageUrl(['page' => $page - 1]))
                                   : '#'; ?>">

                                <i class="bi bi-chevron-left"></i>

                                Previous

                            </a>

                        </li>


                        <!-- Page Numbers -->

                        <?php

                        $startPage = max(1, $page - 2);

                        $endPage = min($totalPages, $page + 2);

                        for ($i = $startPage; $i <= $endPage; $i++):

                        ?>

                            <li class="page-item <?= $page === $i ? 'active' : ''; ?>">

                                <a class="page-link"
                                   href="<?= productPageEscape(productPageUrl(['page' => $i])); ?>">

                                    <?= $i; ?>

                                </a>

                            </li>

                        <?php endfor; ?>


                        <!-- Next -->

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : ''; ?>">

                            <a class="page-link"
                               href="<?= $page < $totalPages
                                   ? productPageEscape(productPageUrl(['page' => $page + 1]))
                                   : '#'; ?>">

                                Next

                                <i class="bi bi-chevron-right"></i>

                            </a>

                        </li>

                    </ul>

                </nav>

            </div>

        </div>

    </div>


    <!-- DELETE CONFIRMATION MODAL -->

    <div class="modal fade"
         id="productPageDeleteModal"
         tabindex="-1"
         aria-labelledby="productPageDeleteTitle"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content product-page-delete-modal">

                <form action="delete-product.php"
                      method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= productPageEscape($_SESSION['csrf_token']); ?>">

                    <input type="hidden"
                           name="product_id"
                           id="productPageDeleteId">

                    <div class="modal-body">

                        <div class="product-page-delete-icon">

                            <i class="bi bi-trash3"></i>

                        </div>

                        <h3 id="productPageDeleteTitle">

                            Delete Product?

                        </h3>

                        <p>

                            Are you sure you want to delete

                            <strong id="productPageDeleteName"></strong>?

                            The product will be removed from the catalogue.

                        </p>

                    </div>

                    <div class="modal-footer">

                        <button type="button"
                                class="product-page-cancel-btn"
                                data-bs-dismiss="modal">

                            Cancel

                        </button>

                        <button type="submit"
                                class="product-page-delete-btn">

                            <i class="bi bi-trash3"></i>

                            Delete Product

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {

    const productPage = document.querySelector('.product-page');

    if (!productPage) return;


    /* =========================================
       SELECT ALL PRODUCTS
    ========================================= */

    const selectAll = document.getElementById(
        'productPageSelectAll'
    );

    const rowCheckboxes = Array.from(
        productPage.querySelectorAll(
            '.product-page-row-check'
        )
    );

    const selectionBar = document.getElementById(
        'productPageSelection'
    );

    const selectedCount = document.getElementById(
        'productPageSelectedCount'
    );

    const clearSelection = document.getElementById(
        'productPageClearSelection'
    );


    function updateProductSelection() {

        const selected = rowCheckboxes.filter(
            checkbox => checkbox.checked
        );

        selectedCount.textContent = selected.length;

        selectionBar.hidden = selected.length === 0;

        selectAll.checked =
            rowCheckboxes.length > 0 &&
            selected.length === rowCheckboxes.length;

        selectAll.indeterminate =
            selected.length > 0 &&
            selected.length < rowCheckboxes.length;

        rowCheckboxes.forEach(function (checkbox) {

            checkbox.closest('tr').classList.toggle(
                'is-selected',
                checkbox.checked
            );

        });

    }


    selectAll.addEventListener('change', function () {

        rowCheckboxes.forEach(checkbox => {

            checkbox.checked = selectAll.checked;

        });

        updateProductSelection();

    });


    rowCheckboxes.forEach(function (checkbox) {

        checkbox.addEventListener(
            'change',
            updateProductSelection
        );

    });


    clearSelection.addEventListener('click', function () {

        rowCheckboxes.forEach(checkbox => {

            checkbox.checked = false;

        });

        updateProductSelection();

    });


    /* =========================================
       PRODUCTS PER PAGE
    ========================================= */

    const limitSelect = document.getElementById(
        'productPageLimit'
    );

    limitSelect.addEventListener('change', function () {

        const url = new URL(window.location.href);

        url.searchParams.set('limit', this.value);

        url.searchParams.set('page', '1');

        window.location.href = url.toString();

    });


    /* =========================================
       DELETE PRODUCT CONFIRMATION
    ========================================= */

    const deleteModal = document.getElementById(
        'productPageDeleteModal'
    );

    deleteModal.addEventListener(
        'show.bs.modal',
        function (event) {

            const button = event.relatedTarget;

            if (!button) return;

            const productId =
                button.getAttribute('data-product-id');

            const productName =
                button.getAttribute('data-product-name');

            document.getElementById(
                'productPageDeleteId'
            ).value = productId;

            document.getElementById(
                'productPageDeleteName'
            ).textContent = productName;

        }
    );


    /* =========================================
       AUTO FILTER ON SELECT CHANGE
    ========================================= */

    const filterForm = document.getElementById(
        'productPageFilterForm'
    );

    filterForm.querySelectorAll(
        'select[name="status"], select[name="type"]'
    ).forEach(function (select) {

        select.addEventListener('change', function () {

            filterForm.requestSubmit();

        });

    });


    /* =========================================
       BROKEN PRODUCT IMAGE FALLBACK
    ========================================= */

    productPage.querySelectorAll(
        '.product-page-thumbnail img'
    ).forEach(function (image) {

        function showFallback() {

            const parent = image.parentElement;

            if (!parent) return;

            image.remove();

            const icon = document.createElement('i');

            icon.className = 'bi bi-image';

            parent.appendChild(icon);

        }

        image.addEventListener('error', showFallback);

        if (image.complete && image.naturalWidth === 0) {

            showFallback();

        }

    });


    /* INITIALIZE */

    updateProductSelection();

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
