<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';

/* HTML ESCAPE */

function pageEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* CSRF TOKEN */

if (empty($_SESSION['page_csrf'])) {
    $_SESSION['page_csrf'] = bin2hex(random_bytes(32));
}

/* DELETE PAGE */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['page_csrf'], $token)
    ) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    if (($_POST['action'] ?? '') === 'delete') {

        $id = filter_var(
            $_POST['page_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($id && $id > 0) {

            $stmt = $pdo->prepare(
                "DELETE FROM cms_pages WHERE id = :id"
            );

            $stmt->execute(['id' => $id]);

            $_SESSION['page_message'] =
                $stmt->rowCount()
                ? 'Page deleted successfully.'
                : 'Page not found.';

        }

        header('Location: pages.php');
        exit;

    }

}

/* GET FILTER VALUES */

function pageGet($key, $default = '') {

    $value = $_GET[$key] ?? $default;

    return is_string($value)
        ? trim($value)
        : $default;

}

$search = pageGet('search');
$status = pageGet('status');

$limit = (int) pageGet('limit', '20');
$page = max(1, (int) pageGet('page', '1'));

$allowedLimits = [10, 20, 50, 100];

if (!in_array($limit, $allowedLimits, true)) {
    $limit = 20;
}

/* FILTER CONDITIONS */

$where = [];
$params = [];

if ($search !== '') {

    $where[] = "name LIKE :search";
    $params['search'] = '%' . $search . '%';

}

if (in_array($status, ['active', 'inactive'], true)) {

    $where[] = "status = :status";
    $params['status'] = $status;

}

$whereSql = $where
    ? ' WHERE ' . implode(' AND ', $where)
    : '';

/* TOTAL RECORDS */

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM cms_pages" . $whereSql
);

$countStmt->execute($params);

$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalRecords / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;

/* FETCH PAGES */

$sql = "

    SELECT

        id,
        name,
        url_key,
        status,
        meta_title,
        meta_description,
        created_at

    FROM cms_pages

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

$pages = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* STATISTICS */

