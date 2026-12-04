<?php

require_once __DIR__ . '/includes/admin-auth.php';
require_once __DIR__ . '/includes/db.php';

/* HTML ESCAPE */

function widgetEscape($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* CSRF TOKEN */

if (empty($_SESSION['widget_csrf'])) {
    $_SESSION['widget_csrf'] =
        bin2hex(random_bytes(32));
}

/* DELETE WIDGET */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) ||
        !hash_equals($_SESSION['widget_csrf'], $token)) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    if (($_POST['action'] ?? '') === 'delete') {

        $id = filter_var(
            $_POST['widget_id'] ?? 0,
            FILTER_VALIDATE_INT
        );

        if ($id && $id > 0) {

            try {

                $stmt = $pdo->prepare(
                    "DELETE FROM widgets WHERE id = ?"
                );

                $stmt->execute([$id]);

                $_SESSION['widget_message'] =
                    $stmt->rowCount()
                    ? 'Widget deleted successfully.'
                    : 'Widget not found.';

            } catch (PDOException $e) {

                error_log($e->getMessage());

                $_SESSION['widget_message'] =
                    'Unable to delete widget.';

            }

        }

        header('Location: widgets.php');
        exit;

    }

}


/* SEARCH AND PAGINATION */

$search = isset($_GET['search']) &&
          is_string($_GET['search'])
          ? trim($_GET['search']) : '';

$limit = (int) ($_GET['limit'] ?? 20);

if (!in_array($limit, [10, 20, 50, 100], true)) {
    $limit = 20;
}

$page = max(1, (int) ($_GET['page'] ?? 1));

$sort = $_GET['sort'] ?? 'id';

$allowedSort = [
    'id', 'name', 'type', 'status'
];

if (!in_array($sort, $allowedSort, true)) {
    $sort = 'id';
}

$direction = ($_GET['direction'] ?? '') === 'asc'
    ? 'ASC' : 'DESC';

$where = "WHERE 1 = 1";

$params = [];

if ($search !== '') {

    $where .= " AND (name LIKE ? OR type LIKE ?)";

    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';

}


/* TOTAL FILTERED RECORDS */

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM widgets $where"
);

$countStmt->execute($params);

$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(
    1,
    (int) ceil($totalRecords / $limit)
);

$page = min($page, $totalPages);

$offset = ($page - 1) * $limit;


/* FETCH WIDGETS */

