<?php

require_once __DIR__ . '/includes/admin-auth.php';

require_once 'includes/db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function categorieEscape($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* =========================================
   SEARCH AND FILTERS
========================================= */

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';
$menu = $_GET['menu'] ?? '';

$limit = (int) ($_GET['limit'] ?? 20);

if (!in_array($limit, [10, 20, 50, 100], true)) {
    $limit = 20;
}

$page = max(1, (int) ($_GET['page'] ?? 1));

$where = ['deleted_at IS NULL'];
$params = [];

if ($search !== '') {

    $where[] = 'category_name LIKE :search';

    $params['search'] = '%' . $search . '%';

}

if (in_array($status, ['0', '1'], true)) {

    $where[] = 'status = :status';

    $params['status'] = (int) $status;

}

if (in_array($menu, ['0', '1'], true)) {

    $where[] = 'include_in_menu = :menu';

    $params['menu'] = (int) $menu;

}

$whereSQL = ' WHERE ' . implode(' AND ', $where);


/* =========================================
   COLUMN SORTING
========================================= */

$allowedSorts = [

    'name'   => 'category_name',
    'status' => 'status',
    'menu'   => 'include_in_menu',
    'latest' => 'id'

];

$sort = $_GET['sort'] ?? 'latest';

if (!isset($allowedSorts[$sort])) {
    $sort = 'latest';
}

$direction = strtolower($_GET['direction'] ?? 'desc');

$direction = $direction === 'asc' ? 'ASC' : 'DESC';


/* =========================================
   CATEGORY STATISTICS
========================================= */