$stats = $pdo->query("

    SELECT

        COUNT(*) AS total_pages,

        COALESCE(
            SUM(status = 'active'), 0
        ) AS active_pages,

        COALESCE(
            SUM(status = 'inactive'), 0
        ) AS inactive_pages

    FROM cms_pages

")->fetch(PDO::FETCH_ASSOC);

/* PAGINATION URL */

function pageSectionUrl($page) {

    $query = $_GET;
    $query['page'] = $page;

    return 'pages.php?' . http_build_query($query);

}

require __DIR__ . '/header.php';
?>

<section class="page-section">

    <div class="container-fluid">


        <!-- PAGE HEADER -->

        <div class="page-section-header">

            <div>

                <span class="page-section-breadcrumb">

                    CMS / PAGE MANAGEMENT

                </span>

                <h1>CMS Pages</h1>

                <p>
                    Manage and organize your website content.
                </p>

            </div>

            <a href="new-page.php"
               class="page-section-primary-btn">

                <i class="bi bi-plus-lg"></i>

                New Page

            </a>

        </div>


        <!-- SUCCESS MESSAGE -->

        <?php if (!empty($_SESSION['page_message'])): ?>

            <div class="alert alert-success alert-dismissible fade show">

                <?= pageEscape($_SESSION['page_message']); ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"
                        aria-label="Close">
                </button>

            </div>

            <?php unset($_SESSION['page_message']); ?>

        <?php endif; ?>


        <!-- STATISTICS CARDS -->

        <div class="row g-3 mb-4">

            <div class="col-12 col-md-4">

                <div class="page-section-stat-card">

                    <div class="page-section-stat-icon page-section-navy">

                        <i class="bi bi-files"></i>

                    </div>

                    <div>

                        <p>Total Pages</p>

                        <h2>
                            <?= (int)$stats['total_pages']; ?>
                        </h2>

                    </div>

                </div>

            </div>


            <div class="col-12 col-md-4">

                <div class="page-section-stat-card">

                    <div class="page-section-stat-icon page-section-green">

                        <i class="bi bi-file-earmark-check"></i>

                    </div>

                    <div>

                        <p>Active Pages</p>

                        <h2>
                            <?= (int)$stats['active_pages']; ?>
                        </h2>

                    </div>

                </div>

            </div>


            <div class="col-12 col-md-4">

                <div class="page-section-stat-card">

                    <div class="page-section-stat-icon page-section-grey">

                        <i class="bi bi-file-earmark-minus"></i>

                    </div>

                    <div>

                        <p>Inactive Pages</p>

                        <h2>
                            <?= (int)$stats['inactive_pages']; ?>
                        </h2>

                    </div>

                </div>

            </div>

        </div>


        <!-- MAIN CARD -->

        <div class="page-section-card">


            <!-- CARD HEADER -->

            <div class="page-section-card-header">

                <div>

                    <h2>All Pages</h2>

                    <p>View and manage your CMS pages.</p>

                </div>

                <span class="page-section-records">

                    <?= $totalRecords; ?> Records

                </span>

            </div>


            <!-- FILTER SECTION -->

            <form method="GET"
                  action="pages.php"
                  id="pageFilterForm">

                <input type="hidden"
                       name="limit"
                       value="<?= $limit; ?>">

                <div class="page-section-filters">


                    <!-- SEARCH -->

                    <div class="page-section-search">

                        <i class="bi bi-search"></i>

                        <input type="search"
                               name="search"
                               class="form-control"
                               aria-label="Search pages"
                               placeholder="Search page name..."
                               value="<?= pageEscape($search); ?>">

                    </div>


                    <!-- STATUS -->

                    <select name="status"
                            id="pageStatusFilter"
                            aria-label="Page status"
                            class="form-select page-section-select">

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
                            class="page-section-primary-btn">

                        <i class="bi bi-funnel"></i>

                        Filter

                    </button>


                    <a href="pages.php"
                       class="page-section-clear">

                        <i class="bi bi-arrow-counterclockwise"></i>

                        Clear Filters

                    </a>

                </div>

            </form>


            <!-- SELECTED RECORDS -->

            <div class="page-section-selected d-none"
                 id="pageSelectedBar">

                <i class="bi bi-check2-square"></i>

                <span id="pageSelectedCount">
                    0 pages selected
                </span>

                <button type="button"
                        id="pageClearSelection">

                    Clear Selection

                </button>

            </div>


            <!-- PAGES TABLE -->

            <div class="table-responsive">

                <table class="table page-section-table align-middle">

                    <thead>

                        <tr>

                            <th>

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="pageSelectAll"
                                       aria-label="Select all pages">

                            </th>

                            <th>Name</th>

                            <th>Status</th>

                            <th class="text-center">

                                Action

                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php if (!empty($pages)): ?>

                            <?php foreach ($pages as $item): ?>

                                <tr>


                                    <!-- CHECKBOX -->

                                    <td>

                                        <input type="checkbox"
                                               class="form-check-input page-section-checkbox"
                                               aria-label="Select page"
                                               value="<?= (int)$item['id']; ?>">

                                    </td>


                                    <!-- PAGE NAME -->

                                    <td>

                                        <div class="page-section-name">

                                            <div class="page-section-file-icon">

                                                <i class="bi bi-file-earmark-text"></i>

                                            </div>

                                            <strong>

                                                <?= pageEscape($item['name']); ?>

                                            </strong>

                                        </div>

                                    </td>


                                    <!-- STATUS -->

                                    <td>

                                        <?php if ($item['status'] === 'active'): ?>

                                            <span class="page-section-status page-section-active">

                                                <span class="page-section-dot"></span>

                                                Active

                                            </span>

                                        <?php else: ?>

                                            <span class="page-section-status page-section-inactive">

                                                <span class="page-section-dot"></span>

                                                Inactive

                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- ACTION BUTTONS -->

                                    <td>

                                        <div class="page-section-actions">


                                            <!-- VIEW -->

                                            <button type="button"
                                                    class="page-section-action page-section-view"
                                                    title="View Page"
                                                    aria-label="View page"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#pageViewModal"
                                                    data-page="<?= pageEscape(
                                                        json_encode(
                                                            $item,
                                                            JSON_INVALID_UTF8_SUBSTITUTE
                                                        )
                                                    ); ?>">

                                                <i class="bi bi-eye"></i>

                                            </button>


                                            <!-- EDIT -->

                                            <a href="edit-page.php?id=<?= (int)$item['id']; ?>"
                                               class="page-section-action page-section-edit"
                                               title="Edit Page"
                                               aria-label="Edit page">

                                                <i class="bi bi-pencil-square"></i>

                                            </a>


                                            <!-- DELETE -->

                                            <button type="button"
                                                    class="page-section-action page-section-delete"
                                                    title="Delete Page"
                                                    aria-label="Delete page"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#pageDeleteModal"
                                                    data-id="<?= (int)$item['id']; ?>"
                                                    data-name="<?= pageEscape($item['name']); ?>">

                                                <i class="bi bi-trash3"></i>

                                            </button>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="4">

                                    <div class="page-section-empty">

                                        <div class="page-section-empty-icon">

                                            <i class="bi bi-files"></i>

                                        </div>

                                        <h3>No pages found</h3>

                                        <p>
                                            Create a new page or change your filters.
                                        </p>

                                        <a href="new-page.php"
                                           class="page-section-primary-btn">

                                            <i class="bi bi-plus-lg"></i>

                                            New Page

                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION -->

            <div class="page-section-pagination">

                <div class="page-section-pagination-left">

                    <form method="GET"
                          action="pages.php"
                          class="page-section-limit-form">

                        <input type="hidden"
                               name="search"
                               value="<?= pageEscape($search); ?>">

                        <input type="hidden"
                               name="status"
                               value="<?= pageEscape($status); ?>">

                        <label for="pageLimit">Show</label>

                        <select name="limit"
                                id="pageLimit"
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


                    <span class="page-section-pagination-info">

                        Showing

                        <?= $totalRecords ? $offset + 1 : 0; ?>

                        -

                        <?= min($offset + $limit, $totalRecords); ?>

                        of <?= $totalRecords; ?> pages

                    </span>

                </div>


                <div class="page-section-pagination-right">

                    <?php if ($page > 1): ?>

                        <a href="<?= pageEscape(
                            pageSectionUrl($page - 1)
                        ); ?>"
                           class="page-section-page-btn">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </a>

                    <?php else: ?>

                        <span class="page-section-page-btn disabled">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </span>

                    <?php endif; ?>


                    <span class="page-section-current-page">

                        <?= $page; ?>

                    </span>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= pageEscape(
                            pageSectionUrl($page + 1)
                        ); ?>"
                           class="page-section-page-btn">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </a>

                    <?php else: ?>

                        <span class="page-section-page-btn disabled">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </span>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>


    <!-- VIEW PAGE MODAL -->

    <div class="modal fade"
         id="pageViewModal"
         tabindex="-1"
         aria-labelledby="pageViewTitle"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title" id="pageViewTitle">

                        Page Details

                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"
                            aria-label="Close">
                    </button>

                </div>

                <div class="modal-body">

                    <div class="page-section-modal-icon">

                        <i class="bi bi-file-earmark-text"></i>

                    </div>

                    <?php

                    $fields = [

                        'Page Name' => 'viewPageName',

                        'URL Key' => 'viewPageUrl',

                        'Status' => 'viewPageStatus',

                        'Meta Title' => 'viewPageMetaTitle',

                        'Meta Description' => 'viewPageMetaDescription',

                        'Created At' => 'viewPageCreated'

                    ];

                    ?>

                    <?php foreach ($fields as $label => $id): ?>

                        <div class="page-section-detail-row">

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


    <!-- DELETE CONFIRMATION MODAL -->

    <div class="modal fade"
         id="pageDeleteModal"
         tabindex="-1"
         aria-labelledby="pageDeleteTitle"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form method="POST" action="pages.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= pageEscape($_SESSION['page_csrf']); ?>">

                    <input type="hidden"
                           name="action"
                           value="delete">

                    <input type="hidden"
                           name="page_id"
                           id="deletePageId">


                    <div class="modal-header">

                        <h5 class="modal-title" id="pageDeleteTitle">

                            Delete Page

                        </h5>

                        <button type="button"
                                class="btn-close"
                                data-bs-dismiss="modal"
                                aria-label="Close">
                        </button>

                    </div>


                    <div class="modal-body text-center">

                        <div class="page-section-delete-icon">

                            <i class="bi bi-trash3"></i>

                        </div>

                        <h5>Are you sure?</h5>

                        <p>

                            Do you want to permanently delete

                            <strong id="deletePageName"></strong>?

                        </p>

                        <small class="text-danger">

                            This action cannot be undone.

                        </small>

                    </div>


                    <div class="modal-footer">

                        <button type="button"
                                class="btn btn-light"
                                data-bs-dismiss="modal">

                            Cancel

                        </button>

                        <button type="submit"
                                class="btn btn-danger">

                            Delete Page

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