$stmt = $pdo->prepare("

    SELECT id, name, type, status, created_at

    FROM widgets

    $where

    ORDER BY $sort $direction

    LIMIT $limit OFFSET $offset

");

$stmt->execute($params);

$widgets = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* WIDGET STATISTICS */

$stats = $pdo->query("

    SELECT

        COUNT(*) AS total,

        SUM(CASE WHEN status = 'active'
            THEN 1 ELSE 0 END) AS active,

        SUM(CASE WHEN status = 'inactive'
            THEN 1 ELSE 0 END) AS inactive

    FROM widgets

")->fetch(PDO::FETCH_ASSOC);


/* PAGINATION URL */

function widgetPageUrl($page, $search, $limit, $sort, $direction) {

    return 'widgets.php?' . http_build_query([

        'page' => $page,

        'search' => $search,

        'limit' => $limit,

        'sort' => $sort,

        'direction' => strtolower($direction)

    ]);

}

function widgetSortUrl($column, $sort, $direction, $search, $limit) {

    $nextDirection =
        $sort === $column && $direction === 'ASC'
        ? 'desc' : 'asc';

    return widgetPageUrl(
        1, $search, $limit, $column, $nextDirection
    );

}

require __DIR__ . '/header.php';
?>

<section class="widget-section">

    <div class="container-fluid">


        <!-- PAGE HEADER -->

        <div class="widget-section-header">

            <div>

                <span class="widget-section-breadcrumb">

                    CMS / WIDGETS

                </span>

                <h1>Widgets</h1>

                <p>
                    Manage your website widgets and dynamic content.
                </p>

            </div>

            <a href="edit-record.php?type=widget"
               class="widget-section-primary-btn">

                <i class="bi bi-plus-lg"></i>

                New Widget

            </a>

        </div>


        <!-- SUCCESS MESSAGE -->

        <?php if (isset($_SESSION['widget_message'])): ?>

            <div class="alert alert-info alert-dismissible fade show">

                <?= widgetEscape($_SESSION['widget_message']); ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                </button>

            </div>

            <?php unset($_SESSION['widget_message']); ?>

        <?php endif; ?>


        <!-- STATISTICS CARDS -->

        <div class="row g-3 mb-4">

            <div class="col-md-4">

                <div class="widget-section-stat-card">

                    <div class="widget-section-stat-icon total">

                        <i class="bi bi-grid"></i>

                    </div>

                    <div>

                        <p>Total Widgets</p>

                        <h2>
                            <?= (int) $stats['total']; ?>
                        </h2>

                    </div>

                </div>

            </div>


            <div class="col-md-4">

                <div class="widget-section-stat-card">

                    <div class="widget-section-stat-icon active">

                        <i class="bi bi-check-circle"></i>

                    </div>

                    <div>

                        <p>Active Widgets</p>

                        <h2>
                            <?= (int) $stats['active']; ?>
                        </h2>

                    </div>

                </div>

            </div>


            <div class="col-md-4">

                <div class="widget-section-stat-card">

                    <div class="widget-section-stat-icon inactive">

                        <i class="bi bi-eye-slash"></i>

                    </div>

                    <div>

                        <p>Inactive Widgets</p>

                        <h2>
                            <?= (int) $stats['inactive']; ?>
                        </h2>

                    </div>

                </div>

            </div>

        </div>


        <!-- MAIN TABLE CARD -->

        <div class="widget-section-card">


            <!-- FILTER SECTION -->

            <form method="GET"
                  action="widgets.php"
                  class="widget-section-filters">

                <input type="hidden"
                       name="limit"
                       value="<?= $limit; ?>">

                <input type="hidden"
                       name="sort"
                       value="<?= widgetEscape($sort); ?>">

                <input type="hidden"
                       name="direction"
                       value="<?= strtolower($direction); ?>">

                <div class="widget-section-search">

                    <i class="bi bi-search"></i>

                    <input type="search"
                           name="search"
                           class="form-control"
                           placeholder="Search widgets..."
                           value="<?= widgetEscape($search); ?>">

                </div>

                <button type="submit"
                        class="widget-section-search-btn">

                    Search

                </button>

                <a href="widgets.php"
                   class="widget-section-clear">

                    <i class="bi bi-arrow-counterclockwise"></i>

                    Clear Filters

                </a>

            </form>


            <!-- TABLE -->

            <div class="table-responsive">

                <table class="table widget-section-table">

                    <thead>

                        <tr>

                            <th width="45">

                                <input type="checkbox"
                                       class="form-check-input"
                                       id="widgetSelectAll"
                                       aria-label="Select all widgets">

                            </th>

                            <th>

                                <a href="<?= widgetEscape(
                                    widgetSortUrl(
                                        'name', $sort,
                                        $direction, $search, $limit
                                    )
                                ); ?>">

                                    Name

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th>

                                <a href="<?= widgetEscape(
                                    widgetSortUrl(
                                        'type', $sort,
                                        $direction, $search, $limit
                                    )
                                ); ?>">

                                    Type

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th>

                                <a href="<?= widgetEscape(
                                    widgetSortUrl(
                                        'status', $sort,
                                        $direction, $search, $limit
                                    )
                                ); ?>">

                                    Status

                                    <i class="bi bi-arrow-down-up"></i>

                                </a>

                            </th>

                            <th class="text-end">

                                Action

                            </th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($widgets)): ?>

                        <?php foreach ($widgets as $widget): ?>

                            <tr>

                                <td>

                                    <input type="checkbox"
                                           class="form-check-input widget-row-check"
                                           value="<?= (int) $widget['id']; ?>"
                                           aria-label="Select widget">

                                </td>


                                <!-- WIDGET NAME -->

                                <td>

                                    <div class="widget-section-name">

                                        <div class="widget-section-item-icon">

                                            <i class="bi bi-window-stack"></i>

                                        </div>

                                        <div>

                                            <h6>

                                                <?= widgetEscape($widget['name']); ?>

                                            </h6>

                                            <small>

                                                Widget #<?= (int) $widget['id']; ?>

                                            </small>

                                        </div>

                                    </div>

                                </td>


                                <!-- WIDGET TYPE -->

                                <td>

                                    <span class="widget-section-type">

                                        <?= widgetEscape($widget['type']); ?>

                                    </span>

                                </td>


                                <!-- STATUS -->

                                <td>

                                    <?php if ($widget['status'] === 'active'): ?>

                                        <span class="widget-section-status active">

                                            <span></span>

                                            Active

                                        </span>

                                    <?php else: ?>

                                        <span class="widget-section-status inactive">

                                            <span></span>

                                            Inactive

                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- ACTION BUTTONS -->

                                <td>

                                    <div class="widget-section-actions">


                                        <!-- VIEW -->

                                        <button type="button"
                                                class="widget-section-action view"
                                                title="View Widget"
                                                data-bs-toggle="modal"
                                                data-bs-target="#widgetViewModal"
                                                data-name="<?= widgetEscape($widget['name']); ?>"
                                                data-type="<?= widgetEscape($widget['type']); ?>"
                                                data-status="<?= widgetEscape($widget['status']); ?>"
                                                data-created="<?= widgetEscape($widget['created_at']); ?>">

                                            <i class="bi bi-eye"></i>

                                        </button>


                                        <!-- EDIT -->

                                        <a href="edit-record.php?type=widget&amp;id=<?= (int) $widget['id']; ?>"
                                           class="widget-section-action edit"
                                           title="Edit Widget">

                                            <i class="bi bi-pencil-square"></i>

                                        </a>


                                        <!-- DELETE -->

                                        <button type="button"
                                                class="widget-section-action delete"
                                                title="Delete Widget"
                                                data-bs-toggle="modal"
                                                data-bs-target="#widgetDeleteModal"
                                                data-id="<?= (int) $widget['id']; ?>"
                                                data-name="<?= widgetEscape($widget['name']); ?>">

                                            <i class="bi bi-trash3"></i>

                                        </button>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="5">

                                <div class="widget-section-empty">

                                    <i class="bi bi-grid"></i>

                                    <h5>No widgets found</h5>

                                    <p>

                                        Create a new widget or change your search.

                                    </p>

                                    <a href="edit-record.php?type=widget"
                                       class="widget-section-primary-btn">

                                        <i class="bi bi-plus-lg"></i>

                                        New Widget

                                    </a>

                                </div>

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION -->

            <div class="widget-section-footer">

                <div class="widget-section-footer-left">

                    <form method="GET"
                          action="widgets.php"
                          class="widget-section-limit">

                        <input type="hidden"
                               name="search"
                               value="<?= widgetEscape($search); ?>">

                        <input type="hidden"
                               name="sort"
                               value="<?= widgetEscape($sort); ?>">

                        <input type="hidden"
                               name="direction"
                               value="<?= strtolower($direction); ?>">

                        <span>Show</span>

                        <select name="limit"
                                class="form-select"
                                onchange="this.form.submit()">

                            <?php foreach ([10, 20, 50, 100] as $value): ?>

                                <option value="<?= $value; ?>"
                                    <?= $limit === $value ? 'selected' : ''; ?>>

                                    <?= $value; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </form>

                    <small>

                        Showing <?= count($widgets); ?>

                        of <?= $totalRecords; ?> widgets

                    </small>

                </div>


                <div class="widget-section-pagination">

                    <?php if ($page > 1): ?>

                        <a href="<?= widgetEscape(
                            widgetPageUrl(
                                $page - 1, $search,
                                $limit, $sort, $direction
                            )
                        ); ?>">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </a>

                    <?php else: ?>

                        <span class="disabled">

                            <i class="bi bi-chevron-left"></i>

                            Previous

                        </span>

                    <?php endif; ?>


                    <span class="current">

                        <?= $page; ?>

                    </span>


                    <?php if ($page < $totalPages): ?>

                        <a href="<?= widgetEscape(
                            widgetPageUrl(
                                $page + 1, $search,
                                $limit, $sort, $direction
                            )
                        ); ?>">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </a>

                    <?php else: ?>

                        <span class="disabled">

                            Next

                            <i class="bi bi-chevron-right"></i>

                        </span>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>


    <!-- VIEW WIDGET MODAL -->

    <div class="modal fade"
         id="widgetViewModal"
         tabindex="-1"
         aria-labelledby="widgetViewTitle"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title" id="widgetViewTitle">

                        Widget Details

                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    <div class="widget-section-detail">

                        <small>Widget Name</small>

                        <h6 id="widgetViewName"></h6>

                    </div>

                    <div class="widget-section-detail">

                        <small>Widget Type</small>

                        <h6 id="widgetViewType"></h6>

                    </div>

                    <div class="widget-section-detail">

                        <small>Status</small>

                        <h6 id="widgetViewStatus"></h6>

                    </div>

                    <div class="widget-section-detail">

                        <small>Created At</small>

                        <h6 id="widgetViewCreated"></h6>

                    </div>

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
         id="widgetDeleteModal"
         tabindex="-1"
         aria-labelledby="widgetDeleteTitle"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <form method="POST" action="widgets.php">

                    <input type="hidden"
                           name="action"
                           value="delete">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= widgetEscape($_SESSION['widget_csrf']); ?>">

                    <input type="hidden"
                           name="widget_id"
                           id="widgetDeleteId">

                    <div class="modal-header">

                        <h5 class="modal-title" id="widgetDeleteTitle">

                            Delete Widget

                        </h5>

                        <button type="button"
                                class="btn-close"
                                data-bs-dismiss="modal">
                        </button>

                    </div>

                    <div class="modal-body">

                        <div class="widget-section-delete-icon">

                            <i class="bi bi-trash3"></i>

                        </div>

                        <p class="text-center">

                            Are you sure you want to delete

                            <strong id="widgetDeleteName"></strong>?

                        </p>

                        <p class="text-center text-muted small">

                            This action cannot be undone.

                        </p>

                    </div>

                    <div class="modal-footer">

                        <button type="button"
                                class="btn btn-light"
                                data-bs-dismiss="modal">

                            Cancel

                        </button>

                        <button type="submit"
                                class="btn btn-danger">

                            Delete Widget

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