$stats = $pdo->query("

    SELECT

        COUNT(*) AS total_categories,

        COALESCE(SUM(status = 1), 0)
        AS active_categories,

        COALESCE(SUM(status = 0), 0)
        AS disabled_categories,

        COALESCE(SUM(include_in_menu = 1), 0)
        AS menu_categories

    FROM categories

    WHERE deleted_at IS NULL

")->fetch(PDO::FETCH_ASSOC);


/* =========================================
   PAGINATION
========================================= */

$countStmt = $pdo->prepare("

    SELECT COUNT(*)

    FROM categories

    $whereSQL

");

$countStmt->execute($params);

$totalCategories = (int) $countStmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalCategories / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;


/* =========================================
   FETCH CATEGORIES
========================================= */

$sql = "

    SELECT *

    FROM categories

    $whereSQL

    ORDER BY {$allowedSorts[$sort]} $direction, id DESC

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

$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* =========================================
   URL GENERATOR
========================================= */

function categorieUrl($changes = []) {

    return 'categories.php?' . http_build_query(

        array_merge($_GET, $changes)

    );

}

function categorieSortUrl($column) {

    global $sort, $direction;

    return categorieUrl([

        'sort' => $column,

        'direction' => (
            $sort === $column &&
            $direction === 'ASC'
        ) ? 'desc' : 'asc',

        'page' => 1

    ]);

}

require __DIR__ . '/header.php';
?>

<section class="categorie-section">

    <div class="container-fluid">


        <!-- PAGE HEADER -->

        <div class="categorie-section-header">

            <div>

                <span class="categorie-section-eyebrow">

                    CATALOG MANAGEMENT

                </span>

                <h1>Categories</h1>

                <p>

                    Organize and manage your product categories.

                </p>

            </div>

            <a href="new-category.php"
               class="categorie-section-primary-btn">

                <i class="bi bi-plus-lg"></i>

                New Category

            </a>

        </div>


        <!-- SUCCESS MESSAGE -->

        <?php if (!empty($_SESSION['success'])): ?>

            <div class="alert alert-success alert-dismissible fade show">

                <?= categorieEscape($_SESSION['success']); ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                </button>

            </div>

            <?php unset($_SESSION['success']); ?>

        <?php endif; ?>


        <!-- ERROR MESSAGE -->

        <?php if (!empty($_SESSION['error'])): ?>

            <div class="alert alert-danger alert-dismissible fade show">

                <?= categorieEscape($_SESSION['error']); ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                </button>

            </div>

            <?php unset($_SESSION['error']); ?>

        <?php endif; ?>


        <!-- STATISTICS CARDS -->

        <div class="row g-3 mb-4">

            <?php

            $categorieStats = [

                [
                    'label' => 'Total Categories',
                    'value' => $stats['total_categories'],
                    'icon'  => 'bi-layers',
                    'color' => 'navy'
                ],

                [
                    'label' => 'Active Categories',
                    'value' => $stats['active_categories'],
                    'icon'  => 'bi-check-circle',
                    'color' => 'green'
                ],

                [
                    'label' => 'Disabled Categories',
                    'value' => $stats['disabled_categories'],
                    'icon'  => 'bi-pause-circle',
                    'color' => 'gray'
                ],

                [
                    'label' => 'Included In Menu',
                    'value' => $stats['menu_categories'],
                    'icon'  => 'bi-list-ul',
                    'color' => 'teal'
                ]

            ];

            foreach ($categorieStats as $item):

            ?>

                <div class="col-6 col-xl-3">

                    <div class="categorie-section-stat-card">

                        <div class="categorie-section-stat-icon
                                    <?= categorieEscape($item['color']); ?>">

                            <i class="bi <?= categorieEscape($item['icon']); ?>"></i>

                        </div>

                        <span class="categorie-section-stat-label">

                            <?= categorieEscape($item['label']); ?>

                        </span>

                        <h2>

                            <?= number_format((int) $item['value']); ?>

                        </h2>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>


        <!-- MAIN CATEGORY CARD -->

        <div class="categorie-section-card">

            <div class="categorie-section-card-header">

                <div>

                    <h2>All Categories</h2>

                    <p>

                        Manage category visibility and navigation.

                    </p>

                </div>

                <span class="categorie-section-count">

                    <?= number_format($totalCategories); ?> Categories

                </span>

            </div>


            <!-- SEARCH AND FILTERS -->

            <form action="categories.php"
                  method="GET"
                  id="categorieFilterForm"
                  class="categorie-section-filter">

                <input type="hidden"
                       name="limit"
                       value="<?= $limit; ?>">

                <input type="hidden"
                       name="sort"
                       value="<?= categorieEscape($sort); ?>">

                <input type="hidden"
                       name="direction"
                       value="<?= strtolower($direction); ?>">

                <div class="row g-3 align-items-center">


                    <!-- SEARCH -->

                    <div class="col-12 col-lg-4">

                        <div class="categorie-section-search">

                            <i class="bi bi-search"></i>

                            <input type="search"
                                   name="search"
                                   class="form-control"
                                   placeholder="Search category name..."
                                   value="<?= categorieEscape($search); ?>">

                        </div>

                    </div>


                    <!-- STATUS FILTER -->

                    <div class="col-6 col-lg-2">

                        <select name="status"
                                class="form-select"
                                aria-label="Category status">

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


                    <!-- MENU FILTER -->

                    <div class="col-6 col-lg-3">

                        <select name="menu"
                                class="form-select"
                                aria-label="Include in menu">

                            <option value="">

                                Include In Menu

                            </option>

                            <option value="1"
                                <?= $menu === '1' ? 'selected' : ''; ?>>

                                Yes

                            </option>

                            <option value="0"
                                <?= $menu === '0' ? 'selected' : ''; ?>>

                                No

                            </option>

                        </select>

                    </div>


                    <!-- FILTER BUTTON -->

                    <div class="col-auto">

                        <button type="submit"
                                class="categorie-section-primary-btn">

                            <i class="bi bi-funnel"></i>

                            Filter

                        </button>

                    </div>


                    <!-- CLEAR FILTERS -->

                    <div class="col-auto ms-lg-auto">

                        <a href="categories.php"
                           class="categorie-section-clear-filter">

                            <i class="bi bi-arrow-counterclockwise"></i>

                            Clear Filters

                        </a>

                    </div>

                </div>

            </form>


            <!-- SELECTION INFORMATION -->

            <div class="categorie-section-selection"
                 id="categorieSelection"
                 hidden>

                <span>

                    <strong id="categorieSelectedCount">0</strong>

                    categories selected

                </span>

                <button type="button"
                        id="categorieClearSelection"
                        class="categorie-section-clear-filter">

                    Clear Selection

                </button>

            </div>


            <!-- CATEGORY TABLE -->

            <div class="table-responsive">

                <table class="table categorie-section-table">

                    <thead>

                        <tr>

                            <th class="categorie-section-checkbox-column">

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="categorieSelectAll"
                                       aria-label="Select all categories">

                            </th>


                            <th>

                                <a href="<?= categorieEscape(categorieSortUrl('name')); ?>">

                                    Category Name

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>


                            <th>

                                <a href="<?= categorieEscape(categorieSortUrl('status')); ?>">

                                    Status

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>


                            <th>

                                <a href="<?= categorieEscape(categorieSortUrl('menu')); ?>">

                                    Include In Menu

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>


                            <th>Action</th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php if (!empty($categories)): ?>

                            <?php foreach ($categories as $category): ?>

                                <?php

                                $categoryId = (int) $category['id'];

                                $isActive = (int) $category['status'] === 1;

                                $includeMenu = (int) $category['include_in_menu'] === 1;

                                ?>

                                <tr>


                                    <!-- CHECKBOX -->

                                    <td>

                                        <input type="checkbox"
                                               class="form-check-input categorie-section-row-check"
                                               value="<?= $categoryId; ?>"
                                               aria-label="Select category <?= $categoryId; ?>">

                                    </td>


                                    <!-- CATEGORY NAME -->

                                    <td>

                                        <div class="categorie-section-name-wrapper">

                                            <div class="categorie-section-folder-icon">

                                                <i class="bi bi-folder2"></i>

                                            </div>

                                            <a href="view-record.php?type=category&amp;id=<?= $categoryId; ?>"
                                               class="categorie-section-name">

                                                <?= categorieEscape($category['category_name']); ?>

                                            </a>

                                        </div>

                                    </td>


                                    <!-- STATUS -->

                                    <td>

                                        <?php if ($isActive): ?>

                                            <span class="categorie-section-status active">

                                                <span></span>

                                                Active

                                            </span>

                                        <?php else: ?>

                                            <span class="categorie-section-status disabled">

                                                <span></span>

                                                Disabled

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- INCLUDE IN MENU -->

                                    <td>

                                        <?php if ($includeMenu): ?>

                                            <span class="categorie-section-menu yes">

                                                <i class="bi bi-check-circle-fill"></i>

                                                Yes

                                            </span>

                                        <?php else: ?>

                                            <span class="categorie-section-menu no">

                                                <i class="bi bi-dash-circle"></i>

                                                No

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- ACTION BUTTONS -->

                                    <td>

                                        <div class="categorie-section-actions">


                                            <!-- VIEW -->

                                            <a href="view-record.php?type=category&amp;id=<?= $categoryId; ?>"
                                               class="categorie-section-action-btn view"
                                               title="View Category"
                                               aria-label="View Category">

                                                <i class="bi bi-eye"></i>

                                            </a>


                                            <!-- EDIT -->

                                            <a href="edit-record.php?type=category&amp;id=<?= $categoryId; ?>"
                                               class="categorie-section-action-btn edit"
                                               title="Edit Category"
                                               aria-label="Edit Category">

                                                <i class="bi bi-pencil-square"></i>

                                            </a>


                                            <!-- DELETE -->

                                            <button type="button"
                                                    class="categorie-section-action-btn delete"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#categorieDeleteModal"
                                                    data-category-id="<?= $categoryId; ?>"
                                                    data-category-name="<?= categorieEscape($category['category_name']); ?>"
                                                    title="Delete Category"
                                                    aria-label="Delete Category">

                                                <i class="bi bi-trash3"></i>

                                            </button>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="5">

                                    <div class="categorie-section-empty">

                                        <div class="categorie-section-empty-icon">

                                            <i class="bi bi-folder2-open"></i>

                                        </div>

                                        <h3>No categories found</h3>

                                        <p>

                                            Try changing your filters
                                            or create a new category.

                                        </p>

                                        <a href="new-category.php"
                                           class="categorie-section-primary-btn">

                                            <i class="bi bi-plus-lg"></i>

                                            New Category

                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION FOOTER -->

            <div class="categorie-section-footer">

                <div class="categorie-section-pagination-info">

                    <span>Show</span>

                    <select id="categorieLimit"
                            class="form-select"
                            aria-label="Categories per page">

                        <?php foreach ([10, 20, 50, 100] as $size): ?>

                            <option value="<?= $size; ?>"
                                <?= $limit === $size ? 'selected' : ''; ?>>

                                <?= $size; ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <span class="categorie-section-showing">

                        Showing

                        <?= $totalCategories > 0 ? $offset + 1 : 0; ?>

                        -

                        <?= min($offset + $limit, $totalCategories); ?>

                        of

                        <?= $totalCategories; ?> categories

                    </span>

                </div>


                <nav aria-label="Category pagination">

                    <ul class="pagination mb-0">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : ''; ?>">

                            <a class="page-link"
                               href="<?= $page > 1
                                   ? categorieEscape(categorieUrl(['page' => $page - 1]))
                                   : '#'; ?>">

                                <i class="bi bi-chevron-left"></i>

                                Previous

                            </a>

                        </li>


                        <?php

                        $startPage = max(1, $page - 2);

                        $endPage = min($totalPages, $page + 2);

                        for ($i = $startPage; $i <= $endPage; $i++):

                        ?>

                            <li class="page-item <?= $page === $i ? 'active' : ''; ?>">

                                <a class="page-link"
                                   href="<?= categorieEscape(categorieUrl(['page' => $i])); ?>">

                                    <?= $i; ?>

                                </a>

                            </li>

                        <?php endfor; ?>


                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : ''; ?>">

                            <a class="page-link"
                               href="<?= $page < $totalPages
                                   ? categorieEscape(categorieUrl(['page' => $page + 1]))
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
         id="categorieDeleteModal"
         tabindex="-1"
         aria-labelledby="categorieDeleteTitle"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content categorie-section-delete-modal">

                <form action="delete-category.php"
                      method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= categorieEscape($_SESSION['csrf_token']); ?>">

                    <input type="hidden"
                           name="category_id"
                           id="categorieDeleteId">

                    <div class="modal-body">

                        <div class="categorie-section-delete-icon">

                            <i class="bi bi-trash3"></i>

                        </div>

                        <h3 id="categorieDeleteTitle">

                            Delete Category?

                        </h3>

                        <p>

                            Are you sure you want to delete

                            <strong id="categorieDeleteName"></strong>?

                            This category will be removed from
                            the catalogue and navigation menu.

                        </p>

                    </div>

                    <div class="modal-footer">

                        <button type="button"
                                class="categorie-section-cancel-btn"
                                data-bs-dismiss="modal">

                            Cancel

                        </button>

                        <button type="submit"
                                class="categorie-section-delete-btn">

                            <i class="bi bi-trash3"></i>

                            Delete Category

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

</section>


<script>
    document.addEventListener('DOMContentLoaded', function () {

    const categorieSection = document.querySelector(
        '.categorie-section'
    );

    if (!categorieSection) return;


    /* =========================================
       SELECT ALL CATEGORIES
    ========================================= */

    const selectAll = document.getElementById(
        'categorieSelectAll'
    );

    const rowCheckboxes = Array.from(

        categorieSection.querySelectorAll(
            '.categorie-section-row-check'
        )

    );

    const selectionBar = document.getElementById(
        'categorieSelection'
    );

    const selectedCount = document.getElementById(
        'categorieSelectedCount'
    );

    const clearSelection = document.getElementById(
        'categorieClearSelection'
    );


    function updateCategorySelection() {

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

        rowCheckboxes.forEach(function (checkbox) {

            checkbox.checked = selectAll.checked;

        });

        updateCategorySelection();

    });


    rowCheckboxes.forEach(function (checkbox) {

        checkbox.addEventListener(

            'change',

            updateCategorySelection

        );

    });


    clearSelection.addEventListener('click', function () {

        rowCheckboxes.forEach(function (checkbox) {

            checkbox.checked = false;

        });

        updateCategorySelection();

    });


    /* =========================================
       CATEGORIES PER PAGE
    ========================================= */

    const limitSelect = document.getElementById(
        'categorieLimit'
    );

    limitSelect.addEventListener('change', function () {

        const url = new URL(window.location.href);

        url.searchParams.set('limit', this.value);

        url.searchParams.set('page', '1');

        window.location.href = url.toString();

    });


    /* =========================================
       DELETE CONFIRMATION MODAL
    ========================================= */

    const deleteModal = document.getElementById(
        'categorieDeleteModal'
    );

    deleteModal.addEventListener(

        'show.bs.modal',

        function (event) {

            const button = event.relatedTarget;

            if (!button) return;

            const categoryId = button.getAttribute(
                'data-category-id'
            );

            const categoryName = button.getAttribute(
                'data-category-name'
            );

            document.getElementById(
                'categorieDeleteId'
            ).value = categoryId;

            document.getElementById(
                'categorieDeleteName'
            ).textContent = categoryName;

        }

    );


    /* =========================================
       AUTO FILTER
    ========================================= */

    const filterForm = document.getElementById(
        'categorieFilterForm'
    );

    filterForm.querySelectorAll(

        'select[name="status"], select[name="menu"]'

    ).forEach(function (select) {

        select.addEventListener('change', function () {

            filterForm.requestSubmit();

        });

    });


    /* INITIALIZE */

    updateCategorySelection();

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