</section>

<script>
    document.addEventListener('DOMContentLoaded', function () {

    const section = document.querySelector('.page-section');

    if (!section) return;


    /* AUTOMATIC STATUS FILTER */

    const filterForm = section.querySelector('#pageFilterForm');

    const statusFilter = section.querySelector('#pageStatusFilter');

    if (statusFilter && filterForm) {

        statusFilter.addEventListener('change', function () {

            filterForm.requestSubmit();

        });

    }


    /* PAGINATION LIMIT */

    const limitSelect = section.querySelector('#pageLimit');

    if (limitSelect) {

        limitSelect.addEventListener('change', function () {

            this.form.requestSubmit();

        });

    }


    /* SELECT ALL PAGES */

    const selectAll = section.querySelector('#pageSelectAll');

    const checkboxes = Array.from(

        section.querySelectorAll('.page-section-checkbox')

    );

    const selectedBar = section.querySelector('#pageSelectedBar');

    const selectedCount = section.querySelector('#pageSelectedCount');

    const clearSelection = section.querySelector('#pageClearSelection');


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
            checked.length + ' pages selected';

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


    /* VIEW PAGE MODAL */

    const viewModal = section.querySelector('#pageViewModal');

    if (viewModal) {

        viewModal.addEventListener('show.bs.modal', function (event) {

            const button = event.relatedTarget;

            if (!button || !button.dataset.page) return;

            const page = JSON.parse(button.dataset.page);

            const setText = (id, value) => {

                const element = section.querySelector('#' + id);

                if (element) {

                    element.textContent = value || '—';

                }

            };

            setText('viewPageName', page.name);

            setText('viewPageUrl', page.url_key);

            setText(
                'viewPageStatus',
                page.status === 'active'
                    ? 'Active'
                    : 'Inactive'
            );

            setText('viewPageMetaTitle', page.meta_title);

            setText(
                'viewPageMetaDescription',
                page.meta_description
            );

            setText('viewPageCreated', page.created_at);

        });

    }


    /* DELETE PAGE MODAL */

    const deleteModal = section.querySelector('#pageDeleteModal');

    if (deleteModal) {

        deleteModal.addEventListener('show.bs.modal', function (event) {

            const button = event.relatedTarget;

            if (!button) return;

            const pageId = button.dataset.id;

            const pageName = button.dataset.name;

            section.querySelector('#deletePageId').value = pageId;

            section.querySelector('#deletePageName').textContent = pageName;

        });

    }

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