</section>
<script>
    document.addEventListener('DOMContentLoaded', function () {

    const section = document.querySelector('.widget-section');

    if (!section) return;


    /* SELECT ALL WIDGETS */

    const selectAll = section.querySelector('#widgetSelectAll');

    const rowChecks = section.querySelectorAll('.widget-row-check');

    if (selectAll) {

        selectAll.addEventListener('change', function () {

            rowChecks.forEach(function (checkbox) {

                checkbox.checked = selectAll.checked;

            });

        });

        rowChecks.forEach(function (checkbox) {

            checkbox.addEventListener('change', function () {

                const checkedCount = section.querySelectorAll(
                    '.widget-row-check:checked'
                ).length;

                selectAll.checked =
                    rowChecks.length > 0 &&
                    checkedCount === rowChecks.length;

                selectAll.indeterminate =
                    checkedCount > 0 &&
                    checkedCount < rowChecks.length;

            });

        });

    }


    /* VIEW WIDGET MODAL */

    const viewModal = section.querySelector('#widgetViewModal');

    if (viewModal) {

        viewModal.addEventListener('show.bs.modal', function (event) {

            const button = event.relatedTarget;

            if (!button) return;

            section.querySelector('#widgetViewName').textContent =
                button.dataset.name || '';

            section.querySelector('#widgetViewType').textContent =
                button.dataset.type || '';

            section.querySelector('#widgetViewStatus').textContent =
                button.dataset.status === 'active'
                ? 'Active' : 'Inactive';

            section.querySelector('#widgetViewCreated').textContent =
                button.dataset.created || '';

        });

    }


    /* DELETE WIDGET MODAL */

    const deleteModal = section.querySelector('#widgetDeleteModal');

    if (deleteModal) {

        deleteModal.addEventListener('show.bs.modal', function (event) {

            const button = event.relatedTarget;

            if (!button) return;

            section.querySelector('#widgetDeleteId').value =
                button.dataset.id;

            section.querySelector('#widgetDeleteName').textContent =
                button.dataset.name;

        });

    }

});
</script>

<?php require __DIR__ . '/footer.php'; ?>
